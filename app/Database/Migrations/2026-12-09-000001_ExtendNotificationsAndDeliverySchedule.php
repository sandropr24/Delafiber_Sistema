<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class ExtendNotificationsAndDeliverySchedule extends Migration
{
    public function up()
    {
        $this->forge->addColumn('notificaciones', [
            'clave_evento' => ['type' => 'CHAR', 'constraint' => 64, 'null' => true],
        ]);
        $this->db->query('CREATE UNIQUE INDEX uq_notificaciones_usuario_evento ON notificaciones (idusuario, clave_evento)');
        $this->forge->addColumn('entregas', [
            'fecha_programada' => ['type' => 'DATE', 'null' => true],
        ]);
        $this->db->query('CREATE INDEX ix_entregas_fecha_programada ON entregas (fecha_programada, estado)');

        $this->forge->addField([
            'fecha' => ['type' => 'DATE'],
            'tarea' => ['type' => 'VARCHAR', 'constraint' => 40],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey(['fecha', 'tarea'], true);
        $this->forge->createTable('notificaciones_tareas_diarias', true);
    }

    public function down()
    {
        $this->forge->dropTable('notificaciones_tareas_diarias', true);
        $this->db->query($this->db->DBDriver === 'MySQLi'
            ? 'DROP INDEX ix_entregas_fecha_programada ON entregas'
            : 'DROP INDEX ix_entregas_fecha_programada');
        $this->forge->dropColumn('entregas', 'fecha_programada');
        $this->db->query($this->db->DBDriver === 'MySQLi'
            ? 'DROP INDEX uq_notificaciones_usuario_evento ON notificaciones'
            : 'DROP INDEX uq_notificaciones_usuario_evento');
        $this->forge->dropColumn('notificaciones', 'clave_evento');
    }
}
