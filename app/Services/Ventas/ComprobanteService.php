<?php

declare(strict_types=1);

namespace App\Services\Ventas;

use CodeIgniter\Database\BaseConnection;
use RuntimeException;

final class ComprobanteService
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function siguiente(): array
    {
        if ($this->db->DBDriver === 'SQLite3') {
            $this->db->query("INSERT OR IGNORE INTO correlativos (tipodocumento, prefijo, anio, ultimonumero) VALUES ('NOTA_VENTA', 'NV01', 0, 0)");
            $correlativo = $this->db->table('correlativos')->where('tipodocumento', 'NOTA_VENTA')->where('prefijo', 'NV01')->where('anio', 0)->get()->getRowArray();
            $maximo = $this->db->query("SELECT MAX(CAST(numero AS INTEGER)) AS maximo FROM ventas WHERE tipodocumento = 'NOTA_VENTA' AND serie = 'NV01'")->getRow('maximo');
        } else {
            $this->db->query("INSERT INTO correlativos (tipodocumento, prefijo, anio, ultimonumero) VALUES ('NOTA_VENTA', 'NV01', 0, 0) ON DUPLICATE KEY UPDATE idcorrelativo = idcorrelativo");
            $correlativo = $this->db->query("SELECT * FROM correlativos WHERE tipodocumento = 'NOTA_VENTA' AND prefijo = 'NV01' AND anio = 0 FOR UPDATE")->getRowArray();
            $maximo = $this->db->query("SELECT MAX(CAST(numero AS UNSIGNED)) AS maximo FROM ventas WHERE tipodocumento = 'NOTA_VENTA' AND serie = 'NV01'")->getRow('maximo');
        }

        $siguiente = max((int) $correlativo['ultimonumero'], (int) $maximo) + 1;
        if (!$this->db->table('correlativos')->where('idcorrelativo', $correlativo['idcorrelativo'])->update(['ultimonumero' => $siguiente])) {
            throw new RuntimeException('No se pudo actualizar el correlativo.');
        }

        return ['serie' => 'NV01', 'numero' => str_pad((string) $siguiente, 8, '0', STR_PAD_LEFT)];
    }
}
