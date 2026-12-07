<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

class AddPendingStateToStockTransfers extends Migration
{
    public function up()
    {
        $this->db->query('ALTER TABLE transferencias_stock
            ADD estado VARCHAR(20) NULL,
            ADD idusuario_recepcion INT UNSIGNED NULL,
            ADD fecha_recepcion DATETIME NULL');
        $this->db->query("UPDATE transferencias_stock SET estado = 'RECIBIDA'");
        $this->db->query("ALTER TABLE transferencias_stock
            MODIFY estado VARCHAR(20) NOT NULL DEFAULT 'PENDIENTE',
            ADD CONSTRAINT fk_transferencia_stock_receptor FOREIGN KEY (idusuario_recepcion) REFERENCES usuarios(idusuario) ON DELETE RESTRICT ON UPDATE RESTRICT");
        $this->db->query("ALTER TABLE series MODIFY estado ENUM('EN_STOCK','RESERVADO','EN_TRANSITO','VENDIDO','EN_GARANTIA','BAJA') NOT NULL DEFAULT 'EN_STOCK'");
    }

    public function down()
    {
        $pendiente = $this->db->table('transferencias_stock')->where('estado', 'PENDIENTE')->countAllResults();
        $enTransito = $this->db->table('series')->where('estado', 'EN_TRANSITO')->countAllResults();
        if ($pendiente || $enTransito) {
            throw new RuntimeException('No se puede retirar la confirmación de transferencias mientras existan envíos pendientes o series en tránsito.');
        }

        $this->db->query('ALTER TABLE transferencias_stock DROP FOREIGN KEY fk_transferencia_stock_receptor');
        $this->db->query('ALTER TABLE transferencias_stock
            DROP COLUMN fecha_recepcion,
            DROP COLUMN idusuario_recepcion,
            DROP COLUMN estado');
        $this->db->query("ALTER TABLE series MODIFY estado ENUM('EN_STOCK','RESERVADO','VENDIDO','EN_GARANTIA','BAJA') NOT NULL DEFAULT 'EN_STOCK'");
    }
}
