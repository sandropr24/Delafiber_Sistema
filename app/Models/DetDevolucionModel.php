<?php

namespace App\Models;

use CodeIgniter\Model;

class DetDevolucionModel extends Model
{
    protected $table            = 'detdevolucion';
    protected $primaryKey       = 'iddetdevolucion';
    protected $allowedFields    = [
        'iddevolucion',
        'iddetventa',
        'idproducto',
        'cantidad',
        'destino',
        'baseimponible',
        'montoigv',
        'total',
        'costounitario',
    ];
    protected $useTimestamps    = false;
}
