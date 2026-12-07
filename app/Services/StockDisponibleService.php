<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;

class StockDisponibleService
{
    public function __construct(private ?BaseConnection $db = null)
    {
        $this->db ??= db_connect();
    }

    public function porProducto(array $idsProducto): array
    {
        $idsProducto = array_values(array_unique(array_filter(
            array_map('intval', $idsProducto),
            static fn($id) => $id > 0
        )));
        if (!$idsProducto) {
            return [];
        }

        $kardex = $this->db->table('kardex')
            ->select('idkardex, idproducto, stockactual')
            ->whereIn('idproducto', $idsProducto)
            ->get()->getResultArray();
        if (!$kardex) {
            return [];
        }

        $idsKardex = array_map(static fn($fila) => (int) $fila['idkardex'], $kardex);
        $reservas = $this->db->table('reservas_stock')
            ->select('idkardex, SUM(cantidad) AS total')
            ->whereIn('idkardex', $idsKardex)
            ->where('estado', 'RESERVADO')
            ->groupBy('idkardex')
            ->get()->getResultArray();
        $reservasPorKardex = [];
        foreach ($reservas as $reserva) {
            $reservasPorKardex[(int) $reserva['idkardex']] = (float) $reserva['total'];
        }

        $disponible = [];
        foreach ($kardex as $fila) {
            $idProducto = (int) $fila['idproducto'];
            $idKardex = (int) $fila['idkardex'];
            $saldo = max(0, round(
                (float) $fila['stockactual'] - ($reservasPorKardex[$idKardex] ?? 0),
                2
            ));
            $disponible[$idProducto] = round(($disponible[$idProducto] ?? 0) + $saldo, 2);
        }

        return $disponible;
    }
}
