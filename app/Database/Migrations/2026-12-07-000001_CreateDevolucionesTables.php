<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateDevolucionesTables extends Migration
{
    public function up()
    {
        $this->db->query("ALTER TABLE series MODIFY estado ENUM('EN_STOCK','RESERVADO','EN_TRANSITO','VENDIDO','EN_GARANTIA','EN_REVISION','BAJA') NOT NULL DEFAULT 'EN_STOCK'");

        $this->forge->addField([
            'iddevolucion' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'idventa' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'serie' => ['type' => 'VARCHAR', 'constraint' => 10],
            'numero' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'idusuario' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'idautorizador' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'fecha' => ['type' => 'DATETIME'],
            'codigo_motivo' => ['type' => 'ENUM', 'constraint' => ['DEVOLUCION_TOTAL', 'DEVOLUCION_ITEM', 'OTROS']],
            'motivo_detalle' => ['type' => 'TEXT'],
            'estado' => ['type' => 'ENUM', 'constraint' => ['EJECUTADA', 'RECHAZADA'], 'default' => 'EJECUTADA'],
            'baseimponible' => ['type' => 'DECIMAL', 'constraint' => '10,2', 'default' => 0.00],
            'montoigv' => ['type' => 'DECIMAL', 'constraint' => '10,2', 'default' => 0.00],
            'total' => ['type' => 'DECIMAL', 'constraint' => '10,2', 'default' => 0.00],
            'monto_pendiente_reembolso' => ['type' => 'DECIMAL', 'constraint' => '10,2', 'default' => 0.00],
            'estado_reembolso' => ['type' => 'ENUM', 'constraint' => ['NO_APLICA', 'PENDIENTE', 'COMPLETADO'], 'default' => 'NO_APLICA'],
            'idcomprobante' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
        ]);
        $this->forge->addPrimaryKey('iddevolucion');
        $this->forge->addUniqueKey(['serie', 'numero']);
        $this->forge->addKey('idventa');
        $this->forge->addForeignKey('idventa', 'ventas', 'idventa', 'RESTRICT', 'RESTRICT');
        $this->forge->addForeignKey('idusuario', 'usuarios', 'idusuario', 'RESTRICT', 'RESTRICT');
        $this->forge->addForeignKey('idautorizador', 'usuarios', 'idusuario', 'RESTRICT', 'RESTRICT');
        $this->forge->createTable('devoluciones');

        $this->forge->addField([
            'iddetdevolucion' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'iddevolucion' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'iddetventa' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'idproducto' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'cantidad' => ['type' => 'DECIMAL', 'constraint' => '10,2'],
            'destino' => ['type' => 'ENUM', 'constraint' => ['STOCK', 'REVISION'], 'default' => 'STOCK'],
            'baseimponible' => ['type' => 'DECIMAL', 'constraint' => '10,2', 'default' => 0.00],
            'montoigv' => ['type' => 'DECIMAL', 'constraint' => '10,2', 'default' => 0.00],
            'total' => ['type' => 'DECIMAL', 'constraint' => '10,2', 'default' => 0.00],
            'costounitario' => ['type' => 'DECIMAL', 'constraint' => '10,2', 'default' => 0.00],
        ]);
        $this->forge->addPrimaryKey('iddetdevolucion');
        $this->forge->addKey('iddevolucion');
        $this->forge->addKey('iddetventa');
        $this->forge->addForeignKey('iddevolucion', 'devoluciones', 'iddevolucion', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('iddetventa', 'detventa', 'iddetventa', 'RESTRICT', 'RESTRICT');
        $this->forge->addForeignKey('idproducto', 'productos', 'idproducto', 'RESTRICT', 'RESTRICT');
        $this->forge->createTable('detdevolucion');

        $this->forge->addField([
            'iddevolucionserie' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'iddetdevolucion' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'idserie' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
        ]);
        $this->forge->addPrimaryKey('iddevolucionserie');
        $this->forge->addUniqueKey(['iddetdevolucion', 'idserie']);
        $this->forge->addForeignKey('iddetdevolucion', 'detdevolucion', 'iddetdevolucion', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('idserie', 'series', 'idserie', 'RESTRICT', 'RESTRICT');
        $this->forge->createTable('detdevolucion_series');

        $this->db->query('ALTER TABLE reembolsos_venta MODIFY idanulacion INT(11) UNSIGNED NULL');
        $this->forge->addColumn('reembolsos_venta', [
            'iddevolucion' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true, 'after' => 'idanulacion'],
        ]);
        $this->db->query('CREATE INDEX ix_reembolsos_devolucion ON reembolsos_venta (iddevolucion, idpagoventa)');
        $this->db->query('ALTER TABLE reembolsos_venta ADD CONSTRAINT fk_reembolsos_devolucion FOREIGN KEY (iddevolucion) REFERENCES devoluciones(iddevolucion) ON DELETE RESTRICT ON UPDATE RESTRICT');
    }

    public function down()
    {
        if ($this->db->table('devoluciones')->countAllResults() > 0) {
            throw new \RuntimeException('Hay devoluciones registradas; no se puede revertir la migración.');
        }
        $enRevision = $this->db->table('series')->where('estado', 'EN_REVISION')->countAllResults();
        if ($enRevision > 0) {
            throw new \RuntimeException("Hay series en estado 'EN_REVISION'; no se puede revertir la migración.");
        }

        $this->db->query('ALTER TABLE reembolsos_venta DROP FOREIGN KEY fk_reembolsos_devolucion');
        $this->db->query('DROP INDEX ix_reembolsos_devolucion ON reembolsos_venta');
        $this->forge->dropColumn('reembolsos_venta', 'iddevolucion');
        $this->db->query('ALTER TABLE reembolsos_venta MODIFY idanulacion INT(11) UNSIGNED NOT NULL');

        $this->forge->dropTable('detdevolucion_series', true);
        $this->forge->dropTable('detdevolucion', true);
        $this->forge->dropTable('devoluciones', true);
        $this->db->query("ALTER TABLE series MODIFY estado ENUM('EN_STOCK','RESERVADO','EN_TRANSITO','VENDIDO','EN_GARANTIA','BAJA') NOT NULL DEFAULT 'EN_STOCK'");
    }
}
