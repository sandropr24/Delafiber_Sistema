<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

class LinkTecnicosPersonas extends Migration
{
    public function up()
    {
        // usuarios ya apunta a personas: no agregar también un idusuario al técnico.
        $this->forge->addColumn('tecnicos', [
            'idpersona' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
        ]);
        $this->db->query('CREATE UNIQUE INDEX uq_tecnico_persona ON tecnicos(idpersona)');
        $this->db->query('ALTER TABLE tecnicos ADD CONSTRAINT fk_tecnico_persona FOREIGN KEY (idpersona) REFERENCES personas(idpersona) ON DELETE RESTRICT ON UPDATE RESTRICT');
        // Únicamente documentos exactos de personas naturales; no inferir por nombres.
        $this->db->query("UPDATE tecnicos t JOIN personas p ON p.tipodoc = 'DNI' AND p.numerodoc = t.dni AND p.tipopersona = 'NATURAL' SET t.idpersona = p.idpersona");
    }

    public function down()
    {
        if ($this->db->table('tecnicos')->where('idpersona IS NOT NULL', null, false)->countAllResults()) {
            throw new RuntimeException('Existen identidades técnicas vinculadas; no se retirará la restricción de acceso.');
        }
        $this->db->query('ALTER TABLE tecnicos DROP FOREIGN KEY fk_tecnico_persona');
        $this->db->query('DROP INDEX uq_tecnico_persona ON tecnicos');
        $this->forge->dropColumn('tecnicos', 'idpersona');
    }
}
