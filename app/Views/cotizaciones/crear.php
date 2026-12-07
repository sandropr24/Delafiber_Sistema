<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('css/pedidos/index.css') ?>">
<link rel="stylesheet" href="<?= base_url('css/cotizaciones/index.css') ?>?v=<?= filemtime(FCPATH . 'css/cotizaciones/index.css') ?>"><?= $this->endSection() ?>
<?= $this->section('contenido') ?>
<?php /*** @var string $token*/ ?>

<div class="container-fluid df-page df-pedidos df-cotizaciones">
    <?= view('partials/ruta', ['uiSection' => 'Cotizaciones', 'uiCurrent' => $cotizacion ? 'Editar cotización' : 'Nueva cotización', 'uiSectionUrl' => 'admin/cotizaciones']) ?>
    <header class="cot-cabecera">
        <div>
            <h1 class="h3 fw-bold"><?= $cotizacion ? esc($cotizacion['numero']) : 'Nueva cotización' ?></h1>
            <p>Prepara una propuesta con los artículos y condiciones de tu cliente.</p><span class="small text-muted" id="numeroPrevisto">Numeración automática por año y línea</span>
        </div><a class="btn btn-light border" href="<?= base_url('admin/cotizaciones') ?>">Volver al listado</a>
    </header>
    <form id="formCotizacion" method="post" action="<?= base_url('admin/cotizaciones/guardar') ?>" autocomplete="off">
        <?= csrf_field() ?><input type="hidden" name="origen_formulario" value="cotizacion"><input type="hidden" name="idcotizacion" value="<?= (int) ($cotizacion['idcotizacion'] ?? 0) ?>"><input type="hidden" name="revision" value="<?= (int) ($datos['revision'] ?? 1) ?>"><input type="hidden" name="request_token" value="<?= esc($token, 'attr') ?>">
        <div id="errorCotizacion" class="alert alert-danger d-none" role="alert" tabindex="-1"></div>
        <div class="pedido-grid">
            <div class="pedido-principal">
                <section class="card pedido-card">
                    <div class="card-header"><span class="df-step" aria-hidden="true">01</span>Cliente y propuesta</div>
                    <div class="card-body cot-campos">
                        <div class="cot-ancho"><label for="buscarClienteCotizacion" class="form-label">Cliente * <kbd>F4</kbd></label>
                            <div class="pedido-autocomplete"><input id="buscarClienteCotizacion" class="form-control" type="search" role="combobox" aria-autocomplete="list" aria-controls="resultadosClientesCotizacion" aria-expanded="false" required placeholder="Nombre o documento">
                                <div id="resultadosClientesCotizacion" class="pedido-resultados" role="listbox" hidden></div>
                            </div><select name="idpersona" id="clienteCotizacion" hidden>
                                <option value=""></option><?php foreach ($clientes as $c): ?><option value="<?= (int) $c['idpersona'] ?>"><?= esc($c['nombre'] . ' · ' . $c['numerodoc']) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div><label for="localCotizacion" class="form-label">Local *</label><select name="idlocal" id="localCotizacion" class="form-select" required>
                                <option value="">Selecciona local</option><?php foreach ($locales as $local): ?><option value="<?= (int) $local['idlocal'] ?>" <?= (int) ($datos['idlocal'] ?? 0) === (int) $local['idlocal'] || (empty($datos['idlocal']) && count($locales) === 1) ? 'selected' : '' ?>><?= esc($local['nombrelocal']) ?></option><?php endforeach; ?>
                            </select></div>
                        <div><label for="lineaCotizacion" class="form-label">Línea / Prefijo *</label><select name="idlinea" id="lineaCotizacion" class="form-select" required <?= $cotizacion ? 'disabled' : '' ?>>
                                <option value="">Selecciona línea</option><?php foreach ($lineas as $l): ?><option value="<?= (int) $l['idlinea'] ?>" data-prefijo="<?= esc($l['prefijo_cotizacion'], 'attr') ?>" data-inicial="<?= (int) $l['numero_inicial'] ?>" <?= (int) ($datos['idlinea'] ?? 0) === (int) $l['idlinea'] ? 'selected' : '' ?>><?= esc($l['nombre'] . ' · ' . $l['prefijo_cotizacion']) ?></option><?php endforeach; ?>
                            </select><?php if ($cotizacion): ?><input type="hidden" name="idlinea" value="<?= (int) $cotizacion['idlinea'] ?>"><?php endif; ?></div>
                        <div><label for="vigenciaCotizacion" class="form-label">Válida hasta *</label><input id="vigenciaCotizacion" name="fechavencimiento" class="form-control" type="date" min="<?= date('Y-m-d') ?>" required></div>
                        <div><label for="monedaCotizacion" class="form-label">Precios ingresados en</label><select id="monedaCotizacion" name="moneda_origen" class="form-select">
                                <option value="PEN">Soles (PEN)</option>
                                <option value="USD">Dólares (USD)</option>
                            </select></div>
                    </div>
                </section>
                <section class="card pedido-card">
                    <div class="card-header">2. Artículos <kbd>F2</kbd></div>
                    <div class="card-body"><label class="form-label" for="buscarArticuloCotizacion">Buscar producto, servicio o combo</label>
                        <div class="pedido-autocomplete"><input id="buscarArticuloCotizacion" class="form-control" type="search" placeholder="Nombre o código · Enter para agregar" role="combobox" aria-autocomplete="list" aria-controls="resultadosArticulosCotizacion" aria-expanded="false">
                            <div id="resultadosArticulosCotizacion" class="pedido-resultados" role="listbox" hidden></div>
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table mb-0">
                            <thead>
                                <tr>
                                    <th>Descripción para el cliente</th>
                                    <th>Cantidad</th>
                                    <th id="cabeceraPrecioCotizacion">Precio S/</th>
                                    <th class="text-end">Importe final S/</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody id="detalleCotizacion"></tbody>
                        </table>
                    </div>
                    <p id="cotizacionVacia" class="text-muted small cot-espacio">Agrega artículos para preparar la proforma.</p>
                </section>
                <section class="card pedido-card">
                    <div class="card-body"><label class="form-label" for="condicionesCotizacion">Condiciones comerciales</label><textarea id="condicionesCotizacion" name="condiciones" class="form-control" rows="3" maxlength="4000" placeholder="Forma de pago, plazos, garantía e instalación"></textarea><label class="form-label mt-3" for="observacionCotizacion">Observación para el cliente</label><textarea id="observacionCotizacion" name="observacion" class="form-control" rows="2" maxlength="255"></textarea></div>
                </section>
            </div>
            <aside>
                <section class="card pedido-card pedido-resumen">
                    <div class="card-header"><i class="bi bi-receipt df-section-icon" aria-hidden="true"></i> Importes en soles</div>
                    <div class="card-body">
                        <label class="form-label" for="cambioCotizacion">Tipo de cambio · S/ por USD *</label><input id="cambioCotizacion" name="tipocambio" class="form-control mb-3" type="number" min="0.0001" max="9999.9999" step="0.0001" required>
                        <label class="form-label" for="igvCotizacion">IGV (%) *</label><input id="igvCotizacion" name="porcentajeigv" class="form-control mb-3" type="number" min="0" max="100" step="0.01" required>
                        <label class="form-label" for="incluyeIgvCotizacion">Los precios ingresados</label><select id="incluyeIgvCotizacion" name="precios_incluyen_igv" class="form-select mb-3">
                            <option value="1">Incluyen IGV</option>
                            <option value="0">No incluyen IGV</option>
                        </select>
                        <div class="pedido-importe"><span>Base imponible</span><strong id="baseCotizacion">S/ 0.00</strong></div>
                        <div class="pedido-importe"><span>IGV <span id="tasaCotizacion"></span></span><strong id="importeIgvCotizacion">S/ 0.00</strong></div>
                        <div class="pedido-importe pedido-total"><span>Total</span><strong id="totalCotizacion">S/ 0.00</strong></div>
                        <p class="small">El PDF y las conversiones usan precios finales en soles. El IGV no se vuelve a sumar al vender.</p>
                        <button id="guardarCotizacion" type="submit" class="btn pedido-primary w-100" disabled>Guardar proforma <kbd>F9</kbd></button>
                    </div>
                </section>
            </aside>
        </div>
    </form>
    <div id="cotizacionConfig" data-id="<?= (int) ($cotizacion['idcotizacion'] ?? 0) ?>" data-user="<?= (int) session('idusuario') ?>" data-cambio-configurado="<?= $cambio || $cotizacion ? '1' : '0' ?>" data-inicial="<?= esc(json_encode($datos), 'attr') ?>" data-productos="<?= esc(json_encode($productos), 'attr') ?>"></div>
</div>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?><script type="module" src="<?= base_url('js/cotizaciones/crear.js') ?>?v=<?= filemtime(FCPATH . 'js/cotizaciones/crear.js') ?>"></script><?= $this->endSection() ?>