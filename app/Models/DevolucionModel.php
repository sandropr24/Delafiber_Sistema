<?php

namespace App\Models;

use CodeIgniter\Model;

class DevolucionModel extends Model
{
    protected $table            = 'devoluciones';
    protected $primaryKey       = 'iddevolucion';
    protected $allowedFields    = [
        'idventa',
        'serie',
        'numero',
        'idusuario',
        'idautorizador',
        'fecha',
        'codigo_motivo',
        'motivo_detalle',
        'estado',
        'baseimponible',
        'montoigv',
        'total',
        'monto_pendiente_reembolso',
        'estado_reembolso',
        'idcomprobante',
    ];
    protected $useTimestamps    = false;
}
