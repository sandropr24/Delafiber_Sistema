<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('css/ventas/interfaz.css') ?>?v=<?= filemtime(FCPATH . 'css/ventas/interfaz.css') ?>">
<?= $this->endSection() ?>
<?= $this->section('contenido') ?>
<?php
$idVenta = (int) ($venta['idventa'] ?? 0);
$moneda = static fn($valor): string => 'S/ ' . number_format((float) $valor, 2);
$fecha = static function ($valor): string {
    if (empty($valor)) return 'No registrada';
    $timestamp = strtotime((string) $valor);
    return $timestamp ? date('d/m/Y H:i', $timestamp) : (string) $valor;
};
$valor = static function ($fila, array $campos, $predeterminado = null) {
    foreach ($campos as $campo) {
        if (isset($fila[$campo]) && $fila[$campo] !== '') return $fila[$campo];
    }
    return $predeterminado;
};
$numero = trim((string) ($venta['numero'] ?? ''));
$serie = trim((string) ($venta['serie'] ?? ''));
$comprobante = trim(($serie !== '' ? $serie . '-' : '') . $numero);
$tipoDescuento = strtoupper((string) ($venta['tipodescuento'] ?? 'NINGUNO'));
$valorDescuento = (float) ($venta['valordescuento'] ?? 0);
$total = (float) ($venta['total'] ?? 0);
$totalPagado = 0.0;
$subtotalCalculado = 0.0;
$puedeCalcularSubtotal = !empty($detalles);
foreach ($detalles as $detalle) {
    $cantidad = (float) $valor($detalle, ['cantidad'], 0);
    $importe = $valor($detalle, ['subtotal', 'importe', 'total']);
    if ($importe === null) {
        $precio = $valor($detalle, ['precioventa', 'precio_unitario', 'precio']);
        $importe = $precio !== null ? $cantidad * (float) $precio : null;
    }
    if ($importe === null) $puedeCalcularSubtotal = false;
    else $subtotalCalculado += (float) $importe;
}
foreach ($pagos as $pago) $totalPagado += (float) $valor($pago, ['monto', 'importe', 'cantidad'], 0);
$subtotal = $valor($venta, ['subtotal']);
if ($subtotal === null && $puedeCalcularSubtotal) $subtotal = $subtotalCalculado;
$descuentoAplicado = $valor($venta, ['montodescuento', 'descuento', 'totaldescuento']);
if ($descuentoAplicado === null && $subtotal !== null) {
    $descuentoAplicado = max(0, (float) $subtotal - $total);
}
$estadoEntrega = (string) ($entregaComercial['estado'] ?? 'Sin registro');
$ventaAnulada = !empty($venta['fechaanulacion']) || !empty($anulacionComercial);
$entregaCancelada = $estadoEntrega === 'CANCELADO';
$entregaCancelableOCancelada = in_array($estadoEntrega, ['CANCELADO', 'PENDIENTE', 'RECHAZADO', 'REPROGRAMADO', 'INCIDENCIA'], true) && empty($entregaComercial['fechaentrega']);
$esAnulable = !empty($verificacionAnulable['ok']);
$puedeSolicitarAnulacion = !empty($puedeSolicitar) && !$ventaAnulada && $entregaCancelableOCancelada && !$solicitudActiva && $esAnulable;
$esAdministradorAnulacion = !empty($puedeAutorizar);
$puedeDevolver = ($estadoEntrega === 'ENTREGADO') && (session('rol') === 'Administrador') && !$ventaAnulada;
$esVentaCuotas = ($venta['formapago'] ?? '') === 'CUOTAS';
$cuotasPorId = array_column($cuotas ?? [], null, 'idcuota');

?>
<div class="container-fluid df-ventas ventas-detalle">
    <nav class="ventas-breadcrumb" aria-label="Ruta de navegación">
        <a href="<?= base_url('admin/ventas') ?>">Ventas</a><i class="bi bi-chevron-right" aria-hidden="true"></i><span aria-current="page">Detalle de venta</span>
    </nav>
    <header class="ventas-page-heading">
        <div>
            <h1>Venta <?= esc($comprobante !== '' ? $comprobante : '#' . $idVenta) ?></h1>
            <p>Consulta los artículos, el pago y el seguimiento de esta operación.</p>
        </div>
        <div class="ventas-heading-acciones">
            <?php if ($puedeDevolver): ?><button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#modalDevolucion"><i class="bi bi-arrow-return-left" aria-hidden="true"></i> Registrar devolución</button><?php endif; ?>
            <?php if (session('rol') === 'Administrador'): ?><a href="<?= base_url('admin/garantias/crear?venta=' . $idVenta) ?>" class="btn ventas-btn-secundario"><i class="bi bi-shield-check" aria-hidden="true"></i> Registrar garantía</a><?php endif; ?>
            <a href="<?= base_url('admin/ventas/nota-pdf/' . $idVenta) ?>" class="btn ventas-btn-secundario" target="_blank" rel="noopener"><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i> Nota de venta</a>
            <a href="<?= base_url('admin/ventas') ?>" class="btn ventas-btn-secundario"><i class="bi bi-arrow-left" aria-hidden="true"></i> Volver al historial</a>
        </div>
    </header>

    <div class="ventas-detalle-layout">
        <div class="ventas-detalle-principal">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header ventas-section-header"><span class="ventas-resumen-icono"><i class="bi bi-person-vcard" aria-hidden="true"></i></span>
                    <div>
                        <h2>Información de la venta</h2>
                        <p>Cliente, comprobante y local de atención.</p>
                    </div>
                </div>
                <div class="card-body">
                    <dl class="row mb-0 gy-2 small">
                        <dt class="col-sm-4 text-muted">Cliente</dt>
                        <dd class="col-sm-8 mb-0"><?= esc($venta['cliente'] ?: 'No identificado') ?></dd>
                        <dt class="col-sm-4 text-muted">Documento</dt>
                        <dd class="col-sm-8 mb-0"><?= esc($venta['numerodoc'] ?: 'No registrado') ?></dd>
                        <dt class="col-sm-4 text-muted">Local / Sucursal</dt>
                        <dd class="col-sm-8 mb-0"><?= esc($venta['local'] ?: 'No asignado') ?></dd>
                        <dt class="col-sm-4 text-muted">Comprobante</dt>
                        <dd class="col-sm-8 mb-0"><?= esc((string) ($venta['tipodocumento'] ?? 'No especificado')) ?><?= $comprobante !== '' ? ' · ' . esc($comprobante) : '' ?></dd>
                        <dt class="col-sm-4 text-muted">Fecha</dt>
                        <dd class="col-sm-8 mb-0"><?= esc($fecha($venta['fecha'] ?? null)) ?></dd>
                        <dt class="col-sm-4 text-muted">Estado de venta</dt>
                        <dd class="col-sm-8 mb-0"><?= esc((string) ($venta['estado'] ?? ('ID ' . ($venta['idestado'] ?? 'No registrado')))) ?></dd>
                    </dl>
                </div>
            </div>

            <div class="card shadow-sm border-0 mb-3">
                <div class="card-header ventas-section-header"><span class="ventas-resumen-icono"><i class="bi bi-box-seam" aria-hidden="true"></i></span>
                    <div>
                        <h2>Artículos de la venta</h2>
                        <p>Productos, servicios y combos incluidos.</p>
                    </div><span class="ventas-etiqueta ms-auto"><?= count($detalles) ?> artículos</span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-3">Artículo</th>
                                    <th class="text-end">Cantidad</th>
                                    <th class="text-end">Precio unitario</th>
                                    <th class="text-end pe-3">Importe</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($detalles)): ?>
                                    <tr>
                                        <td colspan="4" class="text-center text-muted py-4">No hay artículos registrados.</td>
                                    </tr>
                                    <?php else: foreach ($detalles as $detalle): ?>
                                        <?php
                                        $cantidad = (float) $valor($detalle, ['cantidad'], 0);
                                        $precio = $valor($detalle, ['precioventa', 'precio_unitario', 'precio']);
                                        $importe = $valor($detalle, ['subtotal', 'importe', 'total']);
                                        if ($importe === null && $precio !== null) $importe = $cantidad * (float) $precio;
                                        ?>
                                        <tr>
                                            <td class="ps-3 fw-medium"><?= esc($detalle['producto'] ?? ('Producto #' . ($detalle['idproducto'] ?? ''))) ?></td>
                                            <td class="text-end"><?= esc(number_format($cantidad, 2)) ?></td>
                                            <td class="text-end"><?= $precio === null ? '—' : esc($moneda($precio)) ?></td>
                                            <td class="text-end pe-3"><?= $importe === null ? '—' : esc($moneda($importe)) ?></td>
                                        </tr>
                                <?php endforeach;
                                endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <?php if ($esVentaCuotas): ?>
                <div class="card shadow-sm border-0 mb-3">
                    <div class="card-header ventas-section-header"><span class="ventas-resumen-icono"><i class="bi bi-calendar2-week" aria-hidden="true"></i></span>
                        <div>
                            <h2>Cronograma de cuotas</h2>
                            <p>Pago inicial: <?= esc($moneda($venta['montoinicial'] ?? 0)) ?> · <?= (int) ($venta['nrocuotas'] ?? count($cuotas ?? [])) ?> cuotas <?= esc(mb_strtolower((string) ($venta['frecuenciacuotas'] ?? ''))) ?></p>
                        </div>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th class="ps-3">Cuota</th>
                                        <th>Vencimiento</th>
                                        <th>Estado</th>
                                        <th class="text-end">Importe</th>
                                        <th class="text-end">Pagado</th>
                                        <th class="text-end pe-3">Pendiente</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($cuotas ?? [] as $cuota): $pendienteCuota = max(0, (float) $cuota['monto'] - (float) $cuota['montopagado']);
                                        $vencida = $cuota['estado'] !== 'PAGADA' && $cuota['fechavencimiento'] < date('Y-m-d'); ?>
                                        <tr>
                                            <td class="ps-3 fw-semibold">N.º <?= (int) $cuota['nrocuota'] ?></td>
                                            <td><?= esc(date('d/m/Y', strtotime($cuota['fechavencimiento']))) ?></td>
                                            <td><?php if ($vencida): ?><span class="badge text-bg-danger">Vencida</span><?php elseif ($cuota['estado'] === 'PAGADA'): ?><span class="badge text-bg-success">Pagada</span><?php elseif ($cuota['estado'] === 'PARCIAL'): ?><span class="badge text-bg-warning">Parcial</span><?php else: ?><span class="badge text-bg-secondary">Pendiente</span><?php endif; ?></td>
                                            <td class="text-end"><?= esc($moneda($cuota['monto'])) ?></td>
                                            <td class="text-end"><?= esc($moneda($cuota['montopagado'])) ?></td>
                                            <td class="text-end pe-3 fw-semibold"><?= esc($moneda($pendienteCuota)) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <div class="row g-3 mb-3">
                <div class="col-lg-6">
                    <div class="card shadow-sm border-0 h-100">
                        <div class="card-header ventas-section-header"><span class="ventas-resumen-icono"><i class="bi bi-wallet2" aria-hidden="true"></i></span>
                            <h2>Métodos de pago</h2>
                        </div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-sm align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th class="ps-3">Método</th>
                                            <th class="text-end pe-3">Monto</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($pagos)): ?><tr>
                                                <td colspan="2" class="text-center text-muted py-3">Sin pagos registrados.</td>
                                            </tr>
                                            <?php else: foreach ($pagos as $pago): ?>
                                                <tr>
                                                    <td class="ps-3"><?= esc($pago['tipopago'] ?? 'No especificado') ?>
                                                        <?php if (!empty($pago['idcuota']) && isset($cuotasPorId[$pago['idcuota']])): ?><small class="d-block text-muted">Cuota N.º <?= (int) $cuotasPorId[$pago['idcuota']]['nrocuota'] ?></small><?php endif; ?>
                                                        <?php if (!empty($pago['idapertura'])): ?><small class="d-block text-muted">Apertura #<?= (int) $pago['idapertura'] ?></small><?php endif; ?>
                                                        <?php if (!empty($pago['banco'])): ?><small class="d-block"><?= esc($pago['banco'] . ' · ' . $pago['numerocuenta']) ?></small><?php endif; ?>
                                                        <?php if (!empty($pago['referencia'])): ?><small class="d-block">Operación: <?= esc($pago['referencia']) ?></small><?php endif; ?>
                                                        <?php if (!empty($pago['voucher']) && (session('rol') === 'Administrador' || (int) $pago['idusuariocobro'] === (int) session('idusuario'))): ?>
                                                            <a class="small" target="_blank" rel="noopener" href="<?= base_url('admin/caja/voucher/' . (int) $pago['idpagoventa']) ?>">Ver voucher</a>
                                                        <?php endif; ?>
                                                        <?php if ((float) ($pago['vuelto'] ?? 0) > 0): ?>
                                                            <small class="d-block text-muted">Recibido: <?= esc($moneda($pago['montorecibido'])) ?> · Vuelto: <?= esc($moneda($pago['vuelto'])) ?></small>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="text-end pe-3"><?= esc($moneda($valor($pago, ['monto', 'importe', 'cantidad'], 0))) ?></td>
                                                </tr>
                                        <?php endforeach;
                                        endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <?php if ($pagos): ?><div class="card-footer bg-white d-flex justify-content-between"><span class="fw-semibold">Total registrado</span><span class="fw-semibold"><?= esc($moneda($totalPagado)) ?></span></div><?php endif; ?>
                    </div>
                    <?php if (!$ventaAnulada && (float) $saldoCobro > 0): ?>
                        <form class="card card-body border-0 shadow-sm mt-3" method="post" enctype="multipart/form-data" action="<?= base_url('admin/ventas/cobrar/' . $idVenta) ?>">
                            <?= csrf_field() ?><input type="hidden" name="token_operacion" value="<?= esc(bin2hex(random_bytes(32)), 'attr') ?>">
                            <h3 class="h6">Registrar cobro posterior</h3>
                            <p class="small text-muted">Saldo pendiente: <?= esc($moneda($saldoCobro)) ?>. Los pagos electrónicos exigen cuenta, operación y voucher.</p>
                            <div class="row g-2">
                                <div class="col-md-6"><label class="form-label">Caja abierta</label><select name="idapertura" class="form-select" required>
                                        <option value="">Selecciona</option><?php foreach ($aperturasCobro as $fila): ?><option value="<?= (int) $fila['idapertura'] ?>"><?= esc($fila['caja'] . ' #' . $fila['idapertura']) ?></option><?php endforeach; ?>
                                    </select></div>
                                <div class="col-md-6"><label class="form-label">Medio</label><select name="pago[idtipopago]" class="form-select" required>
                                        <option value="">Selecciona</option><?php foreach ($mediosCobro as $fila): ?><option value="<?= (int) $fila['idtipopago'] ?>"><?= esc($fila['tipopago']) ?></option><?php endforeach; ?>
                                    </select></div>
                                <div class="col-md-4"><label class="form-label">Monto aplicado</label><input type="number" name="pago[monto]" min="0.01" max="<?= esc($saldoCobro, 'attr') ?>" step="0.01" class="form-control" required></div>
                                <div class="col-md-4"><label class="form-label">Efectivo recibido</label><input type="number" name="pago[montorecibido]" min="0.01" step="0.01" class="form-control"><small class="text-muted">Solo para efectivo.</small></div>
                                <div class="col-md-4"><label class="form-label">Cuenta destino</label><select name="pago[idcuenta]" class="form-select">
                                        <option value="">No aplica</option><?php foreach ($cuentasCobro as $fila): ?><option value="<?= (int) $fila['idcuenta'] ?>"><?= esc($fila['banco'] . ' · ' . $fila['numerocuenta']) ?></option><?php endforeach; ?>
                                    </select></div>
                                <div class="col-md-4"><label class="form-label">Número de operación</label><input name="pago[referencia]" maxlength="8" class="form-control"></div>
                                <div class="col-md-4"><label class="form-label">Voucher</label><input type="file" name="voucher" accept="image/jpeg,image/png,image/webp" class="form-control"></div>
                                <div class="col-md-4"><label class="form-label">Técnico que cobró</label><select name="idtecnicocobro" class="form-select">
                                        <option value="">No aplica</option><?php foreach ($tecnicosCobro as $fila): ?><option value="<?= (int) $fila['idtecnico'] ?>" <?= (int) ($entregaComercial['idtecnico'] ?? 0) === (int) $fila['idtecnico'] ? 'selected' : '' ?>><?= esc(trim($fila['nombres'] . ' ' . $fila['apellidos'])) ?></option><?php endforeach; ?>
                                    </select></div>
                                <?php if ($cuotasCobro): ?><div class="col-md-4"><label class="form-label">Cuota</label><select name="idcuota" class="form-select" <?= $esVentaCuotas ? 'required' : '' ?>>
                                            <option value=""><?= $esVentaCuotas ? 'Selecciona la cuota' : 'Sin cuota específica' ?></option><?php foreach ($cuotasCobro as $fila): $pendiente = max(0, (float) $fila['monto'] - (float) $fila['montopagado']); ?><option value="<?= (int) $fila['idcuota'] ?>">Cuota <?= (int) $fila['nrocuota'] ?> · <?= esc($moneda($pendiente)) ?> · vence <?= esc(date('d/m/Y', strtotime($fila['fechavencimiento']))) ?></option><?php endforeach; ?>
                                        </select></div><?php endif; ?>
                            </div>
                            <button class="btn btn-primary mt-3 align-self-start" <?= !$aperturasCobro ? 'disabled' : '' ?>>Guardar cobro</button>
                            <?php if (!$aperturasCobro): ?><p class="text-warning small mt-2 mb-0">Debes abrir una caja del mismo local antes de cobrar.</p><?php endif; ?>
                        </form>
                    <?php endif; ?>
                </div>
                <div class="col-lg-6">
                    <div class="card shadow-sm border-0 h-100">
                        <div class="card-header ventas-section-header"><span class="ventas-resumen-icono"><i class="bi bi-truck" aria-hidden="true"></i></span>
                            <h2>Entrega</h2>
                        </div>
                        <div class="card-body small">
                            <?php if (!$entregaComercial): ?>
                                <p class="text-muted mb-0">No hay una entrega vinculada a esta venta.</p>
                            <?php else: ?>
                                <dl class="row gy-2 mb-0">
                                    <dt class="col-5 text-muted">Estado</dt>
                                    <dd class="col-7 mb-0"><?= esc(str_replace('_', ' ', $estadoEntrega)) ?></dd>
                                    <dt class="col-5 text-muted">Tipo</dt>
                                    <dd class="col-7 mb-0"><?= esc(str_replace('_', ' ', (string) ($entregaComercial['tipoentrega'] ?? 'No indicado'))) ?></dd>
                                    <dt class="col-5 text-muted">En camino</dt>
                                    <dd class="col-7 mb-0"><?= esc($fecha($entregaComercial['fechaencamino'] ?? null)) ?></dd>
                                </dl>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <?php if (!empty($devoluciones)): ?>
                <div class="card shadow-sm border-0 mb-3">
                    <div class="card-header ventas-section-header">
                        <span class="ventas-resumen-icono"><i class="bi bi-arrow-return-left" aria-hidden="true"></i></span>
                        <div>
                            <h2>Historial de devoluciones</h2>
                            <p>Devoluciones registradas sobre esta venta.</p>
                        </div>
                        <span class="ventas-etiqueta ms-auto"><?= count($devoluciones) ?> devoluciones</span>
                    </div>
                    <div class="card-body">
                        <?php foreach ($devoluciones as $idxDev => $dev): ?>
                            <?php
                            $estReemb = (string) ($dev['estado_reembolso'] ?? 'NO_APLICA');
                            $badgeReemb = $estReemb === 'PAGADO' ? 'text-bg-success' : ($estReemb === 'PENDIENTE' ? 'text-bg-warning' : 'text-bg-secondary');
                            ?>
                            <div class="<?= $idxDev > 0 ? 'border-top pt-3 mt-3' : '' ?>">
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                    <div>
                                        <strong><?= esc(($dev['serie'] ?? 'DEV') . '-' . ($dev['numero'] ?? '')) ?></strong>
                                        <span class="text-muted small ms-2"><?= esc($fecha($dev['fecha'] ?? null)) ?></span>
                                        <span class="badge text-bg-light border ms-2"><?= esc((string) ($dev['codigo_motivo'] ?? '')) ?></span>
                                    </div>
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="fw-semibold">Total devuelto: <?= esc($moneda($dev['total'] ?? 0)) ?></span>
                                        <span class="badge <?= $badgeReemb ?>"><?= esc($estReemb) ?></span>
                                    </div>
                                </div>
                                <p class="small text-muted mb-2">Motivo: <?= esc((string) ($dev['motivo_detalle'] ?? '')) ?></p>
                                <?php if (!empty($dev['items'])): ?>
                                    <div class="table-responsive">
                                        <table class="table table-sm align-middle mb-0">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>Artículo</th>
                                                    <th class="text-end">Cantidad</th>
                                                    <th>Destino</th>
                                                    <th class="text-end">Total</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($dev['items'] as $itDev): ?>
                                                    <tr>
                                                        <td><?= esc($itDev['producto'] ?? ('Producto #' . ($itDev['idproducto'] ?? ''))) ?></td>
                                                        <td class="text-end"><?= esc(number_format((float) ($itDev['cantidad'] ?? 0), 2)) ?></td>
                                                        <td><span class="badge text-bg-light border"><?= esc((string) ($itDev['destino'] ?? 'STOCK')) ?></span></td>
                                                        <td class="text-end"><?= esc($moneda($itDev['total'] ?? 0)) ?></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($dev['reembolsos'])): ?>
                                    <div class="table-responsive mt-3">
                                        <table class="table table-sm align-middle mb-0">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>Fecha de reembolso</th>
                                                    <th>Medio</th>
                                                    <th>Usuario</th>
                                                    <th>Referencia</th>
                                                    <th class="text-end">Monto</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($dev['reembolsos'] as $reembolso): ?>
                                                    <tr>
                                                        <td><?= esc($fecha($reembolso['fecha'] ?? null)) ?></td>
                                                        <td><?= esc($reembolso['tipopago'] ?? 'No identificado') ?></td>
                                                        <td><?= esc($reembolso['nombreusuario'] ?? 'No identificado') ?></td>
                                                        <td><?= esc($reembolso['referencia'] ?? '—') ?></td>
                                                        <td class="text-end"><?= esc($moneda($reembolso['monto'] ?? 0)) ?></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php endif; ?>
                                <?php if ($esAdministradorAnulacion && $estReemb === 'PENDIENTE' && (float) ($dev['monto_pendiente_reembolso'] ?? 0) > 0): ?>
                                    <form action="<?= base_url('admin/ventas/devoluciones/reembolsar/' . (int) $dev['iddevolucion']) ?>" method="post" class="card card-body mt-3">
                                        <?= csrf_field() ?><input type="hidden" name="token_operacion" value="<?= esc(bin2hex(random_bytes(32)), 'attr') ?>">
                                        <h3 class="h6">Registrar reembolso pendiente</h3>
                                        <div class="row g-2">
                                            <div class="col-md-3">
                                                <label class="form-label">Pago original</label>
                                                <select name="idpagoventa" class="form-select" required>
                                                    <option value="">Selecciona</option>
                                                    <?php foreach ($pagos as $pago): ?>
                                                        <option value="<?= (int) $pago['idpagoventa'] ?>"><?= esc(($pago['tipopago'] ?? 'Pago') . ' · ' . $moneda($pago['monto'] ?? 0)) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <div class="col-md-3">
                                                <label class="form-label">Caja que devuelve</label>
                                                <select name="idapertura" class="form-select" required>
                                                    <option value="">Selecciona</option>
                                                    <?php foreach ($aperturasReembolso as $apertura): ?>
                                                        <option value="<?= (int) $apertura['idapertura'] ?>"><?= esc($apertura['caja'] . ' #' . $apertura['idapertura']) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <div class="col-md-2">
                                                <label class="form-label">Monto</label>
                                                <input type="number" name="monto" min="0.01" max="<?= esc($dev['monto_pendiente_reembolso'], 'attr') ?>" step="0.01" class="form-control" required>
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label">Referencia (obligatoria si no es efectivo)</label>
                                                <input name="referencia" maxlength="8" class="form-control">
                                            </div>
                                        </div>
                                        <button type="submit" class="btn btn-danger mt-3 align-self-start" <?= !$aperturasReembolso || !$pagos ? 'disabled' : '' ?> data-confirmacion="¿Confirmas que el dinero ya fue devuelto al cliente?">Registrar reembolso</button>
                                        <?php if (!$aperturasReembolso): ?><p class="text-warning small mt-2 mb-0">Abre una caja en el local de la venta para registrar la devolución.</p><?php elseif (!$pagos): ?><p class="text-warning small mt-2 mb-0">No hay pagos registrados para esta venta.</p><?php endif; ?>
                                    </form>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <div class="card shadow-sm border-0">
                <div class="card-header ventas-section-header"><span class="ventas-resumen-icono"><i class="bi bi-clock-history" aria-hidden="true"></i></span>
                    <div>
                        <h2>Seguimiento comercial</h2>
                        <p>Historial de solicitudes y anulaciones.</p>
                    </div>
                </div>
                <div class="card-body">
                    <?php if ($anulacionComercial): ?>
                        <div class="alert alert-warning small">Esta venta fue anulada. Pagado: <?= esc($moneda($anulacionComercial['monto_pagado'])) ?> · Pendiente de reembolso: <?= esc($moneda($anulacionComercial['monto_pendiente_reembolso'])) ?> · Estado: <?= esc($anulacionComercial['estado_reembolso']) ?>.</div>
                        <?php if ($reembolsos): ?><div class="table-responsive mb-3">
                                <table class="table table-sm">
                                    <thead>
                                        <tr>
                                            <th>Fecha</th>
                                            <th>Medio</th>
                                            <th>Usuario</th>
                                            <th>Referencia</th>
                                            <th class="text-end">Monto</th>
                                        </tr>
                                    </thead>
                                    <tbody><?php foreach ($reembolsos as $reembolso): ?><tr>
                                                <td><?= esc($fecha($reembolso['fecha'])) ?></td>
                                                <td><?= esc($reembolso['tipopago']) ?></td>
                                                <td><?= esc($reembolso['nombreusuario']) ?></td>
                                                <td><?= esc($reembolso['referencia'] ?? '—') ?></td>
                                                <td class="text-end"><?= esc($moneda($reembolso['monto'])) ?></td>
                                            </tr><?php endforeach; ?></tbody>
                                </table>
                            </div><?php endif; ?>
                        <?php if ($esAdministradorAnulacion && $anulacionComercial['estado_reembolso'] === 'PENDIENTE'): ?>
                            <form action="<?= base_url('admin/ventas/reembolsar/' . (int) $anulacionComercial['idanulacion']) ?>" method="post" class="card card-body mb-3">
                                <?= csrf_field() ?><input type="hidden" name="token_operacion" value="<?= esc(bin2hex(random_bytes(32)), 'attr') ?>">
                                <h3 class="h6">Registrar devolución efectiva de dinero</h3>
                                <div class="row g-2">
                                    <div class="col-md-3"><label class="form-label">Pago original</label><select name="idpagoventa" class="form-select" required><?php foreach ($pagos as $pago): ?><option value="<?= (int) $pago['idpagoventa'] ?>"><?= esc(($pago['tipopago'] ?? 'Pago') . ' · ' . $moneda($pago['monto'])) ?></option><?php endforeach; ?></select></div>
                                    <div class="col-md-3"><label class="form-label">Caja que devuelve</label><select name="idapertura" class="form-select" required>
                                            <option value="">Selecciona</option><?php foreach ($aperturasReembolso as $apertura): ?><option value="<?= (int) $apertura['idapertura'] ?>"><?= esc($apertura['caja'] . ' #' . $apertura['idapertura']) ?></option><?php endforeach; ?>
                                        </select></div>
                                    <div class="col-md-2"><label class="form-label">Monto</label><input type="number" name="monto" min="0.01" max="<?= esc($anulacionComercial['monto_pendiente_reembolso'], 'attr') ?>" step="0.01" class="form-control" required></div>
                                    <div class="col-md-4"><label class="form-label">Referencia (obligatoria si no es efectivo)</label><input name="referencia" maxlength="50" class="form-control"></div>
                                </div>
                                <button type="submit" class="btn btn-danger mt-3 align-self-start" <?= !$aperturasReembolso ? 'disabled' : '' ?> data-confirmacion="¿Confirmas que el dinero ya fue devuelto al cliente?">Registrar reembolso</button>
                                <?php if (!$aperturasReembolso): ?><p class="text-warning small mt-2 mb-0">Abre una caja en el local de la venta para registrar la devolución.</p><?php endif; ?>
                            </form>
                        <?php endif; ?>
                    <?php endif; ?>
                    <?php if ($solicitudActiva): ?>
                        <div class="alert alert-info small">Existe una solicitud de anulación activa: <?= esc(str_replace('_', ' ', (string) ($solicitudActiva['estado'] ?? ''))) ?>.</div>
                    <?php endif; ?>
                    <?php if (empty($solicitudesAnulacion)): ?>
                        <p class="text-muted small mb-0">No hay solicitudes de anulación registradas.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Fecha</th>
                                        <th>Solicitante</th>
                                        <th>Motivo</th>
                                        <th>Estado</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($solicitudesAnulacion as $solicitud): ?>
                                        <tr>
                                            <td><?= esc($fecha($valor($solicitud, ['fecha_solicitud', 'fecha']))) ?></td>
                                            <td><?= esc($solicitud['solicitante'] ?? 'No identificado') ?></td>
                                            <td><?= esc($solicitud['motivo'] ?? 'Sin motivo') ?></td>
                                            <td><?= esc(str_replace('_', ' ', (string) ($solicitud['estado'] ?? ''))) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                    <?php if ($ventaAnulada): ?>
                        <div class="alert alert-success small mt-3 mb-0">La anulación comercial ya fue ejecutada. No se permiten nuevas solicitudes.</div>
                    <?php elseif (!$esAnulable): ?>
                        <div class="alert alert-secondary small mt-3 mb-0">
                            <?= esc($verificacionAnulable['motivo'] ?? 'Esta venta no puede anularse.') ?>
                        </div>
                    <?php elseif (!$entregaCancelableOCancelada): ?>
                        <div class="alert alert-secondary small mt-3 mb-0">
                            La entrega está en camino o ya fue entregada.
                            Una entrega confirmada como ENTREGADO requiere un procedimiento de devolución, no esta anulación.
                        </div>
                    <?php endif; ?>

                    <?php if ($puedeSolicitarAnulacion): ?>
                        <div class="card border mt-3">
                            <div class="card-header bg-light fw-semibold">Solicitar anulación de la venta</div>
                            <div class="card-body">
                                <form action="<?= base_url('admin/ventas/solicitar-anulacion/' . $idVenta) ?>" method="post">
                                    <?= csrf_field() ?>
                                    <label for="motivoAnulacion" class="form-label">Motivo de la anulación</label>
                                    <textarea id="motivoAnulacion" name="motivo" class="form-control mb-2" rows="3" minlength="15" maxlength="2000" required placeholder="Explica por qué se solicita anular la venta."></textarea>
                                    <button type="submit" class="btn btn-outline-danger" data-confirmacion="¿Registrar esta solicitud de anulación? La venta todavía no será anulada.">
                                        <i class="bi bi-file-earmark-x me-1"></i> Solicitar anulación
                                    </button>
                                </form>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if ($esAdministradorAnulacion && !$ventaAnulada && !empty($solicitudesAnulacion)): ?>
                        <?php foreach ($solicitudesAnulacion as $solicitud): ?>
                            <?php if (($solicitud['estado'] ?? '') === 'PENDIENTE'): ?>
                                <div class="card border-danger mt-3">
                                    <div class="card-header bg-light fw-semibold">Revisar y ejecutar solicitud N.º <?= (int) $solicitud['idsolicitud'] ?></div>
                                    <div class="card-body">
                                        <p class="small text-muted mb-2">Motivo: <?= esc($solicitud['motivo'] ?? '') ?></p>
                                        <div class="alert alert-warning small">
                                            Autorizar y ejecutar libera reservas, cambia el estado comercial de la venta y genera el acta de anulación.
                                            No realiza automáticamente ningún reembolso de dinero.
                                        </div>
                                        <form action="<?= base_url('admin/ventas/autorizar-y-ejecutar/' . (int) $solicitud['idsolicitud']) ?>" method="post">
                                            <?= csrf_field() ?>
                                            <div class="form-check mb-3">
                                                <input class="form-check-input" type="checkbox" id="inventarioVerificadoPendiente<?= (int) $solicitud['idsolicitud'] ?>" name="inventario_verificado" value="1">
                                                <label class="form-check-label" for="inventarioVerificadoPendiente<?= (int) $solicitud['idsolicitud'] ?>">Verifiqué físicamente que los artículos no fueron entregados y que el inventario corresponde a la reserva.</label>
                                            </div>
                                            <label class="form-label" for="observacionRevision<?= (int) $solicitud['idsolicitud'] ?>">Observación del control de inventario / revisión</label>
                                            <textarea id="observacionRevision<?= (int) $solicitud['idsolicitud'] ?>" name="observacion_inventario" class="form-control mb-3" minlength="10" maxlength="1000" rows="3" required placeholder="Describe la verificación física o el motivo del rechazo."></textarea>
                                            <div class="d-flex flex-wrap gap-2">
                                                <button type="submit" class="btn btn-danger" data-confirmacion="ATENCIÓN: ¿Autorizar y ejecutar definitivamente la anulación de esta venta? Esta acción no puede deshacerse desde esta pantalla.">
                                                    <i class="bi bi-exclamation-triangle me-1"></i> Autorizar y ejecutar
                                                </button>
                                                <button type="submit" formaction="<?= base_url('admin/ventas/revisar-anulacion/' . (int) $solicitud['idsolicitud']) ?>" name="decision" value="RECHAZADA" class="btn btn-outline-secondary" data-confirmacion="¿Rechazar esta solicitud?">Rechazar</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            <?php elseif (($solicitud['estado'] ?? '') === 'AUTORIZADA' && $entregaCancelableOCancelada): ?>
                                <div class="card border-danger mt-3">
                                    <div class="card-header bg-light fw-semibold">Ejecutar anulación autorizada N.º <?= (int) $solicitud['idsolicitud'] ?></div>
                                    <div class="card-body">
                                        <div class="alert alert-warning small">
                                            Esta operación libera reservas, cambia el estado comercial de la venta y genera un registro de anulación.
                                            No realiza automáticamente ningún reembolso de dinero.
                                        </div>
                                        <form action="<?= base_url('admin/ventas/ejecutar-anulacion/' . (int) $solicitud['idsolicitud']) ?>" method="post">
                                            <?= csrf_field() ?>
                                            <div class="form-check mb-3">
                                                <input class="form-check-input" type="checkbox" id="inventarioVerificado<?= (int) $solicitud['idsolicitud'] ?>" name="inventario_verificado" value="1" required>
                                                <label class="form-check-label" for="inventarioVerificado<?= (int) $solicitud['idsolicitud'] ?>">Verifiqué físicamente que los artículos no fueron entregados y que el inventario corresponde a la reserva.</label>
                                            </div>
                                            <label for="observacionInventario<?= (int) $solicitud['idsolicitud'] ?>" class="form-label">Observación del control de inventario</label>
                                            <textarea id="observacionInventario<?= (int) $solicitud['idsolicitud'] ?>" name="observacion_inventario" class="form-control mb-3" minlength="15" maxlength="1000" rows="3" required placeholder="Describe el resultado de la verificación física."></textarea>
                                            <button type="submit" class="btn btn-danger" data-confirmacion="ATENCIÓN: ¿Ejecutar definitivamente la anulación de esta venta? Esta acción no puede deshacerse desde esta pantalla.">
                                                <i class="bi bi-exclamation-triangle me-1"></i> Ejecutar anulación
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <aside class="ventas-detalle-lateral">
            <section class="card ventas-resumen-detalle" aria-labelledby="tituloResumenVenta">
                <div class="card-header ventas-section-header"><span class="ventas-resumen-icono"><i class="bi bi-receipt" aria-hidden="true"></i></span>
                    <div>
                        <h2 id="tituloResumenVenta">Resumen de venta</h2>
                        <p>Importes de la operación</p>
                    </div>
                </div>
                <div class="card-body">
                    <span class="ventas-estado <?= $ventaAnulada ? 'ventas-estado-anulado' : 'ventas-estado-activo' ?>"><?= $ventaAnulada ? 'Venta anulada' : 'Venta activa' ?></span>
                    <dl class="ventas-resumen-datos mt-3">
                        <div>
                            <dt>Fecha de registro</dt>
                            <dd><?= esc($fecha($venta['fecha'] ?? null)) ?></dd>
                        </div>
                        <div>
                            <dt>Estado de entrega</dt>
                            <dd><?= esc(str_replace('_', ' ', $estadoEntrega)) ?></dd>
                        </div>
                    </dl>
                    <div class="ventas-separador"></div>
                    <div class="ventas-importe-fila"><span>Subtotal</span><strong><?= $subtotal !== null ? esc($moneda($subtotal)) : 'No disponible' ?></strong></div>
                    <div class="ventas-importe-fila"><span>Descuento</span><strong><?= esc($moneda($descuentoAplicado ?? 0)) ?></strong></div>
                    <?php if ($tipoDescuento !== 'NINGUNO'): ?>
                        <p class="ventas-texto-secundario"><?= esc($tipoDescuento) ?> · <?= $tipoDescuento === 'PORCENTAJE' ? esc(number_format($valorDescuento, 2)) . '%' : esc($moneda($valorDescuento)) ?></p>
                        <?php if (!empty($venta['motivodescuento'])): ?><p class="ventas-texto-secundario">Motivo: <?= esc($venta['motivodescuento']) ?></p><?php endif; ?>
                    <?php endif; ?>
                    <div class="ventas-total-panel"><span>Total de la venta</span><strong><?= esc($moneda($total)) ?></strong><small>Importe final en soles (PEN)</small></div>
                    <div class="ventas-importe-fila"><span>Pago registrado</span><strong><?= esc($moneda($totalPagado)) ?></strong></div>
                </div>
            </section>
            <div class="ventas-nota-lateral"><i class="bi bi-info-circle" aria-hidden="true"></i>
                <div><strong>Documento interno</strong>
                    <p>Consulta la nota de venta para ver el detalle del comprobante.</p>
                </div>
            </div>
        </aside>
    </div>
</div>

<?php if ($puedeDevolver): ?>
    <div class="modal fade" id="modalDevolucion" tabindex="-1" aria-labelledby="modalDevolucionLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <form class="modal-content border-0 shadow rounded-4" method="post" action="<?= base_url('admin/ventas/devolver/' . $idVenta) ?>" id="formDevolucion">
                <?= csrf_field() ?>
                <div class="modal-header border-bottom pb-3">
                    <div class="d-flex align-items-center gap-2">
                        <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-danger-subtle text-danger" style="width: 38px; height: 38px;">
                            <i class="bi bi-arrow-return-left fs-5" aria-hidden="true"></i>
                        </span>
                        <div>
                            <h2 class="modal-title h5 mb-0 fw-bold" id="modalDevolucionLabel">Registrar devolución</h2>
                            <div class="small text-secondary">Venta <?= esc($comprobante !== '' ? $comprobante : '#' . $idVenta) ?></div>
                        </div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="row g-3 mb-4">
                        <div class="col-md-4">
                            <label for="devCodigoMotivo" class="form-label small fw-semibold text-secondary">Código de motivo</label>
                            <select id="devCodigoMotivo" name="codigo_motivo" class="form-select" required>
                                <option value="DEVOLUCION ITEM">Devolución por ítem</option>
                                <option value="DEVOLUCION TOTAL">Devolución total</option>
                                <option value="OTROS">Otros</option>
                            </select>
                        </div>
                        <div class="col-md-8">
                            <label for="devMotivoDetalle" class="form-label small fw-semibold text-secondary">Detalle del motivo</label>
                            <textarea id="devMotivoDetalle" name="motivo_detalle" class="form-control" rows="2" minlength="5" maxlength="2000" required placeholder="Describe el motivo de la devolución (mínimo 5 caracteres)."></textarea>
                        </div>
                    </div>
                    <div class="table-responsive border rounded-3 overflow-hidden mb-3">
                        <table class="table align-middle mb-0">
                            <thead class="table-light">
                                <tr class="small text-secondary text-uppercase">
                                    <th>Artículo</th>
                                    <th class="text-end">Vendida</th>
                                    <th class="text-end">Devuelta</th>
                                    <th class="text-end">Disponible</th>
                                    <th style="width: 105px;">Devolver</th>
                                    <th>Series vendidas</th>
                                    <th style="width: 130px;">Destino</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($detalles as $det): ?>
                                    <?php
                                    $idDet = (int) ($det['iddetventa'] ?? 0);
                                    $cantVendida = (float) ($det['cantidad'] ?? 0);
                                    $cantDevuelta = (float) ($devueltoPorDetalle[$idDet]['cantidad'] ?? 0);
                                    $totalDevLinea = (float) ($devueltoPorDetalle[$idDet]['total'] ?? 0);
                                    $disponible = max(0.0, round($cantVendida - $cantDevuelta, 2));
                                    $seriesLinea = $seriesPorDetalle[$idDet] ?? [];
                                    $controlaSerie = ((int) ($det['controlaserie_snapshot'] ?? $det['controlaserie'] ?? 0) === 1) || !empty($seriesLinea);
                                    $destinoDefault = $controlaSerie ? 'REVISION' : 'STOCK';
                                    ?>
                                    <tr class="dev-linea"
                                        data-precio="<?= esc((string) ($det['precioventa'] ?? 0), 'attr') ?>"
                                        data-vendida="<?= esc((string) $cantVendida, 'attr') ?>"
                                        data-descuento="<?= esc((string) ($det['descuento_linea'] ?? 0), 'attr') ?>"
                                        data-devuelto-cant="<?= esc((string) $cantDevuelta, 'attr') ?>"
                                        data-devuelto-total="<?= esc((string) $totalDevLinea, 'attr') ?>"
                                        data-controla-serie="<?= $controlaSerie ? '1' : '0' ?>">
                                        <td>
                                            <input type="hidden" name="items[<?= $idDet ?>][iddetventa]" value="<?= $idDet ?>">
                                            <span class="fw-bold text-dark"><?= esc($det['producto'] ?? ('Producto #' . ($det['idproducto'] ?? ''))) ?></span>
                                        </td>
                                        <td class="text-end"><span class="badge bg-light text-secondary border"><?= esc(number_format($cantVendida, 2)) ?></span></td>
                                        <td class="text-end"><span class="badge bg-secondary-subtle text-secondary"><?= esc(number_format($cantDevuelta, 2)) ?></span></td>
                                        <td class="text-end"><span class="badge bg-primary-subtle text-primary-emphasis fw-semibold"><?= esc(number_format($disponible, 2)) ?></span></td>
                                        <td>
                                            <input type="number"
                                                name="items[<?= $idDet ?>][cantidad]"
                                                class="form-control form-control-sm text-end dev-cantidad"
                                                style="width: 90px;"
                                                value="0" min="0" max="<?= esc((string) $disponible, 'attr') ?>"
                                                step="<?= $controlaSerie ? '1' : '0.01' ?>"
                                                <?= $disponible <= 0 ? 'disabled' : '' ?>>
                                        </td>
                                        <td>
                                            <?php if ($controlaSerie): ?>
                                                <?php if (empty($seriesLinea)): ?>
                                                    <span class="text-muted small">Sin series disponibles</span>
                                                <?php else: ?>
                                                    <div class="d-flex flex-wrap gap-1 align-items-center">
                                                        <?php foreach ($seriesLinea as $sr): ?>
                                                            <?php $idSerie = (int) ($sr['idserie'] ?? 0); ?>
                                                            <input type="checkbox"
                                                                class="btn-check dev-serie"
                                                                id="devSerie_<?= $idDet ?>_<?= $idSerie ?>"
                                                                name="items[<?= $idDet ?>][series][]"
                                                                value="<?= $idSerie ?>"
                                                                autocomplete="off"
                                                                <?= $disponible <= 0 ? 'disabled' : '' ?>>
                                                            <label class="btn btn-sm btn-outline-secondary rounded-pill py-0 px-2" for="devSerie_<?= $idDet ?>_<?= $idSerie ?>">
                                                                <?= esc($sr['numeroserie'] ?? ('#' . $idSerie)) ?>
                                                            </label>
                                                        <?php endforeach; ?>
                                                        <span class="badge rounded-pill dev-serie-aviso d-none"></span>
                                                    </div>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="text-muted small">No aplica</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <select name="items[<?= $idDet ?>][destino]" class="form-select form-select-sm" <?= $disponible <= 0 ? 'disabled' : '' ?>>
                                                <option value="REVISION" <?= $destinoDefault === 'REVISION' ? 'selected' : '' ?>>REVISION</option>
                                                <option value="STOCK" <?= $destinoDefault === 'STOCK' ? 'selected' : '' ?>>STOCK</option>
                                            </select>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="bg-light border rounded-3 p-3 d-flex justify-content-between align-items-center flex-wrap gap-2" id="devResumenBox"
                        data-saldo-pendiente="<?= esc((string) ($saldoPendienteDevolucion ?? 0), 'attr') ?>"
                        data-pagado-neto="<?= esc((string) ($pagadoNetoDevolucion ?? 0), 'attr') ?>">
                        <div>
                            <div class="small fw-semibold text-secondary" id="devValidacionEstado">Ingresa motivo (mín. 5 caracteres) y al menos 1 artículo.</div>
                            <div class="small text-muted mt-1" id="devEstDestino">Selecciona la cantidad de al menos un artículo para calcular el reembolso.</div>
                        </div>
                        <div class="text-end">
                            <div class="small text-secondary">Total estimado a devolver</div>
                            <div class="fs-4 fw-bold text-danger" id="devEstTotal">S/ 0.00</div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-top pt-3">
                    <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-danger px-4" id="btnConfirmarDevolucion" disabled>Confirmar devolución</button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>
<div class="modal fade" id="ventasConfirmacionModal" tabindex="-1" aria-labelledby="ventasConfirmacionTitulo" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow rounded-4">
            <div class="modal-header">
                <h2 class="modal-title h5" id="ventasConfirmacionTitulo">Confirmar acción</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body" id="ventasConfirmacionMensaje"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary" id="ventasConfirmacionAceptar">Confirmar</button>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script {csp-script-nonce}>
    (function() {
        function initConfirmacionApp() {
            const modalElement = document.getElementById('ventasConfirmacionModal');
            const mensajeElement = document.getElementById('ventasConfirmacionMensaje');
            const aceptarButton = document.getElementById('ventasConfirmacionAceptar');
            if (!modalElement || !mensajeElement || !aceptarButton || modalElement.dataset.confirmInit === '1') return;
            modalElement.dataset.confirmInit = '1';

            const modal = bootstrap.Modal.getOrCreateInstance(modalElement);
            let formularioPendiente = null;
            let botonPendiente = null;

            document.addEventListener('submit', (event) => {
                const formulario = event.target;
                const boton = event.submitter;
                if (!(formulario instanceof HTMLFormElement) || !boton || !boton.dataset.confirmacion) return;
                if (formulario.dataset.confirmado === '1') {
                    delete formulario.dataset.confirmado;
                    return;
                }

                event.preventDefault();
                formularioPendiente = formulario;
                botonPendiente = boton;
                mensajeElement.textContent = boton.dataset.confirmacion;
                modal.show();
            });

            aceptarButton.addEventListener('click', () => {
                const formulario = formularioPendiente;
                const boton = botonPendiente;
                formularioPendiente = null;
                botonPendiente = null;
                modal.hide();

                if (formulario && boton) {
                    formulario.dataset.confirmado = '1';
                    formulario.requestSubmit(boton);
                }
            });
        }

        function initModalDevolucion() {
            const modal = document.getElementById('modalDevolucion');
            const form = document.getElementById('formDevolucion');
            if (!modal || !form || form.dataset.devInit === '1') return;
            form.dataset.devInit = '1';

            const box = document.getElementById('devResumenBox');
            const estTotalEl = document.getElementById('devEstTotal');
            const estDestinoEl = document.getElementById('devEstDestino');
            const estadoEl = document.getElementById('devValidacionEstado');
            const motivoEl = document.getElementById('devMotivoDetalle');
            const btnConfirmar = document.getElementById('btnConfirmarDevolucion');
            const saldoPendienteCents = Math.round((parseFloat(box.dataset.saldoPendiente || '0') || 0) * 100);
            const pagadoNetoCents = Math.round((parseFloat(box.dataset.pagadoNeto || '0') || 0) * 100);
            const fmtCents = (cents) => 'S/ ' + (cents / 100).toFixed(2);

            function recalcular() {
                let totalCents = 0;
                let algItem = false;
                let seriesOk = true;

                form.querySelectorAll('.dev-linea').forEach((tr) => {
                    const input = tr.querySelector('.dev-cantidad');
                    const cant = Math.max(0, parseFloat(input ? input.value : '0') || 0);
                    if (cant > 0) {
                        algItem = true;
                        const precio = parseFloat(tr.dataset.precio || '0') || 0;
                        const vendida = parseFloat(tr.dataset.vendida || '0') || 0;
                        const desc = parseFloat(tr.dataset.descuento || '0') || 0;
                        const prevCant = parseFloat(tr.dataset.devueltoCant || '0') || 0;
                        const prevTotCents = Math.round((parseFloat(tr.dataset.devueltoTotal || '0') || 0) * 100);
                        const netoLineaCents = Math.max(0, Math.round((precio * vendida - desc) * 100));
                        const restanteLineaCents = Math.max(0, netoLineaCents - prevTotCents);

                        if (vendida > 0 && Math.abs((prevCant + cant) - vendida) < 0.001) {
                            totalCents += restanteLineaCents;
                        } else if (vendida > 0) {
                            const descParcial = desc * (cant / vendida);
                            const parcialCents = Math.max(0, Math.round((precio * cant - descParcial) * 100));
                            totalCents += Math.min(parcialCents, restanteLineaCents);
                        }
                    }

                    const aviso = tr.querySelector('.dev-serie-aviso');
                    if (aviso) {
                        const marcadas = tr.querySelectorAll('.dev-serie:checked').length;
                        const esp = Math.round(cant);
                        if (esp > 0) {
                            const ok = marcadas === esp;
                            if (!ok) seriesOk = false;
                            aviso.textContent = marcadas + '/' + esp + ' series';
                            aviso.className = 'badge rounded-pill dev-serie-aviso ' + (ok ?
                                'bg-success-subtle text-success border border-success-subtle' :
                                'bg-warning-subtle text-warning-emphasis border border-warning-subtle');
                        } else {
                            aviso.textContent = '';
                            aviso.className = 'badge rounded-pill dev-serie-aviso d-none';
                        }
                    } else if (cant > 0 && tr.dataset.controlaSerie === '1') {
                        const marcadas = tr.querySelectorAll('.dev-serie:checked').length;
                        if (marcadas !== Math.round(cant)) seriesOk = false;
                    }
                });

                estTotalEl.textContent = fmtCents(totalCents);
                if (totalCents <= 0) {
                    estDestinoEl.textContent = 'Selecciona la cantidad de al menos un artículo para calcular el reembolso.';
                } else {
                    const absorbeCents = Math.min(totalCents, saldoPendienteCents);
                    const aCajaCents = Math.min(Math.max(0, totalCents - absorbeCents), pagadoNetoCents);
                    const partes = [];
                    if (absorbeCents > 0) partes.push('Absorción de deuda pendiente: ' + fmtCents(absorbeCents));
                    if (aCajaCents > 0) partes.push('Egreso de caja: ' + fmtCents(aCajaCents));
                    estDestinoEl.textContent = partes.join(' · ') || 'Sin movimiento de dinero.';
                }

                const motivoOk = (motivoEl ? motivoEl.value.trim().length : 0) >= 5;
                const listo = motivoOk && algItem && seriesOk;
                if (btnConfirmar) btnConfirmar.disabled = !listo;

                if (estadoEl) {
                    if (listo) {
                        estadoEl.textContent = 'Listo para confirmar la devolución.';
                        estadoEl.className = 'small fw-semibold text-success';
                    } else if (!algItem) {
                        estadoEl.textContent = 'Ingresa una cantidad mayor a 0 en al menos un artículo.';
                        estadoEl.className = 'small fw-semibold text-secondary';
                    } else if (!seriesOk) {
                        estadoEl.textContent = 'Las series seleccionadas deben coincidir con la cantidad a devolver.';
                        estadoEl.className = 'small fw-semibold text-warning-emphasis';
                    } else {
                        estadoEl.textContent = 'El detalle del motivo debe tener al menos 5 caracteres.';
                        estadoEl.className = 'small fw-semibold text-secondary';
                    }
                }
            }

            form.addEventListener('input', recalcular);
            form.addEventListener('change', recalcular);
            modal.addEventListener('shown.bs.modal', recalcular);
            recalcular();
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', () => {
                initConfirmacionApp();
                initModalDevolucion();
            });
        } else {
            initConfirmacionApp();
            initModalDevolucion();
        }
    })();
</script>
<?= $this->endSection() ?>