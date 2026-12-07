<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateTableTransferenciasStock extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'idtransferencia' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'idkardex_origen' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'idkardex_destino' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'idusuario' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'cantidad' => ['type' => 'DECIMAL', 'constraint' => '10,2'],
            'costo_unitario' => ['type' => 'DECIMAL', 'constraint' => '12,4'],
            'fecha' => ['type' => 'DATETIME'],
            'series_json' => ['type' => 'TEXT', 'null' => true],
        ]);
        $this->forge->addKey('idtransferencia', true);
        $this->forge->addKey('idkardex_origen');
        $this->forge->addKey('idkardex_destino');
        $this->forge->addForeignKey('idkardex_origen', 'kardex', 'idkardex', 'RESTRICT', 'RESTRICT');
        $this->forge->addForeignKey('idkardex_destino', 'kardex', 'idkardex', 'RESTRICT', 'RESTRICT');
        $this->forge->addForeignKey('idusuario', 'usuarios', 'idusuario', 'RESTRICT', 'RESTRICT');
        $this->forge->createTable('transferencias_stock', true);
    }

    public function down()
    {
        $this->forge->dropTable('transferencias_stock', true);
    }
}
