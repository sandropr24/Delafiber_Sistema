<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use InvalidArgumentException;

class TiendaCarritoService
{
    private const UNIDADES_FRACCIONABLES = ['M', 'METRO', 'METROS'];

    public function __construct(private ?BaseConnection $db = null)
    {
        $this->db ??= db_connect();
    }

    public static function cantidad($valor): string
    {
        if (!is_scalar($valor) || !preg_match('/^\d{1,4}(?:\.\d{1,2})?$/D', (string) $valor) || (float) $valor <= 0 || (float) $valor > 9999) {
            throw new InvalidArgumentException('La cantidad no es valida.');
        }
        return number_format((float) $valor, 2, '.', '');
    }

    public static function formatearCantidad($valor, ?string $unidad): string
    {
        $esMetro = in_array(mb_strtoupper(trim((string) $unidad)), self::UNIDADES_FRACCIONABLES, true);
        return number_format((float) $valor, $esMetro ? 2 : 0, '.', '');
    }

    /** Prepara el nuevo carrito sin escribir sesión, stock ni pedidos. */
    public function agregar(array $carrito, int $id, $cantidad): array
    {
        if ($id <= 0) throw new InvalidArgumentException('El artículo no está disponible.');
        $cantidad = self::cantidad($cantidad);
        $carrito[$id] = self::cantidad((float) ($carrito[$id] ?? 0) + (float) $cantidad);
        $resumen = $this->resolver($carrito);
        $producto = null;
        foreach ($resumen['items'] as $item) {
            if ((int) $item['idproducto'] === $id) $producto = $item;
        }
        if (!$producto) throw new InvalidArgumentException('El artículo no está disponible.');
        foreach ($resumen['no_disponibles'] as $noDisponible) unset($carrito[$noDisponible]);

        return [
            'carrito' => $carrito, 'resumen' => $resumen, 'producto' => $producto,
            'cantidad_agregada' => $cantidad, 'retirados' => count($resumen['no_disponibles']),
        ];
    }

    public function resolver(array $carrito): array
    {
        if (!$carrito) {
            return ['items' => [], 'total' => '0.00', 'cantidad' => 0, 'no_disponibles' => []];
        }
        $cantidades = [];
        foreach ($carrito as $id => $cantidad) {
            $id = (int) $id;
            if ($id > 0) {
                $cantidades[$id] = self::cantidad($cantidad);
            }
        }
        if (!$cantidades) {
            return ['items' => [], 'total' => '0.00', 'cantidad' => 0, 'no_disponibles' => []];
        }
        $productos = $this->db->table('productos p')->select('p.idproducto, p.tipo, p.nombre, p.precioventa, p.imagen, p.controlastock, p.controlaserie, um.abreviatura AS unidad')
            ->join('unidadesmedida um', 'um.idunidad = p.idunidad', 'left')
            ->where('p.estado', 1)->whereIn('p.idproducto', array_keys($cantidades))->get()->getResultArray();
        $items = [];
        $totalCentimos = 0;
        foreach ($productos as $producto) {
            $id = (int) $producto['idproducto'];
            $cantidad = (float) $cantidades[$id];
            $unidad = mb_strtoupper(trim((string) ($producto['unidad'] ?? '')));
            if (($producto['tipo'] !== 'PRODUCTO' || !in_array($unidad, self::UNIDADES_FRACCIONABLES, true) || (int) $producto['controlaserie'] === 1) && floor($cantidad) !== $cantidad) {
                throw new InvalidArgumentException($producto['nombre'] . ' requiere unidades enteras.');
            }
            $precioCentimos = (int) round((float) $producto['precioventa'] * 100);
            $importeCentimos = (int) round($precioCentimos * (float) $cantidades[$id]);
            $items[] = $producto + [
                'cantidad' => $cantidades[$id],
                'importe' => number_format($importeCentimos / 100, 2, '.', ''),
            ];
            $totalCentimos += $importeCentimos;
        }
        $this->validarDisponibilidad($items);
        $encontrados = array_map('intval', array_column($productos, 'idproducto'));

        return [
            'items' => $items,
            'total' => number_format($totalCentimos / 100, 2, '.', ''),
            'cantidad' => count($items),
            'no_disponibles' => array_values(array_diff(array_keys($cantidades), $encontrados)),
        ];
    }

    private function validarDisponibilidad(array $items): void
    {
        $requiereStock = false;
        foreach ($items as $item) {
            if (($item['tipo'] ?? '') === 'COMBO' || (int) ($item['controlastock'] ?? 0) === 1) {
                $requiereStock = true;
                break;
            }
        }
        if (!$requiereStock) {
            return;
        }

        $cantidades = [];
        foreach ($items as $item) {
            $id = (int) $item['idproducto'];
            $cantidad = (float) $item['cantidad'];
            if (($item['tipo'] ?? '') === 'COMBO') {
                $componentes = $this->db->table('combo_detalle cd')
                    ->select('cd.idproducto, cd.cantidad, p.nombre, p.controlastock, p.estado')
                    ->join('productos p', 'p.idproducto = cd.idproducto')
                    ->where('cd.idcombo', $id)->get()->getResultArray();
                if (!$componentes) {
                    throw new InvalidArgumentException($item['nombre'] . ' no está disponible.');
                }
                foreach ($componentes as $componente) {
                    if ((int) $componente['estado'] !== 1) {
                        throw new InvalidArgumentException($item['nombre'] . ' contiene componentes que ya no están disponibles.');
                    }
                    if ((int) $componente['controlastock'] === 1) {
                        $idComp = (int) $componente['idproducto'];
                        $cantidades[$idComp]['nombre'] = $componente['nombre'];
                        $cantidades[$idComp]['total'] = ($cantidades[$idComp]['total'] ?? 0) + ($cantidad * (float) $componente['cantidad']);
                    }
                }
            } elseif ((int) ($item['controlastock'] ?? 0) === 1) {
                $cantidades[$id]['nombre'] = $item['nombre'];
                $cantidades[$id]['total'] = ($cantidades[$id]['total'] ?? 0) + $cantidad;
            }
        }
        if (!$cantidades) {
            return;
        }

        $local = $this->db->table('locales')->select('idlocal')
            ->orderBy("CASE WHEN tipolocal = 'TIENDA' THEN 0 ELSE 1 END", '', false)
            ->orderBy('idlocal')->get(1)->getRowArray();
        if (!$local) {
            throw new InvalidArgumentException('No hay un local configurado para validar existencias.');
        }
        $idLocal = (int) $local['idlocal'];

        ksort($cantidades);
        foreach ($cantidades as $idProducto => $datos) {
            $kardex = $this->db->table('kardex k')
                ->select('k.idkardex, k.stockactual')
                ->where('k.idproducto', (int) $idProducto)
                ->where('k.idlocal', $idLocal)
                ->get()->getRowArray();
            if (!$kardex) {
                throw new InvalidArgumentException('Stock no disponible para ' . $datos['nombre'] . '.');
            }
            $reservado = (float) $this->db->table('reservas_stock')
                ->selectSum('cantidad', 'total')
                ->where('idkardex', (int) $kardex['idkardex'])
                ->where('estado', 'RESERVADO')
                ->get()->getRow('total');
            $disponible = round((float) $kardex['stockactual'] - $reservado, 2);
            $solicitado = round((float) $datos['total'], 2);
            if ($disponible + 0.00001 < $solicitado) {
                throw new InvalidArgumentException(
                    'Stock disponible insuficiente para ' . $datos['nombre'] .
                    '. Disponible: ' . number_format(max(0, $disponible), 2) .
                    '; solicitado: ' . number_format($solicitado, 2) . '.'
                );
            }
        }
    }
}
