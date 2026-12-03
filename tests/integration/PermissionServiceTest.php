<?php

use App\Services\PermissionService;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

final class PermissionServiceTest extends CIUnitTestCase
{
    private PermissionService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db = Database::connect([
            'database' => ':memory:',
            'DBDriver' => 'SQLite3',
            'DBPrefix' => '',
            'foreignKeys' => true,
        ], false);
        $this->service = new PermissionService($this->db);
    }

    protected function tearDown(): void
    {
        $this->db->close();
        parent::tearDown();
    }

    public function testDeniegaAccesoSiFaltanLasTablasDeSeguridad(): void
    {
        $this->assertFalse($this->service->can(1, 'servicios.ver'));
        $this->assertFalse($this->service->canUseLocation(1, 1));
    }

    public function testRespetaPermisosYLocalesAsignados(): void
    {
        $this->db->query('CREATE TABLE usuarios (idusuario INTEGER PRIMARY KEY, idrol INTEGER, estado INTEGER)');
        $this->db->query('CREATE TABLE permisos (idpermiso INTEGER PRIMARY KEY, clave TEXT)');
        $this->db->query('CREATE TABLE rol_permiso (idrol INTEGER, idpermiso INTEGER)');
        $this->db->query('CREATE TABLE usuario_local (idusuario INTEGER, idlocal INTEGER)');
        $this->db->query('CREATE TABLE roles (idrol INTEGER PRIMARY KEY, rol TEXT)');
        $this->db->table('roles')->insert(['idrol' => 2, 'rol' => 'Administrador']);
        $this->db->table('usuarios')->insert(['idusuario' => 1, 'idrol' => 2, 'estado' => 1]);
        $this->db->table('permisos')->insert(['idpermiso' => 1, 'clave' => 'servicios.ver']);
        $this->db->table('rol_permiso')->insert(['idrol' => 2, 'idpermiso' => 1]);
        $this->db->table('usuario_local')->insert(['idusuario' => 1, 'idlocal' => 3]);

        $this->assertTrue($this->service->can(1, 'servicios.ver'));
        $this->assertFalse($this->service->can(1, 'servicios.gestionar'));
        $this->assertTrue($this->service->canUseLocation(1, 3));
        $this->assertFalse($this->service->canUseLocation(1, 4));
        $this->assertTrue($this->service->canAccessService(1, ['idlocal' => 3]));
        $this->assertFalse($this->service->canAccessService(1, ['idlocal' => 4, 'idusuario_crea' => 1]));
        $this->assertTrue($this->service->canAccessService(1, ['idlocal' => null, 'idusuario_crea' => 1]));
        $this->assertFalse($this->service->canAccessService(1, ['idlocal' => null, 'idusuario_crea' => 2]));
    }

    public function testUsuarioInactivoNoConservaPermisos(): void
    {
        $this->db->query('CREATE TABLE usuarios (idusuario INTEGER PRIMARY KEY, idrol INTEGER, estado INTEGER)');
        $this->db->query('CREATE TABLE permisos (idpermiso INTEGER PRIMARY KEY, clave TEXT)');
        $this->db->query('CREATE TABLE rol_permiso (idrol INTEGER, idpermiso INTEGER)');
        $this->db->table('usuarios')->insert(['idusuario' => 1, 'idrol' => 2, 'estado' => 0]);
        $this->db->table('permisos')->insert(['idpermiso' => 1, 'clave' => 'servicios.ver']);
        $this->db->table('rol_permiso')->insert(['idrol' => 2, 'idpermiso' => 1]);

        $this->assertFalse($this->service->can(1, 'servicios.ver'));
    }

    public function testAutorizacionInternaUsaRolVigenteEnBaseDeDatos(): void
    {
        $this->db->query('CREATE TABLE usuarios (idusuario INTEGER PRIMARY KEY, idrol INTEGER, estado INTEGER)');
        $this->db->query('CREATE TABLE roles (idrol INTEGER PRIMARY KEY, rol TEXT)');
        $this->db->query('CREATE TABLE permisos (idpermiso INTEGER PRIMARY KEY, clave TEXT)');
        $this->db->query('CREATE TABLE rol_permiso (idrol INTEGER, idpermiso INTEGER)');
        $this->db->table('roles')->insert(['idrol' => 1, 'rol' => 'Administrador']);
        $this->db->table('usuarios')->insert(['idusuario' => 1, 'idrol' => 1, 'estado' => 1]);
        $this->db->table('permisos')->insert(['idpermiso' => 1, 'clave' => 'servicios.gestionar']);
        $this->db->table('rol_permiso')->insert(['idrol' => 1, 'idpermiso' => 1]);
        $this->assertTrue($this->service->canAuthorizeInternalService(1));
        $this->db->table('roles')->where('idrol', 1)->update(['rol' => 'Operador']);
        $this->assertFalse($this->service->canAuthorizeInternalService(1));
    }

    public function testTecnicoSoloAccedeAOrdenesPropiasSinSustituirPermisosNiLocal(): void
    {
        foreach ([
            'CREATE TABLE roles (idrol INTEGER PRIMARY KEY, rol TEXT)',
            'CREATE TABLE personas (idpersona INTEGER PRIMARY KEY, estado INTEGER)',
            'CREATE TABLE usuarios (idusuario INTEGER PRIMARY KEY, idrol INTEGER, idpersona INTEGER, estado INTEGER)',
            'CREATE TABLE tecnicos (idtecnico INTEGER PRIMARY KEY, idpersona INTEGER UNIQUE REFERENCES personas(idpersona), estado TEXT)',
            'CREATE TABLE permisos (idpermiso INTEGER PRIMARY KEY, clave TEXT)',
            'CREATE TABLE rol_permiso (idrol INTEGER, idpermiso INTEGER)',
            'CREATE TABLE usuario_local (idusuario INTEGER, idlocal INTEGER)',
        ] as $sql) $this->db->query($sql);
        $this->db->table('roles')->insert(['idrol' => 2, 'rol' => 'Operador']);
        $this->db->table('personas')->insert(['idpersona' => 10, 'estado' => 1]);
        $this->db->table('usuarios')->insert(['idusuario' => 1, 'idrol' => 2, 'idpersona' => 10, 'estado' => 1]);
        $this->db->table('tecnicos')->insert(['idtecnico' => 3, 'idpersona' => 10, 'estado' => 'ACTIVO']);
        $this->db->table('permisos')->insert(['idpermiso' => 1, 'clave' => 'servicios.ver']);
        $this->db->table('rol_permiso')->insert(['idrol' => 2, 'idpermiso' => 1]);
        $this->db->table('usuario_local')->insert(['idusuario' => 1, 'idlocal' => 7]);
        $this->assertTrue($this->service->canAccessService(1, ['idlocal' => 7, 'idtecnico' => 3]));
        $this->assertFalse($this->service->canAccessService(1, ['idlocal' => 7, 'idtecnico' => 4, 'idusuario_crea' => 1]));
        $this->assertFalse($this->service->canAccessService(1, ['idlocal' => 8, 'idtecnico' => 3]));
        $this->assertFalse($this->service->canAccessService(1, ['idlocal' => 7, 'idtecnico' => null]));
        $this->assertFalse($this->service->canAssignServiceTechnician(1, 4));
        $this->assertFalse($this->service->canAssignServiceTechnician(1, 0));
        $this->assertFalse($this->service->can(1, 'servicios.gestionar'));
        $this->db->table('tecnicos')->where('idtecnico', 3)->update(['estado' => 'INACTIVO']);
        $this->assertFalse($this->service->canAccessService(1, ['idlocal' => 7, 'idtecnico' => 3]));
        $this->db->table('tecnicos')->where('idtecnico', 3)->update(['estado' => 'ACTIVO']);
        $this->db->table('personas')->where('idpersona', 10)->update(['estado' => 0]);
        $this->assertFalse($this->service->canAccessService(1, ['idlocal' => 7, 'idtecnico' => 3]));
        $this->db->table('personas')->where('idpersona', 10)->update(['estado' => 1]);
        $this->db->table('rol_permiso')->where('idrol', 2)->delete();
        $this->assertFalse($this->service->canAccessService(1, ['idlocal' => 7, 'idtecnico' => 3]));
        $this->db->table('rol_permiso')->insert(['idrol' => 2, 'idpermiso' => 1]);
        $this->db->table('tecnicos')->where('idtecnico', 3)->update(['idpersona' => null]);
        $this->assertFalse($this->service->canAccessService(1, ['idlocal' => 7, 'idtecnico' => 3]));
        $this->assertSame(0, $this->service->serviceTechnicianScope(1));
    }
}
