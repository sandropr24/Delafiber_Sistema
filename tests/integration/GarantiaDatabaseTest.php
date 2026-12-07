<?php

use App\Services\GarantiaConsultaService;
use App\Services\GarantiaService;
use CodeIgniter\Config\Factories;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

final class GarantiaDatabaseTest extends CIUnitTestCase
{
    protected $db = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (!extension_loaded('sqlite3')) $this->markTestSkipped('Se requiere SQLite3 para las garantías en SQL aislado.');
        $this->db = Database::connect(['database' => ':memory:', 'DBDriver' => 'SQLite3', 'DBPrefix' => '', 'foreignKeys' => true], false);
        foreach ([
            'CREATE TABLE roles (idrol INTEGER PRIMARY KEY, rol TEXT)',
            'CREATE TABLE usuarios (idusuario INTEGER PRIMARY KEY, idrol INTEGER REFERENCES roles(idrol), idpersona INTEGER, estado INTEGER, nombreusuario TEXT)',
            'CREATE TABLE personas (idpersona INTEGER PRIMARY KEY, numerodoc TEXT, razonsocial TEXT, nombres TEXT, apellidos TEXT, estado INTEGER DEFAULT 1)',
            'CREATE TABLE tecnicos (idtecnico INTEGER PRIMARY KEY, idpersona INTEGER UNIQUE, estado TEXT)',
            'CREATE TABLE permisos (idpermiso INTEGER PRIMARY KEY, clave TEXT)',
            'CREATE TABLE rol_permiso (idrol INTEGER, idpermiso INTEGER)',
            'CREATE TABLE usuario_local (idusuario INTEGER, idlocal INTEGER)',
            'CREATE TABLE productos (idproducto INTEGER PRIMARY KEY, nombre TEXT, tipo TEXT, controlaserie INTEGER, garantiameses INTEGER)',
            'CREATE TABLE ventas (idventa INTEGER PRIMARY KEY, idcliente INTEGER REFERENCES personas(idpersona), idlocal INTEGER DEFAULT 1, fecha TEXT, fechaanulacion TEXT, serie TEXT, numero TEXT)',
            'CREATE TABLE detventa (iddetventa INTEGER PRIMARY KEY, idventa INTEGER REFERENCES ventas(idventa), idproducto INTEGER REFERENCES productos(idproducto), cantidad DECIMAL, garantiameses INTEGER, nombre_snapshot TEXT, tipo_snapshot TEXT, controlaserie_snapshot INTEGER)',
            'CREATE TABLE venta_combo_componentes (idcomponenteventa INTEGER PRIMARY KEY, iddetventa INTEGER REFERENCES detventa(iddetventa), idproducto INTEGER REFERENCES productos(idproducto), cantidad DECIMAL, garantiameses INTEGER, nombre_snapshot TEXT, tipo_snapshot TEXT, controlaserie_snapshot INTEGER)',
            'CREATE TABLE series (idserie INTEGER PRIMARY KEY, iddetventa INTEGER REFERENCES detventa(iddetventa), idproducto INTEGER REFERENCES productos(idproducto), numeroserie TEXT, estado TEXT)',
            'CREATE TABLE entregas (identrega INTEGER PRIMARY KEY, idventa INTEGER REFERENCES ventas(idventa), estado TEXT)',
            'CREATE TABLE proveedores (idproveedor INTEGER PRIMARY KEY, razonsocial TEXT)',
            "CREATE TABLE garantias (idgarantia INTEGER PRIMARY KEY AUTOINCREMENT, iddetventa INTEGER REFERENCES detventa(iddetventa), idproducto INTEGER REFERENCES productos(idproducto), idcomponenteventa INTEGER REFERENCES venta_combo_componentes(idcomponenteventa), idserie INTEGER REFERENCES series(idserie), producto_snapshot TEXT, serie_snapshot TEXT, fechaingreso TEXT NOT NULL, falla TEXT NOT NULL, estado TEXT, idproveedor INTEGER REFERENCES proveedores(idproveedor), idusuario INTEGER REFERENCES usuarios(idusuario), observacion TEXT, garantiameses INTEGER, fechavencimiento TEXT, plazo_verificado INTEGER, request_token TEXT UNIQUE)",
            'CREATE TABLE garantia_historial (idhistorial INTEGER PRIMARY KEY AUTOINCREMENT, idgarantia INTEGER REFERENCES garantias(idgarantia), estado TEXT, fecha TEXT NOT NULL, observacion TEXT, idusuario INTEGER REFERENCES usuarios(idusuario), idproveedor INTEGER REFERENCES proveedores(idproveedor))',
            'CREATE TABLE ordenes_servicio (idorden INTEGER PRIMARY KEY AUTOINCREMENT, idgarantia INTEGER REFERENCES garantias(idgarantia), idcliente INTEGER, idlocal INTEGER, idventa INTEGER, idservicio INTEGER, precio_servicio NUMERIC, idtecnico INTEGER, cantidad_servicio NUMERIC, unidad_servicio_snapshot TEXT, titulo TEXT, descripcion TEXT, equipo TEXT, serie TEXT, estado TEXT, idusuario_crea INTEGER, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE historial_orden_servicio (idhistorial INTEGER PRIMARY KEY AUTOINCREMENT, idorden INTEGER REFERENCES ordenes_servicio(idorden), tipoevento TEXT, estado_anterior TEXT, estado_nuevo TEXT, observacion TEXT, idusuario INTEGER, fecha TEXT)',
            'CREATE TABLE notificaciones (idnotificacion INTEGER PRIMARY KEY AUTOINCREMENT, idusuario INTEGER, idtransferencia INTEGER, tipo TEXT, titulo TEXT, mensaje TEXT, url TEXT, leida INTEGER, created_at TEXT, fecha_lectura TEXT, clave_evento CHAR(64))',
            'CREATE UNIQUE INDEX uq_notificaciones_usuario_evento ON notificaciones (idusuario, clave_evento)',
        ] as $sql) $this->db->query($sql);
        $this->db->table('roles')->insertBatch([['idrol' => 1, 'rol' => 'Administrador'], ['idrol' => 2, 'rol' => 'Vendedor'], ['idrol' => 3, 'rol' => 'Operador']]);
        $this->db->table('usuarios')->insertBatch([['idusuario' => 7, 'idrol' => 1, 'estado' => 1, 'nombreusuario' => 'Admin'], ['idusuario' => 8, 'idrol' => 2, 'estado' => 1, 'nombreusuario' => 'Vendedor']]);
        $this->db->table('personas')->insert(['idpersona' => 1, 'numerodoc' => '12345678', 'nombres' => 'Cliente', 'apellidos' => 'Prueba']);
        $this->db->table('productos')->insertBatch([
            ['idproducto' => 30, 'nombre' => 'Cámara catálogo nuevo', 'tipo' => 'PRODUCTO', 'controlaserie' => 1, 'garantiameses' => 99],
            ['idproducto' => 31, 'nombre' => 'Combo', 'tipo' => 'COMBO', 'controlaserie' => 0, 'garantiameses' => 1],
            ['idproducto' => 32, 'nombre' => 'Instalación', 'tipo' => 'SERVICIO', 'controlaserie' => 0, 'garantiameses' => 0],
        ]);
        $this->db->table('ventas')->insert(['idventa' => 10, 'idcliente' => 1, 'fecha' => date('Y-m-d') . ' 10:00:00', 'serie' => 'NV01', 'numero' => '00000001']);
        $this->db->table('detventa')->insertBatch([
            ['iddetventa' => 20, 'idventa' => 10, 'idproducto' => 30, 'cantidad' => 1, 'garantiameses' => 12, 'nombre_snapshot' => 'Cámara original', 'tipo_snapshot' => 'PRODUCTO', 'controlaserie_snapshot' => 1],
            ['iddetventa' => 21, 'idventa' => 10, 'idproducto' => 31, 'cantidad' => 1, 'garantiameses' => 1, 'nombre_snapshot' => 'Kit original', 'tipo_snapshot' => 'COMBO', 'controlaserie_snapshot' => 0],
        ]);
        $this->db->table('venta_combo_componentes')->insertBatch([
            ['idcomponenteventa' => 55, 'iddetventa' => 21, 'idproducto' => 30, 'cantidad' => 1, 'garantiameses' => 6, 'nombre_snapshot' => 'Cámara del kit', 'tipo_snapshot' => 'PRODUCTO', 'controlaserie_snapshot' => 1],
            ['idcomponenteventa' => 56, 'iddetventa' => 21, 'idproducto' => 32, 'cantidad' => 1, 'garantiameses' => 0, 'nombre_snapshot' => 'Instalación', 'tipo_snapshot' => 'SERVICIO', 'controlaserie_snapshot' => 0],
        ]);
        $this->db->table('series')->insertBatch([
            ['idserie' => 40, 'iddetventa' => 20, 'idproducto' => 30, 'numeroserie' => 'DIRECTA-001', 'estado' => 'VENDIDO'],
            ['idserie' => 41, 'iddetventa' => 21, 'idproducto' => 30, 'numeroserie' => 'COMBO-001', 'estado' => 'VENDIDO'],
        ]);
        $this->db->table('entregas')->insert(['identrega' => 1, 'idventa' => 10, 'estado' => 'ENTREGADO']);
        $this->db->table('proveedores')->insert(['idproveedor' => 11, 'razonsocial' => 'Proveedor original']);
        $this->db->table('permisos')->insertBatch([['idpermiso' => 1, 'clave' => 'servicios.ver'], ['idpermiso' => 2, 'clave' => 'servicios.gestionar']]);
        $this->db->table('rol_permiso')->insertBatch([
            ['idrol' => 1, 'idpermiso' => 1], ['idrol' => 1, 'idpermiso' => 2],
            ['idrol' => 3, 'idpermiso' => 1], ['idrol' => 3, 'idpermiso' => 2],
        ]);
        $this->db->table('usuario_local')->insert(['idusuario' => 7, 'idlocal' => 1]);
    }

    protected function tearDown(): void
    {
        $this->db?->close();
        parent::tearDown();
    }

    private function datos(): array
    {
        return ['iddetventa' => 21, 'idcomponenteventa' => 55, 'idserie' => 41, 'request_token' => str_repeat('a', 64), 'falla' => 'No enciende el equipo.'];
    }

    public function testBusquedaPorDniSerieYComprobanteNoMezclaSeriesNiServicios(): void
    {
        $c = new GarantiaConsultaService($this->db);
        $this->assertCount(2, $c->buscarVentas('12345678'));
        $this->assertCount(2, $c->buscarVentas('NV01-00000001'));
        $filas = $c->buscarVentas('COMBO-001');
        $this->assertCount(1, $filas);
        $this->assertSame('Cámara del kit', $filas[0]['producto']);
        $this->assertEquals(6, $filas[0]['garantiameses']);
        $this->assertEquals(55, $filas[0]['idcomponenteventa']);
        $this->assertCount(0, $c->buscarVentas("' OR 1=1 --"));
        $this->assertNull($c->articulo(20, 55));
    }

    public function testHistoricosDesconocidosNoUsanGarantiaDelCatalogo(): void
    {
        $this->db->table('venta_combo_componentes')->where('idcomponenteventa', 55)->update(['garantiameses' => null]);
        $fila = (new GarantiaConsultaService($this->db))->buscarVentas('COMBO-001')[0];
        $this->assertNull($fila['garantiameses']);
        $this->assertStringContainsString('verificación', $fila['aviso']);
    }

    public function testSeguimientoRealPreservaSnapshotsYPermiteConsultarElHistorial(): void
    {
        $s = new GarantiaService($this->db);
        $id = $s->registrar($this->datos(), 7);
        $this->assertSame($id, $s->registrar($this->datos(), 7));
        $s->cambiarEstado($id, 'RECIBIDO', 'ENVIADO_PROVEEDOR', 'Se envía al proveedor original.', 11, 7);
        $s->cambiarEstado($id, 'ENVIADO_PROVEEDOR', 'REEMPLAZADO', 'Reemplazo documentado serie NUEVA-01.', null, 7);
        $s->cambiarEstado($id, 'REEMPLAZADO', 'ENTREGADO_CLIENTE', 'Cliente recibe conforme.', null, 7);
        $c = new GarantiaConsultaService($this->db);
        $caso = $c->obtener($id);
        $this->assertSame('Cámara del kit', $caso['producto']);
        $this->assertEquals(6, $caso['garantiameses']);
        $this->assertSame('COMBO-001', $caso['numeroserie']);
        $this->assertSame('ENTREGADO_CLIENTE', $caso['estado']);
        $this->assertCount(4, $c->historial($id));
        $this->assertSame(1, $c->listar('COMBO-001', 'ENTREGADO_CLIENTE', 1)['total']);
        $this->assertSame('VENDIDO', $this->db->table('series')->where('idserie', 41)->get()->getRow('estado'));
        $this->assertSame(1, $this->db->table('notificaciones')->where('tipo', 'GARANTIA_RECIBIDA')->countAllResults());
    }

    public function testDosFormulariosDistintosNoAbrenDosCasosParaLaMismaSerie(): void
    {
        $s = new GarantiaService($this->db);
        $s->registrar($this->datos(), 7);
        $datos = $this->datos();
        $datos['request_token'] = str_repeat('b', 64);
        try { $s->registrar($datos, 7); $this->fail('Debía rechazarse.'); }
        catch (InvalidArgumentException) {
            $this->assertSame(1, $this->db->table('garantias')->countAllResults());
            $this->assertSame(1, $this->db->table('garantia_historial')->countAllResults());
        }
    }

    public function testSqlFallidoRevierteCasoYEvento(): void
    {
        $this->db->query("CREATE TRIGGER fallar_evento BEFORE INSERT ON garantia_historial BEGIN SELECT RAISE(ABORT, 'Fallo de prueba'); END");
        try { (new GarantiaService($this->db))->registrar($this->datos(), 7); $this->fail('Debía fallar.'); }
        catch (Throwable $e) {
            $this->assertNotInstanceOf(PHPUnit\Framework\AssertionFailedError::class, $e);
            $this->assertSame(0, $this->db->table('garantias')->countAllResults());
            $this->assertSame(0, $this->db->table('garantia_historial')->countAllResults());
        }
    }

    public function testSoloAprobacionExplicitaCreaUnaOrdenYLosReintentosNoDuplican(): void
    {
        $s = new GarantiaService($this->db);
        $garantia = $s->registrar($this->datos(), 7);
        $this->assertSame(0, $this->db->table('ordenes_servicio')->countAllResults());
        $orden = $s->aprobarTrabajoTecnico($garantia, 7, 'Se aprueba reparar la cámara del combo.');
        $this->assertSame($orden, $s->aprobarTrabajoTecnico($garantia, 7, 'Reintento del formulario de aprobación.'));
        $fila = $this->db->table('ordenes_servicio')->where('idorden', $orden)->get()->getRowArray();
        $this->assertEquals($garantia, $fila['idgarantia']);
        $this->assertEquals(1, $fila['idcliente']);
        $this->assertEquals(1, $fila['idlocal']);
        $this->assertNull($fila['idventa']);
        $this->assertNull($fila['precio_servicio']);
        $this->assertSame('COMBO-001', $fila['serie']);
        $this->assertSame('PENDIENTE', $fila['estado']);
        $this->assertSame(1, $this->db->table('ordenes_servicio')->countAllResults());
        $this->assertSame(1, $this->db->table('historial_orden_servicio')->countAllResults());
        $this->assertSame(2, $this->db->table('garantia_historial')->countAllResults());
        $this->assertSame('RECIBIDO', $this->db->table('garantias')->where('idgarantia', $garantia)->get()->getRow('estado'));
        $this->assertSame('VENDIDO', $this->db->table('series')->where('idserie', 41)->get()->getRow('estado'));
        $this->assertSame(1, $this->db->table('ventas')->countAllResults());
        $this->assertFalse($this->db->tableExists('movimientos'));
        $this->assertFalse($this->db->tableExists('pagoventa'));
        $this->db->table('ordenes_servicio')->where('idorden', $orden)->update(['estado' => 'CANCELADO']);
        $this->assertSame($orden, $s->aprobarTrabajoTecnico($garantia, 7, 'Reabrir enlace histórico sin duplicar.'));
        $this->assertSame('CANCELADO', $this->db->table('ordenes_servicio')->where('idorden', $orden)->get()->getRow('estado'));
        $this->assertSame(1, $this->db->table('ordenes_servicio')->countAllResults());
    }

    public function testGarantiaCerradaNoAbreNuevoTrabajo(): void
    {
        $s = new GarantiaService($this->db);
        $id = $s->registrar($this->datos(), 7);
        $this->db->table('garantias')->where('idgarantia', $id)->update(['estado' => 'ENTREGADO_CLIENTE']);
        try { $s->aprobarTrabajoTecnico($id, 7, 'Solicitud de trabajo sobre caso cerrado.'); $this->fail('No debe crear otra atención.'); }
        catch (InvalidArgumentException $e) { $this->assertStringContainsString('cerrada', $e->getMessage()); }
        $this->assertSame(0, $this->db->table('ordenes_servicio')->countAllResults());
    }

    public function testAprobacionExigePermisosDeAmbosModulosYLocal(): void
    {
        $s = new GarantiaService($this->db);
        $id = $s->registrar($this->datos(), 7);
        try { $s->aprobarTrabajoTecnico($id, 8, 'Intento de vendedor.'); $this->fail('No puede aprobar garantías.'); }
        catch (InvalidArgumentException $e) { $this->assertStringContainsString('permiso', $e->getMessage()); }
        $this->db->table('rol_permiso')->where('idrol', 1)->where('idpermiso', 2)->delete();
        try { $s->aprobarTrabajoTecnico($id, 7, 'Sin permiso de servicios.'); $this->fail('Debe exigir gestión técnica.'); }
        catch (InvalidArgumentException $e) { $this->assertStringContainsString('permisos', $e->getMessage()); }
        $this->db->table('rol_permiso')->insert(['idrol' => 1, 'idpermiso' => 2]);
        $this->db->table('usuario_local')->where('idusuario', 7)->delete();
        try { $s->aprobarTrabajoTecnico($id, 7, 'Sin acceso al local.'); $this->fail('Debe exigir el local.'); }
        catch (RuntimeException $e) { $this->assertStringContainsString('local', $e->getMessage()); }
        $this->assertSame(0, $this->db->table('ordenes_servicio')->countAllResults());
    }

    public function testFalloEnAuditoriaRevierteOrdenYAprobacion(): void
    {
        $s = new GarantiaService($this->db);
        $id = $s->registrar($this->datos(), 7);
        $this->db->query("CREATE TRIGGER fallo_aprobacion BEFORE INSERT ON garantia_historial BEGIN SELECT RAISE(ABORT, 'Fallo de auditoría'); END");
        try { $s->aprobarTrabajoTecnico($id, 7, 'Trabajo aprobado para prueba.'); $this->fail('Debe revertir la aprobación.'); }
        catch (RuntimeException) {
            $this->assertSame(0, $this->db->table('ordenes_servicio')->countAllResults());
            $this->assertSame(0, $this->db->table('historial_orden_servicio')->countAllResults());
            $this->assertSame(1, $this->db->table('garantia_historial')->countAllResults());
        }
    }

    public function testOperadorSoloGeneraOrdenAsignadaASuIdentidad(): void
    {
        $s = new GarantiaService($this->db);
        $id = $s->registrar($this->datos(), 7);
        foreach ([9, 10] as $usuario) {
            $this->db->table('personas')->insert(['idpersona' => $usuario, 'estado' => 1]);
            $this->db->table('usuarios')->insert(['idusuario' => $usuario, 'idpersona' => $usuario, 'idrol' => 3, 'estado' => 1, 'nombreusuario' => 'Operador' . $usuario]);
            $this->db->table('tecnicos')->insert(['idtecnico' => $usuario, 'idpersona' => $usuario, 'estado' => 'ACTIVO']);
            $this->db->table('usuario_local')->insert(['idusuario' => $usuario, 'idlocal' => 1]);
        }
        $orden = $s->aprobarTrabajoTecnico($id, 9, 'Reparación asignada a mi identidad.');
        $this->assertEquals(9, $this->db->table('ordenes_servicio')->where('idorden', $orden)->get()->getRow('idtecnico'));
        try { $s->aprobarTrabajoTecnico($id, 10, 'Intento de tomar una orden ajena.'); $this->fail('No puede acceder a orden ajena.'); }
        catch (InvalidArgumentException $e) { $this->assertStringContainsString('acceso', $e->getMessage()); }
        $this->assertSame(1, $this->db->table('ordenes_servicio')->countAllResults());
    }

    public function testAprobacionNoSustituyeElSeguimientoDeGarantia(): void
    {
        $s = new GarantiaService($this->db);
        $id = $s->registrar($this->datos(), 7);
        $s->cambiarEstado($id, 'RECIBIDO', 'ENVIADO_PROVEEDOR', 'Equipo enviado para revisión.', 11, 7);
        $orden = $s->aprobarTrabajoTecnico($id, 7, 'Se aprueba el trabajo técnico requerido.');
        $caso = $this->db->table('garantias')->where('idgarantia', $id)->get()->getRowArray();
        $this->assertSame('ENVIADO_PROVEEDOR', $caso['estado']);
        $this->assertEquals(11, $caso['idproveedor']);
        $this->assertEquals($id, $this->db->table('ordenes_servicio')->where('idorden', $orden)->get()->getRow('idgarantia'));
    }

    public function testDetalleYAprobacionHttpReutilizanLaOrdenVinculada(): void
    {
        helper('url');
        $id = (new GarantiaService($this->db))->registrar($this->datos(), 7);
        $conexiones = Database::getConnections();
        $sesion = session()->get();
        (new ReflectionProperty(Database::class, 'instances'))->setValue(null, ['tests' => $this->db]);
        Factories::reset('models');
        session()->set(['idusuario' => 7, 'rol' => 'Administrador']);
        try {
            $request = $this->getMockBuilder(IncomingRequest::class)->disableOriginalConstructor()->onlyMethods(['getPost'])->getMock();
            $post = ['aprobar_trabajo' => '1', 'observacion_trabajo' => 'Autorizada reparación técnica del equipo.'];
            $request->method('getPost')->willReturnCallback(static fn($clave = null) => $clave === null ? $post : ($post[$clave] ?? null));
            $garantias = new \App\Controllers\Admin\GarantiaController();
            $garantias->initController($request, service('response'), service('logger'));
            $html = $garantias->detalles($id);
            $this->assertStringContainsString('admin/garantias/aprobar-trabajo-tecnico/' . $id, $html);
            $servicios = new \App\Controllers\Admin\ServicioController();
            $servicios->initController($request, service('response'), service('logger'));
            $respuesta = $servicios->desdeGarantia($id);
            $orden = (int) $this->db->table('ordenes_servicio')->get()->getRow('idorden');
            $this->assertGreaterThan(0, $orden);
            $this->assertSame(base_url('admin/servicios/detalles/' . $orden), $respuesta->getHeaderLine('Location'));
            $html = $garantias->detalles($id);
            $this->assertStringContainsString('admin/servicios/detalles/' . $orden, $html);
            $this->assertStringNotContainsString('admin/garantias/aprobar-trabajo-tecnico/' . $id, $html);
            $this->assertSame($respuesta->getHeaderLine('Location'), $servicios->desdeGarantia($id)->getHeaderLine('Location'));
            $this->assertSame(1, $this->db->table('ordenes_servicio')->countAllResults());
        } finally {
            Factories::reset('models');
            (new ReflectionProperty(Database::class, 'instances'))->setValue(null, $conexiones);
            foreach (array_diff(array_keys(session()->get()), array_keys($sesion)) as $clave) session()->remove($clave);
            session()->set($sesion);
        }
    }
}
