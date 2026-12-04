<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use InvalidArgumentException;
use RuntimeException;

final class NotificationService
{
    public const TYPE_TRANSFER_PENDING = 'TRASPASO_PENDIENTE';
    public const TYPE_TRANSFER_RECEIVED = 'TRASPASO_RECIBIDO';

    public function __construct(private ?BaseConnection $db = null)
    {
        $this->db ??= db_connect();
    }

    public function resumen(int $idUsuario): array
    {
        if ($idUsuario <= 0) {
            return ['notificaciones' => [], 'no_leidas' => 0];
        }

        $notificaciones = $this->db->table('notificaciones n')
            ->select('n.idnotificacion, n.idtransferencia, n.tipo, n.titulo, n.mensaje, n.url, n.leida, n.created_at, ts.estado AS estado_transferencia')
            ->join('transferencias_stock ts', 'ts.idtransferencia = n.idtransferencia', 'left')
            ->where('n.idusuario', $idUsuario)
            ->orderBy('n.created_at', 'DESC')
            ->orderBy('n.idnotificacion', 'DESC')
            ->get(10)->getResultArray();

        $noLeidas = $this->db->table('notificaciones')
            ->where('idusuario', $idUsuario)
            ->where('leida', 0)
            ->countAllResults();

        return ['notificaciones' => $notificaciones, 'no_leidas' => $noLeidas];
    }

    public function crear(
        int $idUsuario,
        string $tipo,
        string $titulo,
        string $mensaje,
        string $url,
        ?int $idTransferencia = null
    ): void {
        if ($idUsuario <= 0 || $tipo === '' || $titulo === '' || $mensaje === '' || $url === '') {
            throw new InvalidArgumentException('Los datos de la notificación no son válidos.');
        }

        if (!$this->db->table('notificaciones')->insert([
            'idusuario' => $idUsuario,
            'idtransferencia' => $idTransferencia,
            'tipo' => $tipo,
            'titulo' => mb_substr($titulo, 0, 120),
            'mensaje' => mb_substr($mensaje, 0, 255),
            'url' => mb_substr($url, 0, 255),
            'leida' => 0,
            'created_at' => date('Y-m-d H:i:s'),
            'fecha_lectura' => null,
        ])) {
            throw new RuntimeException('No se pudo guardar la notificación.');
        }
    }

    public function marcarTransferenciaRecibida(int $idTransferencia): void
    {
        $actualizado = $this->db->table('notificaciones')
            ->where('idtransferencia', $idTransferencia)
            ->where('tipo', self::TYPE_TRANSFER_PENDING)
            ->where('leida', 0)
            ->update(['leida' => 1, 'fecha_lectura' => date('Y-m-d H:i:s')]);
        if ($actualizado === false) {
            throw new RuntimeException('No se pudieron cerrar las notificaciones de la transferencia.');
        }
    }

    public function marcarLeida(int $idNotificacion, int $idUsuario): string
    {
        $notificacion = $this->db->table('notificaciones')
            ->select('url')
            ->where('idnotificacion', $idNotificacion)
            ->where('idusuario', $idUsuario)
            ->get()->getRowArray();

        if (!$notificacion) {
            throw new InvalidArgumentException('La notificación no existe o no te pertenece.');
        }

        $actualizado = $this->db->table('notificaciones')
            ->where('idnotificacion', $idNotificacion)
            ->where('idusuario', $idUsuario)
            ->where('leida', 0)
            ->update(['leida' => 1, 'fecha_lectura' => date('Y-m-d H:i:s')]);
        if ($actualizado === false) {
            throw new RuntimeException('No se pudo actualizar la notificación.');
        }

        return (string) $notificacion['url'];
    }
}
