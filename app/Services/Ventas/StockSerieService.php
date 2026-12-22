<?php

declare(strict_types=1);

namespace App\Services\Ventas;

use App\Libraries\CostoVenta;
use App\Models\DetVentaModel;
use CodeIgniter\Database\BaseConnection;
use InvalidArgumentException;
use RuntimeException;

final class StockSerieService
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function disponibles(): array
    {
        $stock = [];
        $filas = $this->db->query("SELECT k.idlocal, k.idproducto, k.stockactual,
                COALESCE(SUM(CASE WHEN r.estado = 'RESERVADO' THEN r.cantidad ELSE 0 END), 0) AS reservado
            FROM kardex k LEFT JOIN reservas_stock r ON r.idkardex = k.idkardex
            GROUP BY k.idkardex, k.idlocal, k.idproducto, k.stockactual")->getResultArray();
        foreach ($filas as $fila) {
            $stock[$fila['idlocal']][$fila['idproducto']] = max(0, round((float) $fila['stockactual'] - (float) $fila['reservado'], 2));
        }

        $series = [];
        $filas = $this->db->table('series')->select('idserie, idproducto, idlocal, numeroserie')
            ->where('estado', 'EN_STOCK')->where('iddetcompra IS NOT NULL', null, false)
            ->where('idlocal IS NOT NULL', null, false)->get()->getResultArray();
        foreach ($filas as $fila) {
            $series[$fila['idlocal']][$fila['idproducto']][] = ['id' => (int) $fila['idserie'], 'numero' => $fila['numeroserie']];
        }

        return ['stock' => $stock, 'series' => $series];
    }

    public function preparar(array $detalles, array $articulos, array $configuracion, int $idLocal): array
    {
        $cantidades = [];
        $seriesSolicitadas = [];
        $seriesPorDetalle = [];
        $componentesPorDetalle = [];

        foreach ($detalles as $indice => $item) {
            $idProducto = (int) ($item['idproducto'] ?? 0);
            $cantidad = (float) ($item['cantidad'] ?? 0);
            if ($idProducto <= 0 || $cantidad <= 0 || round($cantidad, 2) != $cantidad) {
                throw new RuntimeException('Detalle de venta con cantidad inválida.');
            }
            $producto = $articulos[$idProducto] ?? null;
            if (!$producto) {
                throw new RuntimeException('Producto inexistente: ' . $idProducto);
            }
            $componentes = [];
            if ($producto['tipo'] === 'COMBO') {
                $filas = $configuracion['componentes'][$idProducto] ?? [];
                if (!$filas) {
                    throw new RuntimeException('El combo no tiene componentes configurados.');
                }
                foreach ($filas as $fila) {
                    $idComponente = (int) $fila['idproducto'];
                    $componente = $articulos[$idComponente] ?? null;
                    if (!$componente || (int) $componente['estado'] !== 1 || $componente['tipo'] === 'COMBO') {
                        throw new InvalidArgumentException('El combo contiene un componente inactivo, inexistente o un combo anidado. Revise su configuración.');
                    }
                    $cantidadComponente = round($cantidad * (float) $fila['cantidad'], 2);
                    if (strtoupper($componente['unidad'] ?? '') !== 'M' && floor($cantidadComponente) != $cantidadComponente) {
                        throw new InvalidArgumentException($componente['nombre'] . ' requiere unidades enteras dentro del combo.');
                    }
                    $componentes[] = [
                        'producto' => $componente,
                        'cantidad' => $cantidadComponente,
                        'precioventa' => number_format((float) ($componente['precioventa'] ?? 0), 2, '.', ''),
                    ];
                }
            } else {
                $componentes[] = ['producto' => $producto, 'cantidad' => $cantidad];
            }

            foreach ($componentes as $fila) {
                $fisico = $fila['producto'];
                $idFisico = (int) $fisico['idproducto'];
                $cantidadFisica = $fila['cantidad'];
                if ($cantidadFisica <= 0) {
                    throw new RuntimeException('Cantidad de componente inválida.');
                }
                if ($fisico['tipo'] === 'SERVICIO' && (!empty($fisico['controlastock']) || !empty($fisico['controlaserie']))) {
                    throw new RuntimeException('Un servicio no puede controlar stock ni serie.');
                }
                if (!empty($fisico['controlastock'])) {
                    $cantidades[$idFisico] = ($cantidades[$idFisico] ?? 0) + $cantidadFisica;
                }
                if (!empty($fisico['controlaserie'])) {
                    if (empty($fisico['controlastock']) || (int) $cantidadFisica != $cantidadFisica) {
                        throw new RuntimeException('Los componentes con serie requieren unidades enteras y stock.');
                    }
                    $ids = $producto['tipo'] === 'COMBO' ? (array) ($item['series_componentes'][$idFisico] ?? []) : (array) ($item['series'] ?? []);
                    $ids = array_map('intval', $ids);
                    if (count($ids) !== (int) $cantidadFisica || in_array(0, $ids, true)) {
                        throw new RuntimeException('Seleccione una serie por unidad del producto ' . $idFisico);
                    }
                    $seriesSolicitadas[$idFisico] = array_merge($seriesSolicitadas[$idFisico] ?? [], $ids);
                    $seriesPorDetalle[$indice][$idFisico] = $ids;
                }
                if ($producto['tipo'] === 'COMBO') {
                    $componentesPorDetalle[$indice][] = [
                        'idproducto' => $idFisico,
                        'cantidad' => $cantidadFisica,
                        'precioventa' => number_format((float) ($fisico['precioventa'] ?? 0), 2, '.', ''),
                        'costounitario' => '0.0000',
                    ];
                }
            }
        }

        $todas = [];
        foreach ($seriesSolicitadas as $idProducto => $ids) {
            if (count($ids) !== count(array_unique($ids))) {
                throw new RuntimeException('Hay números de serie repetidos en el producto ' . $idProducto);
            }
            foreach ($ids as $id) {
                if (isset($todas[$id])) {
                    throw new RuntimeException('Una serie se seleccionó más de una vez.');
                }
                $todas[$id] = true;
                $serie = $this->db->query('SELECT idserie FROM series WHERE idserie = ? AND idproducto = ? AND idlocal = ? AND estado = ? AND iddetcompra IS NOT NULL FOR UPDATE', [$id, $idProducto, $idLocal, 'EN_STOCK'])->getRowArray();
                if (!$serie) {
                    throw new RuntimeException('La serie ' . $id . ' ya no está disponible en este local.');
                }
            }
        }

        ksort($cantidades, SORT_NUMERIC);
        $reservas = [];
        $costosKardex = [];
        foreach ($cantidades as $idProducto => $cantidad) {
            $kardex = $this->db->query('SELECT idkardex, stockactual, costopromedio FROM kardex WHERE idproducto = ? AND idlocal = ? FOR UPDATE', [$idProducto, $idLocal])->getRowArray();
            if (!$kardex) {
                throw new RuntimeException('No existe Kardex para el producto ' . $idProducto);
            }
            $costosKardex[$idProducto] = $kardex['costopromedio'];
            $reservado = $this->db->table('reservas_stock')->selectSum('cantidad', 'total')->where('idkardex', $kardex['idkardex'])->where('estado', 'RESERVADO')->get()->getRow('total');
            $disponible = round((float) $kardex['stockactual'] - (float) $reservado, 2);
            if ($disponible + 0.00001 < $cantidad) {
                $nombre = $articulos[$idProducto]['nombre'] ?? (string) $idProducto;
                throw new InvalidArgumentException("Stock disponible insuficiente para {$nombre}. Disponible: {$disponible}; solicitado: {$cantidad}.");
            }
            $reservas[] = ['idkardex' => $kardex['idkardex'], 'cantidad' => $cantidad];
        }

        foreach ($componentesPorDetalle as $indice => &$componentesDetalle) {
            foreach ($componentesDetalle as &$componente) {
                $idFisico = (int) $componente['idproducto'];
                $fisico = $articulos[$idFisico];
                $costounitario = !empty($fisico['controlastock'])
                    ? ($costosKardex[$idFisico] ?? 0)
                    : ($fisico['preciocosto'] ?? 0);
                $componente['costounitario'] = number_format((float) $costounitario, 4, '.', '');
            }
            unset($componente);
        }
        unset($componentesDetalle);

        return [
            'series' => $seriesPorDetalle,
            'componentes' => $componentesPorDetalle,
            'reservas' => $reservas,
            'costos' => CostoVenta::calcular($detalles, $articulos, $componentesPorDetalle, $costosKardex),
        ];
    }

    public function registrar(int $idVenta, array $detalles, array $articulos, array $preparacion): void
    {
        $modelo = new DetVentaModel($this->db);
        foreach ($detalles as $indice => $item) {
            $idProducto = (int) $item['idproducto'];
            $producto = $articulos[$idProducto];
            $idDetalle = $modelo->insert([
                'idventa' => $idVenta,
                'idproducto' => $idProducto,
                'cantidad' => (float) $item['cantidad'],
                'precioventa' => (float) $item['precioventa'],
                'preciolista' => (float) $producto['precioventa'],
                'descuento_linea' => $preparacion['descuentos_linea'][$indice] ?? '0.00',
                'costounitario' => $preparacion['costos'][$indice],
                'garantiameses' => $producto['garantiameses'] ?? 0,
                'nombre_snapshot' => $producto['nombre'],
                'tipo_snapshot' => $producto['tipo'],
                'controlaserie_snapshot' => (int) $producto['controlaserie'],
            ]);
            if (!$idDetalle) {
                throw new RuntimeException('No se pudo registrar el detalle de venta.');
            }
            foreach ($preparacion['componentes'][$indice] ?? [] as $componente) {
                $articulo = $articulos[$componente['idproducto']];
                if (!$this->db->table('venta_combo_componentes')->insert([
                    'iddetventa' => $idDetalle,
                    'idproducto' => $componente['idproducto'],
                    'cantidad' => $componente['cantidad'],
                    'descuento_linea' => $preparacion['descuentos_componentes'][$indice][$componente['idproducto']] ?? '0.00',
                    'nombre_snapshot' => $articulo['nombre'],
                    'tipo_snapshot' => $articulo['tipo'],
                    'controlaserie_snapshot' => (int) $articulo['controlaserie'],
                    'garantiameses' => (int) ($articulo['garantiameses'] ?? 0),
                ])) {
                    $error = $this->db->error();
                    throw new RuntimeException(
                        'No se pudo registrar el componente del combo: '
                        . ($error['message'] ?? 'error SQL desconocido')
                        . ' [código ' . ($error['code'] ?? 0) . ']'
                    );
                }
            }
            foreach ($preparacion['series'][$indice] ?? [] as $idFisico => $ids) {
                foreach ($ids as $idSerie) {
                    $actualizado = $this->db->table('series')->where('idproducto', $idFisico)->where('idserie', $idSerie)
                        ->where('estado', 'EN_STOCK')->update(['estado' => 'RESERVADO', 'iddetventa' => $idDetalle]);
                    if (!$actualizado || $this->db->affectedRows() !== 1) {
                        throw new RuntimeException('No se pudo reservar la serie ' . $idSerie);
                    }
                }
            }
        }
        foreach ($preparacion['reservas'] as $reserva) {
            $reserva += ['idventa' => $idVenta, 'estado' => 'RESERVADO', 'created_at' => date('Y-m-d H:i:s')];
            if (!$this->db->table('reservas_stock')->insert($reserva)) {
                throw new RuntimeException('No se pudo guardar la reserva de inventario.');
            }
        }
    }
}
