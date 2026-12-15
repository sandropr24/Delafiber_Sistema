<?php

declare(strict_types=1);

namespace App\Services;

use CodeIgniter\Database\BaseConnection;

class VentaAnulacionService
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? \Config\Database::connect();
    }

    /**
     * Verifica si una venta cumple las condiciones comerciales y operativas para ser anulada.
     *
     * @return array{ok: bool, motivo: string}
     */
    public function verificarAnulable(int $idVenta): array
    {
        $venta = $this->db->table('ventas')
            ->select('idventa, tipodocumento, estafacturado, formapago, fechaanulacion')
            ->where('idventa', $idVenta)
            ->get()
            ->getRowArray();

        if (!$venta) {
            return ['ok' => false, 'motivo' => 'La venta no existe.'];
        }

        if ($venta['fechaanulacion'] !== null || $this->db->table('anulaciones_comerciales')->where('idventa', $idVenta)->countAllResults() > 0) {
            return ['ok' => false, 'motivo' => 'La venta ya fue anulada previamente.'];
        }

        if (($venta['tipodocumento'] ?? '') !== 'NOTA_VENTA' || (int) ($venta['estafacturado'] ?? 0) !== 0) {
            return ['ok' => false, 'motivo' => 'Los comprobantes tributarios o facturados requieren una revisión documental independiente.'];
        }

        if (($venta['formapago'] ?? '') !== 'CONTADO') {
            return ['ok' => false, 'motivo' => 'Las ventas a cuotas, adelanto/saldo o crédito necesitan un procedimiento adicional antes de anularse.'];
        }

        if ($this->db->tableExists('ordenes_servicio')) {
            $ordenVinculada = $this->db->table('ordenes_servicio')
                ->select('idorden, estado')
                ->where('idventa', $idVenta)
                ->where('estado <>', 'CANCELADO')
                ->limit(1)
                ->get()
                ->getRowArray();

            if ($ordenVinculada) {
                return [
                    'ok' => false,
                    'motivo' => 'No se puede anular esta venta porque tiene la orden de servicio N.º '
                        . $ordenVinculada['idorden'] . ' en estado ' . $ordenVinculada['estado'] . '.',
                ];
            }
        }

        $entrega = $this->db->table('entregas')
            ->select('estado, fechaentrega')
            ->where('idventa', $idVenta)
            ->get()
            ->getRowArray();

        if ($entrega && (in_array($entrega['estado'], ['ENTREGADO', 'EN_CAMINO'], true) || !empty($entrega['fechaentrega']))) {
            return [
                'ok' => false,
                'motivo' => 'No se puede anular una venta cuya entrega está en camino o ya fue entregada.',
            ];
        }

        return ['ok' => true, 'motivo' => ''];
    }
}
