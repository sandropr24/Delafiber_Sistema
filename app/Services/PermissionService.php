<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\BaseBuilder;

class PermissionService
{
    public function __construct(private ?BaseConnection $db = null)
    {
        $this->db ??= db_connect();
    }

    public function can(int $idUsuario, string $permiso): bool
    {
        if ($idUsuario < 1) {
            return false;
        }
        if (!$this->db->tableExists('permisos') || !$this->db->tableExists('rol_permiso')) {
            return false;
        }

        return $this->db->table('usuarios u')
            ->join('rol_permiso rp', 'rp.idrol = u.idrol')
            ->join('permisos p', 'p.idpermiso = rp.idpermiso')
            ->where('u.idusuario', $idUsuario)
            ->where('u.estado', 1)
            ->where('p.clave', $permiso)
            ->countAllResults() > 0;
    }

    public function canUseLocation(int $idUsuario, int $idLocal): bool
    {
        if ($idUsuario < 1 || $idLocal < 1 || !$this->db->tableExists('usuario_local')) {
            return false;
        }
        return $this->db->table('usuario_local')
            ->where('idusuario', $idUsuario)
            ->where('idlocal', $idLocal)
            ->countAllResults() > 0;
    }

    public function canViewSalesLocation(int $idUsuario, int $idLocal): bool
    {
        if ($idUsuario < 1 || $idLocal < 1) {
            return false;
        }
        $rol = $this->activeRole($idUsuario);
        if ($rol === 'Administrador') {
            return true;
        }
        if (!in_array($rol, ['Vendedor', 'Operador'], true)) {
            return false;
        }

        return $this->canUseLocation($idUsuario, $idLocal);
    }

    /**
     * NULL habilita lectura global (Administrador).
     * Array vacío bloquea lectura (sin acceso, sin locales o tabla usuario_local ausente).
     *
     * @return list<int>|null
     */
    public function salesLocationIds(int $idUsuario): ?array
    {
        if ($idUsuario < 1) {
            return [];
        }
        $rol = $this->activeRole($idUsuario);
        if ($rol === 'Administrador') {
            return null;
        }
        if (!in_array($rol, ['Vendedor', 'Operador'], true) || !$this->db->tableExists('usuario_local')) {
            return [];
        }

        return array_values(array_unique(array_map(
            'intval',
            array_column(
                $this->db->table('usuario_local')->select('idlocal')->where('idusuario', $idUsuario)->get()->getResultArray(),
                'idlocal'
            )
        )));
    }

    private function activeRole(int $idUsuario): ?string
    {
        if (!$this->db->tableExists('usuarios') || !$this->db->tableExists('roles')) {
            return null;
        }
        $rol = $this->db->table('usuarios u')
            ->select('r.rol')
            ->join('roles r', 'r.idrol = u.idrol')
            ->where('u.idusuario', $idUsuario)
            ->where('u.estado', 1)
            ->get()
            ->getRow('rol');

        return is_string($rol) ? $rol : null;
    }

    public function canAccessService(int $usuario, array $orden): bool
    {
        if (!$this->can($usuario, 'servicios.ver')) return false;
        if (!$this->canAssignServiceTechnician($usuario, (int) ($orden['idtecnico'] ?? 0))) return false;
        if (!empty($orden['idlocal'])) return $this->canUseLocation($usuario, (int) $orden['idlocal']);
        // Órdenes independientes anteriores a la asignación de local.
        return $usuario > 0 && (int) ($orden['idusuario_crea'] ?? 0) === $usuario;
    }

    /**
     * NULL conserva el alcance administrativo (siempre sujeto a permisos/local).
     * 0 bloquea identidades sin vínculo, inactivas o una instalación sin migrar.
     */
    public function serviceTechnicianScope(int $usuario): ?int
    {
        $administrador = $this->db->table('usuarios u')->join('roles r', 'r.idrol = u.idrol')
            ->where('u.idusuario', $usuario)->where('u.estado', 1)->where('r.rol', 'Administrador')->countAllResults() > 0;
        if ($administrador) return null;
        if (!$this->db->fieldExists('idpersona', 'tecnicos')) return 0;
        $identidad = $this->db->table('usuarios u')->select('u.estado AS usuario_activo, p.estado AS persona_activa, t.idtecnico, t.estado AS tecnico_estado')
            ->join('personas p', 'p.idpersona = u.idpersona')->join('tecnicos t', 't.idpersona = p.idpersona', 'left')
            ->where('u.idusuario', $usuario)->get()->getRowArray();
        if (!$identidad || (int) $identidad['usuario_activo'] !== 1 || (int) $identidad['persona_activa'] !== 1) return 0;
        if ($identidad['idtecnico'] === null) return 0;
        return $identidad['tecnico_estado'] === 'ACTIVO' ? (int) $identidad['idtecnico'] : 0;
    }

    public function canAssignServiceTechnician(int $usuario, int $tecnico): bool
    {
        $alcance = $this->serviceTechnicianScope($usuario);
        return $alcance === null || ($alcance > 0 && $alcance === $tecnico);
    }

    public function canAuthorizeInternalService(int $usuario): bool
    {
        return $this->can($usuario, 'servicios.gestionar') && $this->db->table('usuarios u')
            ->join('roles r', 'r.idrol = u.idrol')->where('u.idusuario', $usuario)
            ->where('u.estado', 1)->where('r.rol', 'Administrador')->countAllResults() > 0;
    }

    public function scopeServices(BaseBuilder $consulta, int $usuario): void
    {
        if (!$this->can($usuario, 'servicios.ver')) {
            $consulta->where('1 = 0', null, false);
            return;
        }
        $locales = array_column($this->db->table('usuario_local')->select('idlocal')->where('idusuario', $usuario)->get()->getResultArray(), 'idlocal');
        $consulta->groupStart();
        if ($locales) $consulta->whereIn('os.idlocal', $locales)->orGroupStart();
        else $consulta->groupStart();
        $consulta->where('os.idlocal', null)->where('os.idusuario_crea', $usuario)->groupEnd()->groupEnd();
        $tecnico = $this->serviceTechnicianScope($usuario);
        if ($tecnico === 0) $consulta->where('1 = 0', null, false);
        elseif ($tecnico !== null) $consulta->where('os.idtecnico', $tecnico);
    }
}
