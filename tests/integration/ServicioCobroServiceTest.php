<?php

use App\Services\InventoryMovementService;
use App\Services\ServicioCobroService;
use App\Services\ServicioConsultaService;
use App\Services\GarantiaWorkflow;
use App\Services\ServicioWorkflow;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

final class ServicioCobroServiceTest extends CIUnitTestCase
{
    private ServicioCobroService $servicio;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db = Database::connect(['database' => ':memory:', 'DBDriver' => 'SQLite3', 'DBPrefix' => '', 'foreignKeys' => true], false);
        foreach ([
            'CREATE TABLE roles (idrol INTEGER PRIMARY KEY, rol TEXT)',
            'CREATE TABLE usuarios (idusuario INTEGER PRIMARY KEY, idrol INTEGER, estado INTEGER)',
            'CREATE TABLE permisos (idpermiso INTEGER PRIMARY KEY, clave TEXT)',
            'CREATE TABLE rol_permiso (idrol INTEGER, idpermiso INTEGER)',
            'CREATE TABLE usuario_local (idusuario INTEGER, idlocal INTEGER)',
            'CREATE TABLE locales (idlocal INTEGER PRIMARY KEY)',
            'CREATE TABLE cajas (idcaja INTEGER PRIMARY KEY, idlocal INTEGER, estado INTEGER)',
            'CREATE TABLE aperturacaja (idapertura INTEGER PRIMARY KEY, idcaja INTEGER, idusuario INTEGER, estado TEXT)',
            'CREATE TABLE tipospago (idtipopago INTEGER PRIMARY KEY, tipopago TEXT, estado INTEGER)',
            'CREATE TABLE lineas (idlinea INTEGER PRIMARY KEY)',
            'CREATE TABLE canalesventa (idcanal INTEGER PRIMARY KEY)',
            'CREATE TABLE estadoventa (idestado INTEGER PRIMARY KEY, estado TEXT)',
            'CREATE TABLE correlativos (idcorrelativo INTEGER PRIMARY KEY AUTOINCREMENT, tipodocumento TEXT, prefijo TEXT, anio INTEGER, ultimonumero INTEGER, UNIQUE(tipodocumento, prefijo, anio))',
            'CREATE TABLE productos (idproducto INTEGER PRIMARY KEY, nombre TEXT, tipo TEXT, controlastock INTEGER, controlaserie INTEGER, estado INTEGER, precioventa NUMERIC)',
            'CREATE TABLE kardex (idkardex INTEGER PRIMARY KEY, idproducto INTEGER, idlocal INTEGER, stockactual NUMERIC)',
            'CREATE TABLE reservas_stock (idkardex INTEGER, cantidad NUMERIC, estado TEXT)',
            'CREATE TABLE movimientos (idmovimiento INTEGER PRIMARY KEY AUTOINCREMENT, idmovimiento_origen INTEGER UNIQUE, idkardex INTEGER, tipo TEXT, fecha TEXT, cantidad NUMERIC, saldo NUMERIC, descripcion TEXT, motivo TEXT, idusuario INTEGER)',
            'CREATE TABLE ordenes_servicio (idorden INTEGER PRIMARY KEY, idcliente INTEGER, idlocal INTEGER, idusuario_crea INTEGER, idservicio INTEGER, idventa INTEGER, idventa_cobro INTEGER UNIQUE, idgarantia INTEGER, interna_autorizada_por INTEGER, estado TEXT, precio_servicio NUMERIC, cantidad_servicio NUMERIC, titulo TEXT, created_at TEXT, serie TEXT)',
            'CREATE TABLE consumos_servicio (idconsumo INTEGER PRIMARY KEY, idorden INTEGER, idkardex INTEGER, idmovimiento INTEGER UNIQUE, cantidad NUMERIC, facturable INTEGER, precio_unitario NUMERIC, costo_unitario NUMERIC, nombre_snapshot TEXT, iddetventa INTEGER UNIQUE)',
            'CREATE TABLE anulaciones_consumo_servicio (idconsumo INTEGER UNIQUE)',
            'CREATE TABLE ventas (idventa INTEGER PRIMARY KEY AUTOINCREMENT, idcliente INTEGER, idlocal INTEGER, idlinea INTEGER, idcanal INTEGER, idvendedor INTEGER, idcajero INTEGER, idestado INTEGER, tipodocumento TEXT, fecha TEXT, formapago TEXT, montoinicial NUMERIC, subtotal NUMERIC, total NUMERIC, serie TEXT, numero TEXT, fechaanulacion TEXT, request_token TEXT UNIQUE)',
            'CREATE TABLE detventa (iddetventa INTEGER PRIMARY KEY AUTOINCREMENT, idventa INTEGER REFERENCES ventas(idventa), idproducto INTEGER, cantidad NUMERIC, precioventa NUMERIC, costounitario NUMERIC, nombre_snapshot TEXT, tipo_snapshot TEXT, controlaserie_snapshot INTEGER, garantiameses INTEGER)',
            'CREATE TABLE venta_combo_componentes (idcomponenteventa INTEGER PRIMARY KEY, iddetventa INTEGER, idproducto INTEGER, cantidad NUMERIC, nombre_snapshot TEXT, tipo_snapshot TEXT, controlaserie_snapshot INTEGER, garantiameses INTEGER)',
            'CREATE TABLE garantias (idgarantia INTEGER PRIMARY KEY, iddetventa INTEGER, idproducto INTEGER, idcomponenteventa INTEGER, idserie INTEGER, fechaingreso TEXT, estado TEXT, garantiameses INTEGER, fechavencimiento TEXT, plazo_verificado INTEGER, producto_snapshot TEXT, serie_snapshot TEXT)',
            'CREATE TABLE series (idserie INTEGER PRIMARY KEY, iddetventa INTEGER, idproducto INTEGER, numeroserie TEXT, estado TEXT)',
            'CREATE TABLE pagoventa (idpagoventa INTEGER PRIMARY KEY AUTOINCREMENT, idventa INTEGER REFERENCES ventas(idventa), idtipopago INTEGER, idapertura INTEGER, idusuariocobro INTEGER, idcuenta INTEGER, referencia TEXT, monto NUMERIC, montorecibido NUMERIC, vuelto NUMERIC, fecha TEXT, token_operacion TEXT UNIQUE, voucher TEXT)',
            'CREATE TABLE historial_orden_servicio (idhistorial INTEGER PRIMARY KEY AUTOINCREMENT, idorden INTEGER, tipoevento TEXT, estado_anterior TEXT, estado_nuevo TEXT, observacion TEXT, idusuario INTEGER, fecha TEXT)',
        ] as $sql) $this->db->query($sql);
        $this->db->table('roles')->insert(['idrol' => 1, 'rol' => 'Administrador']);
        $this->db->table('usuarios')->insert(['idusuario' => 7, 'idrol' => 1, 'estado' => 1]);
        $this->db->table('permisos')->insertBatch([['idpermiso' => 1, 'clave' => 'servicios.ver'], ['idpermiso' => 2, 'clave' => 'servicios.gestionar']]);
        $this->db->table('rol_permiso')->insertBatch([['idrol' => 1, 'idpermiso' => 1], ['idrol' => 1, 'idpermiso' => 2]]);
        $this->db->table('usuario_local')->insert(['idusuario' => 7, 'idlocal' => 2]);
        $this->db->table('locales')->insert(['idlocal' => 2]);
        $this->db->table('cajas')->insert(['idcaja' => 1, 'idlocal' => 2, 'estado' => 1]);
        $this->db->table('aperturacaja')->insert(['idapertura' => 1, 'idcaja' => 1, 'idusuario' => 7, 'estado' => 'ABIERTA']);
        $this->db->table('tipospago')->insert(['idtipopago' => 1, 'tipopago' => 'Efectivo', 'estado' => 1]);
        $this->db->table('lineas')->insert(['idlinea' => 1]);
        $this->db->table('canalesventa')->insert(['idcanal' => 1]);
        $this->db->table('estadoventa')->insert(['idestado' => 1, 'estado' => 'Pendiente']);
        $this->db->table('productos')->insert(['idproducto' => 1, 'nombre' => 'Cable', 'tipo' => 'PRODUCTO', 'controlastock' => 1, 'controlaserie' => 0, 'estado' => 1, 'precioventa' => 999]);
        $this->db->table('kardex')->insert(['idkardex' => 1, 'idproducto' => 1, 'idlocal' => 2, 'stockactual' => 10]);
        $salida = (new InventoryMovementService($this->db))->consume(1, '2', 7, 'Servicio', 'Material');
        $this->db->table('ordenes_servicio')->insert([
            'idorden' => 1, 'idcliente' => 3, 'idlocal' => 2, 'idusuario_crea' => 7,
            'idservicio' => 5, 'estado' => 'FINALIZADO', 'precio_servicio' => 100, 'cantidad_servicio' => 1, 'titulo' => 'Reparación',
        ]);
        $this->db->table('consumos_servicio')->insert([
            'idconsumo' => 1, 'idorden' => 1, 'idkardex' => 1, 'idmovimiento' => $salida['idmovimiento'],
            'cantidad' => 2, 'facturable' => 1, 'precio_unitario' => 10, 'costo_unitario' => 4, 'nombre_snapshot' => 'Cable histórico',
        ]);
        $this->servicio = new ServicioCobroService($this->db);
    }

    protected function tearDown(): void
    {
        $this->db->close();
        parent::tearDown();
    }

    private function cobrar(string $token = 'a'): int
    {
        return $this->servicio->cobrar(1, 7, ['idapertura' => 1, 'idlinea' => 1, 'idcanal' => 1],
            ['idtipopago' => 1, 'monto' => '120.00', 'montorecibido' => '150.00'], str_repeat($token, 64));
    }

    private function orden(): array
    {
        return $this->db->table('ordenes_servicio')->where('idorden', 1)->get()->getRowArray();
    }

    public function testCobroDuplicadoConservaUnaVentaUnPagoYUnaSalida(): void
    {
        $venta = $this->cobrar();
        $this->assertSame($venta, $this->cobrar());
        $this->assertSame(1, $this->db->table('ventas')->countAllResults());
        $this->assertSame(1, $this->db->table('pagoventa')->countAllResults());
        $this->assertSame(1, $this->db->table('movimientos')->countAllResults());
        $this->assertEquals(8, $this->db->table('kardex')->get()->getRow('stockactual'));
        $material = $this->db->table('detventa')->where('idproducto', 1)->get()->getRowArray();
        $this->assertEquals(10, $material['precioventa']);
        $this->assertEquals(4, $material['costounitario']);
        $this->assertSame('Cable histórico', $material['nombre_snapshot']);
        $this->assertSame('0.00', $this->servicio->resumen($this->orden())['saldo']);
        $this->servicio->validarEntrega($this->orden());
    }

    public function testOtroTokenNoDuplicaLaFactura(): void
    {
        $this->cobrar();
        try { $this->cobrar('b'); $this->fail('No debe refacturar.'); }
        catch (RuntimeException $e) { $this->assertStringContainsString('ya tiene', $e->getMessage()); }
        $this->assertSame(1, $this->db->table('ventas')->countAllResults());
    }

    public function testInternosYAnuladosNoSeFacturan(): void
    {
        $this->db->table('consumos_servicio')->where('idconsumo', 1)->update(['facturable' => 0]);
        $this->assertSame('100.00', $this->servicio->resumen($this->orden())['total']);
        $this->db->table('consumos_servicio')->where('idconsumo', 1)->update(['facturable' => 1]);
        $this->db->table('anulaciones_consumo_servicio')->insert(['idconsumo' => 1]);
        $this->assertSame('100.00', $this->servicio->resumen($this->orden())['total']);
    }

    public function testVentaVinculadaSoloFacturaMaterialAdicional(): void
    {
        $this->db->table('ventas')->insert(['idventa' => 9, 'total' => 100, 'fechaanulacion' => null]);
        $this->db->table('pagoventa')->insert(['idventa' => 9, 'monto' => 100]);
        $this->db->table('ordenes_servicio')->where('idorden', 1)->update(['idventa' => 9]);
        $venta = $this->servicio->cobrar(1, 7, ['idapertura' => 1, 'idlinea' => 1, 'idcanal' => 1],
            ['idtipopago' => 1, 'monto' => '20.00', 'montorecibido' => '20.00'], str_repeat('b', 64));
        $this->assertSame(1, $this->db->table('detventa')->where('idventa', $venta)->countAllResults());
        $this->assertSame('0.00', $this->servicio->resumen($this->orden())['saldo']);
        $this->assertSame(1, $this->db->table('movimientos')->countAllResults());
    }

    public function testCajaCerradaNoGeneraVentaNiPago(): void
    {
        $this->db->table('aperturacaja')->where('idapertura', 1)->update(['estado' => 'CERRADA']);
        try { $this->cobrar(); $this->fail('No debe cobrar con caja cerrada.'); }
        catch (InvalidArgumentException $e) { $this->assertStringContainsString('abierta', $e->getMessage()); }
        $this->assertSame(0, $this->db->table('ventas')->countAllResults());
        $this->assertSame(0, $this->db->table('pagoventa')->countAllResults());
    }

    public function testPrecioHistoricoSinConfirmarNoSeReconstruyeDesdeCatalogo(): void
    {
        $this->db->table('ordenes_servicio')->where('idorden', 1)->update(['precio_servicio' => null]);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Confirma el servicio');
        $this->cobrar();
    }

    public function testEntregaTambienExigeSaldoCeroEnLaVentaDeOrigen(): void
    {
        $this->db->table('ventas')->insert(['idventa' => 9, 'total' => 100, 'fechaanulacion' => null]);
        $this->db->table('ordenes_servicio')->where('idorden', 1)->update(['idventa' => 9]);
        $this->assertSame('120.00', $this->servicio->resumen($this->orden())['saldo']);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('completar el pago');
        $this->servicio->validarEntrega($this->orden());
    }

    public function testGarantiaEInternaSoloEximenElServicioNoLosMaterialesFacturables(): void
    {
        try { $this->servicio->validarEntrega($this->orden()); $this->fail('Debe exigir pago.'); }
        catch (RuntimeException $e) { $this->assertStringContainsString('pago', $e->getMessage()); }
        $garantia = $this->orden();
        $this->garantiaVigente();
        $garantia['idgarantia'] = 1;
        $interna = $this->orden();
        $interna['interna_autorizada_por'] = 7;
        foreach ([$garantia, $interna] as $orden) {
            $this->assertSame('20.00', $this->servicio->resumen($orden)['saldo']);
            try { $this->servicio->validarEntrega($orden); $this->fail('Los materiales facturables requieren pago.'); }
            catch (RuntimeException $e) { $this->assertStringContainsString('pago', $e->getMessage()); }
        }
        $this->db->table('consumos_servicio')->where('idconsumo', 1)->update(['facturable' => 0]);
        $this->servicio->validarEntrega($garantia);
        $this->servicio->validarEntrega($interna);
    }

    public function testDeniegaCobroSinPermisosYLocal(): void
    {
        $this->db->table('usuario_local')->where('idusuario', 7)->delete();
        try { $this->cobrar(); $this->fail('Debe denegar otro local.'); }
        catch (RuntimeException $e) { $this->assertStringContainsString('acceso', $e->getMessage()); }
        $this->db->table('rol_permiso')->where('idpermiso', 2)->delete();
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('permiso');
        $this->cobrar();
    }

    public function testVentaAnuladaBloqueaEntregaYCobro(): void
    {
        $venta = $this->cobrar();
        $this->db->table('ventas')->where('idventa', $venta)->update(['fechaanulacion' => '2026-11-27 12:00:00']);
        try { $this->servicio->validarEntrega($this->orden()); $this->fail('No debe entregar.'); }
        catch (RuntimeException $e) { $this->assertStringContainsString('anulada', $e->getMessage()); }
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('anulada');
        $this->cobrar('b');
    }

    public function testCancelacionNoRevierteConsumos(): void
    {
        $this->db->table('ordenes_servicio')->where('idorden', 1)->update(['estado' => 'EN_PROCESO']);
        (new ServicioWorkflow())->validarTransicion('EN_PROCESO', 'CANCELADO', 'Cliente desiste');
        $this->db->table('ordenes_servicio')->where('idorden', 1)->update(['estado' => 'CANCELADO']);
        $this->assertEquals(8, $this->db->table('kardex')->get()->getRow('stockactual'));
        $this->assertSame(1, $this->db->table('movimientos')->countAllResults());
        $this->expectException(RuntimeException::class);
        $this->cobrar();
    }

    public function testFalloAlGuardarPagoRevierteVentaSinAlterarInventario(): void
    {
        $this->db->query("CREATE TRIGGER fallo_pago BEFORE INSERT ON pagoventa BEGIN SELECT RAISE(ABORT, 'Fallo simulado'); END");
        try { $this->cobrar(); $this->fail('Debe revertir el cobro.'); }
        catch (RuntimeException) {
            $this->assertSame(0, $this->db->table('ventas')->countAllResults());
            $this->assertSame(0, $this->db->table('detventa')->countAllResults());
            $this->assertNull($this->orden()['idventa_cobro']);
            $this->assertNull($this->db->table('consumos_servicio')->get()->getRow('iddetventa'));
            $this->assertSame(1, $this->db->table('movimientos')->countAllResults());
        }
    }

    private function garantiaVigente(): void
    {
        $fecha = date('Y-m-d', strtotime('-1 month')) . ' 10:00:00';
        $this->db->table('ventas')->insert(['idventa' => 9, 'idcliente' => 3, 'idlocal' => 2, 'fecha' => $fecha, 'total' => 100]);
        $this->db->table('detventa')->insert(['iddetventa' => 91, 'idventa' => 9, 'idproducto' => 1, 'cantidad' => 1, 'nombre_snapshot' => 'Equipo cubierto', 'tipo_snapshot' => 'PRODUCTO', 'controlaserie_snapshot' => 0, 'garantiameses' => 12]);
        $this->db->table('garantias')->insert([
            'idgarantia' => 1, 'iddetventa' => 91, 'idproducto' => 1, 'fechaingreso' => date('Y-m-d H:i:s'), 'estado' => 'RECIBIDO',
            'garantiameses' => 12, 'fechavencimiento' => (new GarantiaWorkflow())->validarVigencia($fecha, 12, date('Y-m-d')),
            'plazo_verificado' => 0, 'producto_snapshot' => 'Equipo cubierto',
        ]);
        $this->db->table('ordenes_servicio')->where('idorden', 1)->update(['created_at' => date('Y-m-d H:i:s')]);
    }

    public function testCobraMaterialesDeGarantiaSinServicioDeCatalogoNiOtraSalida(): void
    {
        $this->garantiaVigente();
        $this->db->table('ordenes_servicio')->where('idorden', 1)->update(['idgarantia' => 1, 'idservicio' => null, 'precio_servicio' => null]);
        $venta = $this->servicio->cobrar(1, 7, ['idapertura' => 1, 'idlinea' => 1, 'idcanal' => 1],
            ['idtipopago' => 1, 'monto' => '20.00', 'montorecibido' => '20.00'], str_repeat('c', 64));
        $this->assertSame(1, $this->db->table('detventa')->where('idventa', $venta)->countAllResults());
        $this->assertSame('0.00', $this->servicio->resumen($this->orden())['saldo']);
        $this->assertNull($this->orden()['idventa']);
        $this->assertSame(1, $this->db->table('movimientos')->countAllResults());
        $this->servicio->validarEntrega($this->orden());
        $this->assertSame($venta, $this->servicio->cobrar(1, 7, [], [], str_repeat('c', 64)));
        $this->assertSame(1, $this->db->table('pagoventa')->countAllResults());
    }

    public function testCobraMaterialesInternosFacturablesSinDuplicarServicio(): void
    {
        $this->db->table('ordenes_servicio')->where('idorden', 1)->update(['interna_autorizada_por' => 7, 'idservicio' => null, 'precio_servicio' => null]);
        $venta = $this->servicio->cobrar(1, 7, ['idapertura' => 1, 'idlinea' => 1, 'idcanal' => 1],
            ['idtipopago' => 1, 'monto' => '20.00', 'montorecibido' => '20.00'], str_repeat('c', 64));
        $this->assertSame(1, $this->db->table('detventa')->where('idventa', $venta)->countAllResults());
        $this->assertSame('0.00', $this->servicio->resumen($this->orden())['saldo']);
        $this->assertSame(1, $this->db->table('movimientos')->countAllResults());
    }

    public function testGarantiaValidaPertenenciaYCobertura(): void
    {
        $this->garantiaVigente();
        $consulta = new ServicioConsultaService($this->db);
        foreach ([['idcliente' => 4], ['idlocal' => 3]] as $otraIdentidad) {
            try { $consulta->garantiaParaOrden(1, $otraIdentidad); $this->fail('No debe aceptar otro cliente/local.'); }
            catch (RuntimeException $e) { $this->assertStringContainsString('pertenece', $e->getMessage()); }
        }
        $this->db->table('garantias')->where('idgarantia', 1)->update(['idproducto' => 999]);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('cubierto');
        $consulta->garantiaParaOrden(1);
    }

    public function testGarantiaRechazaNuevasAtencionesVencidas(): void
    {
        $this->garantiaVigente();
        $this->db->table('ventas')->where('idventa', 9)->update(['fecha' => date('Y-m-d', strtotime('-2 years')) . ' 10:00:00']);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('venció');
        (new ServicioConsultaService($this->db))->garantiaParaOrden(1);
    }

    public function testGarantiaDeComponenteUsaCoberturaIndividualDelCombo(): void
    {
        $this->garantiaVigente();
        $this->db->table('detventa')->where('iddetventa', 91)->update(['tipo_snapshot' => 'COMBO', 'garantiameses' => 0]);
        $this->db->table('venta_combo_componentes')->insert(['idcomponenteventa' => 1, 'iddetventa' => 91, 'idproducto' => 1, 'cantidad' => 1, 'nombre_snapshot' => 'Componente cubierto', 'tipo_snapshot' => 'PRODUCTO', 'controlaserie_snapshot' => 0, 'garantiameses' => 12]);
        $this->db->table('garantias')->where('idgarantia', 1)->update(['idcomponenteventa' => 1]);
        $this->assertSame(1, (new ServicioConsultaService($this->db))->garantiaParaOrden(1)['idgarantia']);
        $this->db->table('venta_combo_componentes')->where('idcomponenteventa', 1)->update(['garantiameses' => 6]);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('cobertura');
        (new ServicioConsultaService($this->db))->garantiaParaOrden(1);
    }

    public function testGarantiaRechazaUnaSerieNoCubierta(): void
    {
        $this->garantiaVigente();
        $this->db->table('series')->insert(['idserie' => 1, 'iddetventa' => 91, 'idproducto' => 1, 'numeroserie' => 'SERIE-CUBIERTA', 'estado' => 'VENDIDO']);
        $this->db->table('garantias')->where('idgarantia', 1)->update(['idserie' => 1]);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('serie');
        (new ServicioConsultaService($this->db))->garantiaParaOrden(1, ['serie' => 'OTRA-SERIE']);
    }

    public function testAtencionAdmitidaEnPlazoNoPierdeCoberturaDuranteLaReparacion(): void
    {
        $this->garantiaVigente();
        $fechaVenta = date('Y-m-d', strtotime('-2 years')) . ' 10:00:00';
        $fechaIngreso = date('Y-m-d', strtotime('-18 months')) . ' 10:00:00';
        $vencimiento = (new GarantiaWorkflow())->validarVigencia($fechaVenta, 12, substr($fechaIngreso, 0, 10));
        $this->db->table('ventas')->where('idventa', 9)->update(['fecha' => $fechaVenta]);
        $this->db->table('garantias')->where('idgarantia', 1)->update(['fechaingreso' => $fechaIngreso, 'fechavencimiento' => $vencimiento]);
        $this->db->table('ordenes_servicio')->where('idorden', 1)->update(['idgarantia' => 1, 'created_at' => $fechaIngreso]);
        $this->db->table('consumos_servicio')->where('idconsumo', 1)->update(['facturable' => 0]);
        $this->servicio->validarEntrega($this->orden());
        $this->assertSame('0.00', $this->servicio->resumen($this->orden())['saldo']);
    }
}
