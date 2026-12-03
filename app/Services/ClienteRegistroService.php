<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use InvalidArgumentException;
use RuntimeException;

class ClienteRegistroService
{
    public const MENSAJE = 'Si los datos son válidos, tu cuenta ya está lista. Puedes iniciar sesión.';

    public function __construct(private ?BaseConnection $db = null)
    {
        $this->db ??= db_connect();
    }

    public function registrar(array $datos): bool
    {
        if ($this->errores($datos)) return false;

        $texto = static fn($v) => is_string($v) ? trim($v) : '';
        $email = mb_strtolower($texto($datos['email'] ?? ''));
        $nombre = $texto($datos['nombre'] ?? '');
        $clave = is_string($datos['clave'] ?? null) ? $datos['clave'] : '';
        $tipo = $texto($datos['tipodoc'] ?? '');
        $documento = $texto($datos['numerodoc'] ?? '');
        $telefono = $texto($datos['telefono'] ?? '');
        $direccion = $texto($datos['direccion'] ?? '');
        $this->db->transBegin();
        try {
            $cuenta = $this->db->table('cliente_cuentas')->where('email', $email)->get()->getRowArray();
            if ($cuenta) {
                $this->db->transRollback();
                return false;
            }
            // Saber un documento existente no autoriza apropiarse de esa persona.
            if ($this->db->table('personas')->where('tipodoc', $tipo)->where('numerodoc', $documento)->countAllResults()) {
                $this->db->transRollback();
                return false;
            }
            $juridica = $tipo === 'RUC';
            if (!$this->db->table('personas')->insert([
                'tipopersona' => $juridica ? 'JURIDICA' : 'NATURAL', 'nombres' => $juridica ? null : $nombre,
                'razonsocial' => $juridica ? $nombre : null, 'tipodoc' => $tipo, 'numerodoc' => $documento,
                'telefono' => $telefono, 'direccion' => $direccion, 'email' => $email, 'estado' => 1,
            ])) throw new RuntimeException('Registro no disponible.');
            $idPersona = (int) $this->db->insertID();
            if (!$this->db->table('cliente_cuentas')->insert([
                'idpersona' => $idPersona, 'email' => $email, 'clave_hash' => password_hash($clave, PASSWORD_DEFAULT),
                'activo' => 1, 'email_verificado_en' => null, 'verificacion_token_hash' => null,
                'verificacion_expira_en' => null, 'creado_en' => date('Y-m-d H:i:s'),
            ]) || !$this->db->transStatus() || !$this->db->transCommit()) throw new RuntimeException('Registro no disponible.');
        } catch (\Throwable $e) {
            $this->db->transRollback();
            // No registrar SQL, contraseña ni correo.
            log_message('error', 'No se pudo preparar el registro de cliente.');
            return false;
        }
        return true;
    }

    public function errores(array $datos): array
    {
        $texto = static fn($valor) => is_string($valor) ? trim($valor) : '';
        $email = mb_strtolower($texto($datos['email'] ?? ''));
        $nombre = $texto($datos['nombre'] ?? '');
        $clave = is_string($datos['clave'] ?? null) ? $datos['clave'] : '';
        $tipo = $texto($datos['tipodoc'] ?? '');
        $documento = $texto($datos['numerodoc'] ?? '');
        $telefono = $texto($datos['telefono'] ?? '');
        $direccion = $texto($datos['direccion'] ?? '');
        $documentoValido = match ($tipo) {
            'DNI' => preg_match('/^[0-9]{8}$/D', $documento) === 1,
            'RUC' => preg_match('/^[0-9]{11}$/D', $documento) === 1,
            'CE', 'PASAPORTE' => preg_match('/^[A-Za-z0-9-]{5,20}$/D', $documento) === 1,
            default => false,
        };
        $errores = [];
        if (mb_strlen($nombre) < 2 || mb_strlen($nombre) > 150) $errores[] = 'Ingresa un nombre o razón social válido.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) $errores[] = 'Ingresa un correo electrónico válido.';
        if (!$documentoValido) $errores[] = 'Revisa el tipo y número de documento.';
        if (!preg_match('/^[0-9+() -]{6,20}$/D', $telefono)) $errores[] = 'Ingresa un teléfono válido.';
        if (mb_strlen($direccion) < 5 || mb_strlen($direccion) > 150) $errores[] = 'Ingresa una dirección válida.';
        if (strlen($clave) < 8 || strlen($clave) > 72) $errores[] = 'La contraseña debe tener entre 8 y 72 caracteres.';
        return $errores;
    }
}
