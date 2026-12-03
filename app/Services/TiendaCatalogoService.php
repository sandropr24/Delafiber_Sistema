<?php

namespace App\Services;

use App\Libraries\FiltrosTienda;
use CodeIgniter\Database\BaseConnection;

class TiendaCatalogoService
{
    public function __construct(private ?BaseConnection $db = null)
    {
        $this->db ??= db_connect();
    }

    public function listar(string $q, string $tipo, int $pagina, int $categoria = 0, int $porPagina = 12, array $filtros = []): array
    {
        $filtros = FiltrosTienda::normalizar(array_replace($filtros, compact('q', 'tipo', 'categoria')));
        $q = $filtros['q'];
        $tipo = $filtros['tipo'];
        $categoria = $filtros['categoria'];
        $porPagina = max(1, min(48, $porPagina));
        $categoriasFiltro = $categoria > 0 ? [$categoria] : [];
        if ($categoria > 0) {
            $hijas = $this->db->table('categorias')->select('idcategoria')->where('idcategoriapadre', $categoria)->where('estado', 1)->get()->getResultArray();
            $categoriasFiltro = array_merge($categoriasFiltro, array_map('intval', array_column($hijas, 'idcategoria')));
        }
        $crear = function () use ($q, $tipo, $categoriasFiltro, $filtros) {
            $builder = $this->db->table('productos p')
                ->join('categorias c', 'c.idcategoria = p.idcategoria')
                ->join('marcas m', 'm.idmarca = p.idmarca', 'left')
                ->join('unidadesmedida um', 'um.idunidad = p.idunidad', 'left')
                ->where('p.estado', 1);
            if ($tipo !== '') {
                $builder->where('p.tipo', $tipo);
            }
            if ($categoriasFiltro) {
                $builder->whereIn('p.idcategoria', $categoriasFiltro);
            }
            if ($filtros['marca'] > 0) {
                $builder->where('p.idmarca', $filtros['marca']);
            }
            if ($filtros['precio_min'] !== '') {
                $builder->where('p.precioventa >=', $filtros['precio_min']);
            }
            if ($filtros['precio_max'] !== '') {
                $builder->where('p.precioventa <=', $filtros['precio_max']);
            }
            if ($q !== '') {
                $builder->groupStart()->like('p.nombre', $q)->orLike('p.descripcion', $q)
                    ->orLike('p.modelo', $q)->orLike('c.categoria', $q)->orLike('m.marca', $q)->groupEnd();
            }
            return $builder;
        };
        $total = (int) $crear()->countAllResults();
        $paginas = max(1, (int) ceil($total / $porPagina));
        $pagina = min($paginas, max(1, $pagina));
        [$campo, $direccion] = [
            'nombre_asc' => ['p.nombre', 'ASC'],
            'nombre_desc' => ['p.nombre', 'DESC'],
            'precio_asc' => ['p.precioventa', 'ASC'],
            'precio_desc' => ['p.precioventa', 'DESC'],
        ][$filtros['orden']];
        $items = $crear()->select('p.idproducto, p.tipo, p.nombre, p.descripcion, p.modelo, p.precioventa, p.imagen, p.garantiameses, p.controlastock, c.categoria, m.marca, um.abreviatura AS unidad')
            ->orderBy($campo, $direccion)->orderBy('p.idproducto', 'ASC')->get($porPagina, ($pagina - 1) * $porPagina)->getResultArray();

        $items = $this->adjuntarDisponibilidad($items);

        return compact('items', 'total', 'pagina', 'paginas');
    }

    private function adjuntarDisponibilidad(array $items): array
    {
        if (!$items) {
            return $items;
        }

        $comboIds = [];
        $productosConStockIds = [];
        foreach ($items as $item) {
            if ($item['tipo'] === 'COMBO') {
                $comboIds[] = (int) $item['idproducto'];
            } elseif ($item['tipo'] !== 'SERVICIO' && (int) $item['controlastock'] === 1) {
                $productosConStockIds[] = (int) $item['idproducto'];
            }
        }

        $componentesPorCombo = [];
        if ($comboIds) {
            $filasComponentes = $this->db->table('combo_detalle cd')
                ->select('cd.idcombo, cd.idproducto, cd.cantidad, p.tipo, p.controlastock, p.estado')
                ->join('productos p', 'p.idproducto = cd.idproducto')
                ->whereIn('cd.idcombo', $comboIds)
                ->get()
                ->getResultArray();
            foreach ($filasComponentes as $fila) {
                $componentesPorCombo[(int) $fila['idcombo']][] = $fila;
                if ((int) $fila['estado'] === 1 && $fila['tipo'] !== 'SERVICIO' && (int) $fila['controlastock'] === 1) {
                    $productosConStockIds[] = (int) $fila['idproducto'];
                }
            }
        }

        $stockDisponiblePorProducto = [];
        $productosConStockIds = array_values(array_unique($productosConStockIds));
        if ($productosConStockIds) {
            $local = $this->db->table('locales')->select('idlocal')
                ->orderBy("CASE WHEN tipolocal = 'TIENDA' THEN 0 ELSE 1 END", '', false)
                ->orderBy('idlocal')->get(1)->getRowArray();

            if ($local) {
                $kardexFilas = $this->db->table('kardex k')
                    ->select('k.idkardex, k.idproducto, k.stockactual')
                    ->whereIn('k.idproducto', $productosConStockIds)
                    ->where('k.idlocal', (int) $local['idlocal'])
                    ->get()
                    ->getResultArray();

                $idkardexList = array_map(static fn($fila) => (int) $fila['idkardex'], $kardexFilas);
                $reservasPorKardex = [];
                if ($idkardexList) {
                    $reservasFilas = $this->db->table('reservas_stock')
                        ->select('idkardex, SUM(cantidad) AS total')
                        ->whereIn('idkardex', $idkardexList)
                        ->where('estado', 'RESERVADO')
                        ->groupBy('idkardex')
                        ->get()
                        ->getResultArray();
                    foreach ($reservasFilas as $reserva) {
                        $reservasPorKardex[(int) $reserva['idkardex']] = (float) $reserva['total'];
                    }
                }

                foreach ($kardexFilas as $kardex) {
                    $reservado = $reservasPorKardex[(int) $kardex['idkardex']] ?? 0.0;
                    $stockDisponiblePorProducto[(int) $kardex['idproducto']] = round((float) $kardex['stockactual'] - $reservado, 2);
                }
            }
        }

        foreach ($items as &$item) {
            if ($item['tipo'] === 'SERVICIO') {
                $item['disponible'] = true;
            } elseif ($item['tipo'] === 'COMBO') {
                $componentes = $componentesPorCombo[(int) $item['idproducto']] ?? [];
                if (!$componentes) {
                    $item['disponible'] = false;
                } else {
                    $item['disponible'] = true;
                    foreach ($componentes as $comp) {
                        if ((int) $comp['estado'] !== 1) {
                            $item['disponible'] = false;
                            break;
                        }
                        if ($comp['tipo'] !== 'SERVICIO' && (int) $comp['controlastock'] === 1) {
                            $dispComp = $stockDisponiblePorProducto[(int) $comp['idproducto']] ?? null;
                            $solicitado = round((float) $comp['cantidad'], 2);
                            if ($dispComp === null || $dispComp <= 0 || $dispComp + 0.00001 < $solicitado) {
                                $item['disponible'] = false;
                                break;
                            }
                        }
                    }
                }
            } else {
                if ((int) $item['controlastock'] !== 1) {
                    $item['disponible'] = true;
                } else {
                    $disp = $stockDisponiblePorProducto[(int) $item['idproducto']] ?? null;
                    $item['disponible'] = $disp !== null && $disp > 0;
                }
            }
        }
        unset($item);

        return $items;
    }

    public function marcas(): array
    {
        return $this->db->table('marcas m')->distinct()->select('m.idmarca, m.marca')
            ->join('productos p', 'p.idmarca = m.idmarca')
            ->where('m.estado', 1)->where('p.estado', 1)->orderBy('m.marca')
            ->get()->getResultArray();
    }

    public function componentes(int $id): array
    {
        return $this->db->table('combo_detalle cd')
            ->select('p.idproducto, p.nombre, p.tipo, p.modelo, p.garantiameses, cd.cantidad, um.abreviatura AS unidad')
            ->join('productos combo', 'combo.idproducto = cd.idcombo')
            ->join('productos p', 'p.idproducto = cd.idproducto')
            ->join('unidadesmedida um', 'um.idunidad = p.idunidad', 'left')
            ->where('cd.idcombo', $id)->where('combo.estado', 1)->where('combo.tipo', 'COMBO')
            ->where('p.estado', 1)->orderBy('p.tipo')->orderBy('p.nombre')
            ->get()->getResultArray();
    }

    public function categorias(): array
    {
        $filas = $this->db->table('categorias c')
            ->select('c.idcategoria, c.idcategoriapadre, c.categoria, COUNT(p.idproducto) AS productos')
            ->join('productos p', 'p.idcategoria = c.idcategoria AND p.estado = 1', 'left')
            ->where('c.estado', 1)
            ->groupBy('c.idcategoria, c.idcategoriapadre, c.categoria')
            ->orderBy('c.categoria')
            ->get()->getResultArray();

        $porPadre = [];
        $principales = [];
        foreach ($filas as &$fila) {
            $fila['idcategoria'] = (int) $fila['idcategoria'];
            $fila['idcategoriapadre'] = $fila['idcategoriapadre'] === null ? null : (int) $fila['idcategoriapadre'];
            $fila['productos'] = (int) $fila['productos'];
            if ($fila['idcategoriapadre']) $porPadre[$fila['idcategoriapadre']][] = &$fila;
            else $principales[] = &$fila;
        }
        unset($fila);

        $resultado = [];
        $incluidas = [];
        foreach ($principales as &$principal) {
            foreach ($porPadre[$principal['idcategoria']] ?? [] as $hija) $principal['productos'] += $hija['productos'];
            $resultado[] = $principal;
            $incluidas[$principal['idcategoria']] = true;
            foreach ($porPadre[$principal['idcategoria']] ?? [] as $hija) {
                $resultado[] = $hija;
                $incluidas[$hija['idcategoria']] = true;
            }
        }
        unset($principal);
        foreach ($filas as $fila) if (!isset($incluidas[$fila['idcategoria']])) $resultado[] = $fila;
        return $resultado;
    }

    public function obtener(int $id): ?array
    {
        $producto = $this->db->table('productos p')
            ->select('p.idproducto, p.tipo, p.nombre, p.descripcion, p.modelo, p.precioventa, p.imagen, p.garantiameses, p.controlastock, c.idcategoria, c.categoria, m.marca, um.abreviatura AS unidad')
            ->join('categorias c', 'c.idcategoria = p.idcategoria')
            ->join('marcas m', 'm.idmarca = p.idmarca', 'left')
            ->join('unidadesmedida um', 'um.idunidad = p.idunidad', 'left')
            ->where('p.idproducto', $id)->where('p.estado', 1)->get()->getRowArray() ?: null;

        if (!$producto) {
            return null;
        }

        $producto = $this->adjuntarDisponibilidad([$producto])[0];

        $candidatosCategoria = $this->db->table('productos p')
            ->select('p.idproducto, p.tipo, p.nombre, p.precioventa, p.imagen, p.controlastock, c.idcategoria, c.categoria, m.marca, um.abreviatura AS unidad')
            ->join('categorias c', 'c.idcategoria = p.idcategoria')
            ->join('marcas m', 'm.idmarca = p.idmarca', 'left')
            ->join('unidadesmedida um', 'um.idunidad = p.idunidad', 'left')
            ->where('p.estado', 1)
            ->where('p.idcategoria', (int) $producto['idcategoria'])
            ->where('p.idproducto !=', $id)
            ->orderBy('p.idproducto', 'DESC')
            ->limit(24)
            ->get()
            ->getResultArray();
        $candidatosCategoria = $this->adjuntarDisponibilidad($candidatosCategoria);
        $relacionados = array_values(array_filter($candidatosCategoria, static fn($item) => $item['disponible']));

        $relacionadosPorTipo = false;
        if (!$relacionados) {
            $candidatosTipo = $this->db->table('productos p')
                ->select('p.idproducto, p.tipo, p.nombre, p.precioventa, p.imagen, p.controlastock, c.idcategoria, c.categoria, m.marca, um.abreviatura AS unidad')
                ->join('categorias c', 'c.idcategoria = p.idcategoria')
                ->join('marcas m', 'm.idmarca = p.idmarca', 'left')
                ->join('unidadesmedida um', 'um.idunidad = p.idunidad', 'left')
                ->where('p.estado', 1)
                ->where('p.tipo', $producto['tipo'])
                ->where('p.idproducto !=', $id)
                ->orderBy('p.idproducto', 'DESC')
                ->limit(24)
                ->get()
                ->getResultArray();
            $candidatosTipo = $this->adjuntarDisponibilidad($candidatosTipo);
            $disponiblesPorTipo = array_values(array_filter($candidatosTipo, static fn($item) => $item['disponible']));
            if ($disponiblesPorTipo) {
                $relacionados = $disponiblesPorTipo;
                $relacionadosPorTipo = true;
            } else {
                $relacionados = $candidatosCategoria ?: $candidatosTipo;
                $relacionadosPorTipo = !$candidatosCategoria && (bool) $candidatosTipo;
            }
        }

        $producto['relacionados'] = array_slice($relacionados, 0, 4);
        $producto['relacionadosPorTipo'] = $relacionadosPorTipo;
        $producto['imagenes_adicionales'] = $this->db->table('producto_imagenes')
            ->select('idproducto_imagen, imagen, orden')
            ->where('idproducto', $id)
            ->orderBy('orden')->orderBy('idproducto_imagen')
            ->get()->getResultArray();
        $producto['especificaciones'] = $this->db->table('producto_especificaciones')
            ->select('nombre, valor, orden')
            ->where('idproducto', $id)
            ->orderBy('orden')->orderBy('idespecificacion')
            ->get()->getResultArray();

        return $producto;
    }
}
