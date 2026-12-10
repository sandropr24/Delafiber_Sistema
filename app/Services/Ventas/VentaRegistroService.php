<?php

declare(strict_types=1);

namespace App\Services\Ventas;

use App\Libraries\CobroVenta;
use App\Libraries\DescuentoVenta;
use App\Libraries\EntregaPedidoWeb;
use App\Models\CotizacionModel;
use App\Models\DetVentaModel;
use App\Models\EntregaModel;
use App\Models\PedidoModel;
use App\Models\TecnicoModel;
use App\Models\VentaModel;
use App\Services\CajaService;
use App\Services\ProductoConfiguracionService;
use App\Services\VentaEstadoInicial;
use App\Services\VoucherStorage;
use CodeIgniter\Database\BaseConnection;

final class VentaRegistroService
{
    public function __construct(
        private BaseConnection $db,
        private VoucherStorage $vouchers,
        private ComprobanteService $comprobantes,
        private PagoVentaService $pagos,
        private StockSerieService $stock
    ) {}

    public function registrarServicio(array $orden, array $materiales, array $datos, string $total, int $usuario, string $token, bool $incluirServicio = true): int
    {
        foreach (['idlinea' => ['lineas', 'idlinea'], 'idcanal' => ['canalesventa', 'idcanal']] as $campo => [$tabla, $clave]) {
            if (!$this->db->table($tabla)->where($clave, (int) ($datos[$campo] ?? 0))->countAllResults()) throw new \RuntimeException('Selecciona la línea y el canal de la venta.');
        }
        $estado = null;
        foreach ($this->db->table('estadoventa')->get()->getResultArray() as $fila) {
            if (VentaEstadoInicial::permitido($fila['estado'])) {
                $estado = $fila['idestado'];
                break;
            }
        }
        if (!$estado) throw new \RuntimeException('No hay un estado inicial de venta configurado.');
        $id = (new VentaModel($this->db))->insert([
            'idcliente' => $orden['idcliente'],
            'idlocal' => $orden['idlocal'],
            'idlinea' => (int) $datos['idlinea'],
            'idcanal' => (int) $datos['idcanal'],
            'idvendedor' => $usuario,
            'idcajero' => $usuario,
            'idestado' => $estado,
            'tipodocumento' => 'NOTA_VENTA',
            'fecha' => date('Y-m-d H:i:s'),
            'formapago' => 'CONTADO',
            'montoinicial' => $total,
            'subtotal' => $total,
            'total' => $total,
        ] + $this->comprobantes->siguiente(), true);
        if (!$id || !$this->db->table('ventas')->where('idventa', $id)->update(['request_token' => $token])) throw new \RuntimeException('No se pudo generar la venta de servicio.');
        $detalles = new DetVentaModel($this->db);
        if ($incluirServicio && empty($orden['idventa']) && !empty($orden['idservicio'])) {
            if (!$detalles->insert(['idventa' => $id, 'idproducto' => $orden['idservicio'], 'cantidad' => $orden['cantidad_servicio'], 'precioventa' => $orden['precio_servicio'], 'costounitario' => 0, 'nombre_snapshot' => $orden['titulo'], 'tipo_snapshot' => 'SERVICIO', 'controlaserie_snapshot' => 0])) throw new \RuntimeException('No se pudo guardar el detalle del servicio.');
        } elseif ($incluirServicio && empty($orden['idventa'])) {
            throw new \RuntimeException('Asocia un servicio del catálogo antes de cobrar.');
        }
        foreach ($materiales as $material) {
            $detalle = $detalles->insert(['idventa' => $id, 'idproducto' => $material['idproducto'], 'cantidad' => $material['cantidad'], 'precioventa' => $material['precio_unitario'], 'costounitario' => $material['costounitario'], 'nombre_snapshot' => $material['nombre_snapshot'], 'tipo_snapshot' => 'PRODUCTO', 'controlaserie_snapshot' => 0], true);
            if (!$detalle || !$this->db->table('consumos_servicio')->where('idconsumo', $material['idconsumo'])->where('iddetventa', null)->update(['iddetventa' => $detalle])) throw new \RuntimeException('No se pudo vincular el material facturado.');
        }
        return (int) $id;
    }

    public function registrar($dataVenta, $detalles, $pagos, $entrega = null, array $archivosVoucher = []): bool
    {
        $vouchersNuevos = [];
        $idTecnico = $entrega['idtecnico'] ?? null;
        if ($idTecnico !== null && $idTecnico !== '') {
            $tecnico = model(TecnicoModel::class)->find((int) $idTecnico);
            if (!$tecnico || $tecnico['estado'] !== 'ACTIVO') {
                session()->setFlashdata('error', 'Selecciona un técnico activo válido.');
                return false;
            }
        }
        if (!$this->db->transBegin()) {
            session()->setFlashdata('error', 'No se pudo iniciar el registro de la venta.');
            return false;
        }

        try {
            $token = (string) ($dataVenta['request_token'] ?? '');
            if (!preg_match('/^[a-f0-9]{64}$/D', $token)) throw new \InvalidArgumentException('Recargue la página para iniciar una nueva venta.');
            $this->db->query('SELECT idusuario FROM usuarios WHERE idusuario = ? FOR UPDATE', [(int) $dataVenta['idvendedor']]);
            if (!empty($dataVenta['idpedido'])) {
                if (!ctype_digit((string) $dataVenta['idpedido'])) throw new \InvalidArgumentException('El pedido de origen no es válido.');
                $cotizacionPedido = $this->db->table('pedido')->where('idpedido', (int) $dataVenta['idpedido'])->get()->getRow('idcotizacion');
                if (!empty($dataVenta['idcotizacion']) && (int) $dataVenta['idcotizacion'] !== (int) $cotizacionPedido) throw new \InvalidArgumentException('La cotización no corresponde al pedido.');
                $dataVenta['idcotizacion'] = $cotizacionPedido ?: null;
            } else {
                $dataVenta['idcotizacion'] = $dataVenta['idcotizacion'] ?? null;
            }
            $anterior = $this->db->table('ventas')->where('request_token', $token)->get()->getRowArray();
            if ($anterior) {
                if ((int) ($anterior['idcotizacion'] ?? 0) !== (int) ($dataVenta['idcotizacion'] ?? 0)) throw new \InvalidArgumentException('Esta solicitud pertenece a otra cotización.');
                if ((int) ($anterior['idpedido'] ?? 0) !== (int) ($dataVenta['idpedido'] ?? 0)) throw new \InvalidArgumentException('Esta solicitud ya pertenece a otra venta u otro pedido.');
                if ((int) $anterior['idvendedor'] !== (int) $dataVenta['idvendedor']) throw new \InvalidArgumentException('La solicitud de venta no pertenece a este usuario.');
                $this->db->transRollback();
                return true;
            }
            if (!$this->db->table('personas')->where('idpersona', $dataVenta['idcliente'])->where('estado', 1)->get()->getRowArray()) throw new \InvalidArgumentException('Seleccione un cliente activo.');
            foreach (['idlocal' => ['locales', 'idlocal'], 'idlinea' => ['lineas', 'idlinea'], 'idcanal' => ['canalesventa', 'idcanal'], 'idestado' => ['estadoventa', 'idestado']] as $campo => [$tabla, $clave]) {
                if (!$this->db->table($tabla)->where($clave, (int) ($dataVenta[$campo] ?? 0))->countAllResults()) throw new \InvalidArgumentException('Revise el local, línea, canal y estado seleccionados.');
            }
            $caja = new CajaService($this->db);
            $caja->validarLocalAsignado((int) $dataVenta['idlocal'], (int) $dataVenta['idvendedor']);
            $estado = $this->db->table('estadoventa')->select('estado')->where('idestado', (int) $dataVenta['idestado'])->get()->getRow('estado');
            if (!VentaEstadoInicial::permitido($estado)) throw new \InvalidArgumentException('El estado inicial de la venta no está permitido.');
            if (($dataVenta['tipodocumento'] ?? '') !== 'NOTA_VENTA') throw new \InvalidArgumentException('Seleccione nota de venta.');
            $formaPago = (string) ($dataVenta['formapago'] ?? 'CONTADO');
            if (!in_array($formaPago, ['CONTADO', 'ADELANTO_SALDO', 'CUOTAS'], true)) throw new \InvalidArgumentException('Selecciona una forma de pago válida.');
            $idApertura = $dataVenta['idapertura'] ?? null;
            if ((int) $dataVenta['idcajero'] !== (int) $dataVenta['idvendedor']) throw new \InvalidArgumentException('El cobro debe registrarse con tu propio usuario.');
            $apertura = null;
            if ($pagos) {
                if (!is_scalar($idApertura) || !ctype_digit((string) $idApertura) || (int) $idApertura < 1) throw new \InvalidArgumentException('Abre tu caja y selecciona la apertura antes de cobrar.');
                $apertura = $caja->bloquearCobro((int) $idApertura, (int) $dataVenta['idlocal'], (int) $dataVenta['idcajero']);
            }
            unset($dataVenta['idapertura']);
            $rol = $this->db->table('usuarios u')->select('r.rol')->join('roles r', 'r.idrol = u.idrol')->where('u.idusuario', (int) $dataVenta['idvendedor'])->get()->getRow('rol');
            $configuracion = (new ProductoConfiguracionService($this->db))->bloquearParaVenta($detalles);
            $articulos = $configuracion['productos'];
            $hayRebajaManual = false;
            foreach ($detalles as &$detalle) {
                if (!is_array($detalle)) throw new \InvalidArgumentException('Detalle de venta inválido.');
                $articulo = $articulos[(int) $detalle['idproducto']] ?? null;
                if (!$articulo || (int) $articulo['estado'] !== 1) throw new \InvalidArgumentException('Un artículo ya no está activo. Retírelo del carrito.');
                $cantidad = $detalle['cantidad'] ?? '';
                if (!is_scalar($cantidad) || !preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D', (string) $cantidad) || (float) $cantidad <= 0) throw new \InvalidArgumentException('Ingrese una cantidad positiva con hasta dos decimales.');
                if ((strtoupper($articulo['unidad'] ?? '') !== 'M' || $articulo['tipo'] !== 'PRODUCTO' || !empty($articulo['controlaserie'])) && floor((float) $cantidad) != (float) $cantidad) throw new \InvalidArgumentException($articulo['nombre'] . ' requiere unidades enteras.');
                $precio = CobroVenta::centimos($detalle['precioventa'] ?? $articulo['precioventa']);
                if ($precio <= 0) throw new \InvalidArgumentException('El precio debe ser mayor que cero.');
                if ($precio < CobroVenta::centimos($articulo['precioventa'])) {
                    if ($rol !== 'Administrador') throw new \InvalidArgumentException('Solo un administrador puede reducir el precio de catálogo.');
                    $hayRebajaManual = true;
                }
                $detalle['precioventa'] = number_format($precio / 100, 2, '.', '');
            }
            unset($detalle);
            if ($hayRebajaManual && trim((string) ($dataVenta['motivodescuento'] ?? '')) === '') {
                throw new \InvalidArgumentException('Ingresa el motivo del descuento por rebaja manual.');
            }
            if (empty($dataVenta['idpedido'])) $dataVenta['idpedido'] = null;
            $pedido = null;
            if ($dataVenta['idpedido'] !== null) {
                if (!ctype_digit((string) $dataVenta['idpedido']) || (int) $dataVenta['idpedido'] < 1) throw new \InvalidArgumentException('El pedido de origen no es válido.');
                $pedido = model(PedidoModel::class)->validarConversion($dataVenta, $detalles);
            }
            $cotizacion = null;
            if ($dataVenta['idcotizacion'] !== null) {
                if (!ctype_digit((string) $dataVenta['idcotizacion']) || (int) $dataVenta['idcotizacion'] < 1) throw new \InvalidArgumentException('La cotización de origen no es válida.');
                $cotizacion = model(CotizacionModel::class)->validarParaVenta($dataVenta, $pedido);
            }
            if (empty($pagos) && $formaPago === 'CONTADO') throw new \RuntimeException('Debe registrar al menos una forma de pago.');
            if (empty($detalles) || empty($dataVenta['idlocal'])) throw new \RuntimeException('Debe indicar productos y almacén.');
            if ($entrega === null) throw new \RuntimeException('La venta requiere una entrega para gestionar sus reservas.');
            $contraEntrega = !empty($entrega['cobrocontraentrega']);
            $entrega = EntregaPedidoWeb::normalizarVenta($entrega);
            if ($contraEntrega && $entrega['tipoentrega'] !== 'DOMICILIO') throw new \InvalidArgumentException('El cobro contraentrega requiere entrega a domicilio.');
            if (!$pagos && $formaPago === 'ADELANTO_SALDO' && !$contraEntrega) throw new \InvalidArgumentException('Una venta sin adelanto debe marcarse para cobrar al entregar.');
            $entrega['cobrocontraentrega'] = $contraEntrega ? 1 : 0;

            $preparacionPagos = $this->pagos->preparar($dataVenta, $detalles, $pagos, $archivosVoucher, $formaPago, $cotizacion, $hayRebajaManual);
            $dataVenta = $preparacionPagos['venta'];
            $preparacionStock = $this->stock->preparar($detalles, $articulos, $configuracion, (int) $dataVenta['idlocal']);
            if (($dataVenta['tipodescuento'] ?? 'NINGUNO') !== 'NINGUNO' || $hayRebajaManual) {
                $costoTotal = 0.0;
                foreach ($detalles as $indice => $detalle) {
                    $costoTotal += (float) $preparacionStock['costos'][$indice] * (float) $detalle['cantidad'];
                }
                $baseImponible = isset($dataVenta['baseimponible']) ? (float) $dataVenta['baseimponible'] : (float) $dataVenta['total'];
                $margenRow = $this->db->table('configuracion')->select('valor')->where('clave', 'margen_minimo')->get()->getRow('valor');
                $margenMinimo = is_numeric($margenRow) && (float) $margenRow >= 0 ? (float) $margenRow : 0.05;
                if ($baseImponible + 0.00001 < $costoTotal * (1 + $margenMinimo)) {
                    throw new \InvalidArgumentException('El descuento deja la venta por debajo del margen mínimo permitido.');
                }
            }
            $preparacionStock['descuentos_linea'] = DescuentoVenta::prorratear($detalles, (string) $dataVenta['descuento']);
            $preparacionStock['descuentos_componentes'] = [];
            foreach ($detalles as $indice => $detalle) {
                if (($articulos[(int) $detalle['idproducto']]['tipo'] ?? '') !== 'COMBO') {
                    continue;
                }
                $componentes = $preparacionStock['componentes'][$indice] ?? [];
                $descuentosPorId = DescuentoVenta::prorratearComponentes(
                    $componentes,
                    (string) ($preparacionStock['descuentos_linea'][$indice] ?? '0.00')
                );
                $preparacionStock['descuentos_componentes'][$indice] = [];
                foreach ($descuentosPorId as $componenteIndice => $descuentoComponente) {
                    $componente = $componentes[$componenteIndice];
                    $preparacionStock['descuentos_componentes'][$indice][$componente['idproducto']] = $descuentoComponente;
                }
            }
            if (in_array($dataVenta['tipodescuento'] ?? 'NINGUNO', ['PORCENTAJE', 'MONTO'], true)) {
                $maxRow = $this->db->table('configuracion')->select('valor')->where('clave', 'descuento_max_sin_costo')->get()->getRow('valor');
                $maxSinCosto = is_numeric($maxRow) && (float) $maxRow >= 0 ? (float) $maxRow : 0.20;
                DescuentoVenta::validarTopeSinCosto(
                    $detalles,
                    $preparacionStock['costos'],
                    $preparacionStock['descuentos_linea'],
                    $maxSinCosto,
                    $preparacionStock['descuentos_componentes'],
                    $preparacionStock['componentes']
                );
            }
            $dataVenta = array_merge($dataVenta, $this->comprobantes->siguiente());
            if (!$this->db->table('ventas')->insert($dataVenta)) {
                $error = $this->db->error();
                throw new \RuntimeException('Error SQL MySQL: ' . ($error['message'] ?? 'Desconocido'));
            }
            $idVenta = $this->db->insertID();
            $this->pagos->registrar($idVenta, $dataVenta, $preparacionPagos['pagos'], $preparacionPagos['cronograma'], $apertura ?? [], $vouchersNuevos);
            $this->stock->registrar($idVenta, $detalles, $articulos, $preparacionStock);
            if (!model(EntregaModel::class)->insert(['idventa' => $idVenta] + $entrega + ['estado' => 'PENDIENTE', 'cobrocontraentrega' => 0])) throw new \RuntimeException('No se pudo registrar la entrega.');
            if ($pedido) model(PedidoModel::class)->marcarConvertido((int) $pedido['idpedido'], (int) $idVenta, (int) $dataVenta['idvendedor']);
            if ($cotizacion) model(CotizacionModel::class)->marcarVenta((int) $cotizacion['idcotizacion'], (int) $idVenta, (int) $dataVenta['idvendedor']);
            if ($this->db->transStatus() === false || !$this->db->transCommit()) throw new \RuntimeException('La transacción no pudo confirmarse.');
            return true;
        } catch (\InvalidArgumentException $e) {
            $this->db->transRollback();
            $this->vouchers->descartar($vouchersNuevos);
            log_message('warning', 'Validación de venta: ' . $e->getMessage());
            session()->setFlashdata('error', $e->getMessage());
            return false;
        } catch (\Throwable $e) {
            $this->db->transRollback();
            $this->vouchers->descartar($vouchersNuevos);
            log_message(
                'error',
                'Error en VentaService::registrar: ' . $e->getMessage()
                . ' | ' . $e->getFile() . ':' . $e->getLine()
                . ' | ' . $e->getTraceAsString()
            );
            session()->setFlashdata(
                'error',
                'Detalle técnico de prueba: ' . $e->getMessage()
                . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')'
            );
            return false;
        }
    }
}
