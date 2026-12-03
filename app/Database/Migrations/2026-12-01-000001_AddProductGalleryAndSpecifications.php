<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddProductGalleryAndSpecifications extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'idproducto_imagen' => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'idproducto' => ['type' => 'INT', 'unsigned' => true],
            'imagen' => ['type' => 'VARCHAR', 'constraint' => 255],
            'orden' => ['type' => 'SMALLINT', 'unsigned' => true, 'default' => 0],
        ]);
        $this->forge->addKey('idproducto_imagen', true);
        $this->forge->addKey(['idproducto', 'orden']);
        $this->forge->addForeignKey('idproducto', 'productos', 'idproducto', 'CASCADE', 'CASCADE');
        $this->forge->createTable('producto_imagenes');

        $this->forge->addField([
            'idespecificacion' => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'idproducto' => ['type' => 'INT', 'unsigned' => true],
            'nombre' => ['type' => 'VARCHAR', 'constraint' => 80],
            'valor' => ['type' => 'TEXT'],
            'orden' => ['type' => 'SMALLINT', 'unsigned' => true, 'default' => 0],
        ]);
        $this->forge->addKey('idespecificacion', true);
        $this->forge->addKey(['idproducto', 'orden']);
        $this->forge->addForeignKey('idproducto', 'productos', 'idproducto', 'CASCADE', 'CASCADE');
        $this->forge->createTable('producto_especificaciones');
    }

    public function down()
    {
        $this->forge->dropTable('producto_especificaciones', true);
        $this->forge->dropTable('producto_imagenes', true);
    }
}
