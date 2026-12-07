<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

class ExtendConsumosServicio extends Migration
{
    public function up()
    {
        $this->forge->addColumn('consumos_servicio', [
            // Los consumos históricos se mantienen internos; no se recalculan precios.
            'facturable' => ['type' => 'TINYINT', 'default' => 0],
            'precio_unitario' => ['type' => 'DECIMAL', 'constraint' => '10,2', 'null' => true],
            'costo_unitario' => ['type' => 'DECIMAL', 'constraint' => '12,4', 'null' => true],
            'nombre_snapshot' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'iddetventa' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
        ]);
        $this->db->query('ALTER TABLE consumos_servicio ADD CONSTRAINT fk_cs_detventa FOREIGN KEY (iddetventa) REFERENCES detventa(iddetventa) ON DELETE RESTRICT ON UPDATE RESTRICT');
        $this->db->query('CREATE UNIQUE INDEX uq_cs_detventa ON consumos_servicio(iddetventa)');
    }

    public function down()
    {
        if ($this->db->table('consumos_servicio')->where('facturable', 1)->countAllResults()) {
            throw new RuntimeException('Existen materiales facturables; no se puede eliminar su trazabilidad.');
        }
        $this->db->query('ALTER TABLE consumos_servicio DROP FOREIGN KEY fk_cs_detventa');
        $this->db->query('DROP INDEX uq_cs_detventa ON consumos_servicio');
        $this->forge->dropColumn('consumos_servicio', ['facturable', 'precio_unitario', 'costo_unitario', 'nombre_snapshot', 'iddetventa']);
    }
}
