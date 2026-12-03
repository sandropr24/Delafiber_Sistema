<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

class HashPlaintextUserPasswords extends Migration
{
    public function up()
    {
        $usuarios = $this->db->table('usuarios')
            ->select('idusuario, claveacceso')
            ->get()
            ->getResultArray();

        foreach ($usuarios as $usuario) {
            $clave = (string) ($usuario['claveacceso'] ?? '');
            if ($clave === '' || (password_get_info($clave)['algoName'] ?? 'unknown') !== 'unknown') {
                continue;
            }

            $hash = password_hash($clave, PASSWORD_BCRYPT);
            if ($hash === false || !$this->db->table('usuarios')
                ->where('idusuario', (int) $usuario['idusuario'])
                ->update(['claveacceso' => $hash])) {
                throw new RuntimeException('No se pudo proteger una contraseña de usuario existente.');
            }
        }
    }

    public function down()
    {
        throw new RuntimeException('Los hashes de contraseñas no se pueden revertir a texto plano.');
    }
}
