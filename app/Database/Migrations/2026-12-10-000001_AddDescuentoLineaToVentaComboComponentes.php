<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddDescuentoLineaToVentaComboComponentes extends Migration
{
    public function up()
    {
        $this->forge->addColumn('venta_combo_componentes', [
            'descuento_linea' => [
                'type'       => 'DECIMAL',
                'constraint' => '10,2',
                'null'       => false,
                'default'    => '0.00',
                'after'      => 'cantidad',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('venta_combo_componentes', ['descuento_linea']);
    }
}
