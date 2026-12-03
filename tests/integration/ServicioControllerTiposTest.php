<?php

use App\Controllers\Admin\ServicioController;
use CodeIgniter\Config\Factories;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;
use PHPUnit\Framework\Attributes\DataProvider;

final class ServicioControllerTiposTest extends CIUnitTestCase
{
    private array $conexiones;
    private array $sesion;

    protected function setUp(): void
    {
        parent::setUp();
        helper('url');
        $this->conexiones = Database::getConnections();
        $this->sesion = session()->get();
        $this->db = Database::connect(['database' => ':memory:', 'DBDriver' => 'SQLite3', 'DBPrefix' => ''], false);
        foreach ([
            'CREATE TABLE usuarios (idusuario INTEGER PRIMARY KEY, idrol INTEGER, estado INTEGER)',
            'CREATE TABLE permisos (idpermiso INTEGER PRIMARY KEY, clave TEXT)',
            'CREATE TABLE rol_permiso (idrol INTEGER, idpermiso INTEGER)',
        ] as $sql) $this->db->query($sql);
        $this->db->table('usuarios')->insert(['idusuario' => 7, 'idrol' => 1, 'estado' => 1]);
        $this->db->table('permisos')->insert(['idpermiso' => 1, 'clave' => 'servicios.gestionar']);
        $this->db->table('rol_permiso')->insert(['idrol' => 1, 'idpermiso' => 1]);
        (new ReflectionProperty(Database::class, 'instances'))->setValue(null, ['tests' => $this->db]);
        Factories::reset('models');
        session()->set('idusuario', 7);
    }

    protected function tearDown(): void
    {
        Factories::reset('models');
        (new ReflectionProperty(Database::class, 'instances'))->setValue(null, $this->conexiones);
        foreach (array_diff(array_keys(session()->get()), array_keys($this->sesion)) as $clave) session()->remove($clave);
        session()->set($this->sesion);
        $this->db->close();
        parent::tearDown();
    }

    #[DataProvider('combinaciones')]
    public function testPostManipuladoSeRechazaAntesDeRegistrar(array $origen, string $mensaje = 'único tipo'): void
    {
        $post = $origen + [
            'idcliente' => '1', 'idservicio' => '0', 'idtecnico' => '0', 'titulo' => 'Diagnóstico',
            'descripcion' => 'Falla reportada por el cliente', 'direccion' => '', 'telefono' => '', 'observaciones' => '',
        ];
        $request = $this->getMockBuilder(IncomingRequest::class)->disableOriginalConstructor()->onlyMethods(['getPost'])->getMock();
        $request->method('getPost')->willReturnCallback(static fn($clave = null) => $clave === null ? $post : ($post[$clave] ?? null));
        $controller = new ServicioController();
        $controller->initController($request, service('response'), service('logger'));
        $response = $controller->guardar();
        $this->assertSame(302, $response->getStatusCode());
        $this->assertStringContainsString($mensaje, session()->getFlashdata('error'));
        $this->assertFalse($this->db->tableExists('ordenes_servicio'));
    }

    public static function combinaciones(): array
    {
        return [
            [['tipo_atencion' => 'VENTA', 'idventa' => '4', 'idgarantia' => '2']],
            [['tipo_atencion' => 'GARANTIA', 'idgarantia' => '2', 'interna' => '1']],
            [['tipo_atencion' => 'INDEPENDIENTE', 'idventa' => '4']],
            [['tipo_atencion' => 'INTERNO', 'interna' => '1', 'idventa' => '4']],
            [['tipo_atencion' => 'GARANTIA', 'idgarantia' => '0']],
            [['tipo_atencion' => 'GARANTIA', 'idgarantia' => '2'], 'registro manual'],
            [['tipo_atencion' => 'INTERNO', 'interna' => '1'], 'registro manual'],
        ];
    }

    public function testGetConGarantiaNoAbreRegistroManual(): void
    {
        $request = $this->getMockBuilder(IncomingRequest::class)->disableOriginalConstructor()->onlyMethods(['getGet'])->getMock();
        $request->method('getGet')->willReturnCallback(static fn($clave = null) => ['tipo' => 'GARANTIA', 'garantia' => '2'][$clave] ?? null);
        $controller = new ServicioController();
        $controller->initController($request, service('response'), service('logger'));
        $respuesta = $controller->crear();
        $this->assertStringContainsString('/admin/garantias', $respuesta->getHeaderLine('Location'));
        $this->assertStringContainsString('desde el detalle', session()->getFlashdata('error'));
    }

    public function testAprobarDesdeGarantiaExigeConfirmacionExplicita(): void
    {
        $request = $this->getMockBuilder(IncomingRequest::class)->disableOriginalConstructor()->onlyMethods(['getPost'])->getMock();
        $request->method('getPost')->willReturn(null);
        $controller = new ServicioController();
        $controller->initController($request, service('response'), service('logger'));
        $respuesta = $controller->desdeGarantia(2);
        $this->assertStringContainsString('/admin/garantias/detalles/2', $respuesta->getHeaderLine('Location'));
        $this->assertStringContainsString('Confirma', session()->getFlashdata('error'));
        $this->assertFalse($this->db->tableExists('ordenes_servicio'));
    }
}
