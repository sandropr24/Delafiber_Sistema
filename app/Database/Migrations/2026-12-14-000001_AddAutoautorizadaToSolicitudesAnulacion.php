<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddAutoautorizadaToSolicitudesAnulacion extends Migration
{
    public function up()
    {
        $this->forge->addColumn('solicitudes_anulacion', [
            'autoautorizada' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 0,
                'after'      => 'fecha_revision',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('solicitudes_anulacion', 'autoautorizada');
    }
}
