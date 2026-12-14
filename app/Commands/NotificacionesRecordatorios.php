<?php

namespace App\Commands;

use App\Services\NotificationService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class NotificacionesRecordatorios extends BaseCommand
{
    protected $group = 'Notificaciones';
    protected $name = 'notificaciones:recordatorios';
    protected $description = 'Genera recordatorios diarios de cotizaciones, servicios y entregas.';

    public function run(array $params)
    {
        $revisados = (new NotificationService())->generarRecordatoriosDiarios();
        CLI::write('Recordatorios revisados: ' . $revisados, 'green');
    }
}
