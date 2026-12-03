<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

class ExtendOrdenesServicio extends Migration
{
    public function up()
    {
        $this->forge->addColumn('ordenes_servicio', [
            'idlocal' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'idventa_cobro' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'idgarantia' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'interna_autorizada_por' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'equipo' => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
            'marca_modelo' => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
            'serie' => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
            'diagnostico' => ['type' => 'TEXT', 'null' => true],
            // NULL significa que el precio histórico todavía debe ser confirmado.
            'precio_servicio' => ['type' => 'DECIMAL', 'constraint' => '10,2', 'null' => true],
            'fecha_inicio_real' => ['type' => 'DATETIME', 'null' => true],
            'fecha_entrega' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->db->query("ALTER TABLE ordenes_servicio MODIFY estado ENUM('PENDIENTE','PROGRAMADO','EN_PROCESO','FINALIZADO','ENTREGADO','CANCELADO') NOT NULL DEFAULT 'PENDIENTE'");
        $this->db->query('UPDATE ordenes_servicio os JOIN ventas v ON v.idventa = os.idventa SET os.idlocal = v.idlocal');
        foreach (['idlocal' => ['locales', 'idlocal'], 'idventa_cobro' => ['ventas', 'idventa'], 'idgarantia' => ['garantias', 'idgarantia'], 'interna_autorizada_por' => ['usuarios', 'idusuario']] as $campo => [$tabla, $clave]) {
            $this->db->query("ALTER TABLE ordenes_servicio ADD CONSTRAINT fk_os_{$campo} FOREIGN KEY ({$campo}) REFERENCES {$tabla}({$clave}) ON DELETE RESTRICT ON UPDATE RESTRICT");
        }
        $this->db->query('CREATE UNIQUE INDEX uq_os_venta_cobro ON ordenes_servicio(idventa_cobro)');
        $this->db->query('CREATE INDEX ix_os_local_estado ON ordenes_servicio(idlocal, estado)');
    }

    public function down()
    {
        if ($this->db->table('ordenes_servicio')->countAllResults()) {
            throw new RuntimeException('No se retiran campos de órdenes existentes para preservar su trazabilidad.');
        }
        foreach (['idlocal', 'idventa_cobro', 'idgarantia', 'interna_autorizada_por'] as $campo) {
            $this->db->query("ALTER TABLE ordenes_servicio DROP FOREIGN KEY fk_os_{$campo}");
        }
        $this->db->query('DROP INDEX uq_os_venta_cobro ON ordenes_servicio');
        $this->db->query('DROP INDEX ix_os_local_estado ON ordenes_servicio');
        $this->forge->dropColumn('ordenes_servicio', ['idlocal', 'idventa_cobro', 'idgarantia', 'interna_autorizada_por', 'equipo', 'marca_modelo', 'serie', 'diagnostico', 'precio_servicio', 'fecha_inicio_real', 'fecha_entrega']);
        $this->db->query("ALTER TABLE ordenes_servicio MODIFY estado ENUM('PENDIENTE','PROGRAMADO','EN_PROCESO','FINALIZADO','CANCELADO') NOT NULL DEFAULT 'PENDIENTE'");
    }
}
