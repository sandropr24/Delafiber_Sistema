<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

final class NotificationService
{
    public const TYPE_TRANSFER_PENDING = 'TRASPASO_PENDIENTE';
    public const TYPE_TRANSFER_RECEIVED = 'TRASPASO_RECIBIDO';
    public const TYPE_SERVICE_ASSIGNED = 'SERVICIO_ASIGNADO';
    public const TYPE_SERVICE_STATUS = 'SERVICIO_ESTADO';
    public const TYPE_SERVICE_DELAYED = 'SERVICIO_RETRASADO';
    public const TYPE_WEB_ORDER = 'PEDIDO_WEB_NUEVO';
    public const TYPE_DELIVERY_TODAY = 'ENTREGA_HOY';
    public const TYPE_QUOTE_EXPIRING = 'COTIZACION_POR_VENCER';
    public const TYPE_QUOTE_ACCEPTED = 'COTIZACION_ACEPTADA';
    public const TYPE_CASH_DISCREPANCY = 'CAJA_DESCUADRE';
    public const TYPE_SALE_VOIDED = 'VENTA_ANULADA';
    public const TYPE_REFUND_EXECUTED = 'DEVOLUCION_EJECUTADA';
    public const TYPE_WARRANTY_RECEIVED = 'GARANTIA_RECIBIDA';

    private const DAILY_TASK = 'recordatorios';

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
        $this->validarDatos($idUsuario, $tipo, $titulo, $mensaje, $url);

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

    public function crearUnaVez(
        int $idUsuario,
        string $claveEvento,
        string $tipo,
        string $titulo,
        string $mensaje,
        string $url
    ): void {
        $this->validarDatos($idUsuario, $tipo, $titulo, $mensaje, $url);
        if ($claveEvento === '') {
            throw new InvalidArgumentException('La clave del evento no puede estar vacía.');
        }

        $sql = 'INSERT INTO notificaciones (idusuario, idtransferencia, tipo, titulo, mensaje, url, leida, created_at, fecha_lectura, clave_evento)
             VALUES (?, NULL, ?, ?, ?, ?, 0, ?, NULL, ?)' . ($this->db->DBDriver === 'MySQLi'
                ? ' ON DUPLICATE KEY UPDATE idnotificacion = idnotificacion'
                : ' ON CONFLICT (idusuario, clave_evento) DO NOTHING');
        $resultado = $this->db->query(
            $sql,
            [
                $idUsuario,
                $tipo,
                mb_substr($titulo, 0, 120),
                mb_substr($mensaje, 0, 255),
                mb_substr($url, 0, 255),
                date('Y-m-d H:i:s'),
                hash('sha256', $claveEvento),
            ]
        );
        if ($resultado === false) {
            throw new RuntimeException('No se pudo guardar la notificación.');
        }
    }

    public function notificarUsuarios(
        array $usuarios,
        string $claveEvento,
        string $tipo,
        string $titulo,
        string $mensaje,
        string $url
    ): void {
        foreach (array_unique(array_map('intval', $usuarios)) as $idUsuario) {
            if ($idUsuario > 0) {
                $this->crearUnaVez($idUsuario, $claveEvento, $tipo, $titulo, $mensaje, $url);
            }
        }
    }

    public function notificarAdministradores(
        string $claveEvento,
        string $tipo,
        string $titulo,
        string $mensaje,
        string $url,
        ?int $excluirUsuario = null
    ): void {
        $usuarios = $this->db->table('usuarios u')
            ->select('u.idusuario')
            ->join('roles r', 'r.idrol = u.idrol')
            ->where('u.estado', 1)
            ->where('r.rol', 'Administrador')
            ->get()->getResultArray();
        $ids = array_column($usuarios, 'idusuario');
        if ($excluirUsuario !== null) {
            $ids = array_filter($ids, static fn($id) => (int) $id !== $excluirUsuario);
        }
        $this->notificarUsuarios($ids, $claveEvento, $tipo, $titulo, $mensaje, $url);
    }

    public function notificarUsuariosDeLocal(
        int $idLocal,
        array $roles,
        string $claveEvento,
        string $tipo,
        string $titulo,
        string $mensaje,
        string $url
    ): void {
        if ($idLocal <= 0 || !$roles) {
            return;
        }
        $usuarios = $this->db->table('usuarios u')
            ->distinct()
            ->select('u.idusuario')
            ->join('roles r', 'r.idrol = u.idrol')
            ->join('usuario_local ul', 'ul.idusuario = u.idusuario')
            ->where('u.estado', 1)
            ->where('ul.idlocal', $idLocal)
            ->whereIn('r.rol', $roles)
            ->get()->getResultArray();
        $this->notificarUsuarios(array_column($usuarios, 'idusuario'), $claveEvento, $tipo, $titulo, $mensaje, $url);
    }

    public function usuariosTecnico(int $idTecnico): array
    {
        if ($idTecnico <= 0) {
            return [];
        }
        $usuarios = $this->db->table('tecnicos t')
            ->select('u.idusuario')
            ->join('usuarios u', 'u.idpersona = t.idpersona')
            ->where('t.idtecnico', $idTecnico)
            ->where('u.estado', 1)
            ->get()->getResultArray();
        return array_map('intval', array_column($usuarios, 'idusuario'));
    }

    public function marcarTransferenciaRecibida(int $idTransferencia, int $idUsuario): void
    {
        $actualizado = $this->db->table('notificaciones')
            ->where('idtransferencia', $idTransferencia)
            ->where('idusuario', $idUsuario)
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

    public function generarRecordatoriosDiarios(): int
    {
        if (!$this->db->transBegin()) {
            throw new RuntimeException('No se pudo iniciar el proceso diario de notificaciones.');
        }
        try {
            $fecha = date('Y-m-d');
            $insert = $this->db->DBDriver === 'MySQLi' ? 'INSERT IGNORE' : 'INSERT OR IGNORE';
            $resultado = $this->db->query(
                $insert . ' INTO notificaciones_tareas_diarias (fecha, tarea, created_at) VALUES (?, ?, ?)',
                [$fecha, self::DAILY_TASK, date('Y-m-d H:i:s')]
            );
            if ($resultado === false) {
                throw new RuntimeException('No se pudo reservar el proceso diario de notificaciones.');
            }
            if ($this->db->affectedRows() === 0) {
                if (!$this->db->transCommit()) {
                    throw new RuntimeException('No se pudo cerrar el proceso diario de notificaciones.');
                }
                return 0;
            }

            $cantidad = $this->generarCotizacionesPorVencer($fecha);
            $cantidad += $this->generarServiciosRetrasados();
            $cantidad += $this->generarEntregasDeHoy($fecha);
            if (!$this->db->transStatus() || !$this->db->transCommit()) {
                throw new RuntimeException('No se pudieron confirmar los recordatorios diarios.');
            }
            return $cantidad;
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function generarRecordatoriosCotizacionesPendientes(): int
    {
        return $this->generarCotizacionesPorVencer(date('Y-m-d'));
    }

    public function generarRecordatorioCotizacion(int $idCotizacion, string $numero, string $fechaVencimiento, int $idUsuario): void
    {
        $hoy = date('Y-m-d');
        $limite = date('Y-m-d', strtotime($hoy . ' +3 days'));
        if ($fechaVencimiento < $hoy || $fechaVencimiento > $limite) {
            return;
        }

        $this->crearUnaVez(
            $idUsuario,
            'cotizacion-vence:' . $idCotizacion . ':' . $fechaVencimiento,
            self::TYPE_QUOTE_EXPIRING,
            'Cotización próxima a vencer',
            $numero . ' vence el ' . date('d/m/Y', strtotime($fechaVencimiento)) . '.',
            'admin/cotizaciones/detalles/' . $idCotizacion
        );
    }

    private function generarCotizacionesPorVencer(string $fecha): int
    {
        $limite = date('Y-m-d', strtotime($fecha . ' +3 days'));
        $cotizaciones = $this->db->query(
            "SELECT c.idcotizacion, c.numero, c.fechavencimiento, c.idusuario
             FROM cotizacion c
             JOIN estadocotizacion e ON e.idestado = c.idestado
             WHERE e.codigo IN ('EMITIDA', 'ACEPTADA')
               AND c.fechavencimiento BETWEEN ? AND ?",
            [$fecha, $limite]
        )->getResultArray();
        foreach ($cotizaciones as $cotizacion) {
            $vence = (string) $cotizacion['fechavencimiento'];
            $this->crearUnaVez(
                (int) $cotizacion['idusuario'],
                'cotizacion-vence:' . $cotizacion['idcotizacion'] . ':' . $vence,
                self::TYPE_QUOTE_EXPIRING,
                'Cotización próxima a vencer',
                $cotizacion['numero'] . ' vence el ' . date('d/m/Y', strtotime($vence)) . '.',
                'admin/cotizaciones/detalles/' . (int) $cotizacion['idcotizacion']
            );
        }
        return count($cotizaciones);
    }

    private function generarServiciosRetrasados(): int
    {
        $ordenes = $this->db->query(
            "SELECT os.idorden, os.idtecnico, os.idusuario_crea, os.fecha_fin
             FROM ordenes_servicio os
             WHERE os.estado IN ('PROGRAMADO', 'EN_PROCESO')
               AND os.fecha_fin IS NOT NULL AND os.fecha_fin < ?",
            [date('Y-m-d H:i:s')]
        )->getResultArray();
        foreach ($ordenes as $orden) {
            $usuarios = $this->usuariosTecnico((int) $orden['idtecnico']);
            $usuarios[] = (int) $orden['idusuario_crea'];
            $clave = 'servicio-retrasado:' . $orden['idorden'] . ':' . $orden['fecha_fin'];
            $mensaje = 'La orden OS-' . $orden['idorden'] . ' superó su fecha programada de finalización.';
            $this->notificarUsuarios($usuarios, $clave, self::TYPE_SERVICE_DELAYED, 'Reparación retrasada', $mensaje, 'admin/servicios/detalles/' . (int) $orden['idorden']);
            $this->notificarAdministradores($clave, self::TYPE_SERVICE_DELAYED, 'Reparación retrasada', $mensaje, 'admin/servicios/detalles/' . (int) $orden['idorden']);
        }
        return count($ordenes);
    }

    private function generarEntregasDeHoy(string $fecha): int
    {
        $entregas = $this->db->query(
            "SELECT e.identrega, e.idtecnico, e.fecha_programada, v.idlocal, v.serie, v.numero
             FROM entregas e
             JOIN ventas v ON v.idventa = e.idventa
             WHERE e.fecha_programada = ? AND e.estado IN ('PENDIENTE', 'REPROGRAMADO', 'EN_CAMINO')",
            [$fecha]
        )->getResultArray();
        foreach ($entregas as $entrega) {
            $usuarios = $this->usuariosTecnico((int) $entrega['idtecnico']);
            $numero = trim((string) $entrega['serie'] . '-' . (string) $entrega['numero'], '-');
            $mensaje = 'La entrega de la venta ' . $numero . ' está programada para hoy.';
            $clave = 'entrega-hoy:' . $entrega['identrega'] . ':' . $fecha;
            $this->notificarUsuarios($usuarios, $clave, self::TYPE_DELIVERY_TODAY, 'Entrega programada para hoy', $mensaje, 'admin/entregas');
            $this->notificarUsuariosDeLocal((int) $entrega['idlocal'], ['Administrador', 'Operador', 'Vendedor'], $clave, self::TYPE_DELIVERY_TODAY, 'Entrega programada para hoy', $mensaje, 'admin/entregas');
        }
        return count($entregas);
    }

    private function validarDatos(int $idUsuario, string $tipo, string $titulo, string $mensaje, string $url): void
    {
        if ($idUsuario <= 0 || $tipo === '' || $titulo === '' || $mensaje === '' || $url === '') {
            throw new InvalidArgumentException('Los datos de la notificación no son válidos.');
        }
        if (!preg_match('/^[A-Z0-9_]{1,30}$/D', $tipo) || !str_starts_with($url, 'admin/')
            || str_contains($url, '..') || str_contains($url, '\\')
            || parse_url($url, PHP_URL_SCHEME) !== null || parse_url($url, PHP_URL_HOST) !== null) {
            throw new InvalidArgumentException('El tipo o destino de la notificación no es válido.');
        }
    }
}
