<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateTableNotificaciones extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'idnotificacion' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'idusuario' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'idtransferencia' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'tipo' => ['type' => 'VARCHAR', 'constraint' => 30],
            'titulo' => ['type' => 'VARCHAR', 'constraint' => 120],
            'mensaje' => ['type' => 'VARCHAR', 'constraint' => 255],
            'url' => ['type' => 'VARCHAR', 'constraint' => 255],
            'leida' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'created_at' => ['type' => 'DATETIME'],
            'fecha_lectura' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('idnotificacion', true);
        $this->forge->addKey(['idusuario', 'leida', 'created_at']);
        $this->forge->addKey('idtransferencia');
        $this->forge->addForeignKey('idusuario', 'usuarios', 'idusuario', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('idtransferencia', 'transferencias_stock', 'idtransferencia', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('notificaciones');
    }

    public function down()
    {
        $this->forge->dropTable('notificaciones', true);
    }
}
