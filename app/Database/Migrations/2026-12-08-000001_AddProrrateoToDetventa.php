<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddProrrateoToDetventa extends Migration
{
    public function up()
    {
        $this->forge->addColumn('detventa', [
            'preciolista' => [
                'type'       => 'DECIMAL',
                'constraint' => '10,2',
                'null'       => true,
                'after'      => 'precioventa',
            ],
            'descuento_linea' => [
                'type'       => 'DECIMAL',
                'constraint' => '10,2',
                'null'       => false,
                'default'    => '0.00',
                'after'      => 'preciolista',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('detventa', ['preciolista', 'descuento_linea']);
    }
}
