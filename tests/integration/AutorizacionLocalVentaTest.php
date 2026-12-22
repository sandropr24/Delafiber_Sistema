<?php

use App\Models\EntregaModel;
use App\Models\VentaModel;
use App\Services\CajaService;
use App\Services\PermissionService;
use App\Services\VentaEstadoInicial;
use App\Services\Ventas\StockSerieService;
use App\Services\Ventas\VentaConsultaService;
use CodeIgniter\Config\Factories;
use CodeIgniter\Database\MySQLi\Builder as MySQLiBuilder;
use CodeIgniter\Database\MySQLi\Connection as MySQLiConnection;
use CodeIgniter\Database\ResultInterface;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

final class AutorizacionLocalVentaTest extends CIUnitTestCase
{
    public function testEstadoInicialSoloPermitePendienteYConfirmada(): void
    {
        $this->assertTrue(VentaEstadoInicial::permitido('Pendiente'));
        $this->assertTrue(VentaEstadoInicial::permitido('Confirmada'));
        foreach (['En preparación', 'Entregada', 'Cancelada', null] as $estado) {
            $this->assertFalse(VentaEstadoInicial::permitido($estado));
        }
    }

    public function testAdministradorYVendedorRequierenLocalAsignado(): void
    {
        if (!extension_loaded('sqlite3')) $this->markTestSkipped('SQLite3 requerido.');
        $db = Database::connect(['database' => ':memory:', 'DBDriver' => 'SQLite3', 'DBPrefix' => ''], false);
        try {
            $db->query('CREATE TABLE roles (idrol INTEGER PRIMARY KEY, rol TEXT)');
            $db->query('CREATE TABLE usuarios (idusuario INTEGER PRIMARY KEY, idrol INTEGER, estado INTEGER)');
            $db->query('CREATE TABLE locales (idlocal INTEGER PRIMARY KEY)');
            $db->query('CREATE TABLE usuario_local (idusuario INTEGER, idlocal INTEGER)');
            $db->table('roles')->insertBatch([['idrol'=>1,'rol'=>'Administrador'],['idrol'=>2,'rol'=>'Vendedor']]);
            $db->table('usuarios')->insertBatch([['idusuario'=>1,'idrol'=>1,'estado'=>1],['idusuario'=>2,'idrol'=>2,'estado'=>1]]);
            $db->table('locales')->insert(['idlocal'=>5]);
            $caja = new CajaService($db);
            foreach ([1,2] as $idUsuario) {
                try {
                    $caja->validarLocalAsignado(5, $idUsuario);
                    $this->fail('Debe rechazar usuario sin local asignado.');
                } catch (InvalidArgumentException $e) {
                    $this->assertStringContainsString('no está asignado', $e->getMessage());
                }
                $db->table('usuario_local')->insert(['idusuario'=>$idUsuario,'idlocal'=>5]);
                $caja->validarLocalAsignado(5, $idUsuario);
                $this->assertTrue(true);
            }
        } finally { $db->close(); }
    }

    public function testCanViewSalesLocationYSalesLocationIdsEnSqlite(): void
    {
        if (!extension_loaded('sqlite3')) $this->markTestSkipped('SQLite3 requerido.');
        $db = Database::connect(['database' => ':memory:', 'DBDriver' => 'SQLite3', 'DBPrefix' => ''], false);
        try {
            $db->query('CREATE TABLE roles (idrol INTEGER PRIMARY KEY, rol TEXT)');
            $db->query('CREATE TABLE usuarios (idusuario INTEGER PRIMARY KEY, idrol INTEGER, estado INTEGER)');
            $db->query('CREATE TABLE locales (idlocal INTEGER PRIMARY KEY)');
            $db->query('CREATE TABLE usuario_local (idusuario INTEGER, idlocal INTEGER)');
            $db->table('roles')->insertBatch([
                ['idrol' => 1, 'rol' => 'Administrador'],
                ['idrol' => 2, 'rol' => 'Vendedor'],
                ['idrol' => 3, 'rol' => 'Operador'],
            ]);
            $db->table('usuarios')->insertBatch([
                ['idusuario' => 1, 'idrol' => 1, 'estado' => 1],
                ['idusuario' => 2, 'idrol' => 2, 'estado' => 1],
                ['idusuario' => 3, 'idrol' => 2, 'estado' => 1],
                ['idusuario' => 4, 'idrol' => 1, 'estado' => 0],
                ['idusuario' => 5, 'idrol' => 3, 'estado' => 1],
                ['idusuario' => 6, 'idrol' => 3, 'estado' => 1],
            ]);
            $db->table('locales')->insertBatch([['idlocal' => 10], ['idlocal' => 20]]);
            $db->table('usuario_local')->insertBatch([
                ['idusuario' => 2, 'idlocal' => 10],
                ['idusuario' => 5, 'idlocal' => 10],
            ]);

            $permisos = new PermissionService($db);

            // Administrador: lectura global incluso sin fila en usuario_local; canUseLocation intacto (denegado).
            $this->assertTrue($permisos->canViewSalesLocation(1, 10));
            $this->assertTrue($permisos->canViewSalesLocation(1, 20));
            $this->assertNull($permisos->salesLocationIds(1));
            $this->assertFalse($permisos->canUseLocation(1, 10));

            // Vendedor A: solo local 10.
            $this->assertTrue($permisos->canViewSalesLocation(2, 10));
            $this->assertFalse($permisos->canViewSalesLocation(2, 20));
            $this->assertSame([10], $permisos->salesLocationIds(2));

            // Vendedor sin locales asignados: vacío, sin excepción.
            $this->assertFalse($permisos->canViewSalesLocation(3, 10));
            $this->assertSame([], $permisos->salesLocationIds(3));

            // Operador A: solo local 10; Operador sin locales: vacío.
            $this->assertTrue($permisos->canViewSalesLocation(5, 10));
            $this->assertFalse($permisos->canViewSalesLocation(5, 20));
            $this->assertSame([10], $permisos->salesLocationIds(5));
            $this->assertFalse($permisos->canViewSalesLocation(6, 10));
            $this->assertSame([], $permisos->salesLocationIds(6));

            // Usuario inactivo o id inválido.
            $this->assertFalse($permisos->canViewSalesLocation(4, 10));
            $this->assertSame([], $permisos->salesLocationIds(4));
            $this->assertFalse($permisos->canViewSalesLocation(0, 10));
            $this->assertSame([], $permisos->salesLocationIds(0));

            // El rol se lee de la BD (cambio inmediato sin tocar sesión).
            $db->table('usuarios')->where('idusuario', 1)->update(['idrol' => 2]);
            $this->assertFalse($permisos->canViewSalesLocation(1, 10));
            $this->assertSame([], $permisos->salesLocationIds(1));
        } finally {
            $db->close();
        }
    }

    public function testFallaCerradaSiNoExisteTablaUsuarioLocal(): void
    {
        if (!extension_loaded('sqlite3')) $this->markTestSkipped('SQLite3 requerido.');
        $db = Database::connect(['database' => ':memory:', 'DBDriver' => 'SQLite3', 'DBPrefix' => ''], false);
        try {
            $db->query('CREATE TABLE roles (idrol INTEGER PRIMARY KEY, rol TEXT)');
            $db->query('CREATE TABLE usuarios (idusuario INTEGER PRIMARY KEY, idrol INTEGER, estado INTEGER)');
            $db->table('roles')->insertBatch([
                ['idrol' => 1, 'rol' => 'Administrador'],
                ['idrol' => 2, 'rol' => 'Vendedor'],
            ]);
            $db->table('usuarios')->insertBatch([
                ['idusuario' => 1, 'idrol' => 1, 'estado' => 1],
                ['idusuario' => 2, 'idrol' => 2, 'estado' => 1],
            ]);

            $permisos = new PermissionService($db);

            // Sin usuario_local: Vendedor falla cerrado; Admin mantiene lectura global y canUseLocation cerrado.
            $this->assertFalse($permisos->canViewSalesLocation(2, 1));
            $this->assertSame([], $permisos->salesLocationIds(2));
            $this->assertTrue($permisos->canViewSalesLocation(1, 1));
            $this->assertNull($permisos->salesLocationIds(1));
            $this->assertFalse($permisos->canUseLocation(1, 1));
        } finally {
            $db->close();
        }
    }

    public function testSqlCompiladoEnHistorialYCarteraCuotasPorAlcance(): void
    {
        $filtros = ['q' => '', 'desde' => '', 'hasta' => '', 'estado' => '', 'vendedor' => ''];

        // 1. Vendedor con local [5]
        [$db, $builders] = $this->mockMySQLiParaConsultas();
        Factories::injectMock('models', VentaModel::class, $this->mockVentaModel($db));
        try {
            $permisos = $this->createMock(PermissionService::class);
            $permisos->method('salesLocationIds')->willReturn([5]);
            $servicio = new VentaConsultaService($db, new StockSerieService($db), $permisos);

            $servicio->historial($filtros, true, 2);
            $sqlsHistorial = array_map(static fn (MySQLiBuilder $b) => $b->getCompiledSelect(false), $builders->getArrayCopy());
            $this->assertSqlContiene($sqlsHistorial, 'solicitudes_anulacion', '`v`.`idlocal` IN (5)');
            $this->assertSqlContiene($sqlsHistorial, 'usuario_local', '`ul`.`idlocal` IN (5)');
            $this->assertSqlContiene($sqlsHistorial, 'cuotas', '`v`.`idlocal` IN (5)');
            $this->assertSqlContiene($sqlsHistorial, 'FROM `ventas`', '`ventas`.`idlocal` IN (5)');

            $builders->exchangeArray([]);
            $servicio->carteraCuotas('VENCIDA', '', 2);
            $sqlsCuotas = array_map(static fn (MySQLiBuilder $b) => $b->getCompiledSelect(false), $builders->getArrayCopy());
            $this->assertCount(3, $sqlsCuotas);
            foreach ($sqlsCuotas as $sql) {
                $this->assertStringContainsString('`v`.`idlocal` IN (5)', $sql);
            }
        } finally {
            Factories::reset('models');
        }

        // 2. Vendedor sin locales []
        [$db, $builders] = $this->mockMySQLiParaConsultas();
        Factories::injectMock('models', VentaModel::class, $this->mockVentaModel($db));
        try {
            $permisos = $this->createMock(PermissionService::class);
            $permisos->method('salesLocationIds')->willReturn([]);
            $servicio = new VentaConsultaService($db, new StockSerieService($db), $permisos);

            $res = $servicio->historial($filtros, true, 3);
            $this->assertSame([], $res['vendedores']);
            $sqlsHistorial = array_map(static fn (MySQLiBuilder $b) => $b->getCompiledSelect(false), $builders->getArrayCopy());
            $this->assertSqlContiene($sqlsHistorial, 'solicitudes_anulacion', '1 = 0');
            $this->assertSqlContiene($sqlsHistorial, 'cuotas', '1 = 0');
            $this->assertSqlContiene($sqlsHistorial, 'FROM `ventas`', '1 = 0');

            $builders->exchangeArray([]);
            $servicio->carteraCuotas('VENCIDA', '', 3);
            $sqlsCuotas = array_map(static fn (MySQLiBuilder $b) => $b->getCompiledSelect(false), $builders->getArrayCopy());
            $this->assertCount(3, $sqlsCuotas);
            foreach ($sqlsCuotas as $sql) {
                $this->assertStringContainsString('1 = 0', $sql);
            }
        } finally {
            Factories::reset('models');
        }

        // 3. Administrador (alcance global null)
        [$db, $builders] = $this->mockMySQLiParaConsultas();
        Factories::injectMock('models', VentaModel::class, $this->mockVentaModel($db));
        try {
            $permisos = $this->createMock(PermissionService::class);
            $permisos->method('salesLocationIds')->willReturn(null);
            $servicio = new VentaConsultaService($db, new StockSerieService($db), $permisos);

            $servicio->historial($filtros, true, 1);
            $sqlsHistorial = array_map(static fn (MySQLiBuilder $b) => $b->getCompiledSelect(false), $builders->getArrayCopy());
            foreach ($sqlsHistorial as $sql) {
                $this->assertStringNotContainsString('idlocal` IN', $sql);
                $this->assertStringNotContainsString('1 = 0', $sql);
            }

            $builders->exchangeArray([]);
            $servicio->carteraCuotas('VENCIDA', '', 1);
            $sqlsCuotas = array_map(static fn (MySQLiBuilder $b) => $b->getCompiledSelect(false), $builders->getArrayCopy());
            $this->assertCount(3, $sqlsCuotas);
            foreach ($sqlsCuotas as $sql) {
                $this->assertStringNotContainsString('idlocal` IN', $sql);
                $this->assertStringNotContainsString('1 = 0', $sql);
            }
        } finally {
            Factories::reset('models');
        }
    }

    public function testSqlCompiladoEnEntregaModelPorAlcance(): void
    {
        foreach ([
            ['locales' => [5], 'contiene' => '`ventas`.`idlocal` IN (5)', 'noContiene' => '1 = 0'],
            ['locales' => [], 'contiene' => '1 = 0', 'noContiene' => 'idlocal` IN'],
            ['locales' => null, 'contiene' => null, 'noContiene' => 'idlocal` IN'],
        ] as $caso) {
            [$db, $builders] = $this->mockMySQLiParaConsultas();
            $entregaBuilder = $db->table('entregas');
            $model = new class($db, $entregaBuilder) extends EntregaModel {
                public function __construct(MySQLiConnection $db, private MySQLiBuilder $fakeBuilder)
                {
                    $this->db = $db;
                }

                public function builder(?string $table = null)
                {
                    return $this->fakeBuilder;
                }

                public function findAll(?int $limit = 0, int $offset = 0)
                {
                    return [];
                }
            };

            $model->obtenerEntregasFiltradas(null, null, null, $caso['locales']);
            $sql = $entregaBuilder->getCompiledSelect(false);
            if ($caso['contiene'] !== null) {
                $this->assertStringContainsString($caso['contiene'], $sql);
            } else {
                $this->assertStringNotContainsString('1 = 0', $sql);
            }
            $this->assertStringNotContainsString($caso['noContiene'], $sql);
        }
    }

    /**
     * @return array{0: MySQLiConnection, 1: \ArrayObject<int, MySQLiBuilder>}
     */
    private function mockMySQLiParaConsultas(): array
    {
        $builders = new \ArrayObject();
        $result = $this->createMock(ResultInterface::class);
        $result->method('getResultArray')->willReturn([]);
        $result->method('getRowArray')->willReturn(['cantidad' => 0, 'monto' => 0]);

        $db = $this->getMockBuilder(MySQLiConnection::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['table', 'connect', 'escapeString'])
            ->getMock();
        $db->DBDriver = 'MySQLi';
        $db->expects($this->never())->method('connect');
        $db->method('escapeString')->willReturnCallback(static fn ($str) => addslashes((string) $str));

        $db->method('table')->willReturnCallback(function (string $tabla) use ($db, $result, $builders): MySQLiBuilder {
            $builder = new class($tabla, $db, $result) extends MySQLiBuilder {
                public function __construct($tableName, $db, private ResultInterface $fakeResult)
                {
                    parent::__construct($tableName, $db);
                }

                public function get(?int $limit = null, int $offset = 0, bool $reset = true)
                {
                    return $this->fakeResult;
                }

                public function countAllResults(bool $reset = true, bool $test = false)
                {
                    return 0;
                }
            };
            $builders->append($builder);
            return $builder;
        });

        return [$db, $builders];
    }

    private function mockVentaModel(MySQLiConnection $db): VentaModel
    {
        $ventaBuilder = $db->table('ventas');
        return new class($db, $ventaBuilder) extends VentaModel {
            public function __construct(MySQLiConnection $db, private MySQLiBuilder $fakeBuilder)
            {
                $this->db = $db;
            }

            public function builder(?string $table = null)
            {
                return $this->fakeBuilder;
            }

            public function paginate(?int $perPage = null, string $group = 'default', ?int $page = null, int $segment = 0)
            {
                return [];
            }
        };
    }

    /**
     * @param list<string> $sqls
     */
    private function assertSqlContiene(array $sqls, string $tabla, string $esperado): void
    {
        foreach ($sqls as $sql) {
            if (str_contains($sql, $tabla)) {
                $this->assertStringContainsString($esperado, $sql);
                return;
            }
        }
        $this->fail('No se encontró consulta para: ' . $tabla . ' en ' . implode(' | ', $sqls));
    }
}
