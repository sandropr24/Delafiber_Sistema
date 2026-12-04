<?php

use App\Services\StockTransferService;
use App\Services\NotificationService;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

final class StockTransferServiceTest extends CIUnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->db = Database::connect([
            'database' => ':memory:',
            'DBDriver' => 'SQLite3',
            'DBPrefix' => '',
            'foreignKeys' => true,
        ], false);
        foreach ([
            'CREATE TABLE unidadesmedida (idunidad INTEGER PRIMARY KEY, abreviatura TEXT)',
            'CREATE TABLE productos (idproducto INTEGER PRIMARY KEY, nombre TEXT, tipo TEXT, estado INTEGER, controlastock INTEGER, controlaserie INTEGER, idunidad INTEGER)',
            'CREATE TABLE locales (idlocal INTEGER PRIMARY KEY, nombrelocal TEXT)',
            'CREATE TABLE kardex (idkardex INTEGER PRIMARY KEY AUTOINCREMENT, idproducto INTEGER, idlocal INTEGER, minima NUMERIC, maxima NUMERIC, stockactual NUMERIC, costopromedio NUMERIC, UNIQUE (idproducto, idlocal))',
            'CREATE TABLE reservas_stock (idreserva INTEGER PRIMARY KEY, idkardex INTEGER, cantidad NUMERIC, estado TEXT)',
            'CREATE TABLE series (idserie INTEGER PRIMARY KEY, idproducto INTEGER, numeroserie TEXT, idlocal INTEGER, estado TEXT, iddetcompra INTEGER)',
            'CREATE TABLE transferencias_stock (idtransferencia INTEGER PRIMARY KEY AUTOINCREMENT, idkardex_origen INTEGER, idkardex_destino INTEGER, idusuario INTEGER, cantidad NUMERIC, costo_unitario NUMERIC, fecha TEXT, series_json TEXT, estado TEXT, idusuario_recepcion INTEGER, fecha_recepcion TEXT)',
            'CREATE TABLE movimientos (idmovimiento INTEGER PRIMARY KEY AUTOINCREMENT, idkardex INTEGER, tipo TEXT, fecha TEXT, cantidad NUMERIC, saldo NUMERIC, descripcion TEXT, motivo TEXT, idusuario INTEGER, idcompra INTEGER, idventa INTEGER)',
            'CREATE TABLE usuario_local (idusuario INTEGER, idlocal INTEGER)',
            'CREATE TABLE usuarios (idusuario INTEGER PRIMARY KEY, estado INTEGER)',
            'CREATE TABLE notificaciones (idnotificacion INTEGER PRIMARY KEY AUTOINCREMENT, idusuario INTEGER, idtransferencia INTEGER, tipo TEXT, titulo TEXT, mensaje TEXT, url TEXT, leida INTEGER, created_at TEXT, fecha_lectura TEXT)',
        ] as $query) {
            $this->db->query($query);
        }

        $this->db->table('unidadesmedida')->insert(['idunidad' => 1, 'abreviatura' => 'UND']);
        $this->db->table('productos')->insert([
            'idproducto' => 1, 'nombre' => 'Router', 'tipo' => 'PRODUCTO', 'estado' => 1,
            'controlastock' => 1, 'controlaserie' => 0, 'idunidad' => 1,
        ]);
        $this->db->table('locales')->insertBatch([
            ['idlocal' => 1, 'nombrelocal' => 'Principal'],
            ['idlocal' => 2, 'nombrelocal' => 'Sucursal'],
        ]);
        $this->db->table('kardex')->insertBatch([
            ['idkardex' => 1, 'idproducto' => 1, 'idlocal' => 1, 'minima' => 0, 'maxima' => 0, 'stockactual' => 10, 'costopromedio' => 10],
            ['idkardex' => 2, 'idproducto' => 1, 'idlocal' => 2, 'minima' => 0, 'maxima' => 0, 'stockactual' => 2, 'costopromedio' => 20],
        ]);
        $this->db->table('usuario_local')->insertBatch([
            ['idusuario' => 7, 'idlocal' => 1],
            ['idusuario' => 8, 'idlocal' => 2],
            ['idusuario' => 9, 'idlocal' => 1],
        ]);
        $this->db->table('usuarios')->insertBatch([
            ['idusuario' => 7, 'estado' => 1],
            ['idusuario' => 8, 'estado' => 1],
            ['idusuario' => 9, 'estado' => 1],
        ]);
    }

    protected function tearDown(): void
    {
        $this->db->close();
        parent::tearDown();
    }

    public function testDejaPendienteHastaQueDestinoConfirmeYRegistraLosMovimientos(): void
    {
        $this->db->table('reservas_stock')->insert([
            'idreserva' => 1, 'idkardex' => 1, 'cantidad' => 2, 'estado' => 'RESERVADO',
        ]);

        $resultado = (new StockTransferService($this->db))->transferir(1, 1, 2, '6', 7);

        $this->assertSame(1, $resultado['idtransferencia']);
        $this->assertEquals(4, (float) $this->db->table('kardex')->where('idkardex', 1)->get()->getRow('stockactual'));
        $this->assertEquals(2, (float) $this->db->table('kardex')->where('idkardex', 2)->get()->getRow('stockactual'));
        $this->assertSame('PENDIENTE', $this->db->table('transferencias_stock')->get()->getRow('estado'));
        $this->assertSame(1, $this->db->table('movimientos')->countAllResults());
        $this->assertSame(1, $this->db->table('notificaciones')->where('idusuario', 8)->countAllResults());
        $this->assertSame(0, $this->db->table('notificaciones')->where('idusuario', 7)->countAllResults());
        $resumenDestino = (new NotificationService($this->db))->resumen(8);
        $this->assertSame(1, $resumenDestino['no_leidas']);
        $this->assertSame('PENDIENTE', $resumenDestino['notificaciones'][0]['estado_transferencia']);

        (new StockTransferService($this->db))->confirmarRecepcion(1, 8);

        $this->assertEquals(8, (float) $this->db->table('kardex')->where('idkardex', 2)->get()->getRow('stockactual'));
        $this->assertEquals(12.5, (float) $this->db->table('kardex')->where('idkardex', 2)->get()->getRow('costopromedio'));
        $this->assertSame(1, $this->db->table('transferencias_stock')->countAllResults());
        $this->assertSame('RECIBIDA', $this->db->table('transferencias_stock')->get()->getRow('estado'));
        $this->assertSame(8, (int) $this->db->table('transferencias_stock')->get()->getRow('idusuario_recepcion'));
        $this->assertSame(1, $this->db->table('notificaciones')->where('idusuario', 8)->where('leida', 1)->countAllResults());
        $this->assertSame(1, $this->db->table('notificaciones')->where('idusuario', 7)->where('tipo', 'TRASPASO_RECIBIDO')->countAllResults());
        $this->assertSame(0, (new NotificationService($this->db))->resumen(8)['no_leidas']);
        $this->assertSame(2, $this->db->table('movimientos')->countAllResults());
        $this->assertSame(1, $this->db->table('movimientos')->where('tipo', 'SALIDA')->countAllResults());
        $this->assertSame(1, $this->db->table('movimientos')->where('tipo', 'ENTRADA')->countAllResults());
    }

    public function testSoloUnUsuarioDelLocalDestinoPuedeConfirmar(): void
    {
        $service = new StockTransferService($this->db);
        $service->transferir(1, 1, 2, '1', 7);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('asignado al local de destino');
        $service->confirmarRecepcion(1, 9);
    }

    public function testRemitenteNoPuedeConfirmarSuPropiaTransferencia(): void
    {
        $service = new StockTransferService($this->db);
        $service->transferir(1, 1, 2, '1', 7);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('no puede confirmar su propia recepción');
        $service->confirmarRecepcion(1, 7);
    }

    public function testNoPermiteConfirmarDosVecesUnaTransferencia(): void
    {
        $service = new StockTransferService($this->db);
        $service->transferir(1, 1, 2, '1', 7);
        $service->confirmarRecepcion(1, 8);

        $this->expectException(InvalidArgumentException::class);
        $service->confirmarRecepcion(1, 8);
    }

    public function testNoPermiteTransferirUnidadesReservadas(): void
    {
        $this->db->table('reservas_stock')->insert([
            'idreserva' => 1, 'idkardex' => 1, 'cantidad' => 8, 'estado' => 'RESERVADO',
        ]);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Stock transferible insuficiente');

        (new StockTransferService($this->db))->transferir(1, 1, 2, '3', 7);
    }

    public function testTrasladaSeriesConElStockCorrespondiente(): void
    {
        $this->db->table('productos')->where('idproducto', 1)->update(['controlaserie' => 1]);
        $this->db->table('kardex')->where('idkardex', 1)->update(['stockactual' => 2]);
        $this->db->table('reservas_stock')->insert([
            'idreserva' => 1, 'idkardex' => 1, 'cantidad' => 1, 'estado' => 'RESERVADO',
        ]);
        $this->db->table('series')->insertBatch([
            ['idserie' => 1, 'idproducto' => 1, 'numeroserie' => 'SER-1', 'idlocal' => 1, 'estado' => 'EN_STOCK', 'iddetcompra' => 1],
            ['idserie' => 2, 'idproducto' => 1, 'numeroserie' => 'SER-2', 'idlocal' => 1, 'estado' => 'EN_STOCK', 'iddetcompra' => 1],
        ]);

        $resultado = (new StockTransferService($this->db))->transferir(1, 1, 2, '1', 7);

        $this->assertSame(['SER-2'], $resultado['series']);
        $this->assertSame('EN_TRANSITO', $this->db->table('series')->where('idserie', 2)->get()->getRow('estado'));
        $this->assertSame(1, (int) $this->db->table('series')->where('idserie', 2)->get()->getRow('idlocal'));
        $this->assertEquals(2, (float) $this->db->table('kardex')->where('idkardex', 2)->get()->getRow('stockactual'));

        (new StockTransferService($this->db))->confirmarRecepcion(1, 8);

        $this->assertSame(1, (int) $this->db->table('series')->where('idserie', 1)->get()->getRow('idlocal'));
        $this->assertSame(2, (int) $this->db->table('series')->where('idserie', 2)->get()->getRow('idlocal'));
        $this->assertSame('EN_STOCK', $this->db->table('series')->where('idserie', 2)->get()->getRow('estado'));
        $this->assertEquals(1, (float) $this->db->table('kardex')->where('idkardex', 1)->get()->getRow('stockactual'));
        $this->assertEquals(3, (float) $this->db->table('kardex')->where('idkardex', 2)->get()->getRow('stockactual'));
    }
}
