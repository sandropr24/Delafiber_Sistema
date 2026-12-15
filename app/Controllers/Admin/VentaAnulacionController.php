<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Services\CajaService;
use App\Services\VentaAnulacionService;

class VentaAnulacionController extends BaseController
{
    private function rolActual($db, int $idUsuario): ?string
    {
        $usuario = $db->table('usuarios u')
            ->select('roles.rol')
            ->join('roles', 'roles.idrol = u.idrol')
            ->where('u.idusuario', $idUsuario)
            ->where('u.estado', 1)
            ->get()->getRowArray();

        return $usuario ? trim((string) $usuario['rol']) : null;
    }

    public function reembolsar(int $idAnulacion)
    {
        $idUsuario = (int) session()->get('idusuario');
        $db = \Config\Database::connect();
        $acta = $db->table('anulaciones_comerciales')->select('idventa')->where('idanulacion', $idAnulacion)->get()->getRowArray();
        $destino = 'admin/ventas' . ($acta ? '/detalles/' . (int) $acta['idventa'] : '');
        try {
            (new CajaService($db))->reembolsar(
                $idAnulacion,
                (int) $this->request->getPost('idpagoventa'),
                (int) $this->request->getPost('idapertura'),
                $this->request->getPost('monto'),
                trim((string) $this->request->getPost('referencia')),
                $idUsuario,
                trim((string) $this->request->getPost('token_operacion'))
            );
            return redirect()->to($destino)->with('success', 'Reembolso registrado y descontado del arqueo de caja.');
        } catch (\Throwable $e) {
            log_message('error', 'Registrar reembolso: ' . $e->getMessage());
            return redirect()->to($destino)->with('error', $e instanceof \InvalidArgumentException ? $e->getMessage() : 'No se pudo registrar el reembolso.');
        }
    }

    public function solicitar(int $idVenta)
    {
        $idUsuario = (int) session()->get('idusuario');
        $motivo = trim((string) $this->request->getPost('motivo'));
        $destino = 'admin/ventas/detalles/' . $idVenta;

        if ($idVenta < 1 || $idUsuario < 1 || mb_strlen($motivo) < 15 || mb_strlen($motivo) > 2000) {
            return redirect()->to($destino)->with('error', 'Ingresa un motivo de 15 a 2000 caracteres.');
        }

        $db = \Config\Database::connect();
        $rol = $this->rolActual($db, $idUsuario);
        if (!in_array($rol, ['Administrador', 'Vendedor'], true)) {
            return redirect()->to('admin/ventas')->with('error', 'No tienes permiso para solicitar anulaciones.');
        }

        $db->transBegin();
        try {
            $venta = $db->query(
                'SELECT idventa, idvendedor, idlocal, fechaanulacion FROM ventas WHERE idventa = ? FOR UPDATE',
                [$idVenta]
            )->getRowArray();

            if (!$venta || $venta['fechaanulacion'] !== null) {
                throw new \RuntimeException('La venta no existe o ya fue anulada.');
            }

            if ($rol === 'Vendedor') {
                $idLocalSession = (int) session()->get('idlocal');
                $esPropia = (int) $venta['idvendedor'] === $idUsuario;
                $esSuLocal = $idLocalSession > 0 && (int) $venta['idlocal'] === $idLocalSession;
                if (!$esPropia && !$esSuLocal) {
                    throw new \RuntimeException('Solo puedes solicitar la anulación de ventas propias o de tu local.');
                }
            }

            $anulable = (new VentaAnulacionService($db))->verificarAnulable($idVenta);
            if (!$anulable['ok']) {
                throw new \RuntimeException($anulable['motivo']);
            }

            $entrega = $db->table('entregas')->select('estado, fechaentrega')
                ->where('idventa', $idVenta)->get()->getRowArray();

            $estadosPermitidosEntrega = ['CANCELADO', 'PENDIENTE', 'RECHAZADO', 'REPROGRAMADO', 'INCIDENCIA'];
            if (!$entrega || !in_array((string) $entrega['estado'], $estadosPermitidosEntrega, true) || !empty($entrega['fechaentrega'])) {
                throw new \RuntimeException('La entrega no es cancelable ni está cancelada.');
            }

            $existente = $db->table('solicitudes_anulacion')
                ->where('idventa', $idVenta)
                ->whereIn('estado', ['PENDIENTE', 'AUTORIZADA'])
                ->countAllResults();

            if ($existente) {
                throw new \RuntimeException('Esta venta ya tiene una solicitud pendiente o autorizada.');
            }

            if (!$db->table('solicitudes_anulacion')->insert([
                'idventa' => $idVenta,
                'idsolicitante' => $idUsuario,
                'motivo' => $motivo,
                'estado' => 'PENDIENTE',
                'fecha_solicitud' => date('Y-m-d H:i:s')
            ])) {
                throw new \RuntimeException('No se pudo registrar la solicitud.');
            }

            if ($db->transStatus() === false) {
                throw new \RuntimeException('La base de datos rechazó la operación.');
            }

            $db->transCommit();
            return redirect()->to($destino)->with('success', 'Solicitud registrada. La venta, el pago y el inventario siguen intactos.');
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Solicitar anulación: ' . $e->getMessage());
            return redirect()->to($destino)->with('error', $e->getMessage());
        }
    }

    public function revisar(int $idSolicitud)
    {
        $idUsuario = (int) session()->get('idusuario');
        $db = \Config\Database::connect();

        if ($idUsuario < 1 || $this->rolActual($db, $idUsuario) !== 'Administrador') {
            return redirect()->to('admin/ventas')->with('error', 'Solo un administrador puede revisar solicitudes.');
        }

        $decision = (string) $this->request->getPost('decision');
        $observacion = trim((string) ($this->request->getPost('observacion') ?? $this->request->getPost('observacion_inventario')));

        if (
            !in_array($decision, ['AUTORIZADA', 'RECHAZADA'], true)
            || mb_strlen($observacion) < 10 || mb_strlen($observacion) > 2000
        ) {
            return redirect()->to('admin/ventas')->with('error', 'Elige una decisión e indica una observación de 10 a 2000 caracteres.');
        }

        $db->transBegin();
        $destino = 'admin/ventas';

        try {
            $referencia = $db->table('solicitudes_anulacion')
                ->select('idventa')
                ->where('idsolicitud', $idSolicitud)
                ->get()->getRowArray();

            if (!$referencia) {
                throw new \RuntimeException('Solicitud no encontrada.');
            }

            $idVenta = (int) $referencia['idventa'];
            $destino = 'admin/ventas/detalles/' . $idVenta;

            $venta = $db->query(
                'SELECT fechaanulacion FROM ventas WHERE idventa = ? FOR UPDATE',
                [$idVenta]
            )->getRowArray();

            $solicitud = $db->query(
                'SELECT * FROM solicitudes_anulacion WHERE idsolicitud = ? FOR UPDATE',
                [$idSolicitud]
            )->getRowArray();

            if (!$solicitud || $solicitud['estado'] !== 'PENDIENTE') {
                throw new \RuntimeException('La solicitud ya fue revisada o no existe.');
            }

            if (!$venta || $venta['fechaanulacion'] !== null) {
                throw new \RuntimeException('La venta ya no admite una autorización.');
            }

            if ($decision === 'AUTORIZADA') {
                if ((int) $solicitud['idsolicitante'] === $idUsuario && config('Anulacion')->requiereRevisorDistinto) {
                    throw new \RuntimeException('La anulación debe ser autorizada por un administrador distinto al solicitante.');
                }

                $entrega = $db->table('entregas')->select('estado, fechaentrega')
                    ->where('idventa', $idVenta)->get()->getRowArray();

                $estadosPermitidosEntrega = ['CANCELADO', 'PENDIENTE', 'RECHAZADO', 'REPROGRAMADO', 'INCIDENCIA'];
                if (!$entrega || !in_array((string) $entrega['estado'], $estadosPermitidosEntrega, true) || !empty($entrega['fechaentrega'])) {
                    throw new \RuntimeException('La entrega no es cancelable ni está cancelada.');
                }
            }

            $actualizado = $db->table('solicitudes_anulacion')
                ->where('idsolicitud', $idSolicitud)
                ->where('estado', 'PENDIENTE')
                ->update([
                    'estado' => $decision,
                    'idrevisor' => $idUsuario,
                    'observacion_revision' => $observacion,
                    'fecha_revision' => date('Y-m-d H:i:s')
                ]);

            if (!$actualizado || $db->affectedRows() !== 1) {
                throw new \RuntimeException('No se pudo registrar la decisión.');
            }

            if ($db->transStatus() === false) {
                throw new \RuntimeException('La base de datos rechazó la revisión.');
            }

            $db->transCommit();

            $mensaje = $decision === 'AUTORIZADA'
                ? 'Trámite autorizado. La venta NO está anulada y el dinero y las reservas NO se han modificado.'
                : 'Solicitud rechazada y decisión registrada en el historial.';

            return redirect()->to($destino)->with('success', $mensaje);
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Revisar solicitud anulación: ' . $e->getMessage());
            return redirect()->to($destino)->with('error', $e->getMessage());
        }
    }

    public function autorizarYEjecutar(int $idSolicitud)
    {
        $idUsuario = (int) session()->get('idusuario');
        $db = \Config\Database::connect();

        if ($idUsuario <= 0 || $this->rolActual($db, $idUsuario) !== 'Administrador') {
            return redirect()->to('admin/ventas')->with('error', 'Solo un administrador puede autorizar y ejecutar anulaciones.');
        }

        $confirmado = (string) $this->request->getPost('inventario_verificado');
        $observacion = trim((string) $this->request->getPost('observacion_inventario'));

        if ($confirmado !== '1' || mb_strlen($observacion) < 15 || mb_strlen($observacion) > 1000) {
            return redirect()->to('admin/ventas')->with('error', 'Confirma el control físico e indica una observación de 15 a 1000 caracteres.');
        }

        $destino = 'admin/ventas';
        $db->transBegin();

        try {
            $referencia = $db->table('solicitudes_anulacion')
                ->select('idventa')
                ->where('idsolicitud', $idSolicitud)
                ->get()->getRowArray();

            if (!$referencia) {
                throw new \RuntimeException('Solicitud inexistente.');
            }

            $idVenta = (int) $referencia['idventa'];
            $destino = 'admin/ventas/detalles/' . $idVenta;

            $venta = $db->query(
                'SELECT * FROM ventas WHERE idventa = ? FOR UPDATE',
                [$idVenta]
            )->getRowArray();

            $solicitud = $db->query(
                'SELECT * FROM solicitudes_anulacion WHERE idsolicitud = ? FOR UPDATE',
                [$idSolicitud]
            )->getRowArray();

            $entrega = $db->query(
                'SELECT * FROM entregas WHERE idventa = ? FOR UPDATE',
                [$idVenta]
            )->getRowArray();

            if (!$solicitud || $solicitud['estado'] !== 'PENDIENTE') {
                throw new \RuntimeException('La solicitud ya fue revisada o no existe.');
            }

            $esMismoUsuario = (int) $solicitud['idsolicitante'] === $idUsuario;
            if ($esMismoUsuario && config('Anulacion')->requiereRevisorDistinto) {
                throw new \RuntimeException('La anulación debe ser autorizada por un administrador distinto al solicitante.');
            }

            // $ahora ya definido al cancelar entrega si aplicó
            $actualizado = $db->table('solicitudes_anulacion')
                ->where('idsolicitud', $idSolicitud)
                ->where('estado', 'PENDIENTE')
                ->update([
                    'estado' => 'AUTORIZADA',
                    'idrevisor' => $idUsuario,
                    'observacion_revision' => $observacion,
                    'fecha_revision' => $ahora,
                    'autoautorizada' => $esMismoUsuario ? 1 : 0,
                ]);

            if (!$actualizado || $db->affectedRows() !== 1) {
                throw new \RuntimeException('No se pudo autorizar la solicitud.');
            }

            $estadoReembolso = $this->ejecutarAnulacionInterna(
                $db,
                $idSolicitud,
                $idVenta,
                $idUsuario,
                $observacion,
                $venta,
                $solicitud,
                $entrega,
                $esMismoUsuario
            );

            if ($db->transStatus() === false) {
                throw new \RuntimeException('Error al confirmar la transacción de anulación.');
            }

            $db->transCommit();

            return redirect()->to($destino)->with(
                'success',
                $estadoReembolso['estadoReembolso'] === 'PENDIENTE'
                    ? 'Venta anulada y reservas liberadas. Reembolso de S/ ' . number_format($estadoReembolso['pagado'], 2) . ' PENDIENTE; no se ha devuelto dinero automáticamente.'
                    : 'Venta anulada y reservas liberadas. Sin pagos registrados para reembolsar.'
            );
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Autorizar y ejecutar anulación: ' . $e->getMessage());
            return redirect()->to($destino)->with('error', $e->getMessage());
        }
    }

    public function ejecutar(int $idSolicitud)
    {
        $idUsuario = (int) session()->get('idusuario');
        $db = \Config\Database::connect();

        if ($idUsuario <= 0 || $this->rolActual($db, $idUsuario) !== 'Administrador') {
            return redirect()->to('admin/ventas')->with('error', 'Solo un administrador puede ejecutar anulaciones.');
        }

        $confirmado = (string) $this->request->getPost('inventario_verificado');
        $observacion = trim((string) $this->request->getPost('observacion_inventario'));

        if ($confirmado !== '1' || mb_strlen($observacion) < 15 || mb_strlen($observacion) > 1000) {
            return redirect()->to('admin/ventas')->with('error', 'Confirma el control físico e indica una observación de 15 a 1000 caracteres.');
        }

        $destino = 'admin/ventas';
        $db->transBegin();

        try {
            $referencia = $db->table('solicitudes_anulacion')
                ->select('idventa')
                ->where('idsolicitud', $idSolicitud)
                ->get()->getRowArray();

            if (!$referencia) {
                throw new \RuntimeException('Solicitud inexistente.');
            }

            $idVenta = (int) $referencia['idventa'];
            $destino = 'admin/ventas/detalles/' . $idVenta;

            $venta = $db->query(
                'SELECT * FROM ventas WHERE idventa = ? FOR UPDATE',
                [$idVenta]
            )->getRowArray();

            $solicitud = $db->query(
                'SELECT * FROM solicitudes_anulacion WHERE idsolicitud = ? FOR UPDATE',
                [$idSolicitud]
            )->getRowArray();

            $entrega = $db->query(
                'SELECT * FROM entregas WHERE idventa = ? FOR UPDATE',
                [$idVenta]
            )->getRowArray();

            if (!$solicitud || $solicitud['estado'] !== 'AUTORIZADA') {
                throw new \RuntimeException('La solicitud no está autorizada para ejecutarse.');
            }

            $resultado = $this->ejecutarAnulacionInterna(
                $db,
                $idSolicitud,
                $idVenta,
                $idUsuario,
                $observacion,
                $venta,
                $solicitud,
                $entrega,
                false
            );

            if ($db->transStatus() === false) {
                throw new \RuntimeException('Error al confirmar la transacción de anulación.');
            }

            $db->transCommit();

            return redirect()->to($destino)->with(
                'success',
                $resultado['estadoReembolso'] === 'PENDIENTE'
                    ? 'Venta anulada y reservas liberadas. Reembolso de S/ ' . number_format($resultado['pagado'], 2) . ' PENDIENTE; no se ha devuelto dinero automáticamente.'
                    : 'Venta anulada y reservas liberadas. Sin pagos registrados para reembolsar.'
            );
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Ejecutar anulación comercial: ' . $e->getMessage());
            return redirect()->to($destino)->with('error', $e->getMessage());
        }
    }

    /**
     * Ejecuta la anulación comercial dentro de una transacción activa con bloqueos FOR UPDATE previos.
     *
     * @return array{estadoReembolso: string, pagado: float}
     */
    private function ejecutarAnulacionInterna(
        $db,
        int $idSolicitud,
        int $idVenta,
        int $idUsuario,
        string $observacion,
        ?array $venta,
        array $solicitud,
        ?array $entrega,
        bool $autoautorizada
    ): array {
            if (!$venta || $venta['fechaanulacion'] !== null) {
                throw new \RuntimeException('La venta no existe o ya está anulada.');
            }

            $anulable = (new VentaAnulacionService($db))->verificarAnulable($idVenta);
            if (!$anulable['ok']) {
                throw new \RuntimeException($anulable['motivo']);
            }

            if (!$entrega) {
                throw new \RuntimeException('No se encontró la entrega asociada a esta venta.');
            }

            $estadoEntrega = (string) $entrega['estado'];
            if (in_array($estadoEntrega, ['EN_CAMINO', 'ENTREGADO'], true) || !empty($entrega['fechaentrega'])) {
                throw new \RuntimeException('No se puede anular: la entrega está en camino o ya fue entregada.');
            }

            if (!in_array($estadoEntrega, ['CANCELADO', 'PENDIENTE', 'RECHAZADO', 'REPROGRAMADO', 'INCIDENCIA'], true)) {
                throw new \RuntimeException('Estado de entrega no válido para anulación.');
            }

            $ahora = date('Y-m-d H:i:s');

            if ($estadoEntrega !== 'CANCELADO') {
                $entregaActualizada = $db->table('entregas')
                    ->where('identrega', (int) $entrega['identrega'])
                    ->where('estado', $estadoEntrega)
                    ->update(['estado' => 'CANCELADO']);

                if (!$entregaActualizada || $db->affectedRows() !== 1) {
                    throw new \RuntimeException('No se pudo cancelar la entrega asociada.');
                }

                if (!$db->table('entrega_incidencias')->insert([
                    'identrega' => (int) $entrega['identrega'],
                    'idusuario' => $idUsuario,
                    'idtecnico' => !empty($entrega['idtecnico']) ? $entrega['idtecnico'] : null,
                    'tipo' => 'CANCELACION_ENTREGA',
                    'motivo' => (string) $solicitud['motivo'],
                    'estado_anterior' => $estadoEntrega,
                    'estado_nuevo' => 'CANCELADO',
                    'fechaintento' => $ahora,
                    'fechareprogramada' => null,
                    'created_at' => $ahora,
                ])) {
                    throw new \RuntimeException('No se pudo registrar la cancelación de la entrega.');
                }
            }

            $estadoCancelado = $db->query(
                "SELECT idestado FROM estadoventa WHERE LOWER(TRIM(estado)) IN ('cancelada','cancelado') LIMIT 1"
            )->getRowArray();

            if (!$estadoCancelado) {
                throw new \RuntimeException('Falta configurar el estado Cancelada en estadoventa.');
            }

            if ($db->tableExists('ordenes_servicio')) {
                $ordenVinculada = $db->query(
                    "SELECT idorden, estado FROM ordenes_servicio
                     WHERE idventa = ? AND estado <> 'CANCELADO'
                     LIMIT 1 FOR UPDATE",
                    [$idVenta]
                )->getRowArray();

                if ($ordenVinculada) {
                    throw new \RuntimeException(
                        'No se puede anular esta venta porque tiene la orden de servicio N.º ' .
                            $ordenVinculada['idorden'] . ' en estado ' .
                            $ordenVinculada['estado'] . '. Revísala antes de continuar.'
                    );
                }
            }

            $reservas = $db->query(
                'SELECT * FROM reservas_stock WHERE idventa = ? ORDER BY idkardex FOR UPDATE',
                [$idVenta]
            )->getResultArray();

            foreach ($reservas as $reserva) {
                if ($reserva['estado'] !== 'RESERVADO') {
                    throw new \RuntimeException('Hay reservas consumidas o liberadas. Utiliza el proceso de devolución/revisión.');
                }
            }

            $movimientosSalida = $db->table('movimientos')
                ->where('idventa', $idVenta)
                ->where('tipo', 'SALIDA')
                ->countAllResults();

            if ($movimientosSalida > 0) {
                throw new \RuntimeException('Se detectaron salidas en Kardex: no se permite anular sin devolución física.');
            }

            $productos = $db->query(
                'SELECT d.idproducto, SUM(d.cantidad) cantidad, MAX(p.controlaserie) controlaserie
                 FROM detventa d JOIN productos p ON p.idproducto = d.idproducto
                 WHERE d.idventa = ? AND p.controlastock = 1 GROUP BY d.idproducto
                 UNION ALL
                 SELECT c.idproducto, SUM(c.cantidad) cantidad, MAX(p.controlaserie) controlaserie
                 FROM venta_combo_componentes c JOIN detventa d ON d.iddetventa = c.iddetventa
                 JOIN productos p ON p.idproducto = c.idproducto
                 WHERE d.idventa = ? AND p.controlastock = 1 GROUP BY c.idproducto',
                [$idVenta, $idVenta]
            )->getResultArray();

            $esperados = [];
            $esperadosSeries = [];

            foreach ($productos as $producto) {
                $idProducto = (int) $producto['idproducto'];
                $esperados[$idProducto] = round(
                    ($esperados[$idProducto] ?? 0) + (float) $producto['cantidad'],
                    2
                );

                if ((int) $producto['controlaserie'] === 1) {
                    $esperadosSeries[$idProducto] = round(
                        ($esperadosSeries[$idProducto] ?? 0) + (float) $producto['cantidad'],
                        2
                    );
                }
            }

            if (count($esperados) !== count($reservas)) {
                throw new \RuntimeException('Cantidad de reservas inconsistente con los productos de la venta.');
            }

            foreach ($reservas as $reserva) {
                $kardex = $db->query(
                    'SELECT idkardex, idproducto, idlocal, stockactual
                     FROM kardex WHERE idkardex = ? FOR UPDATE',
                    [(int) $reserva['idkardex']]
                )->getRowArray();

                if (!$kardex || (int) $kardex['idlocal'] !== (int) $venta['idlocal']) {
                    throw new \RuntimeException('La reserva apunta a un almacén o Kardex incorrecto.');
                }

                $idProducto = (int) $kardex['idproducto'];

                if ((float) $kardex['stockactual'] + 0.001 < (float) $reserva['cantidad']) {
                    throw new \RuntimeException('El stock físico registrado no cubre la reserva. Verifica el almacén.');
                }

                if (
                    !isset($esperados[$idProducto])
                    || abs((float) $reserva['cantidad'] - $esperados[$idProducto]) > 0.001
                    || (float) $reserva['cantidad'] <= 0
                ) {
                    throw new \RuntimeException('Las cantidades reservadas no coinciden con el detalle de venta.');
                }

                unset($esperados[$idProducto]);
            }

            if ($esperados) {
                throw new \RuntimeException('Existen productos sin su respectiva reserva.');
            }

            $series = $db->query(
                'SELECT s.idserie, s.idproducto, s.estado, s.idlocal FROM series s
                 INNER JOIN detventa d ON d.iddetventa = s.iddetventa
                 WHERE d.idventa = ? ORDER BY s.idserie FOR UPDATE',
                [$idVenta]
            )->getResultArray();

            $cantidadesSeries = [];

            foreach ($series as $serie) {
                $idProducto = (int) $serie['idproducto'];

                if (
                    $serie['estado'] !== 'RESERVADO'
                    || (int) $serie['idlocal'] !== (int) $venta['idlocal']
                ) {
                    throw new \RuntimeException('Serie asignada con estado o local incorrecto: ' . $serie['idserie']);
                }

                $cantidadesSeries[$idProducto] = ($cantidadesSeries[$idProducto] ?? 0) + 1;
            }

            foreach ($esperadosSeries as $idProducto => $cantidad) {
                if (abs($cantidad - (float) ($cantidadesSeries[$idProducto] ?? 0)) > 0.001) {
                    throw new \RuntimeException('Las series reservadas no coinciden con la venta.');
                }
                unset($cantidadesSeries[$idProducto]);
            }

            if ($cantidadesSeries) {
                throw new \RuntimeException('Existen series de productos que no deberían estar reservadas.');
            }

            $pagos = $db->query(
                'SELECT idpagoventa, monto FROM pagoventa
                 WHERE idventa = ? ORDER BY idpagoventa FOR UPDATE',
                [$idVenta]
            )->getResultArray();

            $centimos = 0;

            foreach ($pagos as $pago) {
                $monto = (float) $pago['monto'];

                if ($monto <= 0) {
                    throw new \RuntimeException('Se detectó un cobro de importe no válido.');
                }

                $centimos += (int) round($monto * 100);
            }

            $pagado = round($centimos / 100, 2);

            if ($pagado > (float) $venta['total'] + 0.01) {
                throw new \RuntimeException('Los pagos superan el total de la venta. Revisa el cobro antes de anular.');
            }

            // $ahora ya definido al cancelar entrega si aplicó

            foreach ($series as $serie) {
                $actualizado = $db->table('series')
                    ->where('idserie', (int) $serie['idserie'])
                    ->where('estado', 'RESERVADO')
                    ->update([
                        'estado' => 'EN_STOCK',
                        'iddetventa' => null
                    ]);

                if (!$actualizado || $db->affectedRows() !== 1) {
                    throw new \RuntimeException('No se pudo liberar la serie ' . $serie['idserie']);
                }
            }

            foreach ($reservas as $reserva) {
                $actualizado = $db->table('reservas_stock')
                    ->where('idreserva', (int) $reserva['idreserva'])
                    ->where('estado', 'RESERVADO')
                    ->update([
                        'estado' => 'LIBERADO',
                        'updated_at' => $ahora
                    ]);

                if (!$actualizado || $db->affectedRows() !== 1) {
                    throw new \RuntimeException('No se pudo liberar la reserva de stock.');
                }
            }

            $actualizado = $db->table('ventas')
                ->where('idventa', $idVenta)
                ->where('fechaanulacion', null)
                ->update([
                    'idestado' => (int) $estadoCancelado['idestado'],
                    'fechaanulacion' => $ahora,
                    'idusuarioanula' => $idUsuario,
                    'motivoanulacion' => mb_substr((string) $solicitud['motivo'], 0, 150)
                ]);

            if (!$actualizado || $db->affectedRows() !== 1) {
                throw new \RuntimeException('No se pudo anular la venta.');
            }

            $estadoReembolso = $pagado > 0 ? 'PENDIENTE' : 'NO_APLICA';

            if (!$db->table('anulaciones_comerciales')->insert([
                'idventa' => $idVenta,
                'idsolicitud' => $idSolicitud,
                'idusuario' => $idUsuario,
                'fecha_anulacion' => $ahora,
                'observacion_inventario' => $observacion,
                'monto_pagado' => $pagado,
                'monto_pendiente_reembolso' => $pagado,
                'estado_reembolso' => $estadoReembolso
            ])) {
                throw new \RuntimeException('No se pudo guardar el acta de anulación.');
            }

            $mensajeNotif = $autoautorizada
                ? 'La venta #' . $idVenta . ' fue autoautorizada y anulada por el mismo solicitante. Reembolso pendiente: S/ ' . number_format($pagado, 2) . '.'
                : 'La venta #' . $idVenta . ' fue anulada. Reembolso pendiente: S/ ' . number_format($pagado, 2) . '.';

            (new \App\Services\NotificationService($db))->notificarAdministradores(
                'venta-anulada:' . $idVenta,
                \App\Services\NotificationService::TYPE_SALE_VOIDED,
                $autoautorizada ? 'Venta anulada (autoautorizada)' : 'Venta anulada',
                $mensajeNotif,
                'admin/ventas/detalles/' . $idVenta,
                $autoautorizada ? $idUsuario : null
            );

            return [
                'estadoReembolso' => $estadoReembolso,
                'pagado' => $pagado,
            ];
    }
}
