<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

final class StockTransferService
{
    public function __construct(private ?BaseConnection $db = null)
    {
        $this->db ??= db_connect();
    }

    public function transferir(int $idProducto, int $idOrigen, int $idDestino, string $cantidad, int $idUsuario): array
    {
        if ($idProducto <= 0 || $idOrigen <= 0 || $idDestino <= 0 || $idUsuario <= 0 || $idOrigen === $idDestino) {
            throw new InvalidArgumentException('Selecciona un producto y dos locales diferentes.');
        }
        if (!preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D', $cantidad) || (float) $cantidad <= 0) {
            throw new InvalidArgumentException('Ingresa una cantidad positiva válida.');
        }
        $cantidad = number_format((float) $cantidad, 2, '.', '');

        $this->db->transBegin();
        try {
            $producto = $this->db->table('productos p')
                ->select('p.nombre, p.tipo, p.estado, p.controlastock, p.controlaserie, um.abreviatura AS unidad')
                ->join('unidadesmedida um', 'um.idunidad = p.idunidad', 'left')
                ->where('p.idproducto', $idProducto)
                ->get()->getRowArray();
            if (!$producto || (int) $producto['estado'] !== 1 || $producto['tipo'] !== 'PRODUCTO' || (int) $producto['controlastock'] !== 1) {
                throw new InvalidArgumentException('Solo se puede transferir stock de productos activos que controlen existencias.');
            }
            if (strtoupper((string) $producto['unidad']) !== 'M' && floor((float) $cantidad) !== (float) $cantidad) {
                throw new InvalidArgumentException($producto['nombre'] . ' requiere cantidades enteras.');
            }
            if ((int) $producto['controlaserie'] === 1 && floor((float) $cantidad) !== (float) $cantidad) {
                throw new InvalidArgumentException('Los productos con serie solo admiten cantidades enteras.');
            }

            $locales = $this->db->table('locales')
                ->whereIn('idlocal', [$idOrigen, $idDestino])
                ->get()->getResultArray();
            if (count($locales) !== 2) {
                throw new InvalidArgumentException('Uno de los locales seleccionados no existe.');
            }
            $nombresLocal = [];
            foreach ($locales as $local) {
                $nombresLocal[(int) $local['idlocal']] = $local['nombrelocal'];
            }

            $driver = strtolower((string) ($this->db->DBDriver ?? ''));
            if (str_contains($driver, 'mysql')) {
                $filasKardex = $this->db->query(
                    'SELECT idkardex, idlocal, stockactual, costopromedio
                     FROM kardex
                     WHERE idproducto = ? AND idlocal IN (?, ?)
                     ORDER BY idlocal, idkardex FOR UPDATE',
                    [$idProducto, $idOrigen, $idDestino]
                )->getResultArray();
            } else {
                $filasKardex = $this->db->table('kardex')
                    ->select('idkardex, idlocal, stockactual, costopromedio')
                    ->where('idproducto', $idProducto)
                    ->whereIn('idlocal', [$idOrigen, $idDestino])
                    ->orderBy('idkardex')
                    ->get()->getResultArray();
            }
            $kardexPorLocal = [];
            foreach ($filasKardex as $fila) {
                $kardexPorLocal[(int) $fila['idlocal']] = $fila;
            }
            if (!isset($kardexPorLocal[$idOrigen])) {
                throw new InvalidArgumentException('El producto no tiene Kardex en el local de origen.');
            }

            $origen = $kardexPorLocal[$idOrigen];
            $destino = $kardexPorLocal[$idDestino] ?? null;
            if (!$destino) {
                $insertado = $this->db->table('kardex')->insert([
                    'idproducto' => $idProducto,
                    'idlocal' => $idDestino,
                    'minima' => 0,
                    'maxima' => 0,
                    'stockactual' => 0,
                    'costopromedio' => $origen['costopromedio'],
                ]);
                if (!$insertado) {
                    $destino = $this->db->table('kardex')
                        ->where('idproducto', $idProducto)
                        ->where('idlocal', $idDestino)
                        ->get()->getRowArray();
                    if (!$destino) {
                        throw new RuntimeException('No se pudo crear el Kardex del local de destino.');
                    }
                } else {
                    $destino = [
                        'idkardex' => (int) $this->db->insertID(),
                        'idlocal' => $idDestino,
                        'stockactual' => 0,
                        'costopromedio' => $origen['costopromedio'],
                    ];
                }
            }

            $idKardexOrigen = (int) $origen['idkardex'];
            $idKardexDestino = (int) $destino['idkardex'];
            $reservado = (float) $this->db->table('reservas_stock')
                ->selectSum('cantidad', 'total')
                ->where('idkardex', $idKardexOrigen)
                ->where('estado', 'RESERVADO')
                ->get()->getRow('total');
            $disponible = max(0, round((float) $origen['stockactual'] - $reservado, 2));
            if ((float) $cantidad > $disponible + 0.00001) {
                throw new InvalidArgumentException(
                    'Stock transferible insuficiente en ' . $nombresLocal[$idOrigen] .
                    '. Disponible: ' . number_format($disponible, 2) . '.'
                );
            }

            $series = [];
            if ((int) $producto['controlaserie'] === 1) {
                $cantidadSeries = (int) $cantidad;
                $seriesReservadas = (int) ceil(max(0, $reservado) - 0.00001);
                if (str_contains($driver, 'mysql')) {
                    $series = $this->db->query(
                        "SELECT idserie, numeroserie FROM series
                         WHERE idproducto = ? AND idlocal = ? AND estado = 'EN_STOCK' AND iddetcompra IS NOT NULL
                         ORDER BY idserie LIMIT {$cantidadSeries} OFFSET {$seriesReservadas} FOR UPDATE",
                        [$idProducto, $idOrigen]
                    )->getResultArray();
                } else {
                    $series = $this->db->table('series')
                        ->select('idserie, numeroserie')
                        ->where('idproducto', $idProducto)
                        ->where('idlocal', $idOrigen)
                        ->where('estado', 'EN_STOCK')
                        ->where('iddetcompra IS NOT NULL', null, false)
                        ->orderBy('idserie')
                        ->get($cantidadSeries, $seriesReservadas)->getResultArray();
                }
                if (count($series) !== $cantidadSeries) {
                    throw new InvalidArgumentException('No hay suficientes números de serie disponibles en el local de origen.');
                }
            }

            $stockOrigenNuevo = round((float) $origen['stockactual'] - (float) $cantidad, 2);
            $costoOrigen = (float) $origen['costopromedio'];

            if (!$this->db->table('kardex')->where('idkardex', $idKardexOrigen)->update(['stockactual' => $stockOrigenNuevo])) {
                throw new RuntimeException('No se pudo descontar el stock del local de origen.');
            }

            $fecha = date('Y-m-d H:i:s');
            $this->db->table('transferencias_stock')->insert([
                'idkardex_origen' => $idKardexOrigen,
                'idkardex_destino' => $idKardexDestino,
                'idusuario' => $idUsuario,
                'cantidad' => $cantidad,
                'costo_unitario' => number_format($costoOrigen, 4, '.', ''),
                'fecha' => $fecha,
                'estado' => 'PENDIENTE',
                'series_json' => $series ? json_encode(array_map('intval', array_column($series, 'idserie')), JSON_THROW_ON_ERROR) : null,
            ]);
            $idTransferencia = (int) $this->db->insertID();
            if ($idTransferencia <= 0) {
                throw new RuntimeException('No se pudo registrar la transferencia.');
            }

            $usuariosDestino = $this->db->table('usuario_local ul')
                ->select('ul.idusuario')
                ->join('usuarios u', 'u.idusuario = ul.idusuario')
                ->where('ul.idlocal', $idDestino)
                ->where('u.estado', 1)
                ->where('ul.idusuario !=', $idUsuario)
                ->get()->getResultArray();
            $notificaciones = new NotificationService($this->db);
            foreach ($usuariosDestino as $usuarioDestino) {
                $notificaciones->crear(
                    (int) $usuarioDestino['idusuario'],
                    NotificationService::TYPE_TRANSFER_PENDING,
                    'Transferencia pendiente de recepción',
                    $producto['nombre'] . ' (' . $cantidad . ') enviado desde ' . $nombresLocal[$idOrigen] . '. Confirma la recepción en ' . $nombresLocal[$idDestino] . '.',
                    'admin/kardex',
                    $idTransferencia
                );
            }

            $motivo = 'TRASPASO #' . $idTransferencia;
            if (!$this->db->table('movimientos')->insert([
                'idkardex' => $idKardexOrigen,
                'tipo' => 'SALIDA',
                'saldo' => $stockOrigenNuevo,
                'descripcion' => 'Transferencia pendiente de recepción en ' . $nombresLocal[$idDestino],
                'fecha' => $fecha,
                'cantidad' => $cantidad,
                'motivo' => $motivo,
                'idusuario' => $idUsuario,
                'idcompra' => null,
                'idventa' => null,
            ])) {
                throw new RuntimeException('No se pudo registrar el historial de movimientos de la transferencia.');
            }

            if ($series) {
                $idsSeries = array_map(static fn($serie) => (int) $serie['idserie'], $series);
                $this->db->table('series')->whereIn('idserie', $idsSeries)->where('idlocal', $idOrigen)
                    ->where('estado', 'EN_STOCK')->update(['estado' => 'EN_TRANSITO']);
                if ($this->db->affectedRows() !== count($idsSeries)) {
                    throw new RuntimeException('No se pudieron marcar todas las series como transferidas.');
                }
            }

            if (!$this->db->transStatus() || !$this->db->transCommit()) {
                throw new RuntimeException('No se pudo confirmar la transferencia.');
            }
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        return [
            'idtransferencia' => $idTransferencia,
            'series' => array_column($series, 'numeroserie'),
            'origen' => $nombresLocal[$idOrigen],
            'destino' => $nombresLocal[$idDestino],
            'producto' => $producto['nombre'],
            'cantidad' => $cantidad,
        ];
    }

    public function confirmarRecepcion(int $idTransferencia, int $idUsuario): array
    {
        if ($idTransferencia <= 0 || $idUsuario <= 0) {
            throw new InvalidArgumentException('La transferencia seleccionada no es válida.');
        }

        $this->db->transBegin();
        try {
            $driver = strtolower((string) ($this->db->DBDriver ?? ''));
            $sql = 'SELECT ts.*, ko.idproducto, ko.idlocal AS idlocal_origen, kd.idlocal AS idlocal_destino,
                    kd.stockactual AS stock_destino, kd.costopromedio AS costo_destino,
                    p.nombre AS producto, lo.nombrelocal AS origen, ld.nombrelocal AS destino
                    FROM transferencias_stock ts
                    JOIN kardex ko ON ko.idkardex = ts.idkardex_origen
                    JOIN kardex kd ON kd.idkardex = ts.idkardex_destino
                    JOIN productos p ON p.idproducto = ko.idproducto
                    JOIN locales lo ON lo.idlocal = ko.idlocal
                    JOIN locales ld ON ld.idlocal = kd.idlocal
                    WHERE ts.idtransferencia = ?';
            $transferencia = $this->db->query(
                $sql . (str_contains($driver, 'mysql') ? ' FOR UPDATE' : ''),
                [$idTransferencia]
            )->getRowArray();

            if (!$transferencia || $transferencia['estado'] !== 'PENDIENTE') {
                throw new InvalidArgumentException('La transferencia ya no está pendiente de recepción.');
            }
            if ((int) $transferencia['idusuario'] === $idUsuario) {
                throw new InvalidArgumentException('Quien envía la transferencia no puede confirmar su propia recepción.');
            }
            $asignado = $this->db->table('usuario_local')
                ->where('idusuario', $idUsuario)
                ->where('idlocal', (int) $transferencia['idlocal_destino'])
                ->countAllResults();
            if ($asignado === 0) {
                throw new InvalidArgumentException('Solo un usuario asignado al local de destino puede confirmar la recepción.');
            }
            $notificaciones = new NotificationService($this->db);

            $cantidad = (float) $transferencia['cantidad'];
            $stockAnterior = (float) $transferencia['stock_destino'];
            $stockNuevo = round($stockAnterior + $cantidad, 2);
            if ($stockNuevo > 99999999.99) {
                throw new InvalidArgumentException('El stock del local de destino superaría el máximo permitido.');
            }
            $costoNuevo = $stockNuevo > 0
                ? (($stockAnterior * (float) $transferencia['costo_destino']) + ($cantidad * (float) $transferencia['costo_unitario'])) / $stockNuevo
                : (float) $transferencia['costo_unitario'];
            $costoNuevo = number_format($costoNuevo, 4, '.', '');

            if (!$this->db->table('kardex')->where('idkardex', (int) $transferencia['idkardex_destino'])->update([
                'stockactual' => $stockNuevo,
                'costopromedio' => $costoNuevo,
            ])) {
                throw new RuntimeException('No se pudo acreditar el stock recibido en el local de destino.');
            }

            $seriesIds = $transferencia['series_json'] !== null
                ? json_decode($transferencia['series_json'], true, 512, JSON_THROW_ON_ERROR)
                : [];
            if (!is_array($seriesIds) || array_filter($seriesIds, static fn($id) => !is_int($id) || $id <= 0)) {
                throw new RuntimeException('La lista de series de la transferencia no es válida.');
            }
            if ($seriesIds) {
                $this->db->table('series')->whereIn('idserie', $seriesIds)
                    ->where('idproducto', (int) $transferencia['idproducto'])
                    ->where('idlocal', (int) $transferencia['idlocal_origen'])
                    ->where('estado', 'EN_TRANSITO')
                    ->update(['idlocal' => (int) $transferencia['idlocal_destino'], 'estado' => 'EN_STOCK']);
                if ($this->db->affectedRows() !== count($seriesIds)) {
                    throw new RuntimeException('No se pudieron asignar al destino todas las series recibidas.');
                }
            }

            $fecha = date('Y-m-d H:i:s');
            if (!$this->db->table('transferencias_stock')->where('idtransferencia', $idTransferencia)
                ->where('estado', 'PENDIENTE')->update([
                    'estado' => 'RECIBIDA',
                    'idusuario_recepcion' => $idUsuario,
                    'fecha_recepcion' => $fecha,
                ])) {
                throw new RuntimeException('No se pudo confirmar la recepción de la transferencia.');
            }

            $notificaciones->marcarTransferenciaRecibida($idTransferencia, $idUsuario);
            $notificaciones->crear(
                (int) $transferencia['idusuario'],
                NotificationService::TYPE_TRANSFER_RECEIVED,
                'Transferencia recibida',
                $transferencia['producto'] . ' (' . $transferencia['cantidad'] . ') fue recibido en ' . $transferencia['destino'] . '.',
                'admin/kardex',
                $idTransferencia
            );

            if (!$this->db->table('movimientos')->insert([
                'idkardex' => (int) $transferencia['idkardex_destino'],
                'tipo' => 'ENTRADA',
                'saldo' => $stockNuevo,
                'descripcion' => 'Transferencia recibida desde ' . $transferencia['origen'],
                'fecha' => $fecha,
                'cantidad' => $transferencia['cantidad'],
                'motivo' => 'TRASPASO #' . $idTransferencia,
                'idusuario' => $idUsuario,
                'idcompra' => null,
                'idventa' => null,
            ])) {
                throw new RuntimeException('No se pudo registrar el ingreso de la transferencia en el Kardex.');
            }

            if (!$this->db->transStatus() || !$this->db->transCommit()) {
                throw new RuntimeException('No se pudo confirmar la recepción.');
            }
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        return [
            'producto' => $transferencia['producto'],
            'cantidad' => $transferencia['cantidad'],
            'origen' => $transferencia['origen'],
            'destino' => $transferencia['destino'],
        ];
    }
}
