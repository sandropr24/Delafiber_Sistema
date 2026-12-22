<?php

namespace App\Models;

use CodeIgniter\Model;

class EntregaModel extends Model
{
    protected $table            = 'entregas';
    protected $primaryKey       = 'identrega';
    protected $allowedFields    = [
        'idventa',
        'tipoentrega',
        'direccion',
        'referencia',
        'telefono',
        'idtecnico',
        'estado',
        'fecha_programada',
        'fechaencamino',
        'fechaentrega',
        'cobrocontraentrega',
        'idpagoventa'
    ];
    protected $useTimestamps    = false;

    /**
     * @param list<int>|null $locales NULL = global (Administrador); [] = sin acceso (1 = 0).
     */
    public function obtenerEntregasFiltradas($estado = null, $idtecnico = null, $q = null, ?array $locales = null)
    {
        $builder = $this->select('
                entregas.*,
                CONCAT(ventas.serie, "-", ventas.numero) as correlativo,
                ventas.total,
                IF(personas.tipopersona = "NATURAL", CONCAT(personas.nombres, " ", personas.apellidos), personas.razonsocial) as cliente_nombre,
                personas.telefono as cliente_telefono,
                CONCAT(tecnicos.nombres, " ", tecnicos.apellidos) as tecnico_nombre
            ')
            ->join('ventas', 'ventas.idventa = entregas.idventa')
            ->join('personas', 'personas.idpersona = ventas.idcliente', 'left')
            ->join('tecnicos', 'tecnicos.idtecnico = entregas.idtecnico', 'left');

        if ($locales === []) {
            $builder->where('1 = 0', null, false);
        } elseif ($locales !== null) {
            $builder->whereIn('ventas.idlocal', $locales);
        }

        if (!empty($estado)) {
            $builder->where('entregas.estado', $estado);
        }

        if (!empty($idtecnico)) {
            $builder->where('entregas.idtecnico', $idtecnico);
        }

        if (!empty($q)) {
            $builder->groupStart()
                ->like('ventas.serie', $q)
                ->orLike('ventas.numero', $q)
                ->orLike('personas.nombres', $q)
                ->orLike('personas.apellidos', $q)
                ->orLike('personas.razonsocial', $q)
                ->orLike('entregas.direccion', $q)
                ->orLike('entregas.telefono', $q)
                ->groupEnd();
        }

        return $builder->orderBy('entregas.identrega', 'DESC')->findAll();
    }
}
