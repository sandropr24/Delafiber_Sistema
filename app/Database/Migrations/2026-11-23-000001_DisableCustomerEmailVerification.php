<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class DisableCustomerEmailVerification extends Migration
{
    public function up()
    {
        $this->db->table('cliente_cuentas')
            ->where('activo', 0)
            ->where('verificacion_token_hash IS NOT NULL', null, false)
            ->update([
                'activo' => 1,
                'verificacion_token_hash' => null,
                'verificacion_expira_en' => null,
            ]);
    }

    public function down()
    {
        throw new \RuntimeException('No se desactivan automáticamente las cuentas habilitadas.');
    }
}
