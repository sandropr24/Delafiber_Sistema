<?php

use App\Services\CajaService;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

final class CajaDatabaseTest extends CIUnitTestCase
{
    private ?BaseConnection $conexion = null;
    private CajaService $servicio;

    protected function setUp(): void
    {
        parent::setUp();
        if (!extension_loaded('sqlite3')) $this->markTestSkipped('Se requiere SQLite3 para probar caja con SQL en memoria.');
        $this->conexion = Database::connect([
            'database' => ':memory:', 'DBDriver' => 'SQLite3', 'DBPrefix' => '', 'foreignKeys' => true,
        ], false);
        foreach ([
            'CREATE TABLE roles (idrol INTEGER PRIMARY KEY, rol TEXT)',
            "CREATE TABLE usuarios (idusuario INTEGER PRIMARY KEY, idrol INTEGER REFERENCES roles(idrol), estado INTEGER, nombreusuario TEXT DEFAULT 'Prueba')",
            'CREATE TABLE locales (idlocal INTEGER PRIMARY KEY, nombrelocal TEXT)',
            'CREATE TABLE usuario_local (idusuario INTEGER, idlocal INTEGER, PRIMARY KEY (idusuario, idlocal))',
            'CREATE TABLE cajas (idcaja INTEGER PRIMARY KEY AUTOINCREMENT, idlocal INTEGER REFERENCES locales(idlocal), nombre TEXT, estado INTEGER DEFAULT 1, UNIQUE (idlocal, nombre))',
            "CREATE TABLE aperturacaja (
                idapertura INTEGER PRIMARY KEY AUTOINCREMENT,
                idcaja INTEGER REFERENCES cajas(idcaja),
                idusuario INTEGER REFERENCES usuarios(idusuario),
                fechaapertura TEXT,
                montoinicial DECIMAL(10,2),
                fechacierre TEXT,
                estado TEXT DEFAULT 'ABIERTA',
                observacion TEXT,
                idcaja_abierta INTEGER GENERATED ALWAYS AS (CASE WHEN estado = 'ABIERTA' THEN idcaja ELSE NULL END) STORED,
                idusuario_abierto INTEGER GENERATED ALWAYS AS (CASE WHEN estado = 'ABIERTA' THEN idusuario ELSE NULL END) STORED
            )",
            'CREATE UNIQUE INDEX ux_aperturacaja_caja_abierta ON aperturacaja (idcaja_abierta)',
            'CREATE UNIQUE INDEX ux_aperturacaja_usuario_abierto ON aperturacaja (idusuario_abierto)',
            'CREATE TABLE tipospago (idtipopago INTEGER PRIMARY KEY, tipopago TEXT UNIQUE, estado INTEGER DEFAULT 1, requierecuenta INTEGER DEFAULT 0)',
            'CREATE TABLE notificaciones (idnotificacion INTEGER PRIMARY KEY AUTOINCREMENT, idusuario INTEGER NOT NULL, idtransferencia INTEGER, tipo TEXT NOT NULL, titulo TEXT NOT NULL, mensaje TEXT NOT NULL, url TEXT NOT NULL, leida INTEGER NOT NULL, created_at TEXT NOT NULL, fecha_lectura TEXT, clave_evento CHAR(64), UNIQUE (idusuario, clave_evento))',
            'CREATE TABLE pagoventa (idpagoventa INTEGER PRIMARY KEY, idapertura INTEGER REFERENCES aperturacaja(idapertura), idtipopago INTEGER REFERENCES tipospago(idtipopago), monto DECIMAL(10,2))',
            "CREATE TABLE movimientos_caja (idmovimientocaja INTEGER PRIMARY KEY AUTOINCREMENT, idapertura INTEGER REFERENCES aperturacaja(idapertura), idtipopago INTEGER REFERENCES tipospago(idtipopago), idusuario INTEGER REFERENCES usuarios(idusuario), tipo TEXT, concepto TEXT, monto DECIMAL(10,2), descripcion TEXT, fecha TEXT, token_operacion TEXT UNIQUE)",
            'CREATE TABLE cierres_caja_administrativos (idcierreadministrativo INTEGER PRIMARY KEY AUTOINCREMENT, idapertura INTEGER UNIQUE REFERENCES aperturacaja(idapertura), idadministrador INTEGER REFERENCES usuarios(idusuario), fecha TEXT, observacion TEXT)',
            'CREATE TABLE cierrecaja_detalle (idapertura INTEGER REFERENCES aperturacaja(idapertura), idtipopago INTEGER REFERENCES tipospago(idtipopago), montoesperado DECIMAL(10,2), montocontado DECIMAL(10,2), observacion TEXT, diferencia DECIMAL(10,2) GENERATED ALWAYS AS (montocontado - montoesperado) STORED, PRIMARY KEY (idapertura, idtipopago))',
        ] as $sql) $this->conexion->query($sql);
        $this->conexion->table('roles')->insert(['idrol' => 1, 'rol' => 'Administrador']);
        $this->conexion->table('usuarios')->insert(['idusuario' => 7, 'idrol' => 1, 'estado' => 1]);
        $this->conexion->table('locales')->insert(['idlocal' => 2, 'nombrelocal' => 'Tienda']);
        $this->conexion->table('usuario_local')->insert(['idusuario' => 7, 'idlocal' => 2]);
        $this->conexion->table('cajas')->insert(['idcaja' => 8, 'idlocal' => 2, 'nombre' => 'Principal']);
        $this->conexion->table('tipospago')->insertBatch([
            ['idtipopago' => 1, 'tipopago' => 'Efectivo'], ['idtipopago' => 2, 'tipopago' => 'Yape'],
        ]);
        $this->servicio = new CajaService($this->conexion);
    }

    protected function tearDown(): void
    {
        $this->conexion?->close();
        parent::tearDown();
    }

    public function testAperturaYSegundoIntentoNoDuplican(): void
    {
        $id = $this->servicio->abrir(8, '100.00', 7);
        $this->assertGreaterThan(0, $id);
        try { $this->servicio->abrir(8, '0.00', 7); $this->fail('No puede abrir dos veces.'); }
        catch (InvalidArgumentException) { $this->assertSame(1, $this->conexion->table('aperturacaja')->countAllResults()); }
    }

    private function aperturaConCobros(): int
    {
        $id = $this->servicio->abrir(8, '100.00', 7);
        $this->conexion->table('pagoventa')->insertBatch([
            ['idpagoventa' => 1, 'idapertura' => $id, 'idtipopago' => 1, 'monto' => '30.00'],
            ['idpagoventa' => 2, 'idapertura' => $id, 'idtipopago' => 2, 'monto' => '20.00'],
            ['idpagoventa' => 3, 'idapertura' => null, 'idtipopago' => 1, 'monto' => '999.00'],
        ]);
        return $id;
    }

    public function testCierreGuardaDiferenciasYSoloSumaCobrosDeLaApertura(): void
    {
        $id = $this->aperturaConCobros();
        $this->servicio->registrarMovimiento($id, 1, 'INGRESO', 'APORTE', '10.00', 'Aporte extraordinario', 7, str_repeat('a', 64));
        $this->servicio->registrarMovimiento($id, 1, 'EGRESO', 'GASTO', '5.00', 'Gasto documentado', 7, str_repeat('b', 64));
        $this->servicio->cerrar($id, [1 => '134.50', 2 => '20.00'], 'Faltante verificado', 7);
        $this->assertSame('CERRADA', $this->conexion->table('aperturacaja')->where('idapertura', $id)->get()->getRow('estado'));
        $efectivo = $this->conexion->table('cierrecaja_detalle')->where('idapertura', $id)->where('idtipopago', 1)->get()->getRowArray();
        $this->assertEquals(135, $efectivo['montoesperado']);
        $this->assertEquals(-0.5, $efectivo['diferencia']);
        $this->assertSame(1, $this->conexion->table('notificaciones')
            ->where('idusuario', 7)->where('tipo', 'CAJA_DESCUADRE')->countAllResults());
        $this->expectException(InvalidArgumentException::class);
        $this->servicio->bloquearCobro($id, 2, 7);
    }

    public function testFalloSqlRevierteArqueoYCierre(): void
    {
        $id = $this->aperturaConCobros();
        $this->conexion->query("CREATE TRIGGER fallar_cierre BEFORE UPDATE ON aperturacaja BEGIN SELECT RAISE(ABORT, 'Fallo simulado'); END");
        try { $this->servicio->cerrar($id, [1 => '130.00', 2 => '20.00'], '', 7); $this->fail('Debe revertir el cierre.'); }
        catch (RuntimeException) {
            $this->assertSame(0, $this->conexion->table('cierrecaja_detalle')->countAllResults());
            $this->assertSame('ABIERTA', $this->conexion->table('aperturacaja')->where('idapertura', $id)->get()->getRow('estado'));
        }
    }

    public function testAdministradorPuedeCerrarUnaAperturaDeContingenciaConTrazabilidad(): void
    {
        $id = $this->servicio->abrir(8, '25.00', 7);
        $this->servicio->cerrarAdministrativamente($id, [1 => '25.00', 2 => '0.00'], 'Usuario ausente; arqueo verificado', 7);
        $this->assertSame('CERRADA', $this->conexion->table('aperturacaja')->where('idapertura', $id)->get()->getRow('estado'));
        $cierre = $this->conexion->table('cierres_caja_administrativos')->where('idapertura', $id)->get()->getRowArray();
        $this->assertSame(7, (int) $cierre['idadministrador']);
        $this->assertStringContainsString('Usuario ausente', $cierre['observacion']);
    }

    public function testConteoCiegoSeguridadCierreYNoModificacionPosterior(): void
    {
        $this->conexion->table('roles')->insert(['idrol' => 2, 'rol' => 'Vendedor']);
        $this->conexion->table('usuarios')->insertBatch([
            ['idusuario' => 10, 'idrol' => 2, 'estado' => 1, 'nombreusuario' => 'Vendedor1'],
            ['idusuario' => 11, 'idrol' => 2, 'estado' => 1, 'nombreusuario' => 'Vendedor2'],
        ]);
        $this->conexion->table('usuario_local')->insertBatch([
            ['idusuario' => 10, 'idlocal' => 2],
            ['idusuario' => 11, 'idlocal' => 2],
        ]);

        $id = $this->servicio->abrir(8, '100.00', 10);
        $this->conexion->table('pagoventa')->insert([
            'idpagoventa' => 10, 'idapertura' => $id, 'idtipopago' => 1, 'monto' => '45.50',
        ]);

        // Otro vendedor no puede cerrar la caja de vendedor 10.
        try {
            $this->servicio->cerrar($id, [1 => '145.50', 2 => '0.00'], '', 11);
            $this->fail('Un vendedor no debe cerrar la caja de otro.');
        } catch (InvalidArgumentException) {
            $this->assertSame('ABIERTA', $this->conexion->table('aperturacaja')->where('idapertura', $id)->get()->getRow('estado'));
            $this->assertSame(0, $this->conexion->table('cierrecaja_detalle')->where('idapertura', $id)->countAllResults());
        }

        // El servidor ignora montoesperado del cliente, registra contado, diferencia y conserva responsable original.
        $this->servicio->cerrar($id, [1 => '140.00', 2 => '0.00', 'montoesperado' => '9999.00'], 'Faltante detectado', 10);
        $apertura = $this->conexion->table('aperturacaja')->where('idapertura', $id)->get()->getRowArray();
        $this->assertSame('CERRADA', $apertura['estado']);
        $this->assertSame(10, (int) $apertura['idusuario']);
        $this->assertNotEmpty($apertura['fechacierre']);

        $detEfectivo = $this->conexion->table('cierrecaja_detalle')->where('idapertura', $id)->where('idtipopago', 1)->get()->getRowArray();
        $this->assertEquals(145.5, (float) $detEfectivo['montoesperado']);
        $this->assertEquals(140.0, (float) $detEfectivo['montocontado']);
        $this->assertEquals(-5.5, (float) $detEfectivo['diferencia']);

        // Un segundo cierre no duplica registros.
        try {
            $this->servicio->cerrar($id, [1 => '140.00', 2 => '0.00'], 'Faltante detectado', 10);
            $this->fail('No debe permitir un segundo cierre.');
        } catch (InvalidArgumentException) {
            $this->assertSame(2, $this->conexion->table('cierrecaja_detalle')->where('idapertura', $id)->countAllResults());
        }

        // No permite registrar movimientos después del cierre.
        try {
            $this->servicio->registrarMovimiento($id, 1, 'INGRESO', 'APORTE', '10.00', 'Intento tardío', 10, str_repeat('c', 64));
            $this->fail('No debe permitir movimientos en caja cerrada.');
        } catch (InvalidArgumentException) {
            $this->assertSame(0, $this->conexion->table('movimientos_caja')->where('idapertura', $id)->countAllResults());
        }
    }

    public function testRestriccionesUnicasDeAperturaEnBaseDeDatos(): void
    {
        $this->conexion->table('roles')->insert(['idrol' => 2, 'rol' => 'Vendedor']);
        $this->conexion->table('usuarios')->insertBatch([
            ['idusuario' => 20, 'idrol' => 2, 'estado' => 1, 'nombreusuario' => 'VendedorA'],
            ['idusuario' => 21, 'idrol' => 2, 'estado' => 1, 'nombreusuario' => 'VendedorB'],
        ]);
        $this->conexion->table('usuario_local')->insertBatch([
            ['idusuario' => 20, 'idlocal' => 2],
            ['idusuario' => 21, 'idlocal' => 2],
        ]);
        $this->conexion->table('cajas')->insert(['idcaja' => 9, 'idlocal' => 2, 'nombre' => 'Secundaria']);

        // 1. Apertura normal.
        $id1 = $this->servicio->abrir(8, '50.00', 20);
        $this->assertGreaterThan(0, $id1);

        // 2. Segunda apertura de la misma caja por otro usuario (SQL directo prueba la restricción física).
        $falloCaja = false;
        try {
            $this->conexion->table('aperturacaja')->insert([
                'idcaja' => 8, 'idusuario' => 21, 'fechaapertura' => date('Y-m-d H:i:s'),
                'montoinicial' => '10.00', 'estado' => 'ABIERTA',
            ]);
        } catch (\CodeIgniter\Database\Exceptions\DatabaseException) {
            $falloCaja = true;
        }
        $this->assertTrue($falloCaja, 'La BD debe impedir dos sesiones ABIERTA en la misma caja.');

        // 3. Segunda apertura del mismo vendedor en otra caja (SQL directo prueba la restricción física).
        $falloUsuario = false;
        try {
            $this->conexion->table('aperturacaja')->insert([
                'idcaja' => 9, 'idusuario' => 20, 'fechaapertura' => date('Y-m-d H:i:s'),
                'montoinicial' => '10.00', 'estado' => 'ABIERTA',
            ]);
        } catch (\CodeIgniter\Database\Exceptions\DatabaseException) {
            $falloUsuario = true;
        }
        $this->assertTrue($falloUsuario, 'La BD debe impedir dos sesiones ABIERTA para el mismo usuario.');

        // 4. Otro vendedor en otra caja: permitido.
        $id2 = $this->servicio->abrir(9, '20.00', 21);
        $this->assertGreaterThan(0, $id2);

        // 5. Después de cerrar, el vendedor y la caja pueden volver a abrirse conservando el historial.
        $this->servicio->cerrar($id1, [1 => '50.00', 2 => '0.00'], '', 20);
        $id3 = $this->servicio->abrir(8, '75.00', 20);
        $this->assertGreaterThan($id1, $id3);

        // 6. Historial conservado (id1 CERRADA, id2 ABIERTA, id3 ABIERTA).
        $this->assertSame(3, $this->conexion->table('aperturacaja')->countAllResults());
        $this->assertSame('CERRADA', $this->conexion->table('aperturacaja')->where('idapertura', $id1)->get()->getRow('estado'));
        $this->assertNull($this->conexion->table('aperturacaja')->where('idapertura', $id1)->get()->getRow('idcaja_abierta'));
        $this->assertNull($this->conexion->table('aperturacaja')->where('idapertura', $id1)->get()->getRow('idusuario_abierto'));
        $this->assertSame(8, (int) $this->conexion->table('aperturacaja')->where('idapertura', $id3)->get()->getRow('idcaja_abierta'));
        $this->assertSame(20, (int) $this->conexion->table('aperturacaja')->where('idapertura', $id3)->get()->getRow('idusuario_abierto'));
    }
}
