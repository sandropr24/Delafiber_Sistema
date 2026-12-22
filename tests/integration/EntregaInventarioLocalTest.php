<?php

declare(strict_types=1);

use App\Controllers\Admin\EntregaController;
use CodeIgniter\Database\SQLite3\Connection as SQLite3Connection;
use CodeIgniter\Database\SQLite3\Result as SQLite3Result;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\Response;
use CodeIgniter\HTTP\URI;
use CodeIgniter\HTTP\UserAgent;
use CodeIgniter\Test\CIUnitTestCase;
use Config\App;
use Config\Database;

final class EntregaInventarioLocalTest extends CIUnitTestCase
{
    private array $conexiones;
    private SQLite3Connection $sqlite;

    protected function setUp(): void
    {
        parent::setUp();
        if (!extension_loaded('sqlite3')) {
            $this->markTestSkipped('SQLite3 requerido.');
        }

        $this->conexiones = Database::getConnections();
        $this->sqlite = new EntregaTestSQLite3Connection([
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

        $this->crearEsquemaYDatos();
    }

    protected function tearDown(): void
    {
        session()->remove(['idusuario', 'rol', 'idlocal']);
        $this->sqlite->close();
        (new ReflectionProperty(Database::class, 'instances'))->setValue(null, $this->conexiones);
        parent::tearDown();
    }

    private function crearEsquemaYDatos(): void
    {
        $ddls = [
            'CREATE TABLE roles (idrol INTEGER PRIMARY KEY, rol TEXT)',
            'CREATE TABLE usuarios (idusuario INTEGER PRIMARY KEY, idrol INTEGER, estado INTEGER)',
            'CREATE TABLE locales (idlocal INTEGER PRIMARY KEY, nombrelocal TEXT)',
            'CREATE TABLE usuario_local (idusuario INTEGER, idlocal INTEGER)',
            'CREATE TABLE productos (idproducto INTEGER PRIMARY KEY, nombre TEXT, controlastock INTEGER, controlaserie INTEGER)',
            'CREATE TABLE ventas (idventa INTEGER PRIMARY KEY, idlocal INTEGER, idcajero INTEGER, serie TEXT, numero TEXT)',
            'CREATE TABLE detventa (iddetventa INTEGER PRIMARY KEY, idventa INTEGER, idproducto INTEGER, cantidad REAL)',
            'CREATE TABLE venta_combo_componentes (id INTEGER PRIMARY KEY, iddetventa INTEGER, idproducto INTEGER, cantidad REAL)',
            'CREATE TABLE kardex (idkardex INTEGER PRIMARY KEY, idproducto INTEGER, idlocal INTEGER, stockactual REAL)',
            'CREATE TABLE reservas_stock (idreserva INTEGER PRIMARY KEY, idventa INTEGER, idkardex INTEGER, cantidad REAL, estado TEXT, updated_at TEXT)',
            'CREATE TABLE series (idserie INTEGER PRIMARY KEY, iddetventa INTEGER, idproducto INTEGER, idlocal INTEGER, estado TEXT)',
            'CREATE TABLE movimientos (idmovimiento INTEGER PRIMARY KEY AUTOINCREMENT, idkardex INTEGER, idventa INTEGER, idusuario INTEGER, tipo TEXT, fecha TEXT, cantidad REAL, saldo REAL, descripcion TEXT, motivo TEXT)',
            'CREATE TABLE entregas (identrega INTEGER PRIMARY KEY, idventa INTEGER, idtecnico INTEGER, estado TEXT, fecha_programada TEXT, fechaencamino TEXT, fechaentrega TEXT)',
            'CREATE TABLE entrega_incidencias (idincidencia INTEGER PRIMARY KEY AUTOINCREMENT, identrega INTEGER, idusuario INTEGER, idtecnico INTEGER, tipo TEXT, motivo TEXT, estado_anterior TEXT, estado_nuevo TEXT, fechaintento TEXT, fechareprogramada TEXT, created_at TEXT)',
        ];
        foreach ($ddls as $sql) {
            $this->sqlite->query($sql);
        }

        $this->sqlite->table('roles')->insert(['idrol' => 3, 'rol' => 'Operador']);
        // Operador 2 asignado solo al local 1.
        $this->sqlite->table('usuarios')->insert(['idusuario' => 2, 'idrol' => 3, 'estado' => 1]);
        $this->sqlite->table('locales')->insertBatch([
            ['idlocal' => 1, 'nombrelocal' => 'Local A'],
            ['idlocal' => 2, 'nombrelocal' => 'Local B'],
        ]);
        $this->sqlite->table('usuario_local')->insert(['idusuario' => 2, 'idlocal' => 1]);
        $this->sqlite->table('productos')->insert(['idproducto' => 10, 'nombre' => 'Router', 'controlastock' => 1, 'controlaserie' => 1]);

        // Venta 100 (Local A) + entrega 100 EN_CAMINO
        $this->sqlite->table('ventas')->insert(['idventa' => 100, 'idlocal' => 1, 'idcajero' => 2, 'serie' => 'NV01', 'numero' => '000100']);
        $this->sqlite->table('detventa')->insert(['iddetventa' => 1000, 'idventa' => 100, 'idproducto' => 10, 'cantidad' => 2]);
        $this->sqlite->table('kardex')->insert(['idkardex' => 50, 'idproducto' => 10, 'idlocal' => 1, 'stockactual' => 10]);
        $this->sqlite->table('reservas_stock')->insert(['idreserva' => 500, 'idventa' => 100, 'idkardex' => 50, 'cantidad' => 2, 'estado' => 'RESERVADO', 'updated_at' => null]);
        $this->sqlite->table('series')->insertBatch([
            ['idserie' => 1, 'iddetventa' => 1000, 'idproducto' => 10, 'idlocal' => 1, 'estado' => 'RESERVADO'],
            ['idserie' => 2, 'iddetventa' => 1000, 'idproducto' => 10, 'idlocal' => 1, 'estado' => 'RESERVADO'],
        ]);
        $this->sqlite->table('entregas')->insert(['identrega' => 100, 'idventa' => 100, 'idtecnico' => null, 'estado' => 'EN_CAMINO', 'fecha_programada' => null, 'fechaencamino' => '2026-12-22 08:00:00', 'fechaentrega' => null]);

        // Venta 200 (Local B) + entrega 200 EN_CAMINO
        $this->sqlite->table('ventas')->insert(['idventa' => 200, 'idlocal' => 2, 'idcajero' => 9, 'serie' => 'NV02', 'numero' => '000200']);
        $this->sqlite->table('detventa')->insert(['iddetventa' => 2000, 'idventa' => 200, 'idproducto' => 10, 'cantidad' => 3]);
        $this->sqlite->table('kardex')->insert(['idkardex' => 60, 'idproducto' => 10, 'idlocal' => 2, 'stockactual' => 7]);
        $this->sqlite->table('reservas_stock')->insert(['idreserva' => 600, 'idventa' => 200, 'idkardex' => 60, 'cantidad' => 3, 'estado' => 'RESERVADO', 'updated_at' => null]);
        $this->sqlite->table('series')->insertBatch([
            ['idserie' => 3, 'iddetventa' => 2000, 'idproducto' => 10, 'idlocal' => 2, 'estado' => 'RESERVADO'],
            ['idserie' => 4, 'iddetventa' => 2000, 'idproducto' => 10, 'idlocal' => 2, 'estado' => 'RESERVADO'],
            ['idserie' => 5, 'iddetventa' => 2000, 'idproducto' => 10, 'idlocal' => 2, 'estado' => 'RESERVADO'],
        ]);
        $this->sqlite->table('entregas')->insert(['identrega' => 200, 'idventa' => 200, 'idtecnico' => null, 'estado' => 'EN_CAMINO', 'fecha_programada' => null, 'fechaencamino' => '2026-12-22 08:00:00', 'fechaentrega' => null]);
    }

    private function invocarCambiarEstado(int $idEntrega, string $nuevoEstado): Response
    {
        $config = new App();
        $request = new IncomingRequest($config, new URI('http://example.com/admin/entregas/cambiar_estado'), null, new UserAgent());
        $request->setMethod('post');
        $request->setHeader('X-Requested-With', 'XMLHttpRequest');
        $request->setGlobal('post', [
            'identrega' => (string) $idEntrega,
            'estado' => $nuevoEstado,
            'idtecnico' => '',
            'fecha_programada' => '',
        ]);

        $response = new Response($config);
        $controller = new EntregaController();
        $controller->initController($request, $response, service('logger'));

        return $controller->cambiar_estado();
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshotEstado(int $idVenta, int $idEntrega, int $idKardex): array
    {
        return [
            'kardex' => $this->sqlite->table('kardex')->where('idkardex', $idKardex)->get()->getRowArray(),
            'movimientos' => $this->sqlite->table('movimientos')->where('idventa', $idVenta)->get()->getResultArray(),
            'series' => $this->sqlite->table('series')->where('idlocal', $idKardex === 50 ? 1 : 2)->orderBy('idserie')->get()->getResultArray(),
            'reservas' => $this->sqlite->table('reservas_stock')->where('idventa', $idVenta)->get()->getResultArray(),
            'entrega' => $this->sqlite->table('entregas')->where('identrega', $idEntrega)->get()->getRowArray(),
            'incidencias' => $this->sqlite->table('entrega_incidencias')->where('identrega', $idEntrega)->get()->getResultArray(),
        ];
    }

    public function testEscenarioAEntregaAutorizadaDescuentaKardexYConsumeReserva(): void
    {
        session()->set('idusuario', 2);
        $antes = $this->snapshotEstado(100, 100, 50);
        $this->assertEquals(10.0, (float) $antes['kardex']['stockactual']);
        $this->assertSame([], $antes['movimientos']);
        $this->assertSame('RESERVADO', $antes['reservas'][0]['estado']);
        $this->assertSame('EN_CAMINO', $antes['entrega']['estado']);
        $this->assertSame([], $antes['incidencias']);

        $response = $this->invocarCambiarEstado(100, 'ENTREGADO');
        $body = json_decode((string) $response->getBody(), true);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertTrue($body['success'] ?? false);

        $despues = $this->snapshotEstado(100, 100, 50);
        $this->assertEquals(8.0, (float) $despues['kardex']['stockactual']);
        $this->assertCount(1, $despues['movimientos']);
        $this->assertSame('SALIDA', $despues['movimientos'][0]['tipo']);
        $this->assertEquals(2.0, (float) $despues['movimientos'][0]['cantidad']);
        $this->assertEquals(8.0, (float) $despues['movimientos'][0]['saldo']);
        $this->assertSame('CONSUMIDO', $despues['reservas'][0]['estado']);
        $this->assertSame(['VENDIDO', 'VENDIDO'], array_column($despues['series'], 'estado'));
        $this->assertSame('ENTREGADO', $despues['entrega']['estado']);
        $this->assertNotEmpty($despues['entrega']['fechaentrega']);
        $this->assertCount(1, $despues['incidencias']);
        $this->assertSame('CAMBIO_ESTADO', $despues['incidencias'][0]['tipo']);
        $this->assertSame('ENTREGADO', $despues['incidencias'][0]['estado_nuevo']);
    }

    public function testEscenarioBEntregaOtroLocalResponde404YSinCambiosEnKardex(): void
    {
        // Fijamos idlocal=2 en sesión para demostrar que no se confía en session('idlocal').
        session()->set(['idusuario' => 2, 'idlocal' => 2]);
        $antes = $this->snapshotEstado(200, 200, 60);

        $response = $this->invocarCambiarEstado(200, 'ENTREGADO');
        $body = json_decode((string) $response->getBody(), true);

        $this->assertSame(404, $response->getStatusCode());
        $this->assertFalse($body['success'] ?? true);
        $this->assertSame('Entrega no encontrada.', $body['message'] ?? null);

        $despues = $this->snapshotEstado(200, 200, 60);
        $this->assertSame($antes, $despues);
    }
}

final class EntregaTestSQLite3Connection extends SQLite3Connection
{
    public function query(string $sql, $binds = null, bool $setQueryClass = true, string $returnType = '')
    {
        $sql = preg_replace('/\s+FOR\s+UPDATE\b/i', '', $sql) ?? $sql;
        return parent::query($sql, $binds, $setQueryClass, $returnType);
    }
}

final class EntregaTestSQLite3Result extends SQLite3Result
{
}

final class EntregaTestSQLite3Builder extends \CodeIgniter\Database\SQLite3\Builder
{
}
