<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Services\DevolucionService;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class DevolucionController extends BaseController
{
    public function reembolsar(int $idDevolucion)
    {
        $idUsuario = (int) session()->get('idusuario');
        $db = \Config\Database::connect();
        $devolucion = $db->table('devoluciones')->select('idventa')->where('iddevolucion', $idDevolucion)->get()->getRowArray();
        $destino = 'admin/ventas' . ($devolucion ? '/detalles/' . (int) $devolucion['idventa'] : '');

        try {
            (new \App\Services\CajaService($db))->reembolsarDevolucion(
                $idDevolucion,
                (int) $this->request->getPost('idpagoventa'),
                (int) $this->request->getPost('idapertura'),
                $this->request->getPost('monto'),
                trim((string) $this->request->getPost('referencia')),
                $idUsuario,
                trim((string) $this->request->getPost('token_operacion'))
            );
            return redirect()->to($destino)->with('success', 'Reembolso registrado y descontado del arqueo de caja.');
        } catch (Throwable $e) {
            log_message('error', 'Registrar reembolso de devolución: ' . $e->getMessage());
            return redirect()->to($destino)->withInput()->with('error', $e instanceof InvalidArgumentException ? $e->getMessage() : 'No se pudo registrar el reembolso.');
        }
    }

    public function devolver(int $idVenta)
    {
        $destino = 'admin/ventas/detalles/' . $idVenta;
        $idUsuario = (int) session()->get('idusuario');

        $itemsPost = $this->request->getPost('items');
        $items = [];
        if (is_array($itemsPost)) {
            foreach ($itemsPost as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $idDetVenta = (int) ($row['iddetventa'] ?? 0);
                $cantidad = trim((string) ($row['cantidad'] ?? '0'));
                if ($idDetVenta < 1 || (float) $cantidad <= 0) {
                    continue;
                }
                $series = [];
                if (isset($row['series']) && is_array($row['series'])) {
                    $series = array_values(array_filter(array_map('intval', $row['series']), static fn(int $id): bool => $id > 0));
                }
                $items[] = [
                    'iddetventa' => $idDetVenta,
                    'cantidad'   => $cantidad,
                    'destino'    => strtoupper(trim((string) ($row['destino'] ?? 'STOCK'))),
                    'series'     => $series,
                ];
            }
        }

        try {
            $idDevolucion = (new DevolucionService())->ejecutar([
                'idventa'        => $idVenta,
                'codigo_motivo'  => (string) $this->request->getPost('codigo_motivo'),
                'motivo_detalle' => (string) $this->request->getPost('motivo_detalle'),
                'items'          => $items,
            ], $idUsuario);

            return redirect()->to($destino)->with('mensaje', 'Devolución #' . $idDevolucion . ' registrada correctamente.');
        } catch (InvalidArgumentException | RuntimeException $e) {
            return redirect()->to($destino)->withInput()->with('error', $e->getMessage());
        } catch (Throwable $e) {
            log_message('error', 'Registrar devolución: ' . $e->getMessage());
            return redirect()->to($destino)->withInput()->with('error', 'No se pudo registrar la devolución.');
        }
    }
}
