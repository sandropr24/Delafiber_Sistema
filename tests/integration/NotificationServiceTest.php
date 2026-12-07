<?php

use App\Services\NotificationService;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

final class NotificationServiceTest extends CIUnitTestCase
{
    protected $db = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (!extension_loaded('sqlite3')) {
            $this->markTestSkipped('Se requiere SQLite3 para las notificaciones aisladas.');
        }
        $this->db = Database::connect(['database' => ':memory:', 'DBDriver' => 'SQLite3', 'DBPrefix' => '', 'foreignKeys' => true], false);
        foreach ([
            'CREATE TABLE roles (idrol INTEGER PRIMARY KEY, rol TEXT)',
            'CREATE TABLE usuarios (idusuario INTEGER PRIMARY KEY, idrol INTEGER, idpersona INTEGER, estado INTEGER)',
            'CREATE TABLE usuario_local (idusuario INTEGER, idlocal INTEGER)',
            'CREATE TABLE tecnicos (idtecnico INTEGER PRIMARY KEY, idpersona INTEGER)',
            'CREATE TABLE estadocotizacion (idestado INTEGER PRIMARY KEY, codigo TEXT)',
            'CREATE TABLE cotizacion (idcotizacion INTEGER PRIMARY KEY, numero TEXT, fechavencimiento TEXT, idusuario INTEGER, idestado INTEGER)',
            'CREATE TABLE ordenes_servicio (idorden INTEGER PRIMARY KEY, idtecnico INTEGER, idusuario_crea INTEGER, fecha_fin TEXT, estado TEXT)',
            'CREATE TABLE ventas (idventa INTEGER PRIMARY KEY, idlocal INTEGER, serie TEXT, numero TEXT)',
            'CREATE TABLE entregas (identrega INTEGER PRIMARY KEY, idventa INTEGER, idtecnico INTEGER, fecha_programada TEXT, estado TEXT)',
            'CREATE TABLE notificaciones (idnotificacion INTEGER PRIMARY KEY AUTOINCREMENT, idusuario INTEGER, idtransferencia INTEGER, tipo TEXT, titulo TEXT, mensaje TEXT, url TEXT, leida INTEGER, created_at TEXT, fecha_lectura TEXT, clave_evento CHAR(64))',
            'CREATE UNIQUE INDEX uq_notificaciones_usuario_evento ON notificaciones (idusuario, clave_evento)',
            'CREATE TABLE notificaciones_tareas_diarias (fecha TEXT, tarea TEXT, created_at TEXT, PRIMARY KEY (fecha, tarea))',
        ] as $sql) {
            $this->db->query($sql);
        }
        $this->db->table('roles')->insertBatch([
            ['idrol' => 1, 'rol' => 'Administrador'],
            ['idrol' => 2, 'rol' => 'Vendedor'],
            ['idrol' => 3, 'rol' => 'Operador'],
        ]);
        $this->db->table('usuarios')->insertBatch([
            ['idusuario' => 7, 'idrol' => 1, 'idpersona' => null, 'estado' => 1],
            ['idusuario' => 8, 'idrol' => 2, 'idpersona' => null, 'estado' => 1],
            ['idusuario' => 9, 'idrol' => 3, 'idpersona' => 19, 'estado' => 1],
        ]);
        $this->db->table('tecnicos')->insert(['idtecnico' => 3, 'idpersona' => 19]);
        $this->db->table('usuario_local')->insertBatch([
            ['idusuario' => 7, 'idlocal' => 1],
            ['idusuario' => 8, 'idlocal' => 1],
            ['idusuario' => 9, 'idlocal' => 1],
        ]);
        $this->db->table('estadocotizacion')->insert(['idestado' => 1, 'codigo' => 'EMITIDA']);
        $this->db->table('cotizacion')->insert([
            'idcotizacion' => 4,
            'numero' => 'COT-004',
            'fechavencimiento' => date('Y-m-d', strtotime('+2 days')),
            'idusuario' => 8,
            'idestado' => 1,
        ]);
        $this->db->table('ordenes_servicio')->insert([
            'idorden' => 5,
            'idtecnico' => 3,
            'idusuario_crea' => 8,
            'fecha_fin' => date('Y-m-d H:i:s', strtotime('-1 hour')),
            'estado' => 'EN_PROCESO',
        ]);
        $this->db->table('ventas')->insert(['idventa' => 6, 'idlocal' => 1, 'serie' => 'NV01', 'numero' => '000006']);
        $this->db->table('entregas')->insert([
            'identrega' => 7,
            'idventa' => 6,
            'idtecnico' => 3,
            'fecha_programada' => date('Y-m-d'),
            'estado' => 'PENDIENTE',
        ]);
    }

    protected function tearDown(): void
    {
        $this->db?->close();
        parent::tearDown();
    }

    public function testRecordatoriosDiariosSonIdempotentesYVanAlPersonalCorrespondiente(): void
    {
        $this->db->table('cotizacion')->insertBatch([
            ['idcotizacion' => 10, 'numero' => 'VENCIDA', 'fechavencimiento' => date('Y-m-d', strtotime('-1 day')), 'idusuario' => 8, 'idestado' => 1],
            ['idcotizacion' => 11, 'numero' => 'LEJANA', 'fechavencimiento' => date('Y-m-d', strtotime('+4 days')), 'idusuario' => 8, 'idestado' => 1],
        ]);
        $this->db->table('ordenes_servicio')->insert([
            'idorden' => 12,
            'idtecnico' => 3,
            'idusuario_crea' => 8,
            'fecha_fin' => date('Y-m-d H:i:s', strtotime('-1 hour')),
            'estado' => 'FINALIZADO',
        ]);
        $this->db->table('ventas')->insertBatch([
            ['idventa' => 13, 'idlocal' => 1, 'serie' => 'NV01', 'numero' => '000013'],
            ['idventa' => 14, 'idlocal' => 1, 'serie' => 'NV01', 'numero' => '000014'],
        ]);
        $this->db->table('entregas')->insertBatch([
            ['identrega' => 15, 'idventa' => 13, 'idtecnico' => 3, 'fecha_programada' => date('Y-m-d'), 'estado' => 'ENTREGADO'],
            ['identrega' => 16, 'idventa' => 14, 'idtecnico' => 3, 'fecha_programada' => date('Y-m-d'), 'estado' => 'CANCELADO'],
        ]);
        $servicio = new NotificationService($this->db);

        $this->assertSame(3, $servicio->generarRecordatoriosDiarios());
        $this->assertSame(0, $servicio->generarRecordatoriosDiarios());
        $this->assertSame(7, $this->db->table('notificaciones')->countAllResults());

        $porTipo = $this->db->table('notificaciones')->select('tipo, COUNT(*) AS cantidad')->groupBy('tipo')->get()->getResultArray();
        $cantidades = array_column($porTipo, 'cantidad', 'tipo');
        $this->assertSame(1, (int) $cantidades[NotificationService::TYPE_QUOTE_EXPIRING]);
        $this->assertSame(3, (int) $cantidades[NotificationService::TYPE_SERVICE_DELAYED]);
        $this->assertSame(3, (int) $cantidades[NotificationService::TYPE_DELIVERY_TODAY]);
    }

    public function testEventoUnicoNoDuplicaYLasAlertasDeControlSoloVanAAdministradores(): void
    {
        $servicio = new NotificationService($this->db);
        $servicio->crearUnaVez(7, 'evento:repetido', NotificationService::TYPE_CASH_DISCREPANCY, 'Descuadre', 'Apertura #1.', 'admin/caja/detalles/1');
        $servicio->crearUnaVez(7, 'evento:repetido', NotificationService::TYPE_CASH_DISCREPANCY, 'Descuadre', 'Apertura #1.', 'admin/caja/detalles/1');
        $servicio->notificarAdministradores('garantia:1', NotificationService::TYPE_WARRANTY_RECEIVED, 'Garantía', 'Caso #1.', 'admin/garantias/detalles/1');

        $filas = $this->db->table('notificaciones')->select('idusuario, tipo')->orderBy('idnotificacion')->get()->getResultArray();
        $this->assertCount(2, $filas);
        $this->assertSame(7, (int) $filas[0]['idusuario']);
        $this->assertSame(7, (int) $filas[1]['idusuario']);
    }

    public function testRevisionAdicionalDeCotizacionesNoDependeDelBloqueoDiario(): void
    {
        $servicio = new NotificationService($this->db);
        $servicio->generarRecordatoriosDiarios();

        $this->assertSame(1, $servicio->generarRecordatoriosCotizacionesPendientes());
        $this->assertSame(1, $this->db->table('notificaciones')
            ->where('tipo', NotificationService::TYPE_QUOTE_EXPIRING)
            ->countAllResults());

        $this->assertSame(1, $servicio->generarRecordatoriosCotizacionesPendientes());
        $this->assertSame(1, $this->db->table('notificaciones')
            ->where('tipo', NotificationService::TYPE_QUOTE_EXPIRING)
            ->countAllResults());
    }

    public function testRechazaDestinosExternosAntesDeEscribir(): void
    {
        $servicio = new NotificationService($this->db);
        $this->expectException(InvalidArgumentException::class);
        $servicio->crearUnaVez(7, 'externo', NotificationService::TYPE_WEB_ORDER, 'Pedido', 'Nuevo pedido.', 'https://example.com');
    }
}
