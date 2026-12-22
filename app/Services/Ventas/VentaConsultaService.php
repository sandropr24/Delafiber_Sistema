<?php

declare(strict_types=1);

namespace App\Services\Ventas;

use App\Libraries\CobroVenta;
use App\Libraries\EntregaPedidoWeb;
use App\Models\CotizacionModel;
use App\Models\DetVentaModel;
use App\Models\PagoVentaModel;
use App\Models\PedidoModel;
use App\Models\PersonaModel;
use App\Models\TecnicoModel;
use App\Models\TipoPagoModel;
use App\Models\VentaModel;
use App\Services\CajaService;
use App\Services\CobroPosteriorService;
use App\Services\PermissionService;
use App\Services\VentaAnulacionService;
use App\Services\VentaEstadoInicial;
use CodeIgniter\Database\BaseConnection;

final class VentaConsultaService
{
    private PermissionService $permisos;

    public function __construct(private BaseConnection $db, private StockSerieService $stock, ?PermissionService $permisos = null)
    {
        $this->permisos = $permisos ?? new PermissionService($db);
    }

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

    public function historial(array $filtros, bool $puedeAutorizar, int $idUsuario = 0): array
    {
        $locales = $this->permisos->salesLocationIds($idUsuario);
        $ventaModel = model(VentaModel::class);
        $this->aplicarAlcanceLocal($ventaModel, $locales, 'ventas.idlocal');
        if ($filtros['q'] !== '') {
            $ventaModel->groupStart()->like('personas.nombres', $filtros['q'])->orLike('personas.apellidos', $filtros['q'])->orLike('personas.razonsocial', $filtros['q'])->orLike('personas.numerodoc', $filtros['q'])->orLike('ventas.numero', $filtros['q'])->groupEnd();
        }
        if ($filtros['desde'] !== '') $ventaModel->where('ventas.fecha >=', $filtros['desde'] . ' 00:00:00');
        if ($filtros['hasta'] !== '') $ventaModel->where('ventas.fecha <=', $filtros['hasta'] . ' 23:59:59');
        if ($filtros['estado'] === 'ACTIVA') $ventaModel->where('ventas.fechaanulacion', null);
        if ($filtros['estado'] === 'ANULADA') $ventaModel->where('ventas.fechaanulacion IS NOT NULL', null, false);
        if (ctype_digit($filtros['vendedor'])) $ventaModel->where('ventas.idvendedor', (int) $filtros['vendedor']);

        $solicitudes = [];
        if ($puedeAutorizar) {
            $solicitudesBuilder = $this->db->table('solicitudes_anulacion s')
                ->select('s.idsolicitud, s.idventa, s.motivo, s.fecha_solicitud, v.numero, v.serie')->join('ventas v', 'v.idventa = s.idventa')
                ->where('s.estado', 'PENDIENTE');
            $this->aplicarAlcanceLocal($solicitudesBuilder, $locales, 'v.idlocal');
            $solicitudes = $solicitudesBuilder->orderBy('s.fecha_solicitud', 'ASC')->get()->getResultArray();
        }

        if ($locales === null) {
            $vendedores = $this->db->table('usuarios')->select('idusuario, nombreusuario')->orderBy('nombreusuario')->get()->getResultArray();
        } elseif ($locales === []) {
            $vendedores = [];
        } else {
            $vendedores = $this->db->table('usuarios u')->select('u.idusuario, u.nombreusuario')->distinct()
                ->join('usuario_local ul', 'ul.idusuario = u.idusuario')->whereIn('ul.idlocal', $locales)
                ->orderBy('u.nombreusuario')->get()->getResultArray();
        }

        $cuotasVencidasBuilder = $this->db->table('cuotas c')->join('ventas v', 'v.idventa = c.idventa')->where('v.fechaanulacion', null)->where('c.estado !=', 'PAGADA')->where('c.fechavencimiento <', date('Y-m-d'));
        $this->aplicarAlcanceLocal($cuotasVencidasBuilder, $locales, 'v.idlocal');

        return [
            'titulo' => 'Historial de Ventas', 'filtros' => $filtros,
            'vendedores' => $vendedores,
            'ventas' => $ventaModel->select('ventas.*, IF(personas.tipopersona = "NATURAL", TRIM(CONCAT(COALESCE(personas.nombres, ""), " ", COALESCE(personas.apellidos, ""))), COALESCE(personas.razonsocial, "")) as cliente, locales.nombrelocal as local, vendedor.nombreusuario AS vendedor, (SELECT e.estado FROM entregas e WHERE e.idventa = ventas.idventa ORDER BY e.identrega DESC LIMIT 1) AS estadoentrega')
                ->join('personas', 'personas.idpersona = ventas.idcliente', 'left')->join('locales', 'locales.idlocal = ventas.idlocal', 'left')
                ->join('usuarios vendedor', 'vendedor.idusuario = ventas.idvendedor', 'left')->orderBy('ventas.fecha', 'DESC')->orderBy('ventas.idventa', 'DESC')->paginate(25, 'ventas'),
            'pager' => $ventaModel->pager, 'solicitudesPendientes' => $solicitudes, 'puedeAutorizar' => $puedeAutorizar,
            'cuotasVencidas' => (int) $cuotasVencidasBuilder->countAllResults(),
        ];
    }

    public function carteraCuotas(string $estado, string $q, int $idUsuario = 0): array
    {
        $locales = $this->permisos->salesLocationIds($idUsuario);
        $consulta = $this->db->table('cuotas c')->select("c.*, v.serie, v.numero, v.fecha AS fechaventa, v.total, COALESCE(NULLIF(p.razonsocial, ''), CONCAT_WS(' ', p.nombres, p.apellidos)) AS cliente, p.numerodoc, DATEDIFF(CURDATE(), c.fechavencimiento) AS diasvencida", false)
            ->join('ventas v', 'v.idventa = c.idventa')->join('personas p', 'p.idpersona = v.idcliente')->where('v.formapago', 'CUOTAS')->where('v.fechaanulacion', null);
        $this->aplicarAlcanceLocal($consulta, $locales, 'v.idlocal');
        if ($estado === 'VENCIDA') $consulta->where('c.estado !=', 'PAGADA')->where('c.fechavencimiento <', date('Y-m-d'));
        elseif ($estado === 'PENDIENTE') $consulta->where('c.estado !=', 'PAGADA')->where('c.fechavencimiento >=', date('Y-m-d'));
        elseif ($estado === 'PAGADA') $consulta->where('c.estado', 'PAGADA');
        if ($q !== '') $consulta->groupStart()->like('v.numero', $q)->orLike('v.serie', $q)->orLike('p.numerodoc', $q)->orLike('p.nombres', $q)->orLike('p.apellidos', $q)->orLike('p.razonsocial', $q)->groupEnd();
        $cuotas = $consulta->orderBy('c.fechavencimiento', 'ASC')->orderBy('c.idventa')->orderBy('c.nrocuota')->limit(500)->get()->getResultArray();
        $base = function () use ($locales) {
            $builder = $this->db->table('cuotas c')->select('COUNT(*) AS cantidad, COALESCE(SUM(c.monto - c.montopagado), 0) AS monto', false)->join('ventas v', 'v.idventa = c.idventa')->where('v.formapago', 'CUOTAS')->where('v.fechaanulacion', null)->where('c.estado !=', 'PAGADA');
            $this->aplicarAlcanceLocal($builder, $locales, 'v.idlocal');
            return $builder;
        };
        $pendientes = $base()->get()->getRowArray();
        $vencidas = $base()->where('c.fechavencimiento <', date('Y-m-d'))->get()->getRowArray();
        return compact('cuotas', 'estado', 'q', 'pendientes', 'vencidas') + ['titulo' => 'Cartera de cuotas'];
    }

    public function prepararFormulario(int $idUsuario, int $idPedido, int $idCotizacion, bool $desdePedido, bool $desdeCotizacion): array
    {
        $clientes = model(PersonaModel::class)->builder()->where('estado', 1)->whereNotIn('idpersona', static function ($builder) {
            return $builder->select('idpersona')->from('usuarios');
        })->orderBy('nombres', 'ASC')->get()->getResultArray();
        $inventario = $this->stock->disponibles();
        $rol = $this->db->table('usuarios u')->select('roles.rol')->join('roles', 'roles.idrol = u.idrol')->where('u.idusuario', $idUsuario)->where('u.estado', 1)->get()->getRow('rol');
        $caja = new CajaService($this->db);
        $locales = $caja->locales($idUsuario);
        $local = (int) session()->get('idlocal');
        if ($this->db->fieldExists('idlocal', 'usuarios')) $local = (int) ($this->db->table('usuarios')->where('idusuario', $idUsuario)->get()->getRow('idlocal') ?: $local);
        if (!$local) $local = (int) $this->db->table('ventas')->where('idvendedor', $idUsuario)->orderBy('idventa', 'DESC')->get(1)->getRow('idlocal');
        $idsLocales = array_map('intval', array_column($locales, 'idlocal'));
        if (!in_array($local, $idsLocales, true)) $local = count($locales) === 1 ? (int) $locales[0]['idlocal'] : 0;
        $estados = array_values(array_filter($this->db->table('estadoventa')->get()->getResultArray(), static fn (array $fila): bool => VentaEstadoInicial::permitido($fila['estado'] ?? null)));
        $estadoInicial = 0;
        foreach ($estados as $estado) if (mb_strtolower(trim($estado['estado'])) === 'pendiente') $estadoInicial = (int) $estado['idestado'];
        if (!$estadoInicial && count($estados) === 1) $estadoInicial = (int) $estados[0]['idestado'];
        $clienteInicial = 0;
        foreach ($clientes as $cliente) {
            $nombre = mb_strtolower(trim(($cliente['razonsocial'] ?? '') . ' ' . ($cliente['nombres'] ?? '') . ' ' . ($cliente['apellidos'] ?? '')));
            if (in_array($nombre, ['cliente general', 'consumidor final', 'público general', 'publico general'], true)) { $clienteInicial = (int) $cliente['idpersona']; break; }
        }

        $pedido = null; $datos = []; $avisos = [];
        if ($idPedido > 0) {
            $pedidos = model(PedidoModel::class);
            $pedido = $pedidos->obtener($idPedido);
            if (!$pedido || $pedido['estado_codigo'] !== 'CONFIRMADO' || $pedido['idventa']) return ['redirect' => 'admin/pedidos', 'error' => 'El pedido no está confirmado o ya fue convertido.'];
            $clienteInicial = (int) $pedido['idpersona']; $local = (int) $pedido['idlocal'];
            $datos = ['idcliente' => $clienteInicial, 'idlocal' => $local, 'tipo_descuento' => $pedido['tipodescuento'], 'valor_descuento' => $pedido['valordescuento'], 'motivo_descuento' => $pedido['motivodescuento'], 'detalles' => array_map(static fn ($d) => ['idproducto' => $d['idproducto'], 'cantidad' => $d['cantidad'], 'precioventa' => $d['preciounitario']], $pedidos->detalles($idPedido))];
            $entrega = EntregaPedidoWeb::preparar($pedido['datos_web']); $datos += $entrega['campos']; $avisos = $entrega['avisos'];
            if ($pedido['tipopedido'] === 'TIENDA_WEB' && !$pedido['datos_web']) { $datos['tipoentrega'] = ''; $avisos[] = 'No se encontraron los datos de entrega del pedido web. Confirme la modalidad y el contacto con el cliente.'; }
            foreach ($datos['detalles'] as $linea) {
                $articulo = $this->db->table('productos')->where('idproducto', $linea['idproducto'])->get()->getRowArray();
                if (!$articulo || !(int) $articulo['estado']) $avisos[] = 'Hay artículos del pedido que ya no están activos. Puedes sustituirlos antes de cobrar.';
                elseif ($rol !== 'Administrador' && CobroVenta::centimos($linea['precioventa']) < CobroVenta::centimos($articulo['precioventa'])) $avisos[] = 'Revisa los precios: solo un administrador puede vender por debajo del catálogo vigente.';
            }
            if (!in_array($clienteInicial, array_map('intval', array_column($clientes, 'idpersona')), true)) $avisos[] = 'Selecciona un cliente activo para la venta.';
            if ($pedido['tipodescuento'] !== 'NINGUNO' && $rol !== 'Administrador') { $datos['tipo_descuento'] = 'NINGUNO'; $datos['valor_descuento'] = '0'; $datos['motivo_descuento'] = ''; $avisos[] = 'El pedido incluía un descuento que solo un administrador puede aplicar. Revisa el total sin descuento antes de cobrar.'; }
        }

        $cotizacion = null;
        if ($pedido) {
            if ($idCotizacion && $idCotizacion !== (int) ($pedido['idcotizacion'] ?? 0)) return ['redirect' => 'admin/pedidos', 'error' => 'La cotización no corresponde al pedido.'];
            $idCotizacion = (int) ($pedido['idcotizacion'] ?? 0);
        }
        if ($idCotizacion > 0) {
            $cotizaciones = model(CotizacionModel::class); $cotizacion = $cotizaciones->obtener($idCotizacion);
            if (!$cotizacion || (!$pedido && ($cotizacion['vencida'] || !in_array($cotizacion['estado_codigo'], ['EMITIDA', 'ACEPTADA'], true) || $cotizacion['idpedido'] || $cotizacion['idventa']))) return ['redirect' => 'admin/cotizaciones', 'error' => 'La cotización venció, no está emitida o ya fue convertida.'];
            if (!$pedido) { $clienteInicial = (int) $cotizacion['idpersona']; $local = (int) $cotizacion['idlocal']; $datos = ['idcliente' => $clienteInicial, 'idlocal' => $local, 'tipo_descuento' => 'NINGUNO', 'valor_descuento' => '0', 'motivo_descuento' => '', 'detalles' => array_map(static fn ($d) => ['idproducto' => $d['idproducto'], 'cantidad' => $d['cantidad'], 'precioventa' => $d['preciounitario']], $cotizaciones->detalles($idCotizacion))]; }
            $datos['idlinea'] = (int) $cotizacion['idlinea'];
        }

        return ['data' => [
            'pedidoSeleccionado' => $pedido, 'cotizacionSeleccionada' => $cotizacion, 'datosPedido' => $datos,
            'iniciarPedido' => ($idPedido > 0 && $desdePedido) || ($idCotizacion > 0 && $desdeCotizacion), 'avisosPedido' => array_values(array_unique($avisos)),
            'localInicial' => $local, 'estadoInicial' => $estadoInicial, 'clienteInicial' => $clienteInicial, 'requestToken' => bin2hex(random_bytes(32)),
            'puedeAplicarDescuento' => $rol === 'Administrador', 'titulo' => 'Registrar Nueva Venta', 'clientes' => $clientes, 'locales' => $locales,
            'productos' => [], 'servicios' => [], 'combos' => [], 'comboComponentes' => [], 'tipospago' => model(TipoPagoModel::class)->where('estado', 1)->findAll(),
            'aperturasCaja' => $caja->aperturasPropias($idUsuario), 'cuentasDestino' => $this->db->table('cuentasbancarias')->select('idcuenta, banco, numerocuenta')->where('estado', 1)->where('moneda', 'PEN')->orderBy('banco, numerocuenta')->get()->getResultArray(),
            'lineas' => $this->db->table('lineas')->get()->getResultArray(), 'canales' => $this->db->table('canalesventa')->get()->getResultArray(), 'estadosVenta' => $estados,
            'stockPorLocal' => json_encode($inventario['stock']), 'seriesDisponibles' => json_encode($inventario['series']), 'tecnicosEntrega' => model(TecnicoModel::class)->activos(),
        ]];
    }

    public function obtenerDetalle(int $idventa, int $idUsuario = 0): ?array
    {
        $venta = model(VentaModel::class)->select('ventas.*, IF(personas.tipopersona = "NATURAL", TRIM(CONCAT(COALESCE(personas.nombres, ""), " ", COALESCE(personas.apellidos, ""))), COALESCE(personas.razonsocial, "")) as cliente, personas.numerodoc, locales.nombrelocal as local')
            ->join('personas', 'personas.idpersona = ventas.idcliente', 'left')->join('locales', 'locales.idlocal = ventas.idlocal', 'left')->where('ventas.idventa', $idventa)->first();
        if (!$venta || !$this->permisos->canViewSalesLocation($idUsuario, (int) ($venta['idlocal'] ?? 0))) return null;
        $detalles = model(DetVentaModel::class)->select('detventa.*, productos.nombre as producto, productos.controlaserie, productos.controlastock, productos.tipo')->join('productos', 'productos.idproducto = detventa.idproducto', 'left')->where('detventa.idventa', $idventa)->findAll();
        $pagos = model(PagoVentaModel::class)->select('pagoventa.*, tipospago.tipopago, cb.banco, cb.numerocuenta')->join('tipospago', 'tipospago.idtipopago = pagoventa.idtipopago', 'left')->join('cuentasbancarias cb', 'cb.idcuenta = pagoventa.idcuenta', 'left')->where('pagoventa.idventa', $idventa)->findAll();
        $entrega = $this->db->table('entregas')->select('identrega, estado, tipoentrega, fechaencamino, fechaentrega, idtecnico, cobrocontraentrega')->where('idventa', $idventa)->get()->getRowArray();
        $solicitudes = $this->db->table('solicitudes_anulacion s')->select('s.*, CONCAT(COALESCE(p.nombres, ""), " ", COALESCE(p.apellidos, "")) AS solicitante')->join('usuarios u', 'u.idusuario = s.idsolicitante')->join('personas p', 'p.idpersona = u.idpersona')->where('s.idventa', $idventa)->orderBy('s.idsolicitud', 'DESC')->get()->getResultArray();
        $anulacion = $this->db->table('anulaciones_comerciales')->where('idventa', $idventa)->get()->getRowArray();
        $reembolsos = $anulacion ? $this->db->table('reembolsos_venta r')->select('r.*, tp.tipopago, u.nombreusuario')->join('pagoventa pv', 'pv.idpagoventa = r.idpagoventa')->join('tipospago tp', 'tp.idtipopago = pv.idtipopago')->join('usuarios u', 'u.idusuario = r.idusuario')->where('r.idanulacion', (int) $anulacion['idanulacion'])->orderBy('r.idreembolso')->get()->getResultArray() : [];
        $devoluciones = $this->db->table('devoluciones dv')->select('dv.*, u.nombreusuario')->join('usuarios u', 'u.idusuario = dv.idusuario', 'left')->where('dv.idventa', $idventa)->orderBy('dv.iddevolucion', 'DESC')->get()->getResultArray();
        $devueltoPorDetalle = [];
        if ($devoluciones) {
            $idsDevoluciones = array_map(static fn($d) => (int) $d['iddevolucion'], $devoluciones);
            $detDevs = $this->db->table('detdevolucion dd')->select('dd.*, p.nombre AS producto')->join('productos p', 'p.idproducto = dd.idproducto', 'left')->whereIn('dd.iddevolucion', $idsDevoluciones)->orderBy('dd.iddetdevolucion', 'ASC')->get()->getResultArray();
            $porDev = [];
            foreach ($detDevs as $dd) $porDev[(int) $dd['iddevolucion']][] = $dd;
            $reembolsosDev = $this->db->table('reembolsos_venta r')
                ->select('r.*, tp.tipopago, u.nombreusuario')
                ->join('pagoventa pv', 'pv.idpagoventa = r.idpagoventa')
                ->join('tipospago tp', 'tp.idtipopago = pv.idtipopago')
                ->join('usuarios u', 'u.idusuario = r.idusuario')
                ->whereIn('r.iddevolucion', $idsDevoluciones)
                ->orderBy('r.idreembolso', 'ASC')
                ->get()->getResultArray();
            $reembolsosPorDev = [];
            foreach ($reembolsosDev as $reembolso) $reembolsosPorDev[(int) $reembolso['iddevolucion']][] = $reembolso;
            foreach ($devoluciones as &$dv) {
                $dv['items'] = $porDev[(int) $dv['iddevolucion']] ?? [];
                $dv['reembolsos'] = $reembolsosPorDev[(int) $dv['iddevolucion']] ?? [];
                if (($dv['estado'] ?? '') === 'EJECUTADA') {
                    foreach ($dv['items'] as $dd) {
                        $idDet = (int) $dd['iddetventa'];
                        $devueltoPorDetalle[$idDet] = ['cantidad' => ($devueltoPorDetalle[$idDet]['cantidad'] ?? 0.0) + (float) $dd['cantidad'], 'total' => ($devueltoPorDetalle[$idDet]['total'] ?? 0.0) + (float) $dd['total']];
                    }
                }
            }
            unset($dv);
        }
        $seriesPorDetalle = [];
        $idsDetVenta = array_values(array_filter(array_map(static fn($d) => (int) ($d['iddetventa'] ?? 0), $detalles)));
        if ($idsDetVenta) {
            foreach ($this->db->table('series')->select('idserie, iddetventa, idproducto, numeroserie, estado')->whereIn('iddetventa', $idsDetVenta)->where('estado', 'VENDIDO')->orderBy('idserie', 'ASC')->get()->getResultArray() as $sr) {
                $seriesPorDetalle[(int) $sr['iddetventa']][] = $sr;
            }
        }
        $prevDevTotal = array_reduce($devoluciones, static fn(float $c, array $d): float => $c + (($d['estado'] ?? '') === 'EJECUTADA' ? (float) $d['total'] : 0.0), 0.0);
        $pagosTotal = array_reduce($pagos, static fn(float $c, array $p): float => $c + (float) ($p['monto'] ?? 0), 0.0);
        $reembolsadoDevPrev = (float) ($this->db->table('reembolsos_venta rv')->selectSum('rv.monto', 'total')->join('devoluciones dv', 'dv.iddevolucion = rv.iddevolucion')->where('dv.idventa', $idventa)->get()->getRow('total') ?? 0);
        $pagadoNetoDevolucion = max(0.0, round($pagosTotal - $reembolsadoDevPrev, 2));
        $saldoPendienteDevolucion = max(0.0, round(max(0.0, round((float) ($venta['total'] ?? 0) - $prevDevTotal, 2)) - $pagadoNetoDevolucion, 2));
        $solicitudActiva = null;
        foreach ($solicitudes as $solicitud) if (in_array($solicitud['estado'], ['PENDIENTE', 'AUTORIZADA'], true)) { $solicitudActiva = $solicitud; break; }
        $caja = new CajaService($this->db);
        return [
            'titulo' => 'Detalle de Venta N° ' . $idventa, 'venta' => $venta, 'detalles' => $detalles, 'pagos' => $pagos, 'entregaComercial' => $entrega,
            'anulacionComercial' => $anulacion, 'reembolsos' => $reembolsos, 'aperturasReembolso' => session()->get('rol') === 'Administrador' ? $caja->aperturasPropias((int) session()->get('idusuario')) : [],
            'devoluciones' => $devoluciones, 'devueltoPorDetalle' => $devueltoPorDetalle, 'seriesPorDetalle' => $seriesPorDetalle,
            'pagadoNetoDevolucion' => $pagadoNetoDevolucion, 'saldoPendienteDevolucion' => $saldoPendienteDevolucion,
            'solicitudesAnulacion' => $solicitudes, 'solicitudActiva' => $solicitudActiva, 'verificacionAnulable' => (new VentaAnulacionService($this->db))->verificarAnulable($idventa), 'puedeSolicitar' => in_array(session()->get('rol'), ['Administrador', 'Vendedor'], true), 'puedeAutorizar' => session()->get('rol') === 'Administrador',
            'saldoCobro' => (new CobroPosteriorService($this->db))->saldo($idventa)['saldo'], 'aperturasCobro' => $caja->aperturasPropias((int) session()->get('idusuario')),
            'mediosCobro' => $this->db->table('tipospago')->where('estado', 1)->orderBy('idtipopago')->get()->getResultArray(), 'cuentasCobro' => $this->db->table('cuentasbancarias')->where('estado', 1)->where('moneda', 'PEN')->orderBy('banco, numerocuenta')->get()->getResultArray(),
            'tecnicosCobro' => $this->db->table('tecnicos')->where('estado', 'ACTIVO')->orderBy('apellidos, nombres')->get()->getResultArray(), 'cuotas' => $this->db->table('cuotas')->where('idventa', $idventa)->orderBy('nrocuota')->get()->getResultArray(),
            'cuotasCobro' => $this->db->table('cuotas')->where('idventa', $idventa)->whereIn('estado', ['PENDIENTE', 'PARCIAL'])->orderBy('nrocuota')->get()->getResultArray(),
        ];
    }
}
