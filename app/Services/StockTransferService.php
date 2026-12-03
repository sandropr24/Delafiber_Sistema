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
            $stockDestinoAnterior = (float) $destino['stockactual'];
            $stockDestinoNuevo = round($stockDestinoAnterior + (float) $cantidad, 2);
            if ($stockDestinoNuevo > 99999999.99) {
                throw new InvalidArgumentException('El stock del local de destino superaría el máximo permitido.');
            }
            $costoOrigen = (float) $origen['costopromedio'];
            $costoDestino = $stockDestinoNuevo > 0
                ? (($stockDestinoAnterior * (float) $destino['costopromedio']) + ((float) $cantidad * $costoOrigen)) / $stockDestinoNuevo
                : $costoOrigen;
            $costoDestino = number_format($costoDestino, 4, '.', '');

            if (!$this->db->table('kardex')->where('idkardex', $idKardexOrigen)->update(['stockactual' => $stockOrigenNuevo])) {
                throw new RuntimeException('No se pudo descontar el stock del local de origen.');
            }
            if (!$this->db->table('kardex')->where('idkardex', $idKardexDestino)->update([
                'stockactual' => $stockDestinoNuevo,
                'costopromedio' => $costoDestino,
            ])) {
                throw new RuntimeException('No se pudo sumar el stock del local de destino.');
            }

            $fecha = date('Y-m-d H:i:s');
            $this->db->table('transferencias_stock')->insert([
                'idkardex_origen' => $idKardexOrigen,
                'idkardex_destino' => $idKardexDestino,
                'idusuario' => $idUsuario,
                'cantidad' => $cantidad,
                'costo_unitario' => number_format($costoOrigen, 4, '.', ''),
                'fecha' => $fecha,
                'series_json' => $series ? json_encode(array_column($series, 'numeroserie'), JSON_THROW_ON_ERROR) : null,
            ]);
            $idTransferencia = (int) $this->db->insertID();
            if ($idTransferencia <= 0) {
                throw new RuntimeException('No se pudo registrar la transferencia.');
            }

            $motivo = 'TRASPASO #' . $idTransferencia;
            $movimientos = [
                [
                    'idkardex' => $idKardexOrigen,
                    'tipo' => 'SALIDA',
                    'saldo' => $stockOrigenNuevo,
                    'descripcion' => 'Transferencia a ' . $nombresLocal[$idDestino],
                ],
                [
                    'idkardex' => $idKardexDestino,
                    'tipo' => 'ENTRADA',
                    'saldo' => $stockDestinoNuevo,
                    'descripcion' => 'Transferencia desde ' . $nombresLocal[$idOrigen],
                ],
            ];
            foreach ($movimientos as $movimiento) {
                if (!$this->db->table('movimientos')->insert($movimiento + [
                    'fecha' => $fecha,
                    'cantidad' => $cantidad,
                    'motivo' => $motivo,
                    'idusuario' => $idUsuario,
                    'idcompra' => null,
                    'idventa' => null,
                ])) {
                    throw new RuntimeException('No se pudo registrar el historial de movimientos de la transferencia.');
                }
            }

            if ($series) {
                $idsSeries = array_map(static fn($serie) => (int) $serie['idserie'], $series);
                $this->db->table('series')->whereIn('idserie', $idsSeries)->where('idlocal', $idOrigen)
                    ->where('estado', 'EN_STOCK')->update(['idlocal' => $idDestino]);
                if ($this->db->affectedRows() !== count($idsSeries)) {
                    throw new RuntimeException('No se pudieron actualizar todos los números de serie transferidos.');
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
}
