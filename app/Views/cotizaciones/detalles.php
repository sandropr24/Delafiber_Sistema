<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('css/pedidos/index.css') ?>">
<link rel="stylesheet" href="<?= base_url('css/cotizaciones/index.css') ?>?v=<?= filemtime(FCPATH . 'css/cotizaciones/index.css') ?>"><?= $this->endSection() ?>
<?= $this->section('contenido') ?>
<?php $c = $cotizacion;
$cliente = json_decode($c['cliente_snapshot'] ?? 'null', true) ?: ['nombre' => $c['cliente']]; ?>
<?php if (session()->getFlashdata('cotizacionGuardada')): ?><script {csp-script-nonce}>
        try {
            sessionStorage.removeItem('cotizacion-borrador-<?= (int) session('idusuario') ?>');
        } catch (e) {
            console.warn(e);
        }
    </script><?php endif; ?>
<div class="container-fluid df-page df-pedidos df-cotizaciones">
    <?= view('partials/ruta', ['uiSection' => 'Cotizaciones', 'uiCurrent' => 'Detalle de cotización', 'uiSectionUrl' => 'admin/cotizaciones']) ?>
    <header class="cot-cabecera">
        <div>
            <p class="pedido-eyebrow">DELAFIBER / Cotización</p>
            <h1 class="h4 fw-bold"><?= esc($c['numero']) ?></h1><span class="pedido-estado <?= $c['vencida'] ? 'estado-CANCELADO' : '' ?>"><?= $c['vencida'] ? 'Vencida' : esc($c['estado']) ?></span>
        </div>
        <div class="cot-acciones"><a class="btn btn-light border" href="<?= base_url('admin/cotizaciones') ?>">Volver</a><a class="btn btn-outline-secondary" target="_blank" rel="noopener" href="<?= base_url('admin/cotizaciones/pdf/' . $c['idcotizacion']) ?>">Ver PDF</a><a class="btn pedido-primary" href="<?= base_url('admin/cotizaciones/pdf/' . $c['idcotizacion']) ?>?descargar=1">Descargar PDF</a></div>
    </header>
    <div class="pedido-grid">
        <div class="pedido-principal">
            <section class="card pedido-card">
                <div class="card-header">Cliente y condiciones</div>
                <div class="card-body">
                    <dl class="cot-datos">
                        <dt>Cliente</dt>
                        <dd><?= esc($cliente['nombre']) ?> · <?= esc($cliente['numerodoc'] ?? '') ?></dd>
                        <dt>Línea</dt>
                        <dd><?= esc($c['linea']) ?></dd>
                        <dt>Local</dt>
                        <dd><?= esc($c['nombrelocal']) ?></dd>
                        <dt>Fecha</dt>
                        <dd><?= esc(date('d/m/Y', strtotime($c['fecha']))) ?></dd>
                        <dt>Vigencia</dt>
                        <dd><?= esc(date('d/m/Y', strtotime($c['fechavencimiento']))) ?></dd>
                        <dt>Tipo de cambio</dt>
                        <dd>1 USD = S/ <?= number_format((float) $c['tipocambio'], 4) ?></dd>
                        <dt>Precios ingresados</dt>
                        <dd><?= esc($c['moneda_origen']) ?> · <?= $c['precios_incluyen_igv'] ? 'Con IGV' : 'Sin IGV' ?></dd>
                    </dl><?php if ($c['condiciones']): ?><p class="small"><?= nl2br(esc($c['condiciones'])) ?></p><?php endif; ?><?php if ($c['observacion']): ?><p class="small"><?= nl2br(esc($c['observacion'])) ?></p><?php endif; ?>
                </div>
            </section>
            <section class="card pedido-card">
                <div class="card-header">Precios finales en soles · IGV incluido</div>
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Descripción</th>
                                <th class="text-end">Cantidad</th>
                                <th class="text-end">P. unitario</th>
                                <th class="text-end">Importe</th>
                            </tr>
                        </thead>
                        <tbody><?php foreach ($detalles as $d): ?><tr>
                                    <td><?= nl2br(esc($d['descripcion'] ?: $d['nombre'])) ?></td>
                                    <td class="text-end"><?= number_format((float) $d['cantidad'], 2) ?></td>
                                    <td class="text-end">S/ <?= number_format((float) $d['preciounitario'], 2) ?></td>
                                    <td class="text-end">S/ <?= number_format(round((float) $d['cantidad'] * (float) $d['preciounitario'], 2), 2) ?></td>
                                </tr><?php endforeach; ?></tbody>
                    </table>
                </div>
            </section>
            <section class="card pedido-card">
                <div class="card-header">Historial</div>
                <div class="card-body"><?php foreach ($historial as $h): ?><div class="pedido-evento"><strong><?= esc(str_replace('_', ' ', ucfirst(mb_strtolower($h['evento'])))) ?></strong><small class="d-block text-muted"><?= esc($h['nombreusuario']) ?> · <?= esc(date('d/m/Y H:i', strtotime($h['fecha']))) ?></small><span class="small"><?= esc($h['observacion']) ?></span></div><?php endforeach; ?></div>
            </section>
        </div>
        <aside class="pedido-principal">
            <section class="card pedido-card pedido-resumen">
                <div class="card-header">Resumen</div>
                <div class="card-body">
                    <div class="pedido-importe"><span>Base imponible</span><strong>S/ <?= number_format((float) $c['subtotal'], 2) ?></strong></div>
                    <div class="pedido-importe"><span>IGV <?= number_format((float) $c['porcentajeigv'], 2) ?> %</span><strong>S/ <?= number_format((float) $c['montoigv'], 2) ?></strong></div>
                    <div class="pedido-importe pedido-total"><span>Total</span><strong>S/ <?= number_format((float) $c['total'], 2) ?></strong></div>
                    <?php if (in_array($c['estado_codigo'], ['BORRADOR', 'EMITIDA'], true)): ?><a class="btn btn-outline-light" href="<?= base_url('admin/cotizaciones/editar/' . $c['idcotizacion']) ?>">Editar proforma</a><?php endif; ?>
                    <?php if ($c['estado_codigo'] === 'BORRADOR' && !$c['vencida']): ?><form method="post" class="cot-confirmar mt-2" action="<?= base_url('admin/cotizaciones/cambiar-estado/' . $c['idcotizacion']) ?>" data-confirmacion="¿Emitir esta cotización para enviarla al cliente?"><?= csrf_field() ?><input type="hidden" name="estado" value="EMITIDA"><button type="submit" class="btn pedido-primary w-100">Emitir cotización</button></form><?php endif; ?>
                    <?php if ($c['estado_codigo'] === 'EMITIDA' && !$c['vencida']): ?><form method="post" class="cot-confirmar mt-2" action="<?= base_url('admin/cotizaciones/cambiar-estado/' . $c['idcotizacion']) ?>" data-confirmacion="¿El cliente aceptó la propuesta?"><?= csrf_field() ?><input type="hidden" name="estado" value="ACEPTADA"><button type="submit" class="btn btn-outline-light">Marcar aceptada</button></form><?php endif; ?>
                    <?php if ($puedeConvertir && !$c['vencida'] && in_array($c['estado_codigo'], ['EMITIDA', 'ACEPTADA'], true)): ?><div class="cot-conversiones">
                            <form class="cot-confirmar" method="post" action="<?= base_url('admin/cotizaciones/convertir-pedido/' . $c['idcotizacion']) ?>" data-confirmacion="¿Crear un pedido con los precios finales en soles de esta cotización?"><?= csrf_field() ?><button type="submit" class="btn btn-outline-light">Convertir a pedido</button></form><a id="cotizacionAVenta" class="btn pedido-primary" href="<?= base_url('admin/ventas/crear') . '?cotizacion=' . (int) $c['idcotizacion'] . '&amp;desde_cotizacion=1' ?>">Convertir a venta</a>
                        </div><?php endif; ?>
                    <?php if ($c['idpedido']): ?><a class="btn btn-outline-light mt-2" href="<?= base_url('admin/pedidos/detalles/' . $c['idpedido']) ?>">Ver pedido</a><?php endif; ?>
                    <?php if ($c['idventa']): ?><a class="btn btn-outline-light mt-2" href="<?= base_url('admin/ventas/detalles/' . $c['idventa']) ?>">Ver venta</a><?php endif; ?>
                    <?php if ($c['vencida']): ?><p class="small mt-3 mb-0">Actualiza la vigencia y vuelve a emitir antes de convertir.</p><?php endif; ?>
                </div>
            </section>
            <?php if (in_array($c['estado_codigo'], ['BORRADOR', 'EMITIDA', 'ACEPTADA'], true)): ?><form class="cot-confirmar" method="post" action="<?= base_url('admin/cotizaciones/cambiar-estado/' . $c['idcotizacion']) ?>" data-confirmacion="¿Marcar esta cotización como rechazada?"><?= csrf_field() ?><input type="hidden" name="estado" value="RECHAZADA"><button type="submit" class="btn btn-outline-danger">Marcar rechazada</button></form><?php endif; ?>
        </aside>
    </div>
</div>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?><script src="<?= base_url('js/cotizaciones/detalles.js') ?>?v=<?= filemtime(FCPATH . 'js/cotizaciones/detalles.js') ?>"></script><?= $this->endSection() ?>