<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Services\NotificationService;
use InvalidArgumentException;
use Throwable;

class NotificacionController extends BaseController
{
    public function __construct()
    {
        helper(['form', 'url']);
    }

    public function resumen()
    {
        $servicio = new NotificationService();
        $servicio->generarRecordatoriosCotizacionesPendientes();
        $servicio->generarRecordatoriosDiarios();
        $resumen = $servicio->resumen((int) session()->get('idusuario'));

        return $this->response->setJSON([
            'html' => view('partials/notificaciones', $resumen),
            'no_leidas' => $resumen['no_leidas'],
        ])
            ->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->setHeader('Pragma', 'no-cache')
            ->setHeader('Expires', '0');
    }

    public function abrir(int $idNotificacion)
    {
        try {
            $url = (new NotificationService())->marcarLeida(
                $idNotificacion,
                (int) session()->get('idusuario')
            );

            return redirect()->to(base_url($url));
        } catch (InvalidArgumentException $e) {
            return redirect()->to(base_url('admin/dashboard'))->with('error', $e->getMessage());
        } catch (Throwable $e) {
            log_message('error', 'Error al abrir notificación: {message}', ['message' => $e->getMessage()]);

            return redirect()->to(base_url('admin/dashboard'))
                ->with('error', 'No se pudo abrir la notificación. Intenta nuevamente.');
        }
    }
}
