<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('css/dashboard.css') ?>?v=<?= is_file(FCPATH . 'css/dashboard.css') ? filemtime(FCPATH . 'css/dashboard.css') : time() ?>">
<?= $this->endSection() ?>

<?= $this->section('contenido') ?>

<?php
$indicadores = [
    ['Ventas de hoy', 'S/ ' . number_format((float) ($totalVentasHoy ?? 0), 2), 'bi-cash-stack'],
    ['Alertas de stock', (string) ($stockCritico ?? 0), 'bi-exclamation-triangle'],
    ['Productos activos', (string) ($totalProductos ?? 0), 'bi-box-seam'],
    ['Cotizaciones pendientes', (string) ($cotizacionesPendientes ?? 0), 'bi-file-earmark-text'],
    ['Entregas pendientes', (string) ($entregasPendientes ?? 0), 'bi-truck']
];
?>

<div class="container-fluid df-page df-dashboard">
    <?= view('partials/ruta', ['uiSection' => 'Delafiber', 'uiCurrent' => 'Panel de control', 'uiSectionUrl' => null]) ?>
    <div class="df-page-heading">
        <div>
            <h1>Panel de control</h1>
            <p>¡Hola, <?= esc($nombreUsuario ?? 'Usuario') ?>! Este es el resumen comercial de Delafiber.</p>
        </div>
        <div class="small text-muted">
            <?php if (!empty($mostrarAvisoCaja)): ?>
                <a href="<?= base_url('admin/caja') ?>"
                   class="d-inline-flex align-items-center gap-1 px-2 py-1 me-2 rounded-pill text-decoration-none fw-semibold bg-warning-subtle text-warning-emphasis border border-warning-subtle"
                   style="background-color: #fef3c7; color: #92400e; font-size: 0.78rem;">
                    <span class="rounded-circle d-inline-block" style="width: 6px; height: 6px; background-color: #d97706;"></span>
                    Caja cerrada (Abrir) &rarr;
                </a>
            <?php endif; ?>
            <i class="bi bi-calendar3 me-1"></i> <?= date('d/m/Y') ?>
            <span class="badge ms-2 df-role"><?= esc($rol ?? '') ?></span>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <?php foreach ($indicadores as $indicador): ?>
            <div class="col-12 col-sm-6 col-xl">
                <div class="df-card df-kpi d-flex align-items-center justify-content-between gap-2">
                    <div>
                        <small><?= esc($indicador[0]) ?></small>
                        <strong><?= esc($indicador[1]) ?></strong>
                    </div>
                    <div class="df-icon">
                        <i class="bi <?= esc($indicador[2]) ?>"></i>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-12 col-lg-7">
            <div class="df-card p-3 p-lg-4 h-100">
                <div class="d-flex justify-content-between align-items-start mb-3">
                    <div>
                        <h5 class="df-heading">Evolución de ventas</h5>
                        <div class="df-sub">Importes netos · últimos 7 días</div>
                    </div>
                    <i class="bi bi-graph-up-arrow df-accent"></i>
                </div>
                <div class="df-chart">
                    <canvas
                        id="dfVentasChart"
                        data-dias="<?= htmlspecialchars(json_encode($graficoDias ?? [], JSON_HEX_TAG | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8') ?>"
                        data-montos="<?= htmlspecialchars(json_encode($graficoMontos ?? [], JSON_NUMERIC_CHECK), ENT_QUOTES, 'UTF-8') ?>">
                    </canvas>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-5">
            <div class="df-card p-3 p-lg-4 h-100">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div>
                        <h5 class="df-heading">Productos más vendidos</h5>
                        <div class="df-sub">Top 5 por unidades netas vendidas · histórico</div>
                    </div>
                    <i class="bi bi-trophy df-accent"></i>
                </div>

                <?php if (empty($masVendidos)): ?>
                    <div class="text-center text-muted py-5">
                        <i class="bi bi-box-seam fs-2 d-block mb-2"></i>
                        Aún no hay productos vendidos.
                    </div>
                <?php else: ?>
                    <?php foreach ($masVendidos as $i => $producto): ?>
                        <div class="d-flex align-items-center gap-3 py-2 <?= $i ? 'border-top' : '' ?>">
                            <div class="df-rank"><?= $i + 1 ?></div>
                            <div class="flex-grow-1 df-min-width-0">
                                <div class="fw-semibold text-truncate small" title="<?= esc($producto['nombre']) ?>"><?= esc($producto['nombre']) ?></div>
                                <div class="df-sub">S/ <?= number_format((float) $producto['importe'], 2) ?> en ventas</div>
                            </div>
                            <div class="text-end">
                                <strong><?= number_format((float) $producto['unidades'], 0) ?></strong>
                                <div class="df-sub">unidades</div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="df-card p-3 mb-3">
        <div class="d-flex flex-wrap gap-2 align-items-center">
            <span class="fw-bold small me-2">Accesos rápidos</span>
            <a href="<?= base_url('admin/ventas') ?>" class="df-action"><i class="bi bi-cart-plus me-1"></i> Ventas</a>
            <a href="<?= base_url('admin/productos') ?>" class="df-action"><i class="bi bi-box-seam me-1"></i> Productos</a>
            <a href="<?= base_url('admin/entregas') ?>" class="df-action"><i class="bi bi-truck me-1"></i> Entregas</a>
            <a href="<?= base_url('admin/kardex') ?>" class="df-action"><i class="bi bi-exclamation-triangle me-1"></i> Stock crítico</a>
        </div>
    </div>

    <?php if (!empty($productosStockCritico)): ?>
        <div class="df-card overflow-hidden mb-3">
            <div class="p-3 d-flex justify-content-between align-items-center">
                <div>
                    <h5 class="df-heading mb-1">Productos con stock crítico</h5>
                    <div class="df-sub">Stock menor o igual al mínimo configurado</div>
                </div>
                <a href="<?= base_url('admin/kardex') ?>" class="df-link">Ver Kardex <i class="bi bi-arrow-right"></i></a>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3">Producto</th>
                            <th>Almacén</th>
                            <th class="text-center">Mínimo</th>
                            <th class="text-center">Stock</th>
                            <th class="text-center pe-3">Estado</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($productosStockCritico as $item): ?>
                            <tr>
                                <td class="ps-3 fw-semibold"><?= esc($item['producto']) ?></td>
                                <td><?= esc($item['local']) ?></td>
                                <td class="text-center"><?= number_format((float) $item['minima'], 2) ?></td>
                                <td class="text-center fw-bold text-danger"><?= number_format((float) $item['stockactual'], 2) ?></td>
                                <td class="text-center pe-3"><span class="badge bg-danger-subtle text-danger border border-danger-subtle">Stock crítico</span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <div class="df-card overflow-hidden mb-3">
        <div class="p-3 d-flex justify-content-between align-items-center">
            <h5 class="df-heading">Últimas ventas registradas</h5>
            <a href="<?= base_url('admin/ventas') ?>" class="df-link">Ver todas <i class="bi bi-arrow-right"></i></a>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">Comprobante</th>
                        <th>Cliente</th>
                        <th>Fecha</th>
                        <th class="text-end">Total neto</th>
                        <th class="text-center pe-3">Documento</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($ultimasVentas)): ?>
                        <tr>
                            <td colspan="5" class="text-center text-muted py-4">No hay ventas registradas.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($ultimasVentas as $venta): ?>
                            <?php
                            $comprobante = ($venta['tipodocumento'] ?? '') . ' ' . ($venta['serie'] ?? '') . '-' . ($venta['numero'] ?? '');
                            $cliente = trim(($venta['nombres'] ?? '') . ' ' . ($venta['apellidos'] ?? ''));
                            if ($cliente === '') {
                                $cliente = $venta['razonsocial'] ?? 'Sin nombre';
                            }
                            $totalDevuelto = (float) ($venta['total_devuelto'] ?? 0);
                            ?>
                            <tr>
                                <td class="ps-3 fw-semibold"><?= esc($comprobante) ?></td>
                                <td><?= esc($cliente) ?></td>
                                <td class="text-muted"><?= esc(date('d/m/Y H:i', strtotime($venta['fecha']))) ?></td>
                                <td class="text-end">
                                    <strong>S/ <?= number_format((float) ($venta['total_neto'] ?? $venta['total']), 2) ?></strong>
                                    <?php if ($totalDevuelto > 0): ?><small class="d-block text-muted">Devolución: S/ <?= number_format($totalDevuelto, 2) ?></small><?php endif; ?>
                                    <?= !empty($venta['fechaanulacion']) ? '<small class="d-block text-danger">Anulada</small>' : '' ?>
                                </td>
                                <td class="text-center pe-3">
                                    <span class="badge bg-light text-secondary border">
                                        <?= !empty($venta['fechaanulacion']) ? 'Anulada' : (!empty($venta['estafacturado']) ? 'Facturado' : 'Emitido') ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.8/dist/chart.umd.min.js" {csp-script-nonce}></script>
<script src="<?= base_url('js/dashboard/index.js') ?>?v=<?= is_file(FCPATH . 'js/dashboard/index.js') ? filemtime(FCPATH . 'js/dashboard/index.js') : time() ?>" {csp-script-nonce}></script>
<?= $this->endSection() ?>