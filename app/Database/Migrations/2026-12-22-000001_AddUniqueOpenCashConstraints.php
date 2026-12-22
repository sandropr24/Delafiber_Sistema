<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

class AddUniqueOpenCashConstraints extends Migration
{
    public function up()
    {
        if (!$this->db->tableExists('aperturacaja')) {
            throw new RuntimeException('La tabla aperturacaja no existe.');
        }

        $duplicadosCaja = $this->db->query(
            "SELECT idcaja, COUNT(*) AS total FROM aperturacaja WHERE estado = 'ABIERTA' GROUP BY idcaja HAVING COUNT(*) > 1"
        )->getResultArray();
        if ($duplicadosCaja) {
            throw new RuntimeException('Existen cajas con múltiples sesiones ABIERTA. Ciérralas o concílialas antes de aplicar la migración.');
        }

        $duplicadosUsuario = $this->db->query(
            "SELECT idusuario, COUNT(*) AS total FROM aperturacaja WHERE estado = 'ABIERTA' GROUP BY idusuario HAVING COUNT(*) > 1"
        )->getResultArray();
        if ($duplicadosUsuario) {
            throw new RuntimeException('Existen usuarios con múltiples sesiones ABIERTA. Ciérralas o concílialas antes de aplicar la migración.');
        }

        $this->actualizarReglaUpdateFk('aperturacaja_idcaja_foreign', 'idcaja', 'cajas', 'idcaja', 'RESTRICT');
        $this->actualizarReglaUpdateFk('aperturacaja_idusuario_foreign', 'idusuario', 'usuarios', 'idusuario', 'RESTRICT');

        if (!$this->columnaExiste('idcaja_abierta')) {
            $this->db->query(
                "ALTER TABLE aperturacaja
                    ADD COLUMN idcaja_abierta INT(11) UNSIGNED GENERATED ALWAYS AS (CASE WHEN estado = 'ABIERTA' THEN idcaja ELSE NULL END) STORED"
            );
        }

        if (!$this->columnaExiste('idusuario_abierto')) {
            $this->db->query(
                "ALTER TABLE aperturacaja
                    ADD COLUMN idusuario_abierto INT(11) UNSIGNED GENERATED ALWAYS AS (CASE WHEN estado = 'ABIERTA' THEN idusuario ELSE NULL END) STORED"
            );
        }

        if (!$this->indiceExiste('ux_aperturacaja_caja_abierta')) {
            $this->db->query('ALTER TABLE aperturacaja ADD UNIQUE KEY ux_aperturacaja_caja_abierta (idcaja_abierta)');
        }
        if (!$this->indiceExiste('ux_aperturacaja_usuario_abierto')) {
            $this->db->query('ALTER TABLE aperturacaja ADD UNIQUE KEY ux_aperturacaja_usuario_abierto (idusuario_abierto)');
        }
    }

    public function down()
    {
        if (!$this->db->tableExists('aperturacaja')) {
            return;
        }

        if ($this->indiceExiste('ux_aperturacaja_caja_abierta')) {
            $this->db->query('ALTER TABLE aperturacaja DROP INDEX ux_aperturacaja_caja_abierta');
        }
        if ($this->indiceExiste('ux_aperturacaja_usuario_abierto')) {
            $this->db->query('ALTER TABLE aperturacaja DROP INDEX ux_aperturacaja_usuario_abierto');
        }

        $campos = [];
        if ($this->columnaExiste('idcaja_abierta')) {
            $campos[] = 'idcaja_abierta';
        }
        if ($this->columnaExiste('idusuario_abierto')) {
            $campos[] = 'idusuario_abierto';
        }
        if ($campos) {
            $this->forge->dropColumn('aperturacaja', $campos);
        }

        $this->actualizarReglaUpdateFk('aperturacaja_idcaja_foreign', 'idcaja', 'cajas', 'idcaja', 'CASCADE');
        $this->actualizarReglaUpdateFk('aperturacaja_idusuario_foreign', 'idusuario', 'usuarios', 'idusuario', 'CASCADE');
    }

    private function columnaExiste(string $columna): bool
    {
        return (bool) $this->db->query(
            "SELECT 1 FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'aperturacaja' AND COLUMN_NAME = ?
             LIMIT 1",
            [$columna]
        )->getRowArray();
    }

    private function indiceExiste(string $indice): bool
    {
        return (bool) $this->db->query(
            "SELECT 1 FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'aperturacaja' AND INDEX_NAME = ?
             LIMIT 1",
            [$indice]
        )->getRowArray();
    }

    private function actualizarReglaUpdateFk(
        string $nombreEsperado,
        string $columna,
        string $tablaReferenciada,
        string $columnaReferenciada,
        string $reglaUpdate
    ): void {
        $fila = $this->db->query(
            "SELECT rc.CONSTRAINT_NAME, rc.UPDATE_RULE, rc.DELETE_RULE
             FROM information_schema.KEY_COLUMN_USAGE kcu
             INNER JOIN information_schema.REFERENTIAL_CONSTRAINTS rc
                ON rc.CONSTRAINT_SCHEMA = kcu.CONSTRAINT_SCHEMA
               AND rc.TABLE_NAME = kcu.TABLE_NAME
               AND rc.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME
             WHERE kcu.CONSTRAINT_SCHEMA = DATABASE()
               AND kcu.TABLE_NAME = 'aperturacaja'
               AND kcu.COLUMN_NAME = ?
               AND kcu.REFERENCED_TABLE_NAME = ?
               AND kcu.REFERENCED_COLUMN_NAME = ?
             LIMIT 1",
            [$columna, $tablaReferenciada, $columnaReferenciada]
        )->getRowArray();

        if (!$fila) {
            return;
        }

        if (strtoupper((string) $fila['UPDATE_RULE']) === $reglaUpdate && strtoupper((string) $fila['DELETE_RULE']) === 'RESTRICT') {
            return;
        }

        $nombreActual = (string) $fila['CONSTRAINT_NAME'];
        $nombreFinal = $nombreActual ?: $nombreEsperado;

        $this->db->query("ALTER TABLE aperturacaja DROP FOREIGN KEY `{$nombreActual}`");
        $this->db->query(
            "ALTER TABLE aperturacaja
                ADD CONSTRAINT `{$nombreFinal}`
                FOREIGN KEY (`{$columna}`) REFERENCES `{$tablaReferenciada}` (`{$columnaReferenciada}`)
                ON DELETE RESTRICT ON UPDATE {$reglaUpdate}"
        );
    }
}
