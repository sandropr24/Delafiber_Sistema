<?php

namespace App\Services;

use App\Libraries\CalculoDevolucion;
use App\Libraries\CobroVenta;
use App\Libraries\ImportesCotizacion;
use CodeIgniter\Database\BaseConnection;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class DevolucionService
{
    public function __construct(private ?BaseConnection $db = null)
    {
        $this->db ??= db_connect();
    }

    private function lock(string $sql): string
    {
        return $this->db->DBDriver === 'MySQLi' ? $sql . ' FOR UPDATE' : $sql;
    }

    /**
     * Registra y ejecuta una devolución de venta entregada en un solo paso (solo Administrador).
     *
     * @param array{
     *   idventa:int,
     *   codigo_motivo:string,
     *   motivo_detalle:string,
     *   items:array<int, array{iddetventa:int,cantidad:string|int|float,destino?:string,series?:int[]}>,
     *   idapertura?:int|null,
     *   idpagoventa?:int|null,
     *   referencia?:string|null,
     *   token_operacion?:string|null
     * } $datos
     */
    public function ejecutar(array $datos, int $idUsuario): int
    {
        $idVenta = (int) ($datos['idventa'] ?? 0);
        $codigoMotivo = strtoupper(trim((string) ($datos['codigo_motivo'] ?? '')));
        $motivoDetalle = trim((string) ($datos['motivo_detalle'] ?? ''));
        $items = $datos['items'] ?? [];

        if ($idVenta < 1 || $idUsuario < 1) {
            throw new InvalidArgumentException('Venta o usuario inválido.');
        }
        if (!in_array($codigoMotivo, ['DEVOLUCION_TOTAL', 'DEVOLUCION_ITEM', 'OTROS'], true)) {
            throw new InvalidArgumentException('Selecciona un código de motivo válido.');
        }
        if (mb_strlen($motivoDetalle) < 5 || mb_strlen($motivoDetalle) > 2000) {
            throw new InvalidArgumentException('El detalle del motivo debe tener entre 5 y 2000 caracteres.');
        }
        if (!is_array($items) || !$items) {
            throw new InvalidArgumentException('Selecciona al menos un artículo para devolver.');
        }

        if (!$this->db->transBegin()) {
            throw new RuntimeException('No se pudo iniciar la transacción de devolución.');
        }

        try {
            $actor = $this->db->query(
                $this->lock('SELECT u.idusuario, r.rol FROM usuarios u JOIN roles r ON r.idrol = u.idrol WHERE u.idusuario = ? AND u.estado = 1'),
                [$idUsuario]
            )->getRowArray();
            if (!$actor || $actor['rol'] !== 'Administrador') {
                throw new InvalidArgumentException('Solo un administrador puede registrar y ejecutar devoluciones.');
            }

            $venta = $this->db->query($this->lock('SELECT * FROM ventas WHERE idventa = ?'), [$idVenta])->getRowArray();
            if (!$venta || $venta['fechaanulacion'] !== null) {
                throw new RuntimeException('La venta no existe o está anulada.');
            }

            $entrega = $this->db->query($this->lock('SELECT * FROM entregas WHERE idventa = ?'), [$idVenta])->getRowArray();
            if (!$entrega || $entrega['estado'] !== 'ENTREGADO' || empty($entrega['fechaentrega'])) {
                throw new RuntimeException('Solo se pueden devolver ventas con entrega confirmada (ENTREGADO).');
            }

            $diasMax = (int) ($this->db->table('configuracion')->select('valor')->where('clave', 'devolucion_dias_max')->get()->getRow('valor') ?? 7);
            if ($diasMax < 1) {
                $diasMax = 7;
            }
            $limite = strtotime(substr((string) $entrega['fechaentrega'], 0, 10) . ' +' . $diasMax . ' days');
            if (strtotime(date('Y-m-d')) > $limite) {
                throw new RuntimeException("El plazo máximo de devolución ({$diasMax} días desde la entrega) ha vencido.");
            }

            if ($this->db->tableExists('ordenes_servicio')) {
                $orden = $this->db->query(
                    $this->lock("SELECT idorden, estado FROM ordenes_servicio WHERE idventa = ? AND estado <> 'CANCELADO' LIMIT 1"),
                    [$idVenta]
                )->getRowArray();
                if ($orden) {
                    throw new RuntimeException('Existe una orden de servicio vinculada en estado ' . $orden['estado'] . '.');
                }
            }

            $detallesRows = $this->db->query(
                $this->lock('SELECT d.*, p.controlastock, p.controlaserie, p.tipo FROM detventa d JOIN productos p ON p.idproducto = d.idproducto WHERE d.idventa = ?'),
                [$idVenta]
            )->getResultArray();
            $detallesPorId = [];
            foreach ($detallesRows as $row) {
                $detallesPorId[(int) $row['iddetventa']] = $row;
            }

            $porcentajeIgv = (string) ($venta['porcentajeigv'] ?? '18.00');
            $calculadas = [];
            $procesados = [];

            foreach ($items as $item) {
                $idDetVenta = (int) ($item['iddetventa'] ?? 0);
                if (!isset($detallesPorId[$idDetVenta]) || isset($procesados[$idDetVenta])) {
                    throw new InvalidArgumentException('Detalle de venta inválido o duplicado.');
                }
                $procesados[$idDetVenta] = true;
                $det = $detallesPorId[$idDetVenta];

                $destino = strtoupper(trim((string) ($item['destino'] ?? 'STOCK')));
                if (!in_array($destino, ['STOCK', 'REVISION'], true)) {
                    throw new InvalidArgumentException('Destino de devolución inválido.');
                }

                $previo = $this->db->table('detdevolucion dd')
                    ->select('COALESCE(SUM(dd.cantidad), 0) AS cantidad_devuelta, COALESCE(SUM(dd.total), 0) AS total_devuelto', false)
                    ->join('devoluciones dv', 'dv.iddevolucion = dd.iddevolucion')
                    ->where('dd.iddetventa', $idDetVenta)
                    ->where('dv.estado', 'EJECUTADA')
                    ->get()->getRowArray();

                $calc = CalculoDevolucion::calcularLinea(
                    $det['precioventa'],
                    $det['cantidad'],
                    $det['descuento_linea'] ?? '0.00',
                    $item['cantidad'] ?? '0',
                    $previo['cantidad_devuelta'] ?? '0.00',
                    $previo['total_devuelto'] ?? '0.00',
                    $porcentajeIgv
                );

                $calculadas[] = [
                    'det' => $det,
                    'destino' => $destino,
                    'series_ids' => array_map('intval', $item['series'] ?? []),
                    'calc' => $calc,
                ];
            }

            $resumen = CalculoDevolucion::resumir(array_column($calculadas, 'calc'), $porcentajeIgv);

            $prevDev = $this->db->table('devoluciones')
                ->selectSum('total', 'total')
                ->where('idventa', $idVenta)
                ->where('estado', 'EJECUTADA')
                ->get()->getRow('total') ?? '0.00';

            $pagosTotal = $this->db->table('pagoventa')->selectSum('monto', 'total')->where('idventa', $idVenta)->get()->getRow('total') ?? '0.00';
            $reembolsadoPrev = $this->db->table('reembolsos_venta rv')
                ->selectSum('rv.monto', 'total')
                ->join('devoluciones dv', 'dv.iddevolucion = rv.iddevolucion')
                ->where('dv.idventa', $idVenta)
                ->get()->getRow('total') ?? '0.00';

            $pagadoNetoCent = max(0, CobroVenta::centimos((string) $pagosTotal) - CobroVenta::centimos((string) $reembolsadoPrev));
            $ventaNetaPrevCent = max(0, CobroVenta::centimos($venta['total']) - CobroVenta::centimos((string) $prevDev));
            $saldoPendienteCent = max(0, $ventaNetaPrevCent - $pagadoNetoCent);

            $distribucion = CalculoDevolucion::distribuirReembolso(
                $resumen['total'],
                ImportesCotizacion::texto($saldoPendienteCent),
                ImportesCotizacion::texto($pagadoNetoCent)
            );
            $reembolsoEfectivoCent = CobroVenta::centimos($distribucion['reembolso_efectivo']);
            $descuentoSaldoCent = CobroVenta::centimos($distribucion['descuento_saldo']);
            $estadoReembolso = $reembolsoEfectivoCent > 0 ? 'PENDIENTE' : 'NO_APLICA';

            if ($descuentoSaldoCent > 0 && ($venta['formapago'] ?? '') === 'CUOTAS' && $this->db->tableExists('cuotas')) {
                $cuotasPendientes = $this->db->query(
                    $this->lock("SELECT idcuota, nrocuota, monto, montopagado, estado FROM cuotas WHERE idventa = ? AND estado <> 'PAGADA' ORDER BY nrocuota DESC"),
                    [$idVenta]
                )->getResultArray();
                foreach (CalculoDevolucion::reducirCuotas($cuotasPendientes, $distribucion['descuento_saldo']) as $act) {
                    $this->db->table('cuotas')->where('idcuota', $act['idcuota'])->update([
                        'monto' => $act['monto'],
                        'estado' => $act['estado'],
                    ]);
                }
            }

            $serieDev = 'DEV';
            $ultimo = $this->db->query(
                $this->lock('SELECT MAX(numero) AS ultimo FROM devoluciones WHERE serie = ?'),
                [$serieDev]
            )->getRow('ultimo');
            $numeroDev = ((int) $ultimo) + 1;
            $ahora = date('Y-m-d H:i:s');

            if (!$this->db->table('devoluciones')->insert([
                'idventa' => $idVenta,
                'serie' => $serieDev,
                'numero' => $numeroDev,
                'idusuario' => $idUsuario,
                'idautorizador' => $idUsuario,
                'fecha' => $ahora,
                'codigo_motivo' => $codigoMotivo,
                'motivo_detalle' => $motivoDetalle,
                'estado' => 'EJECUTADA',
                'baseimponible' => $resumen['baseimponible'],
                'montoigv' => $resumen['montoigv'],
                'total' => $resumen['total'],
                'monto_pendiente_reembolso' => $distribucion['reembolso_efectivo'],
                'estado_reembolso' => $estadoReembolso,
                'idcomprobante' => null,
            ])) {
                throw new RuntimeException('No se pudo registrar la devolución.');
            }
            $idDevolucion = (int) $this->db->insertID();

            foreach ($calculadas as $linea) {
                $det = $linea['det'];
                $calc = $linea['calc'];
                $destino = $linea['destino'];

                if (!$this->db->table('detdevolucion')->insert([
                    'iddevolucion' => $idDevolucion,
                    'iddetventa' => (int) $det['iddetventa'],
                    'idproducto' => (int) $det['idproducto'],
                    'cantidad' => $calc['cantidad'],
                    'destino' => $destino,
                    'baseimponible' => $calc['baseimponible'],
                    'montoigv' => $calc['montoigv'],
                    'total' => $calc['total'],
                    'costounitario' => $det['costounitario'] ?? '0.00',
                ])) {
                    throw new RuntimeException('No se pudo registrar el detalle de devolución.');
                }
                $idDetDev = (int) $this->db->insertID();

                $this->gestionarGarantias((int) $det['iddetventa'], $linea['series_ids'], $idUsuario, $idDevolucion, $ahora);
                $this->revertirInventario($det, $calc['cantidad'], $destino, $linea['series_ids'], (int) $venta['idlocal'], $idVenta, $idUsuario, $idDetDev, $ahora);
            }

            (new NotificationService($this->db))->notificarAdministradores(
                'devolucion-ejecutada:' . $idDevolucion,
                NotificationService::TYPE_REFUND_EXECUTED,
                'Devolución ejecutada',
                'DEV-' . $idDevolucion . ' de la venta #' . $idVenta . ' por S/ ' . $resumen['total'] . '.',
                'admin/ventas/detalles/' . $idVenta
            );
            if (!$this->db->transStatus() || !$this->db->transCommit()) {
                throw new RuntimeException('No se pudo confirmar la devolución.');
            }

            if ($reembolsoEfectivoCent > 0 && !empty($datos['idapertura']) && !empty($datos['idpagoventa']) && !empty($datos['token_operacion'])) {
                $abierta = $this->db->table('aperturacaja a')
                    ->join('cajas c', 'c.idcaja = a.idcaja')
                    ->where('a.idapertura', (int) $datos['idapertura'])
                    ->where('a.estado', 'ABIERTA')
                    ->where('c.idlocal', (int) $venta['idlocal'])
                    ->countAllResults();
                if ($abierta > 0) {
                    (new CajaService($this->db))->reembolsarDevolucion(
                        $idDevolucion,
                        (int) $datos['idpagoventa'],
                        (int) $datos['idapertura'],
                        $distribucion['reembolso_efectivo'],
                        (string) ($datos['referencia'] ?? ''),
                        $idUsuario,
                        (string) $datos['token_operacion']
                    );
                }
            }

            return $idDevolucion;
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    private function gestionarGarantias(int $idDetVenta, array $seriesIds, int $idUsuario, int $idDevolucion, string $ahora): void
    {
        if (!$this->db->tableExists('garantias')) {
            return;
        }

        $builder = $this->db->table('garantias')->where('iddetventa', $idDetVenta);
        if ($seriesIds) {
            $builder->groupStart()->whereIn('idserie', $seriesIds)->orWhere('idserie IS NULL', null, false)->groupEnd();
        }
        $garantias = $builder->get()->getResultArray();

        foreach ($garantias as $g) {
            if ($g['estado'] !== 'ENTREGADO_CLIENTE') {
                throw new RuntimeException('No se puede devolver: existe una garantía abierta (#' . $g['idgarantia'] . ').');
            }
            $nota = 'Anulada/cerrada por devolución #' . $idDevolucion;
            $this->db->table('garantias')->where('idgarantia', (int) $g['idgarantia'])->update(['observacion' => $nota]);
            if ($this->db->tableExists('garantia_historial')) {
                $this->db->table('garantia_historial')->insert([
                    'idgarantia' => (int) $g['idgarantia'],
                    'estado' => $g['estado'],
                    'fecha' => $ahora,
                    'observacion' => $nota,
                    'idusuario' => $idUsuario,
                    'idproveedor' => null,
                ]);
            }
        }
    }

    private function revertirInventario(
        array $det,
        string $cantidadDevuelta,
        string $destino,
        array $seriesIds,
        int $idLocal,
        int $idVenta,
        int $idUsuario,
        int $idDetDev,
        string $ahora
    ): void {
        $tipo = (string) ($det['tipo_snapshot'] ?: $det['tipo'] ?: 'PRODUCTO');
        if ($tipo === 'SERVICIO') {
            return;
        }

        if ($tipo === 'COMBO') {
            $componentes = $this->db->query(
                'SELECT c.*, p.controlastock, p.controlaserie FROM venta_combo_componentes c JOIN productos p ON p.idproducto = c.idproducto WHERE c.iddetventa = ?',
                [(int) $det['iddetventa']]
            )->getResultArray();
            $cantVendCent = ImportesCotizacion::unidades($det['cantidad'], 2);
            $cantDevCent = ImportesCotizacion::unidades($cantidadDevuelta, 2);

            foreach ($componentes as $comp) {
                if ((int) $comp['controlastock'] !== 1) {
                    continue;
                }
                $compCantCent = ImportesCotizacion::unidades($comp['cantidad'], 2);
                $reingresoCent = intdiv($compCantCent * $cantDevCent + intdiv($cantVendCent, 2), $cantVendCent);
                if ($reingresoCent <= 0) {
                    continue;
                }
                $reingreso = ImportesCotizacion::texto($reingresoCent);
                $this->aplicarSeriesYStock(
                    (int) $comp['idproducto'],
                    (int) $det['iddetventa'],
                    (int) $comp['controlaserie'] === 1,
                    $reingreso,
                    $destino,
                    $seriesIds,
                    $idLocal,
                    $idVenta,
                    $idUsuario,
                    $idDetDev,
                    (string) ($det['costounitario'] ?? '0.00'),
                    $ahora
                );
            }
            return;
        }

        if ((int) $det['controlastock'] !== 1) {
            return;
        }

        $controlaSerie = (int) ($det['controlaserie_snapshot'] ?? $det['controlaserie'] ?? 0) === 1;
        $this->aplicarSeriesYStock(
            (int) $det['idproducto'],
            (int) $det['iddetventa'],
            $controlaSerie,
            $cantidadDevuelta,
            $destino,
            $seriesIds,
            $idLocal,
            $idVenta,
            $idUsuario,
            $idDetDev,
            (string) ($det['costounitario'] ?? '0.00'),
            $ahora
        );
    }

    private function aplicarSeriesYStock(
        int $idProducto,
        int $idDetVenta,
        bool $controlaSerie,
        string $cantidad,
        string $destino,
        array $seriesIds,
        int $idLocal,
        int $idVenta,
        int $idUsuario,
        int $idDetDev,
        string $costoUnitario,
        string $ahora
    ): void {
        if ($controlaSerie) {
            $esperadas = (int) round((float) $cantidad);
            $seriesProducto = $this->db->query(
                $this->lock('SELECT idserie, idproducto, estado, idlocal, iddetventa FROM series WHERE iddetventa = ? AND idproducto = ?'),
                [$idDetVenta, $idProducto]
            )->getResultArray();
            $validas = [];
            foreach ($seriesProducto as $s) {
                $validas[(int) $s['idserie']] = $s;
            }
            $elegidas = $seriesIds ? array_values(array_intersect($seriesIds, array_keys($validas))) : [];
            if (count($elegidas) !== $esperadas) {
                throw new InvalidArgumentException('Debes seleccionar exactamente ' . $esperadas . ' serie(s) válida(s) para el producto.');
            }
            $nuevoEstado = $destino === 'STOCK' ? 'EN_STOCK' : 'EN_REVISION';
            foreach ($elegidas as $idSerie) {
                $s = $validas[$idSerie];
                if ($s['estado'] === 'EN_GARANTIA') {
                    throw new RuntimeException('La serie #' . $idSerie . ' está en garantía y no puede devolverse.');
                }
                if ($s['estado'] !== 'VENDIDO' || (int) $s['idlocal'] !== $idLocal) {
                    throw new RuntimeException('La serie #' . $idSerie . ' no está vendida en este local.');
                }
                $this->db->table('series')->where('idserie', $idSerie)->where('estado', 'VENDIDO')->update([
                    'estado' => $nuevoEstado,
                    'iddetventa' => null,
                ]);
                $this->db->table('detdevolucion_series')->insert([
                    'iddetdevolucion' => $idDetDev,
                    'idserie' => $idSerie,
                ]);
            }
        }

        if ($destino !== 'STOCK') {
            return;
        }

        $kardex = $this->db->query(
            $this->lock('SELECT idkardex, stockactual FROM kardex WHERE idproducto = ? AND idlocal = ?'),
            [$idProducto, $idLocal]
        )->getRowArray();
        if (!$kardex) {
            throw new RuntimeException('No existe registro de Kardex para el producto en el local.');
        }

        $nuevoStockCent = ImportesCotizacion::unidades($kardex['stockactual'], 2) + ImportesCotizacion::unidades($cantidad, 2);
        $nuevoStock = ImportesCotizacion::texto($nuevoStockCent);

        if (!$this->db->table('kardex')->where('idkardex', (int) $kardex['idkardex'])->update(['stockactual' => $nuevoStock])) {
            throw new RuntimeException('No se pudo actualizar el stock en Kardex.');
        }

        if (!$this->db->table('movimientos')->insert([
            'idkardex' => (int) $kardex['idkardex'],
            'idventa' => $idVenta,
            'idusuario' => $idUsuario,
            'tipo' => 'ENTRADA',
            'fecha' => $ahora,
            'cantidad' => $cantidad,
            'saldo' => $nuevoStock,
            'descripcion' => 'Devolución venta #' . $idVenta . ' (costo reingreso S/ ' . $costoUnitario . ')',
            'motivo' => 'DEVOLUCION',
        ])) {
            throw new RuntimeException('No se pudo registrar el movimiento de entrada en Kardex.');
        }
    }
}
