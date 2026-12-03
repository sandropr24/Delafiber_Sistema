<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('css/pedidos/index.css') ?>">
<link rel="stylesheet" href="<?= base_url('css/cotizaciones/index.css') ?>?v=<?= filemtime(FCPATH . 'css/cotizaciones/index.css') ?>"><?= $this->endSection() ?>
<?= $this->section('contenido') ?>
<?php $estados = ['BORRADOR' => 'Borrador', 'EMITIDA' => 'Emitida', 'ACEPTADA' => 'Aceptada', 'VENCIDA' => 'Vencida', 'RECHAZADA' => 'Rechazada', 'A_PEDIDO' => 'Convertida a pedido', 'A_VENTA' => 'Convertida a venta']; ?>
<div class="container-fluid df-page df-pedidos df-cotizaciones">
    <?= view('partials/ruta', ['uiSection' => 'Comercial', 'uiCurrent' => 'Cotizaciones', 'uiSectionUrl' => null]) ?>
    <header class="cot-cabecera">
        <div>
            <p class="pedido-eyebrow">Comercial / Proformas</p>
            <h1 class="h3 fw-bold">Cotizaciones</h1>
        </div>
        <div class="cot-acciones"><?php if ($esAdmin): ?><a class="btn btn-light border" href="<?= base_url('admin/cotizaciones/series') ?>">Numeración</a><?php endif; ?><a class="btn pedido-primary" href="<?= base_url('admin/cotizaciones/crear') ?>">Nueva cotización</a></div>
    </header>
    <section class="card pedido-card">
        <div class="card-body">
            <form class="cot-filtros" method="get" action="<?= base_url('admin/cotizaciones') ?>">
                <div><label class="form-label" for="buscarCotizacion">Número, cliente o documento</label><input id="buscarCotizacion" name="q" type="search" maxlength="150" class="form-control" value="<?= esc($filtros['q'], 'attr') ?>" placeholder="COT-2026-CCTV-003571"></div>
                <div><label class="form-label" for="estadoCotizacion">Estado</label><select id="estadoCotizacion" name="estado" class="form-select">
                        <option value="">Todos</option><?php foreach ($estados as $codigo => $nombre): ?><option value="<?= $codigo ?>" <?= $filtros['estado'] === $codigo ? 'selected' : '' ?>><?= $nombre ?></option><?php endforeach; ?>
                    </select></div><button type="submit" class="btn pedido-primary">Buscar</button><a href="<?= base_url('admin/cotizaciones') ?>" class="btn btn-light border">Limpiar</a>
            </form>
            <p class="small text-muted"><?= (int) $total ?> cotización(es)</p>
            <div class="table-responsive">
                <table class="table align-middle">
                    <thead>
                        <tr>
                            <th>Cotización</th>
                            <th>Cliente / Línea</th>
                            <th>Vigencia</th>
                            <th>Estado</th>
                            <th class="text-end">Total S/</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($cotizaciones as $c): ?><?php $vencida = $c['fechavencimiento'] < date('Y-m-d') && in_array($c['estado_codigo'], ['BORRADOR', 'EMITIDA', 'ACEPTADA'], true); ?><tr class="fila-cotizacion">
                            <td><strong><?= esc($c['numero']) ?></strong><small class="d-block text-muted"><?= esc(date('d/m/Y', strtotime($c['fecha']))) ?></small></td>
                            <td><?= esc($c['cliente']) ?><small class="d-block text-muted"><?= esc($c['linea']) ?></small></td>
                            <td><?= esc(date('d/m/Y', strtotime($c['fechavencimiento']))) ?></td>
                            <td><span class="pedido-estado <?= $vencida ? 'estado-CANCELADO' : '' ?>"><?= $vencida ? 'Vencida' : esc($c['estado']) ?></span></td>
                            <td class="text-end text-nowrap"><?= number_format((float) $c['total'], 2) ?></td>
                            <td class="text-end"><a class="btn btn-outline-secondary" href="<?= base_url('admin/cotizaciones/detalles/' . $c['idcotizacion']) ?>">Ver</a></td>
                        </tr><?php endforeach; ?>
                    <?php if (!$cotizaciones): ?><tr>
                            <td colspan="6" class="text-center text-muted py-4">No hay cotizaciones que coincidan.</td>
                        </tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($paginas > 1): ?><nav class="cot-paginacion" aria-label="Páginas de cotizaciones"><?php if ($pagina > 1): ?><a class="btn btn-light border" href="<?= base_url('admin/cotizaciones') . '?' . esc(http_build_query($filtros + ['pagina' => $pagina - 1]), 'attr') ?>">Anterior</a><?php else: ?><span></span><?php endif; ?><span>Página <?= $pagina ?> de <?= $paginas ?></span><?php if ($pagina < $paginas): ?><a class="btn btn-light border" href="<?= base_url('admin/cotizaciones') . '?' . esc(http_build_query($filtros + ['pagina' => $pagina + 1]), 'attr') ?>">Siguiente</a><?php else: ?><span></span><?php endif; ?></nav><?php endif; ?>
        </div>
    </section>
</div>
<?= $this->endSection() ?>