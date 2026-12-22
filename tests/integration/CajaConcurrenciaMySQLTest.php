<?php

declare(strict_types=1);

use App\Database\Migrations\AddUniqueOpenCashConstraints;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

/**
 * Prueba de integración real y concurrencia con dos conexiones independientes contra MySQL/MariaDB.
 *
 * Para ejecutarla contra una instancia temporal aislada:
 *   CAJA_TEST_SOCKET=/ruta/a/mysql.sock vendor/bin/phpunit tests/integration/CajaConcurrenciaMySQLTest.php
 */
final class CajaConcurrenciaMySQLTest extends CIUnitTestCase
{
    private ?mysqli $admin = null;
    private ?BaseConnection $conexion = null;
    private ?string $socket = null;
    private ?string $esquema = null;
    private array $conexiones = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->conexiones = Database::getConnections();
        $socket = getenv('CAJA_TEST_SOCKET');
        if (!$socket) {
            $this->markTestSkipped('Requiere una instancia MySQL/MariaDB de pruebas aislada (CAJA_TEST_SOCKET).');
        }
        $this->socket = $socket;
        $this->admin = new mysqli('localhost', 'root', '', '', 3306, $this->socket);
        $this->esquema = 'test_caja_unica_' . bin2hex(random_bytes(6));
        $this->admin->query("CREATE DATABASE `{$this->esquema}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");

        $anterior = ini_get('mysqli.default_socket');
        ini_set('mysqli.default_socket', $this->socket);
        try {
            $this->conexion = Database::connect([
                'hostname' => 'localhost',
                'username' => 'root',
                'password' => '',
                'database' => $this->esquema,
                'DBDriver' => 'MySQLi',
                'DBPrefix' => '',
                'charset' => 'utf8mb4',
                'DBCollat' => 'utf8mb4_general_ci',
                'strictOn' => true,
                'DBDebug' => true,
            ], false);
            $this->conexion->initialize();
            (new ReflectionProperty(Database::class, 'instances'))->setValue(null, array_replace($this->conexiones, ['tests' => $this->conexion]));
        } finally {
            ini_set('mysqli.default_socket', $anterior);
        }

        $this->conexion->query("CREATE TABLE roles (idrol INT(11) UNSIGNED PRIMARY KEY, rol VARCHAR(50) NOT NULL) ENGINE=InnoDB");
        $this->conexion->query("CREATE TABLE usuarios (idusuario INT(11) UNSIGNED PRIMARY KEY, idrol INT(11) UNSIGNED NOT NULL, estado TINYINT(1) NOT NULL DEFAULT 1, FOREIGN KEY (idrol) REFERENCES roles(idrol)) ENGINE=InnoDB");
        $this->conexion->query("CREATE TABLE locales (idlocal INT(11) UNSIGNED PRIMARY KEY, nombrelocal VARCHAR(80) NOT NULL) ENGINE=InnoDB");
        $this->conexion->query("CREATE TABLE cajas (idcaja INT(11) UNSIGNED PRIMARY KEY, idlocal INT(11) UNSIGNED NOT NULL, nombre VARCHAR(60) NOT NULL, estado TINYINT(1) NOT NULL DEFAULT 1, FOREIGN KEY (idlocal) REFERENCES locales(idlocal)) ENGINE=InnoDB");
        $this->conexion->query("CREATE TABLE aperturacaja (
            idapertura INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
            idcaja INT(11) UNSIGNED NOT NULL,
            idusuario INT(11) UNSIGNED NOT NULL,
            fechaapertura DATETIME NOT NULL,
            montoinicial DECIMAL(10,2) NOT NULL,
            fechacierre DATETIME NULL,
            estado ENUM('ABIERTA','CERRADA') NOT NULL DEFAULT 'ABIERTA',
            observacion VARCHAR(255) NULL,
            PRIMARY KEY (idapertura),
            FOREIGN KEY (idcaja) REFERENCES cajas(idcaja) ON DELETE RESTRICT ON UPDATE CASCADE,
            FOREIGN KEY (idusuario) REFERENCES usuarios(idusuario) ON DELETE RESTRICT ON UPDATE CASCADE
        ) ENGINE=InnoDB");

        $this->conexion->table('roles')->insert(['idrol' => 2, 'rol' => 'Vendedor']);
        $this->conexion->table('usuarios')->insertBatch([
            ['idusuario' => 20, 'idrol' => 2, 'estado' => 1],
            ['idusuario' => 21, 'idrol' => 2, 'estado' => 1],
            ['idusuario' => 22, 'idrol' => 2, 'estado' => 1],
        ]);
        $this->conexion->table('locales')->insert(['idlocal' => 1, 'nombrelocal' => 'Principal']);
        $this->conexion->table('cajas')->insertBatch([
            ['idcaja' => 8, 'idlocal' => 1, 'nombre' => 'Caja 1', 'estado' => 1],
            ['idcaja' => 9, 'idlocal' => 1, 'nombre' => 'Caja 2', 'estado' => 1],
            ['idcaja' => 10, 'idlocal' => 1, 'nombre' => 'Caja 3', 'estado' => 1],
        ]);
    }

    protected function tearDown(): void
    {
        $this->conexion?->close();
        if ($this->admin && $this->esquema) {
            $this->admin->query("DROP DATABASE IF EXISTS `{$this->esquema}`");
            $this->admin->close();
        }
        (new ReflectionProperty(Database::class, 'instances'))->setValue(null, $this->conexiones);
        parent::tearDown();
    }

    private function conectarIndependiente(): mysqli
    {
        $conn = new mysqli('localhost', 'root', '', $this->esquema, 3306, $this->socket);
        $conn->query('SET SESSION innodb_lock_wait_timeout = 5');
        return $conn;
    }

    public function testMigracionUpDownConservaHistorialYBloqueaDuplicadosConDosConexiones(): void
    {
        // Registro histórico previo cerrado.
        $this->conexion->table('aperturacaja')->insert([
            'idcaja' => 8, 'idusuario' => 20, 'fechaapertura' => '2026-12-01 08:00:00',
            'montoinicial' => '50.00', 'fechacierre' => '2026-12-01 18:00:00', 'estado' => 'CERRADA',
        ]);

        require_once APPPATH . 'Database/Migrations/2026-12-22-000001_AddUniqueOpenCashConstraints.php';
        $migracion = new AddUniqueOpenCashConstraints(Database::forge($this->conexion));
        $migracion->up();

        $indices = array_column($this->conexion->getIndexData('aperturacaja'), 'name');
        $this->assertContains('ux_aperturacaja_caja_abierta', $indices);
        $this->assertContains('ux_aperturacaja_usuario_abierto', $indices);

        // Las FK deben quedar en ON DELETE RESTRICT / ON UPDATE RESTRICT tras up().
        $reglasUp = $this->conexion->query(
            "SELECT CONSTRAINT_NAME, UPDATE_RULE, DELETE_RULE
             FROM information_schema.REFERENTIAL_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'aperturacaja'
             ORDER BY CONSTRAINT_NAME"
        )->getResultArray();
        $this->assertCount(2, $reglasUp);
        foreach ($reglasUp as $regla) {
            $this->assertSame('RESTRICT', strtoupper((string) $regla['UPDATE_RULE']));
            $this->assertSame('RESTRICT', strtoupper((string) $regla['DELETE_RULE']));
        }

        // down() conserva el historial y restaura ON UPDATE CASCADE.
        $migracion->down();
        $this->assertSame(1, $this->conexion->table('aperturacaja')->countAllResults());
        $reglasDown = $this->conexion->query(
            "SELECT CONSTRAINT_NAME, UPDATE_RULE, DELETE_RULE
             FROM information_schema.REFERENTIAL_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'aperturacaja'
             ORDER BY CONSTRAINT_NAME"
        )->getResultArray();
        $this->assertCount(2, $reglasDown);
        foreach ($reglasDown as $regla) {
            $this->assertSame('CASCADE', strtoupper((string) $regla['UPDATE_RULE']));
            $this->assertSame('RESTRICT', strtoupper((string) $regla['DELETE_RULE']));
        }

        // Reaplicar up() conserva intacto el historial.
        $migracion->up();
        $this->assertSame(1, $this->conexion->table('aperturacaja')->countAllResults());

        $c1 = $this->conectarIndependiente();
        $c2 = $this->conectarIndependiente();
        try {
            // Caso 1: misma caja física (8) con dos conexiones independientes.
            $c1->begin_transaction();
            $this->assertTrue($c1->query("INSERT INTO aperturacaja (idcaja, idusuario, fechaapertura, montoinicial, estado) VALUES (8, 20, NOW(), 100.00, 'ABIERTA')"));
            $c1->commit();

            $errorCaja = 0;
            try {
                $c2->query("INSERT INTO aperturacaja (idcaja, idusuario, fechaapertura, montoinicial, estado) VALUES (8, 21, NOW(), 20.00, 'ABIERTA')");
            } catch (mysqli_sql_exception $e) {
                $errorCaja = $e->getCode();
            }
            $this->assertSame(1062, $errorCaja);

            // Caso 2: mismo usuario (22) en dos cajas distintas (9 y 10) con dos conexiones independientes.
            $c1->begin_transaction();
            $this->assertTrue($c1->query("INSERT INTO aperturacaja (idcaja, idusuario, fechaapertura, montoinicial, estado) VALUES (9, 22, NOW(), 10.00, 'ABIERTA')"));
            $c1->commit();

            $errorUsuario = 0;
            try {
                $c2->query("INSERT INTO aperturacaja (idcaja, idusuario, fechaapertura, montoinicial, estado) VALUES (10, 22, NOW(), 10.00, 'ABIERTA')");
            } catch (mysqli_sql_exception $e) {
                $errorUsuario = $e->getCode();
            }
            $this->assertSame(1062, $errorUsuario);

            // Exactamente 3 filas: 1 histórica CERRADA + 2 ABIERTA válidas.
            $this->assertSame(3, $this->conexion->table('aperturacaja')->countAllResults());

            // Caso 3: al cerrar una sesión ABIERTA se permite una nueva apertura para la misma caja y usuario.
            $this->assertTrue($c1->query("UPDATE aperturacaja SET estado = 'CERRADA', fechacierre = NOW() WHERE idcaja = 8 AND idusuario = 20 AND estado = 'ABIERTA'"));
            $this->assertTrue($c2->query("INSERT INTO aperturacaja (idcaja, idusuario, fechaapertura, montoinicial, estado) VALUES (8, 20, NOW(), 35.00, 'ABIERTA')"));
            $this->assertSame(4, $this->conexion->table('aperturacaja')->countAllResults());
        } finally {
            $c1->close();
            $c2->close();
        }
    }
}
