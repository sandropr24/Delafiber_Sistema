<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Services\CajaService;
use App\Services\PermissionService;
use InvalidArgumentException;

class Dashboard extends BaseController
{
    /**
     * @param list<int>|null $locales
     */
    private function aplicarAlcanceLocal(object $builder, ?array $locales, string $columna): void
    {
        if ($locales === null) {
            return;
        }
        if ($locales === []) {
            $builder->where('1 = 0', null, false);
            return;
        }
        $builder->whereIn($columna, $locales);
    }

    public function index()
    {
        $db = \Config\Database::connect();
        $idUsuario = (int) session()->get('idusuario');
        $locales = (new PermissionService($db))->salesLocationIds($idUsuario);
        $hoy = date('Y-m-d');
        $inicio = date('Y-m-d', strtotime('-6 days'));
        $totalDevolucionesVenta = "(SELECT COALESCE(SUM(dv.total), 0) FROM devoluciones dv WHERE dv.idventa = ventas.idventa AND dv.estado = 'EJECUTADA')";
        $totalNetoVenta = "GREATEST(ventas.total - {$totalDevolucionesVenta}, 0)";

        $ventasHoyBuilder = $db->table('ventas')
            ->select("COALESCE(SUM({$totalNetoVenta}), 0) AS monto_hoy", false)
            ->where('fechaanulacion', null)
            ->where('fecha >=', $hoy . ' 00:00:00')
            ->where('fecha <', date('Y-m-d', strtotime('+1 day')) . ' 00:00:00');
        $this->aplicarAlcanceLocal($ventasHoyBuilder, $locales, 'ventas.idlocal');
        $ventasHoy = $ventasHoyBuilder->get()->getRowArray();

        $stockCriticoBuilder = $db->table('kardex')
            ->where('stockactual <= minima', null, false)
            ->where('minima >', 0);
        $this->aplicarAlcanceLocal($stockCriticoBuilder, $locales, 'kardex.idlocal');
        $stockCritico = $stockCriticoBuilder->countAllResults();

        $productosStockCriticoBuilder = $db->table('kardex k')
            ->select('k.idkardex, k.stockactual, k.minima, k.maxima, p.nombre AS producto, l.nombrelocal AS local')
            ->join('productos p', 'p.idproducto = k.idproducto')
            ->join('locales l', 'l.idlocal = k.idlocal')
            ->where('k.stockactual <= k.minima', null, false)
            ->where('k.minima >', 0);
        $this->aplicarAlcanceLocal($productosStockCriticoBuilder, $locales, 'k.idlocal');
        $productosStockCritico = $productosStockCriticoBuilder
            ->orderBy('(k.stockactual - k.minima)', 'ASC', false)
            ->limit(5)
            ->get()->getResultArray();

        $totalProductos = $db->table('productos')
            ->where('estado', 1)->countAllResults();

        $cotizacionesPendientesBuilder = $db->table('cotizacion')
            ->join('estadocotizacion', 'estadocotizacion.idestado = cotizacion.idestado')
            ->where('estadocotizacion.estado', 'Pendiente');
        $this->aplicarAlcanceLocal($cotizacionesPendientesBuilder, $locales, 'cotizacion.idlocal');
        $cotizacionesPendientes = $cotizacionesPendientesBuilder->countAllResults();

        $entregasPendientesBuilder = $db->table('entregas')
            ->join('ventas v', 'v.idventa = entregas.idventa')
            ->where('entregas.tipoentrega', 'DOMICILIO')
            ->whereIn('entregas.estado', ['PENDIENTE', 'EN_CAMINO']);
        $this->aplicarAlcanceLocal($entregasPendientesBuilder, $locales, 'v.idlocal');
        $entregasPendientes = $entregasPendientesBuilder->countAllResults();

        $ultimasVentasBuilder = $db->table('ventas')
            ->select("ventas.*, personas.nombres, personas.apellidos, personas.razonsocial, {$totalDevolucionesVenta} AS total_devuelto, {$totalNetoVenta} AS total_neto", false)
            ->join('personas', 'personas.idpersona = ventas.idcliente', 'left')
            ->where('ventas.fechaanulacion', null);
        $this->aplicarAlcanceLocal($ultimasVentasBuilder, $locales, 'ventas.idlocal');
        $ultimasVentas = $ultimasVentasBuilder
            ->orderBy('ventas.fecha', 'DESC')->limit(5)
            ->get()->getResultArray();

        $devolucionesPorDetalle = "(SELECT dd.iddetventa, SUM(dd.cantidad) AS cantidad, SUM(dd.total) AS total
            FROM detdevolucion dd
            JOIN devoluciones d ON d.iddevolucion = dd.iddevolucion
            WHERE d.estado = 'EJECUTADA'
            GROUP BY dd.iddetventa) AS dev";
        $masVendidosBuilder = $db->table('detventa dv')
            ->select('p.idproducto, p.nombre, p.tipo, SUM(GREATEST(dv.cantidad - COALESCE(dev.cantidad, 0), 0)) AS unidades, SUM(GREATEST(dv.cantidad * dv.precioventa - COALESCE(dv.descuento_linea, 0) - COALESCE(dev.total, 0), 0)) AS importe', false)
            ->join('productos p', 'p.idproducto = dv.idproducto')
            ->join('ventas v', 'v.idventa = dv.idventa')
            ->join($devolucionesPorDetalle, 'dev.iddetventa = dv.iddetventa', 'left', false)
            ->where('v.fechaanulacion', null)
            ->where('p.tipo', 'PRODUCTO');
        $this->aplicarAlcanceLocal($masVendidosBuilder, $locales, 'v.idlocal');
        $masVendidos = $masVendidosBuilder
            ->groupBy('p.idproducto, p.nombre, p.tipo')
            ->having('unidades >', 0, false)
            ->orderBy('unidades', 'DESC')->limit(5)
            ->get()->getResultArray();

        $ventasPorDiaBuilder = $db->table('ventas')
            ->select("DATE(ventas.fecha) AS dia, COALESCE(SUM({$totalNetoVenta}), 0) AS monto", false)
            ->where('ventas.fechaanulacion', null)
            ->where('ventas.fecha >=', $inicio . ' 00:00:00')
            ->where('ventas.fecha <', date('Y-m-d', strtotime('+1 day')) . ' 00:00:00');
        $this->aplicarAlcanceLocal($ventasPorDiaBuilder, $locales, 'ventas.idlocal');
        $ventasPorDia = $ventasPorDiaBuilder
            ->groupBy('DATE(ventas.fecha)', false)->get()->getResultArray();

        $montos = [];
        foreach ($ventasPorDia as $fila) {
            $montos[$fila['dia']] = (float) $fila['monto'];
        }
        $graficoDias = [];
        $graficoMontos = [];
        for ($i = 6; $i >= 0; $i--) {
            $fecha = date('Y-m-d', strtotime("-$i days"));
            $graficoDias[] = date('d/m', strtotime($fecha));
            $graficoMontos[] = $montos[$fecha] ?? 0;
        }

        $mostrarAvisoCaja = false;
        if ($idUsuario > 0) {
            try {
                $cajaService = new CajaService($db);
                $mostrarAvisoCaja = empty($cajaService->aperturasPropias($idUsuario));
            } catch (InvalidArgumentException) {
                $mostrarAvisoCaja = false;
            }
        }

        return view('dashboard/index', [
            'titulo' => 'Panel de Control',
            'nombreUsuario' => session()->get('nombres') ?? session()->get('nombreusuario'),
            'rol' => session()->get('rol'),
            'mostrarAvisoCaja' => $mostrarAvisoCaja,
            'totalVentasHoy' => (float) ($ventasHoy['monto_hoy'] ?? 0),
            'stockCritico' => $stockCritico,
            'productosStockCritico' => $productosStockCritico,
            'totalProductos' => $totalProductos,
            'cotizacionesPendientes' => $cotizacionesPendientes,
            'entregasPendientes' => $entregasPendientes,
            'ultimasVentas' => $ultimasVentas,
            'masVendidos' => $masVendidos,
            'graficoDias' => $graficoDias,
            'graficoMontos' => $graficoMontos,
        ]);
    }
}
