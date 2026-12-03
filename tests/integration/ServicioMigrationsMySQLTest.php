<?php

use App\Models\TecnicoModel;
use App\Controllers\Admin\ServicioController;
use App\Services\PermissionService;
use CodeIgniter\Config\Factories;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Migration;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\HTTP\IncomingRequest;
use Config\Database;

final class ServicioMigrationsMySQLTest extends CIUnitTestCase
{
    private ?BaseConnection $conexion = null;
    private ?mysqli $servidor = null;
    private ?string $esquema = null;
    private array $nuevas = [];
    private array $conexiones = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->conexiones = Database::getConnections();
        $socket = getenv('SERVICIO_MIGRATION_SOCKET');
        if (!$socket) $this->markTestSkipped('Requiere una instancia MySQL/MariaDB de pruebas aislada por socket.');
        // No admite credenciales/configuración de la aplicación ni un servidor TCP.
        if (!preg_match('~^/tmp/opencode/servicios-mysql-[A-Za-z0-9]+/mysql\.sock$~D', $socket)) {
            throw new RuntimeException('El socket debe pertenecer a una instancia temporal de pruebas.');
        }
        $this->servidor = new mysqli('localhost', 'root', '', '', 3306, $socket);
        $this->esquema = 'test_servicios_' . bin2hex(random_bytes(8));
        $this->servidor->query("CREATE DATABASE `{$this->esquema}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
        $anterior = ini_get('mysqli.default_socket');
        ini_set('mysqli.default_socket', $socket);
        try {
            $this->conexion = Database::connect([
                'hostname' => 'localhost', 'username' => 'root', 'password' => '',
                'database' => $this->esquema, 'DBDriver' => 'MySQLi', 'DBPrefix' => '',
                'charset' => 'utf8mb4', 'DBCollat' => 'utf8mb4_general_ci',
                'strictOn' => true, 'DBDebug' => true,
            ], false);
            $this->conexion->initialize();
            (new ReflectionProperty(Database::class, 'instances'))->setValue(null, array_replace($this->conexiones, ['tests' => $this->conexion]));
        } finally {
            ini_set('mysqli.default_socket', $anterior);
        }
        $this->assertSame($this->esquema, $this->conexion->query('SELECT DATABASE() AS db')->getRow('db'));
        $archivos = glob(APPPATH . 'Database/Migrations/*.php');
        sort($archivos);
        foreach ($archivos as $archivo) {
            require_once $archivo;
            $clases = array_values(array_filter(get_declared_classes(), static fn(string $clase): bool =>
                is_subclass_of($clase, Migration::class) && (new ReflectionClass($clase))->getFileName() === $archivo
            ));
            if (count($clases) !== 1) throw new RuntimeException('No se pudo identificar la migración: ' . basename($archivo));
            $clase = $clases[0];
            $migracion = new $clase(Database::forge($this->conexion));
            if (basename($archivo) >= '2026-11-27-000001_') $this->nuevas[] = $migracion;
            else $migracion->up();
        }
        $this->assertCount(3, $this->nuevas);
    }

    protected function tearDown(): void
    {
        (new ReflectionProperty(Database::class, 'instances'))->setValue(null, $this->conexiones);
        $this->conexion?->close();
        if ($this->servidor && $this->esquema && preg_match('/^test_servicios_[a-f0-9]{16}$/D', $this->esquema)) {
            $this->servidor->query("DROP DATABASE `{$this->esquema}`");
        }
        $this->servidor?->close();
        Factories::reset('models');
        parent::tearDown();
    }

    public function testMigracionesEnVacioYReversionSinDatos(): void
    {
        foreach ($this->nuevas as $migracion) $migracion->up();
        $this->assertTrue($this->conexion->fieldExists('fecha_inicio_real', 'ordenes_servicio'));
        $this->assertTrue($this->conexion->fieldExists('fecha_entrega', 'ordenes_servicio'));
        $this->assertTrue($this->conexion->fieldExists('precio_unitario', 'consumos_servicio'));
        $this->assertTrue($this->conexion->fieldExists('idpersona', 'tecnicos'));
        foreach (array_reverse($this->nuevas) as $migracion) $migracion->down();
        $this->assertFalse($this->columnaExiste('ordenes_servicio', 'idventa_cobro'));
        $this->assertFalse($this->columnaExiste('consumos_servicio', 'facturable'));
        $this->assertFalse($this->columnaExiste('tecnicos', 'idpersona'));
    }

    public function testActualizacionConservaHistoricosYAplicaIntegridadReferencial(): void
    {
        $db = $this->conexion;
        $db->table('personas')->insert(['idpersona' => 1, 'tipopersona' => 'NATURAL', 'tipodoc' => 'DNI', 'numerodoc' => '12345678', 'nombres' => 'Ana', 'apellidos' => 'Técnica']);
        $db->table('personas')->insert(['idpersona' => 2, 'tipopersona' => 'NATURAL', 'tipodoc' => 'CE', 'numerodoc' => '87654321', 'nombres' => 'Otra', 'apellidos' => 'Persona']);
        $db->table('roles')->insert(['idrol' => 1, 'rol' => 'Administrador']);
        $db->table('usuarios')->insert(['idusuario' => 1, 'idpersona' => 1, 'idrol' => 1, 'nombreusuario' => 'prueba', 'claveacceso' => password_hash('solo-pruebas', PASSWORD_DEFAULT)]);
        $db->table('locales')->insert(['idlocal' => 1, 'nombrelocal' => 'Pruebas', 'tipolocal' => 'TIENDA', 'direccion' => 'Solo pruebas']);
        if (!$db->table('lineas')->where('idlinea', 1)->countAllResults()) $db->table('lineas')->insert(['idlinea' => 1, 'prefijo' => 'PR', 'nombre' => 'Pruebas']);
        if (!$db->table('canalesventa')->where('idcanal', 1)->countAllResults()) $db->table('canalesventa')->insert(['idcanal' => 1, 'canal' => 'Pruebas']);
        if (!$db->table('estadoventa')->where('idestado', 1)->countAllResults()) $db->table('estadoventa')->insert(['idestado' => 1, 'estado' => 'Pendiente']);
        $db->table('ventas')->insert(['idventa' => 1, 'idcliente' => 1, 'idlocal' => 1, 'idlinea' => 1, 'idcanal' => 1, 'serie' => 'PR', 'numero' => '1', 'idcajero' => 1, 'idvendedor' => 1, 'idestado' => 1, 'fecha' => '2026-01-01 10:00:00', 'total' => '50.00']);
        $db->table('tecnicos')->insertBatch([
            ['idtecnico' => 1, 'nombres' => 'Ana', 'apellidos' => 'Histórica', 'dni' => '12345678'],
            ['idtecnico' => 2, 'nombres' => 'Sin', 'apellidos' => 'Cuenta', 'dni' => '87654321'],
        ]);
        $db->table('ordenes_servicio')->insert(['idorden' => 1, 'idcliente' => 1, 'idventa' => 1, 'idtecnico' => 1, 'titulo' => 'Histórica', 'descripcion' => 'Falla original', 'estado' => 'EN_PROCESO', 'idusuario_crea' => 1]);
        $db->table('ordenes_servicio')->insert(['idorden' => 2, 'idcliente' => 1, 'titulo' => 'Independiente', 'idusuario_crea' => 1]);
        // Consumo histórico con sus referencias reales, sin inferir precios del catálogo.
        $db->table('categorias')->insert(['idcategoria' => 1, 'categoria' => 'Pruebas']);
        $db->table('unidadesmedida')->insert(['idunidad' => 1, 'unidad' => 'Unidad', 'abreviatura' => 'UND']);
        $db->table('productos')->insert(['idproducto' => 1, 'idcategoria' => 1, 'idunidad' => 1, 'nombre' => 'Material', 'tipo' => 'PRODUCTO', 'precioventa' => '999.00']);
        $db->table('kardex')->insert(['idkardex' => 1, 'idproducto' => 1, 'idlocal' => 1, 'stockactual' => '8.00']);
        $db->table('movimientos')->insert(['idmovimiento' => 1, 'idkardex' => 1, 'tipo' => 'SALIDA', 'cantidad' => '2.00', 'saldo' => '8.00', 'idusuario' => 1]);
        $db->table('consumos_servicio')->insert(['idconsumo' => 1, 'idorden' => 1, 'idkardex' => 1, 'idmovimiento' => 1, 'cantidad' => '2.00', 'token_operacion' => str_repeat('a', 32), 'idusuario' => 1, 'fecha' => '2026-01-01 10:00:00']);
        $antes = $db->table('ordenes_servicio')->where('idorden', 1)->get()->getRowArray();
        foreach ($this->nuevas as $migracion) $migracion->up();
        $despues = $db->table('ordenes_servicio')->where('idorden', 1)->get()->getRowArray();
        foreach ($antes as $campo => $valor) $this->assertSame($valor, $despues[$campo], $campo);
        $this->assertSame('1', $despues['idlocal']);
        $this->assertNull($despues['precio_servicio']);
        $this->assertNull($despues['fecha_inicio_real']);
        $this->assertNull($db->table('ordenes_servicio')->where('idorden', 2)->get()->getRow('idlocal'));
        $consumo = $db->table('consumos_servicio')->get()->getRowArray();
        $this->assertEquals(0, $consumo['facturable']);
        $this->assertNull($consumo['precio_unitario']);
        $this->assertNull($consumo['costo_unitario']);
        $this->assertEquals(8, $db->table('kardex')->get()->getRow('stockactual'));
        $this->assertSame(1, $db->table('movimientos')->countAllResults());
        $this->assertEquals(1, $db->table('tecnicos')->where('idtecnico', 1)->get()->getRow('idpersona'));
        $this->assertNull($db->table('tecnicos')->where('idtecnico', 2)->get()->getRow('idpersona'));
        $this->assertTrue($db->table('ordenes_servicio')->where('idorden', 1)->update(['estado' => 'ENTREGADO']));
        $this->rechazaSql("UPDATE tecnicos SET idpersona = 1 WHERE idtecnico = 2");
        $this->rechazaSql("UPDATE tecnicos SET idpersona = 999 WHERE idtecnico = 2");
        $this->rechazaSql("UPDATE ordenes_servicio SET idventa_cobro = 999 WHERE idorden = 1");
        $db->table('ordenes_servicio')->where('idorden', 1)->update(['idventa_cobro' => 1]);
        $this->rechazaSql("UPDATE ordenes_servicio SET idventa_cobro = 1 WHERE idorden = 2");
        $this->rechazaSql("UPDATE consumos_servicio SET iddetventa = 999 WHERE idconsumo = 1");
        foreach ([$this->nuevas[0], $this->nuevas[2]] as $migracion) {
            try { $migracion->down(); $this->fail('Debe preservar datos vinculados.'); }
            catch (RuntimeException $e) { $this->assertNotSame('', $e->getMessage()); }
        }
        // Las nuevas altas se vinculan por el mismo camino, sin un segundo vínculo a usuarios.
        $modelo = new TecnicoModel($db);
        $id = $modelo->insert(['nombres' => 'Nueva', 'apellidos' => 'Técnica', 'dni' => '11112222', 'estado' => 'ACTIVO'], true);
        $this->assertGreaterThan(0, $id);
        $this->assertNull($modelo->find($id)['idpersona']);
        $db->table('personas')->insert(['tipopersona' => 'NATURAL', 'tipodoc' => 'DNI', 'numerodoc' => '11112222', 'nombres' => 'Nueva', 'apellidos' => 'Técnica']);
        $this->assertTrue($modelo->update($id, ['idtecnico' => $id, 'dni' => '11112222']), json_encode($modelo->errors()));
        $this->assertNotNull($modelo->find($id)['idpersona']);
        $this->assertFalse($db->fieldExists('idusuario', 'tecnicos'));
        $this->comprobarOperacionesAsignadas();
    }

    private function comprobarOperacionesAsignadas(): void
    {
        $db = $this->conexion;
        $db->table('roles')->insert(['idrol' => 2, 'rol' => 'Operador']);
        $db->table('usuarios')->insert(['idusuario' => 2, 'idpersona' => 1, 'idrol' => 2, 'nombreusuario' => 'tecnica', 'claveacceso' => password_hash('solo-pruebas', PASSWORD_DEFAULT)]);
        $db->query('INSERT INTO rol_permiso (idrol, idpermiso) SELECT 2, idpermiso FROM permisos');
        $db->table('usuario_local')->insert(['idusuario' => 2, 'idlocal' => 1]);
        $db->table('ordenes_servicio')->where('idorden', 2)->update(['idlocal' => 1, 'idtecnico' => 2, 'estado' => 'EN_PROCESO']);
        $permisos = new PermissionService($db);
        $this->assertSame(1, $permisos->serviceTechnicianScope(2));
        $this->assertFalse($permisos->canAccessService(2, $db->table('ordenes_servicio')->where('idorden', 2)->get()->getRowArray()));
        $this->assertSame(1, $db->table('tecnicos')->where('idpersona', 1)->countAllResults());
        $sesion = session()->get();
        session()->set(['idusuario' => 2, 'rol' => 'Operador']);
        helper('url');
        try {
            $post = ['estado' => 'CANCELADO', 'observacion' => 'Intento de cancelar orden ajena'];
            $request = $this->getMockBuilder(IncomingRequest::class)->disableOriginalConstructor()->onlyMethods(['getPost'])->getMock();
            $request->method('getPost')->willReturnCallback(static fn($clave = null) => $clave === null ? $post : ($post[$clave] ?? null));
            $controller = new ServicioController();
            $controller->initController($request, service('response'), service('logger'));
            $controller->cambiarEstado(2);
            $this->assertSame('EN_PROCESO', $db->table('ordenes_servicio')->where('idorden', 2)->get()->getRow('estado'));
            $this->assertStringContainsString('acceso', session()->getFlashdata('error'));
            // No basta con validar la orden actual: el técnico destino también debe estar autorizado.
            $db->table('ordenes_servicio')->where('idorden', 1)->update(['estado' => 'PROGRAMADO']);
            $post = ['idtecnico' => 2, 'fecha_inicio' => date('Y-m-d\TH:i', strtotime('+1 day')), 'fecha_fin' => date('Y-m-d\TH:i', strtotime('+1 day +1 hour'))];
            $request = $this->getMockBuilder(IncomingRequest::class)->disableOriginalConstructor()->onlyMethods(['getPost'])->getMock();
            $request->method('getPost')->willReturnCallback(static fn($clave = null) => $clave === null ? $post : ($post[$clave] ?? null));
            $controller->initController($request, service('response'), service('logger'));
            $controller->reprogramar(1);
            $this->assertEquals(1, $db->table('ordenes_servicio')->where('idorden', 1)->get()->getRow('idtecnico'));
            $this->assertStringContainsString('propia identidad', session()->getFlashdata('error'));
        } finally {
            foreach (array_diff(array_keys(session()->get()), array_keys($sesion)) as $clave) session()->remove($clave);
            session()->set($sesion);
        }
    }

    private function rechazaSql(string $sql): void
    {
        try { $this->conexion->query($sql); $this->fail('La BD debe rechazar una referencia inválida o duplicada.'); }
        catch (\CodeIgniter\Database\Exceptions\DatabaseException $e) { $this->assertNotSame('', $e->getMessage()); }
    }

    private function columnaExiste(string $tabla, string $columna): bool
    {
        return $this->conexion->table('information_schema.COLUMNS')
            ->where('TABLE_SCHEMA', $this->esquema)->where('TABLE_NAME', $tabla)->where('COLUMN_NAME', $columna)
            ->countAllResults() > 0;
    }
}
