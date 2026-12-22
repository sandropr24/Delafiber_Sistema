<?php

declare(strict_types=1);

use App\Controllers\Admin\VentaAnulacionController;
use CodeIgniter\Database\SQLite3\Builder as SQLite3Builder;
use CodeIgniter\Database\SQLite3\Connection as SQLite3Connection;
use CodeIgniter\Database\SQLite3\Result as SQLite3Result;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\Response;
use CodeIgniter\HTTP\URI;
use CodeIgniter\HTTP\UserAgent;
use CodeIgniter\Test\CIUnitTestCase;
use Config\App;
use Config\Database;

final class VentaAnulacionLocalTest extends CIUnitTestCase
{
    private array $conexiones;
    private AnulacionTestSQLite3Connection $sqlite;

    protected function setUp(): void
    {
        parent::setUp();
        if (!extension_loaded('sqlite3')) {
            $this->markTestSkipped('SQLite3 requerido.');
        }

        $this->conexiones = Database::getConnections();
        $this->sqlite = new AnulacionTestSQLite3Connection([
            'database' => ':memory:',
            'DBDriver' => 'SQLite3',
            'DBPrefix' => '',
            'foreignKeys' => true,
        ]);
        $this->sqlite->initialize();
        (new ReflectionProperty(Database::class, 'instances'))->setValue(null, [
            'default' => $this->sqlite,
            'tests' => $this->sqlite,
        ]);

        foreach ([
            'CREATE TABLE roles (idrol INTEGER PRIMARY KEY, rol TEXT)',
            'CREATE TABLE usuarios (idusuario INTEGER PRIMARY KEY, idrol INTEGER, estado INTEGER)',
            'CREATE TABLE usuario_local (idusuario INTEGER, idlocal INTEGER)',
            'CREATE TABLE ventas (idventa INTEGER PRIMARY KEY, idvendedor INTEGER, idlocal INTEGER, tipodocumento TEXT, estafacturado INTEGER, formapago TEXT, fechaanulacion TEXT)',
            'CREATE TABLE anulaciones_comerciales (idanulacion INTEGER PRIMARY KEY AUTOINCREMENT, idventa INTEGER)',
            'CREATE TABLE entregas (identrega INTEGER PRIMARY KEY AUTOINCREMENT, idventa INTEGER, estado TEXT, fechaentrega TEXT)',
            'CREATE TABLE solicitudes_anulacion (idsolicitud INTEGER PRIMARY KEY AUTOINCREMENT, idventa INTEGER, idsolicitante INTEGER, motivo TEXT, estado TEXT, fecha_solicitud TEXT)',
        ] as $sql) {
            $this->sqlite->query($sql);
        }

        $this->sqlite->table('roles')->insertBatch([
            ['idrol' => 1, 'rol' => 'Administrador'],
            ['idrol' => 2, 'rol' => 'Vendedor'],
        ]);
        $this->sqlite->table('usuarios')->insertBatch([
            ['idusuario' => 1, 'idrol' => 1, 'estado' => 1], // Admin sin locales en usuario_local
            ['idusuario' => 2, 'idrol' => 2, 'estado' => 1], // Vendedor asignado solo al local 1
            ['idusuario' => 3, 'idrol' => 2, 'estado' => 1], // Otro vendedor
        ]);
        $this->sqlite->table('usuario_local')->insert(['idusuario' => 2, 'idlocal' => 1]);

        $this->sqlite->table('ventas')->insertBatch([
            // Local 1 (asignado a usuario 2)
            ['idventa' => 10, 'idvendedor' => 2, 'idlocal' => 1, 'tipodocumento' => 'NOTA_VENTA', 'estafacturado' => 0, 'formapago' => 'CONTADO', 'fechaanulacion' => null], // propia, asignado
            ['idventa' => 11, 'idvendedor' => 3, 'idlocal' => 1, 'tipodocumento' => 'NOTA_VENTA', 'estafacturado' => 0, 'formapago' => 'CONTADO', 'fechaanulacion' => null], // ajena, asignado
            // Local 2 (NO asignado a usuario 2 ni a admin 1)
            ['idventa' => 20, 'idvendedor' => 2, 'idlocal' => 2, 'tipodocumento' => 'NOTA_VENTA', 'estafacturado' => 0, 'formapago' => 'CONTADO', 'fechaanulacion' => null], // propia, no asignado
            ['idventa' => 21, 'idvendedor' => 3, 'idlocal' => 2, 'tipodocumento' => 'NOTA_VENTA', 'estafacturado' => 0, 'formapago' => 'CONTADO', 'fechaanulacion' => null], // ajena, no asignado
        ]);
        foreach ([10, 11, 20, 21] as $idVenta) {
            $this->sqlite->table('entregas')->insert(['idventa' => $idVenta, 'estado' => 'PENDIENTE', 'fechaentrega' => null]);
        }
    }

    protected function tearDown(): void
    {
        session()->remove(['idusuario', 'rol', 'idlocal']);
        $this->sqlite->close();
        (new ReflectionProperty(Database::class, 'instances'))->setValue(null, $this->conexiones);
        parent::tearDown();
    }

    private function solicitar(int $idVenta): RedirectResponse
    {
        $config = new App();
        $request = new IncomingRequest($config, new URI('http://example.com/admin/ventas/solicitar-anulacion/' . $idVenta), null, new UserAgent());
        $request->setMethod('post');
        $request->setGlobal('post', ['motivo' => 'Motivo válido de prueba para anulación.']);

        $controller = new VentaAnulacionController();
        $controller->initController($request, new Response($config), service('logger'));

        return $controller->solicitar($idVenta);
    }

    private function contarSolicitudes(int $idVenta): int
    {
        return $this->sqlite->table('solicitudes_anulacion')->where('idventa', $idVenta)->countAllResults();
    }

    public function testVendedorLocalAsignadoPermiteVentaPropiaYAjena(): void
    {
        session()->set(['idusuario' => 2, 'idlocal' => 2]); // session('idlocal') no debe interferir

        $this->solicitar(10); // propia, local 1 asignado
        $this->assertSame(1, $this->contarSolicitudes(10));

        $this->solicitar(11); // ajena, local 1 asignado
        $this->assertSame(1, $this->contarSolicitudes(11));
    }

    public function testVendedorLocalNoAsignadoDeniegaVentaPropiaYAjena(): void
    {
        // Aunque session('idlocal')=2 y venta 20 sea propia (idvendedor=2), debe denegar.
        session()->set(['idusuario' => 2, 'idlocal' => 2]);

        $this->solicitar(20); // propia, local 2 NO asignado
        $this->assertSame(0, $this->contarSolicitudes(20));
        $this->assertSame('Solo puedes solicitar la anulación de ventas de tus locales asignados.', session()->getFlashdata('error'));

        $this->solicitar(21); // ajena, local 2 NO asignado
        $this->assertSame(0, $this->contarSolicitudes(21));
    }

    public function testAdministradorConservaPoliticaActual(): void
    {
        session()->set('idusuario', 1); // Admin sin fila en usuario_local

        $this->solicitar(21); // local 2
        $this->assertSame(1, $this->contarSolicitudes(21));
    }
}

final class AnulacionTestSQLite3Connection extends SQLite3Connection
{
    public function query(string $sql, $binds = null, bool $setQueryClass = true, string $returnType = '')
    {
        $sql = preg_replace('/\s+FOR\s+UPDATE\b/i', '', $sql) ?? $sql;
        return parent::query($sql, $binds, $setQueryClass, $returnType);
    }
}

final class AnulacionTestSQLite3Result extends SQLite3Result
{
}

final class AnulacionTestSQLite3Builder extends SQLite3Builder
{
}
