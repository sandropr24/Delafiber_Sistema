<?php

use App\Services\ServicioWorkflow;
use CodeIgniter\Database\MySQLi\Connection;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

final class ServicioViewsTest extends CIUnitTestCase
{
    private array $conexiones;

    protected function setUp(): void
    {
        parent::setUp();
        helper('url');
        $this->conexiones = Database::getConnections();
        $db = $this->getMockBuilder(Connection::class)->disableOriginalConstructor()->onlyMethods(['tableExists', 'connect', 'query'])->getMock();
        $db->method('tableExists')->willReturn(false);
        $db->expects($this->never())->method('connect');
        $db->expects($this->never())->method('query');
        (new ReflectionProperty(Database::class, 'instances'))->setValue(null, ['tests' => $db]);
        session()->set(['idusuario' => 7, 'rol' => 'Administrador']);
    }

    protected function tearDown(): void
    {
        (new ReflectionProperty(Database::class, 'instances'))->setValue(null, $this->conexiones);
        session()->remove(['idusuario', 'rol']);
        parent::tearDown();
    }

    public function testDetallePermiteCancelarEnProcesoSinResultadoObligatorio(): void
    {
        $html = $this->detalle('EN_PROCESO');
        $this->assertStringContainsString('value="CANCELADO"', $html);
        $this->assertStringContainsString('name="facturable"', $html);
        $this->assertStringContainsString('name="diagnostico"', $html);
        $this->assertStringContainsString('&lt;equipo&gt;', $html);
        $this->assertStringNotContainsString('minlength="5" required placeholder="Describe', $html);
    }

    public function testFinalizadoMuestraCobroProtegidoYEntrega(): void
    {
        $html = $this->detalle('FINALIZADO');
        $this->assertStringContainsString('value="ENTREGADO"', $html);
        $this->assertStringContainsString('admin/servicios/cobrar/1', $html);
        $this->assertStringContainsString('csrf_test_name', $html);
        $this->assertStringContainsString('Fibra', $html);
        $this->assertStringContainsString('Mostrador', $html);
    }

    public function testGarantiaMantieneVisibleElCobroDeMateriales(): void
    {
        $html = $this->detalle('FINALIZADO', ['idgarantia' => 1]);
        $this->assertStringContainsString('materiales adicionales facturables deben pagarse', $html);
        $this->assertStringContainsString('admin/servicios/cobrar/1', $html);
        $this->assertStringNotContainsString('Exenta de cobro para la entrega', $html);
    }

    public function testPersonalizadoDebeConfirmarCatalogoAntesDeMostrarCobro(): void
    {
        $html = $this->detalle('FINALIZADO', ['idservicio' => null, 'precio_servicio' => null]);
        $this->assertStringContainsString('Debe confirmarse un servicio del catálogo', $html);
        $this->assertStringContainsString('href="#fichaServicio"', $html);
        $this->assertStringNotContainsString('admin/servicios/cobrar/1', $html);
    }

    public function testEntregadoEsTerminalYSeMuestraEnIndicadores(): void
    {
        $html = $this->detalle('ENTREGADO');
        $this->assertStringContainsString('Atención entregada al cliente', $html);
        $this->assertStringNotContainsString('name="estado"', $html);
        $html = view('servicios/index', [
            'puedeGestionar' => true, 'resumen' => ['ENTREGADO' => 3], 'ordenes' => [],
            'paginacion' => ['total' => 0, 'paginas' => 1], 'filtros' => [], 'locales' => [], 'tecnicos' => [], 'etiquetas' => ServicioWorkflow::ETIQUETAS,
        ], ['saveData' => false]);
        $this->assertStringContainsString('Entregados', $html);
        $this->assertStringContainsString('<strong>3</strong>', $html);
    }

    public function testCreacionVentaAutocompletaYLimitaCantidadPendiente(): void
    {
        $html = $this->crear('VENTA');
        $this->assertStringContainsString('Servicio de una venta (incluye combos)', $html);
        $this->assertStringContainsString('Nuevo servicio', $html);
        $this->assertStringNotContainsString('<option value="GARANTIA"', $html);
        $this->assertStringNotContainsString('<option value="INTERNO"', $html);
        $this->assertStringContainsString('max="0.50"', $html);
        $this->assertStringContainsString('value="0.50"', $html);
        $this->assertStringContainsString('value="' . esc('Instalación', 'attr') . '"', $html);
        $this->assertStringNotContainsString('name="idgarantia"', $html);
        $this->assertStringNotContainsString('name="interna"', $html);
        $this->assertStringContainsString('<details', $html);
    }

    public function testRegistroManualNoSeleccionaGarantiasNiAutorizaInternos(): void
    {
        foreach (['VENTA', 'INDEPENDIENTE'] as $tipo) {
            $html = $this->crear($tipo);
            $this->assertStringNotContainsString('name="idgarantia"', $html);
            $this->assertStringNotContainsString('name="garantia"', $html);
            $this->assertStringNotContainsString('name="interna"', $html);
            $this->assertStringContainsString('admin/garantias', $html);
        }
        $this->assertStringContainsString('confirmar un servicio del catálogo y su precio antes de cobrar', $this->crear('INDEPENDIENTE'));
    }

    private function crear(string $tipo): string
    {
        return view('servicios/crear', [
            'tipoAtencion' => $tipo, 'ventaSeleccionada' => $tipo === 'VENTA' ? ['idventa' => 4, 'idcliente' => 1, 'idlocal' => 2] : null,
            'garantiaSeleccionada' => null, 'ventasDisponibles' => [], 'clientes' => [['idpersona' => 1, 'cliente' => 'Ana']],
            'servicios' => [['idproducto' => 5, 'nombre' => 'Instalación', 'pendiente' => '0.50', 'abreviatura' => 'SERV']],
            'tecnicos' => [], 'locales' => [['idlocal' => 2, 'nombrelocal' => 'Principal']], 'puedeAutorizarInterna' => true,
        ], ['saveData' => false]);
    }

    private function detalle(string $estado, array $cambios = []): string
    {
        $orden = array_fill_keys(['idventa', 'idventa_cobro', 'idgarantia', 'interna_autorizada_por', 'marca_modelo', 'serie', 'diagnostico', 'resultado', 'direccion', 'telefono', 'observaciones', 'fecha_inicio_real', 'fecha_finalizacion', 'fecha_entrega'], null) + [
            'idorden' => 1, 'idlocal' => 2, 'idtecnico' => 3, 'idservicio' => 5, 'precio_servicio' => '100.00',
            'estado' => $estado, 'titulo' => 'Reparación', 'descripcion' => 'Falla reportada', 'equipo' => '<equipo>',
            'cliente' => 'Ana', 'tecnico' => 'Técnico', 'servicio' => 'Diagnóstico',
            'cantidad_servicio' => '1.00', 'unidad_servicio_snapshot' => 'SERV',
            'fecha_inicio' => '2026-11-28 09:00:00', 'fecha_fin' => '2026-11-28 10:00:00',
        ];
        $orden = array_replace($orden, $cambios);
        return view('servicios/detalles', [
            'orden' => $orden, 'etiquetas' => ServicioWorkflow::ETIQUETAS,
            'historial' => [], 'tecnicos' => [], 'materiales' => [], 'tokensAnulacion' => [], 'materialRecuperado' => null,
            'tokenConsumo' => str_repeat('a', 32), 'tokenCobro' => str_repeat('b', 64),
            'puedeGestionar' => true, 'puedeConsumir' => true, 'puedeAnularConsumo' => true, 'puedeVerVenta' => true,
            'puedeCobrar' => true, 'ventaAnulada' => false, 'locales' => [], 'serviciosCatalogo' => [],
            'cobro' => ['total' => '100.00', 'saldo' => '100.00'],
            'aperturas' => [['idapertura' => 1, 'idlocal' => 2, 'caja' => 'Principal']],
            'medios' => [['idtipopago' => 1, 'tipopago' => 'Efectivo']], 'cuentas' => [],
            'lineas' => [['idlinea' => 1, 'nombre' => 'Fibra']], 'canales' => [['idcanal' => 1, 'canal' => 'Mostrador']],
        ], ['saveData' => false]);
    }
}
