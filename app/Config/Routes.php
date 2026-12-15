<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */

$routes->get('/', 'TiendaController::catalogo');
$routes->get('producto/(:num)', 'TiendaController::detalle/$1');
$routes->get('carrito', 'TiendaController::carrito');
$routes->post('carrito/agregar', 'TiendaController::agregarCarrito', ['filter' => 'throttle:cart-add,30,60']);
$routes->post('carrito/actualizar', 'TiendaController::actualizarCarrito', ['filter' => 'throttle:cart-update,30,60']);
$routes->post('carrito/eliminar/(:num)', 'TiendaController::eliminarCarrito/$1');
$routes->get('checkout', 'TiendaController::checkout');
$routes->post('checkout', 'TiendaController::confirmarCheckout', ['filter' => ['throttle:checkout-ip,5,600', 'throttleemail:checkout-email,3,3600,email']]);
$routes->get('seguimiento/(:segment)/estado', 'TiendaController::estadoSeguimiento/$1');
$routes->get('seguimiento/(:segment)', 'TiendaController::seguimiento/$1');
$routes->get('cliente/login', 'TiendaController::login');
$routes->post('cliente/login', 'TiendaController::autenticar', ['filter' => 'throttle:cliente-login,10,900']);
$routes->get('cliente/registro', 'TiendaController::registro');
$routes->post('cliente/registro', 'TiendaController::registrar', ['filter' => 'throttle:register-ip,5,3600']);
$routes->get('cuenta', 'TiendaController::cuenta');
$routes->get('cuenta/pedido/(:segment)', 'CuentaController::detallePedido/$1');
$routes->post('cliente/logout', 'TiendaController::logout');


$routes->group('admin', ['namespace' => 'App\Controllers\Admin'], static function ($routes) {

    $routes->get('login', 'Auth::login');
    $routes->post('login', 'Auth::autenticar', ['filter' => 'throttle:admin-login,10,900']);
    $routes->post('logout', 'Auth::logout', ['filter' => 'auth']);

    $routes->get('dashboard', 'Dashboard::index', ['filter' => 'auth:Administrador,Operador,Vendedor']);

    $routes->group('caja', ['filter' => 'auth:Administrador,Vendedor'], static function ($routes) {
        $routes->get('', 'CajaController::index');
        $routes->post('abrir', 'CajaController::abrir');
        $routes->get('detalles/(:num)', 'CajaController::detalles/$1');
        $routes->post('cerrar/(:num)', 'CajaController::cerrar/$1');
        $routes->post('movimiento/(:num)', 'CajaController::movimiento/$1');
        $routes->post('cierre-administrativo/(:num)', 'CajaController::cierreAdministrativo/$1', ['filter' => 'auth:Administrador']);
        $routes->get('reportes', 'ReporteCajaController::index');
        $routes->get('voucher/(:num)', 'CajaController::voucher/$1');
        $routes->get('configuracion', 'CajaController::configuracion', ['filter' => 'auth:Administrador']);
        $routes->post('crear-caja', 'CajaController::crearCaja', ['filter' => 'auth:Administrador']);
        $routes->post('estado-caja/(:num)', 'CajaController::estadoCaja/$1', ['filter' => 'auth:Administrador']);
        $routes->post('crear-cuenta', 'CajaController::crearCuenta', ['filter' => 'auth:Administrador']);
        $routes->post('estado-cuenta/(:num)', 'CajaController::estadoCuenta/$1', ['filter' => 'auth:Administrador']);
        $routes->post('completar-medios', 'CajaController::completarMedios', ['filter' => 'auth:Administrador']);
    });

    $routes->group('locales', ['filter' => 'auth:Administrador'], static function ($routes) {
        $routes->get('/', 'LocalController::index');
        $routes->post('guardar', 'LocalController::guardar');
        $routes->post('eliminar/(:num)', 'LocalController::eliminar/$1');
    });

    $routes->group('tecnicos', ['filter' => 'auth:Administrador'], static function ($routes) {
        $routes->get('', 'TecnicoController::index');
        $routes->post('guardar', 'TecnicoController::guardar');
        $routes->post('cambiar-estado/(:num)', 'TecnicoController::cambiarEstado/$1');
    });

    $routes->group('usuarios', ['filter' => 'auth:Administrador'], static function ($routes) {
        $routes->get('/', 'UsuarioController::index');
        $routes->post('guardar', 'UsuarioController::guardar');
        $routes->post('cambiarestado/(:num)', 'UsuarioController::cambiarEstado/$1');
    });

    $routes->group('notificaciones', ['filter' => 'auth:Administrador,Operador,Vendedor'], static function ($routes) {
        $routes->get('resumen', 'NotificacionController::resumen');
        $routes->post('abrir/(:num)', 'NotificacionController::abrir/$1');
    });

    $routes->group('garantias', ['filter' => 'auth:Administrador,Operador,Vendedor'], static function ($routes) {
        $routes->get('', 'GarantiaController::index');
        $routes->get('detalles/(:num)', 'GarantiaController::detalles/$1');
        $routes->get('crear', 'GarantiaController::crear', ['filter' => 'auth:Administrador,Operador']);
        $routes->post('guardar', 'GarantiaController::guardar', ['filter' => 'auth:Administrador,Operador']);
        $routes->post('cambiar-estado/(:num)', 'GarantiaController::cambiarEstado/$1', ['filter' => 'auth:Administrador,Operador']);
        $routes->post('aprobar-trabajo-tecnico/(:num)', 'ServicioController::desdeGarantia/$1', ['filter' => 'auth:Administrador,Operador']);
    });

    $routes->group('servicios', ['filter' => 'auth'], static function ($routes) {
        $routes->get('', 'ServicioController::index');
        $routes->get('crear', 'ServicioController::crear');
        $routes->post('guardar', 'ServicioController::guardar');
        $routes->get('agenda', 'ServicioController::agenda');
        $routes->get('buscar-clientes', 'ServicioController::buscarClientes');
        $routes->get('buscar-ventas', 'ServicioController::buscarVentas');
        $routes->get('buscar-materiales', 'ServicioController::buscarMateriales');
        $routes->get('detalles/(:num)', 'ServicioController::detalles/$1');
        $routes->post('reprogramar/(:num)', 'ServicioController::reprogramar/$1');
        $routes->post('cambiar-estado/(:num)', 'ServicioController::cambiarEstado/$1');
        $routes->post('guardar-ficha/(:num)', 'ServicioController::guardarFicha/$1');
        $routes->post('cobrar/(:num)', 'ServicioController::cobrar/$1');
        $routes->post('registrar-material/(:num)', 'ServicioController::registrarMaterial/$1');
        $routes->post('anular-material/(:num)/(:num)', 'ServicioController::anularMaterial/$1/$2');
    });

    $routes->group('proveedores', ['filter' => 'auth:Administrador,Operador'], static function ($routes) {
        $routes->get('/', 'ProveedorController::index');
        $routes->post('guardar', 'ProveedorController::guardar');
        $routes->post('eliminar/(:num)', 'ProveedorController::eliminar/$1');
        $routes->get('consultar-ruc/(:num)', 'ProveedorController::consultarRuc/$1');
    });


    $routes->group('cotizaciones', ['filter' => 'auth:Administrador,Operador,Vendedor'], static function ($routes) {
        $routes->get('/', 'CotizacionController::index');
        $routes->get('crear', 'CotizacionController::crear');
        $routes->get('editar/(:num)', 'CotizacionController::editar/$1');
        $routes->post('guardar', 'CotizacionController::guardar');
        $routes->get('detalles/(:num)', 'CotizacionController::detalles/$1');
        $routes->post('cambiar-estado/(:num)', 'CotizacionController::cambiarEstado/$1');
        $routes->post('convertir-pedido/(:num)', 'CotizacionController::convertirPedido/$1', ['filter' => 'auth:Administrador,Vendedor']);
        $routes->get('pdf/(:num)', 'CotizacionController::pdf/$1');
        $routes->get('series', 'CotizacionController::series', ['filter' => 'auth:Administrador']);
        $routes->post('guardar-serie', 'CotizacionController::guardarSerie', ['filter' => 'auth:Administrador']);
    });

    $routes->group('compras', ['filter' => 'auth:Administrador,Operador'], static function ($routes) {
        $routes->get('', 'CompraController::index');
        $routes->get('nuevo', 'CompraController::nuevo');
        $routes->post('guardar', 'CompraController::guardar');
        $routes->get('detalles/(:num)', 'CompraController::detalles/$1');
    });

    $routes->group('clientes', ['filter' => 'auth:Administrador,Vendedor'], static function ($routes) {
        $routes->get('/', 'ClienteController::index');
        $routes->post('guardar', 'ClienteController::guardar');
        $routes->post('cambiarestado/(:num)', 'ClienteController::cambiarEstado/$1');
        $routes->get('consultar-documento/(:alpha)/(:num)', 'ClienteController::consultarDocumento/$1/$2');
    });
    $routes->post('clientes/guardar-express', 'VentaController::guardarClienteExpress', ['filter' => 'auth:Administrador,Vendedor']);


    $routes->group('ventas', ['filter' => 'auth:Administrador,Vendedor'], static function ($routes) {
        $routes->get('', 'VentaController::index');
        $routes->get('crear', 'VentaController::crear');
        $routes->get('buscar-articulos', 'ArticuloApi::buscar');
        $routes->get('articulo/(:num)', 'ArticuloApi::detalle/$1');
        $routes->get('cuotas', 'VentaController::cuotas');
        $routes->post('guardar', 'VentaController::guardar');
        $routes->get('detalles/(:num)', 'VentaController::detalles/$1');
        $routes->post('cobrar/(:num)', 'VentaController::cobrar/$1');
        $routes->get('nota-pdf/(:num)', 'NotaVentaPdfController::generar/$1');
        $routes->post('solicitar-anulacion/(:num)', 'VentaAnulacionController::solicitar/$1');
        $routes->post('revisar-anulacion/(:num)', 'VentaAnulacionController::revisar/$1', ['filter' => 'auth:Administrador']);
        $routes->post('autorizar-y-ejecutar/(:num)', 'VentaAnulacionController::autorizarYEjecutar/$1', ['filter' => 'auth:Administrador']);
        $routes->post('ejecutar-anulacion/(:num)', 'VentaAnulacionController::ejecutar/$1', ['filter' => 'auth:Administrador']);
        $routes->post('reembolsar/(:num)', 'VentaAnulacionController::reembolsar/$1', ['filter' => 'auth:Administrador']);
        $routes->post('devolver/(:num)', 'DevolucionController::devolver/$1', ['filter' => 'auth:Administrador']);
        $routes->post('devoluciones/reembolsar/(:num)', 'DevolucionController::reembolsar/$1', ['filter' => 'auth:Administrador']);
    });

    $routes->group('pedidos', ['filter' => 'auth:Administrador,Vendedor'], static function ($routes) {
        $routes->get('/', 'PedidoController::index');
        $routes->get('crear', 'PedidoController::crear');
        $routes->get('editar/(:num)', 'PedidoController::editar/$1');
        $routes->post('guardar', 'PedidoController::guardar');
        $routes->get('detalles/(:num)', 'PedidoController::detalles/$1');
        $routes->post('cambiar-estado/(:num)', 'PedidoController::cambiarEstado/$1');
    });

    $routes->group('catalogos', ['filter' => 'auth:Administrador,Operador,Vendedor'], static function ($routes) {
        $routes->get('/', 'CatalogoController::index');
        $routes->get('buscarCategorias', 'CatalogoController::buscarCategorias');
        $routes->get('buscarMarcas', 'CatalogoController::buscarMarcas');
    });

    $routes->group('catalogos', ['filter' => 'auth:Administrador'], static function ($routes) {
        $routes->post('guardar-categoria', 'CatalogoController::guardarCategoria');
        $routes->post('guardar-marca', 'CatalogoController::guardarMarca');
        $routes->post('cambiar-estado-categoria/(:num)', 'CatalogoController::cambiarEstadoCategoria/$1');
        $routes->post('cambiar-estado-marca/(:num)', 'CatalogoController::cambiarEstadoMarca/$1');
    });

    $routes->group('productos', ['filter' => 'auth:Administrador,Operador,Vendedor'], static function ($routes) {
        $routes->get('buscar_tabla', 'ProductoController::buscar_tabla');
        $routes->get('/', 'ProductoController::index');
        $routes->post('guardar', 'ProductoController::guardar', ['filter' => 'auth:Administrador']);
        $routes->post('cambiarestado/(:num)', 'ProductoController::cambiarEstado/$1', ['filter' => 'auth:Administrador']);
    });

    $routes->group('kardex', ['filter' => 'auth:Administrador,Operador,Vendedor'], static function ($routes) {
        $routes->get('buscar_tabla', 'KardexController::buscar_tabla');
        $routes->get('', 'KardexController::index');
        $routes->get('historial/(:num)', 'KardexController::historial/$1');
        $routes->post('limites/(:num)', 'KardexController::actualizarLimites/$1', ['filter' => 'auth:Administrador']);
        $routes->post('transferir', 'KardexController::transferir', ['filter' => 'auth:Administrador,Operador']);
        $routes->post('confirmar-recepcion/(:num)', 'KardexController::confirmarRecepcion/$1', ['filter' => 'auth:Administrador,Operador']);
    });

    $routes->group('entregas', ['filter' => 'auth:Administrador,Operador,Vendedor'], static function ($routes) {
        $routes->get('/', 'EntregaController::index');
        $routes->get('buscar_tabla', 'EntregaController::buscar_tabla');
        $routes->get('token-csrf', 'EntregaController::token_csrf');
        $routes->post('cambiar_estado', 'EntregaController::cambiar_estado', ['filter' => 'auth:Administrador,Operador']);
        $routes->post('registrar-incidencia', 'EntregaController::registrar_incidencia', ['filter' => 'auth:Administrador,Operador']);
        $routes->post('cancelar-definitivamente', 'EntregaController::cancelar_definitivamente', ['filter' => 'auth:Administrador']);
        $routes->get('historial-incidencias/(:num)', 'EntregaController::historial_incidencias/$1');
    });
});

$routes->get('prueba-sunat/(:num)', 'SunatScraper::nombreComercial/$1');
