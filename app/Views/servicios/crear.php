<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?><link rel="stylesheet" href="<?= base_url('css/servicios/index.css') ?>"><?= $this->endSection() ?>
<?= $this->section('contenido') ?>
<?php
$origen = $ventaSeleccionada;
$clienteInicial = $clientes[0] ?? null;
$servicioInicial = (string) old('idservicio', $tipoAtencion === 'VENTA' ? ($servicios[0]['idproducto'] ?? '') : '');
$elegido = null;
foreach ($servicios as $servicio) if ((string) $servicio['idproducto'] === $servicioInicial) $elegido = $servicio;
$tituloInicial = $elegido['nombre'] ?? '';
$cantidadInicial = isset($elegido['pendiente']) ? min(1, (float) $elegido['pendiente']) : 1;
?>
<div class="container-fluid df-page df-servicios">
    <?= view('partials/ruta', ['uiSection' => 'Servicios', 'uiCurrent' => 'Nueva orden', 'uiSectionUrl' => 'admin/servicios']) ?>
    <div class="df-page-heading"><div><h1 class="h3 fw-bold mb-1">Registrar orden de servicio</h1><p class="text-muted small mb-0">Elige un tipo de atención y describe el trabajo.</p></div><a href="<?= base_url('admin/servicios') ?>" class="btn btn-light border">Volver</a></div>
    <div class="card df-sv-card mb-4">
        <div class="card-header df-sv-section-title">Origen del servicio</div>
        <div class="card-body p-3 p-lg-4">
            <form method="get" action="<?= base_url('admin/servicios/crear') ?>" class="d-flex gap-2 mb-3" id="formTipoAtencion">
                <label for="tipoAtencion" class="visually-hidden">Tipo de atención</label>
                <select id="tipoAtencion" name="tipo" class="form-select" data-url="<?= base_url('admin/servicios/crear') ?>">
                    <?php foreach (\App\Services\ServicioConsultaService::TIPOS_REGISTRO as $tipo => $texto): ?><option value="<?= $tipo ?>" <?= $tipoAtencion === $tipo ? 'selected' : '' ?>><?= esc($texto) ?></option><?php endforeach; ?>
                </select><button class="btn btn-light border" type="submit">Elegir</button>
            </form>
            <?php if ($tipoAtencion === 'VENTA'): ?>
                <label for="buscarVentaOrigen" class="form-label">Venta con servicios pendientes</label>
                <input id="buscarVentaOrigen" type="search" class="form-control mb-2" data-url="<?= base_url('admin/servicios/buscar-ventas') ?>" placeholder="ID, comprobante, cliente o documento" autocomplete="off">
                <div id="estadoBusquedaVenta" class="form-text mb-2" aria-live="polite">Incluye servicios directos y componentes de combos.</div>
                <label for="ventaOrigen" class="visually-hidden">Selecciona una venta</label>
                <select id="ventaOrigen" class="form-select" data-url="<?= base_url('admin/servicios/crear') ?>">
                    <option value="">Selecciona una venta</option><?php foreach ($ventasDisponibles as $v): ?><option value="<?= (int) $v['idventa'] ?>" selected>Venta N.º <?= (int) $v['idventa'] ?> · <?= esc($v['serie'] . '-' . $v['numero']) ?></option><?php endforeach; ?>
                </select>
            <?php else: ?>
                <p class="small mb-0">Atención sin venta ni garantía vinculada. Este formulario no realiza cobros.</p>
            <?php endif; ?>
            <p class="small mb-0 mt-3">Si la atención corresponde a una garantía, aprueba el trabajo técnico desde <a href="<?= base_url('admin/garantias') ?>">Garantías</a>. No se registra manualmente aquí.</p>
        </div>
    </div>
    <form action="<?= base_url('admin/servicios/guardar') ?>" method="post" id="formServicio" autocomplete="off">
        <?= csrf_field() ?>
        <input type="hidden" name="tipo_atencion" value="<?= esc($tipoAtencion, 'attr') ?>">
        <input type="hidden" name="idventa" value="<?= (int) ($ventaSeleccionada['idventa'] ?? 0) ?>">
        <div id="errorServicio" class="alert alert-danger d-none" role="alert" aria-live="assertive"></div>
        <div class="row g-4 align-items-start">
            <div class="col-xl-7">
                <div class="card df-sv-card mb-3">
                    <div class="card-header df-sv-section-title">Solicitud</div>
                    <div class="card-body p-3 p-lg-4"><div class="row g-3">
                        <div class="col-12"><label for="buscarClienteServicio" class="form-label">Cliente *</label>
                            <input type="text" id="buscarClienteServicio" class="form-control" list="clientesServicioOpciones" value="<?= esc($clienteInicial['cliente'] ?? '', 'attr') ?>" data-url="<?= base_url('admin/servicios/buscar-clientes') ?>" data-direccion="<?= esc($clienteInicial['direccion'] ?? '', 'attr') ?>" data-telefono="<?= esc($clienteInicial['telefono'] ?? '', 'attr') ?>" required autocomplete="off" <?= $origen ? 'readonly' : '' ?>>
                            <datalist id="clientesServicioOpciones"></datalist><input type="hidden" name="idcliente" id="idcliente" value="<?= (int) ($clienteInicial['idpersona'] ?? 0) ?>">
                            <div class="form-text"><?= $origen ? 'Cliente y local obtenidos del origen seleccionado.' : 'Busca y selecciona un cliente.' ?></div>
                        </div>
                        <div class="col-12"><label for="idlocal" class="form-label">Local *</label>
                            <?php if ($origen): ?><input type="hidden" name="idlocal" value="<?= (int) $origen['idlocal'] ?>"><?php endif; ?>
                            <select id="idlocal" <?= $origen ? 'disabled' : 'name="idlocal"' ?> class="form-select" required>
                                <option value="">Selecciona un local</option><?php foreach ($locales as $local): ?><option value="<?= (int) $local['idlocal'] ?>" <?= (int) ($origen['idlocal'] ?? old('idlocal', session('idlocal'))) === (int) $local['idlocal'] ? 'selected' : '' ?>><?= esc($local['nombrelocal']) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-8"><label for="idservicio" class="form-label"><?= $tipoAtencion === 'VENTA' ? 'Servicio vendido pendiente *' : 'Servicio del catálogo (opcional)' ?></label>
                            <select class="form-select" name="idservicio" id="idservicio" <?= $tipoAtencion === 'VENTA' ? 'required' : '' ?>>
                                <option value=""><?= $tipoAtencion === 'VENTA' ? 'Selecciona un servicio pendiente' : 'Diagnóstico / servicio personalizado' ?></option>
                                <?php foreach ($servicios as $servicio): ?><option value="<?= (int) $servicio['idproducto'] ?>" data-nombre="<?= esc($servicio['nombre'], 'attr') ?>" data-pendiente="<?= esc($servicio['pendiente'] ?? '', 'attr') ?>" data-unidad="<?= esc($servicio['abreviatura'] ?? 'SERV', 'attr') ?>" <?= $servicioInicial === (string) $servicio['idproducto'] ? 'selected' : '' ?>><?= esc($servicio['nombre']) ?><?= isset($servicio['pendiente']) ? ' · Pendiente: ' . esc($servicio['pendiente'] . ' ' . $servicio['abreviatura']) : '' ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4"><label for="cantidadServicio" class="form-label">Cantidad *</label><input id="cantidadServicio" name="cantidad_servicio" class="form-control" type="number" min="0.01" step="0.01" value="<?= esc(old('cantidad_servicio', number_format($cantidadInicial, 2, '.', '')), 'attr') ?>" <?= isset($elegido['pendiente']) ? 'max="' . esc($elegido['pendiente'], 'attr') . '"' : '' ?> required><div id="cantidadServicioAyuda" class="form-text">Unidades cubiertas por esta orden.</div></div>
                        <?php if ($tipoAtencion === 'INDEPENDIENTE'): ?><div class="col-12"><p id="servicioPersonalizadoAyuda" class="form-text mb-0">Si eliges un servicio personalizado, deberás confirmar un servicio del catálogo y su precio antes de cobrar. Puedes diagnosticar y finalizar sin cobrar.</p></div><?php endif; ?>
                        <div class="col-12"><label for="titulo" class="form-label">Título del trabajo *</label><input name="titulo" id="titulo" class="form-control" maxlength="150" data-autogenerado="<?= old('titulo') ? 'no' : 'si' ?>" value="<?= esc(old('titulo', mb_substr($tituloInicial, 0, 150)), 'attr') ?>" required></div>
                        <div class="col-12"><label for="descripcion" class="form-label">Descripción de la falla *</label><textarea name="descripcion" id="descripcion" class="form-control" rows="3" maxlength="5000" required><?= esc(old('descripcion', '')) ?></textarea></div>
                    </div></div>
                </div>
                <details class="card df-sv-card mb-3">
                    <summary class="card-header df-sv-section-title">Equipo</summary>
                    <div class="card-body p-3"><div class="row g-3">
                        <?php foreach (['equipo' => 'Equipo', 'marca_modelo' => 'Marca / modelo', 'serie' => 'Serie del equipo'] as $campo => $texto): ?>
                            <div class="col-md-4"><label class="form-label" for="<?= $campo ?>"><?= $texto ?></label><input class="form-control" id="<?= $campo ?>" name="<?= $campo ?>" maxlength="150" value="<?= esc(old($campo, ''), 'attr') ?>"></div>
                        <?php endforeach; ?>
                    </div></div>
                </details>
                <details class="card df-sv-card mb-3">
                    <summary class="card-header df-sv-section-title">Contacto y observaciones</summary>
                    <div class="card-body p-3">
                        <label for="direccion" class="form-label">Dirección del trabajo</label><input class="form-control mb-3" id="direccion" name="direccion" maxlength="255" value="<?= esc(old('direccion', ''), 'attr') ?>">
                        <label for="telefono" class="form-label">Teléfono de contacto</label><input type="tel" class="form-control mb-3" id="telefono" name="telefono" maxlength="20" value="<?= esc(old('telefono', ''), 'attr') ?>">
                        <label for="observaciones" class="form-label">Observaciones internas</label><textarea name="observaciones" id="observaciones" class="form-control" rows="2" maxlength="5000"><?= esc(old('observaciones', '')) ?></textarea>
                    </div>
                </details>
            </div>
            <div class="col-xl-5">
                <details class="card df-sv-card" <?= old('idtecnico') || old('fecha_inicio') || old('fecha_fin') ? 'open' : '' ?>>
                    <summary class="card-header df-sv-section-title">Programación (opcional)</summary>
                    <div class="card-body p-3">
                        <p class="form-text">Sin técnico ni fechas, quedará pendiente. Para programar completa los tres campos; el servidor verifica horario y disponibilidad.</p>
                        <label for="idtecnico" class="form-label">Técnico responsable</label><select class="form-select mb-3" name="idtecnico" id="idtecnico"><option value="">Sin asignar</option><?php foreach ($tecnicos as $tecnico): ?><option value="<?= (int) $tecnico['idtecnico'] ?>" <?= (string) old('idtecnico') === (string) $tecnico['idtecnico'] ? 'selected' : '' ?>><?= esc($tecnico['nombres'] . ' ' . $tecnico['apellidos']) ?></option><?php endforeach; ?></select>
                        <label for="fecha_inicio" class="form-label">Inicio</label><input type="datetime-local" name="fecha_inicio" id="fecha_inicio" value="<?= esc(old('fecha_inicio', ''), 'attr') ?>" class="form-control mb-3">
                        <label for="fecha_fin" class="form-label">Fin estimado</label><input type="datetime-local" name="fecha_fin" id="fecha_fin" value="<?= esc(old('fecha_fin', ''), 'attr') ?>" class="form-control">
                    </div>
                </details>
                <div class="d-flex gap-2 justify-content-end mt-3"><a href="<?= base_url('admin/servicios') ?>" class="btn btn-light border">Cancelar</a><button type="submit" class="btn df-sv-btn" id="btnGuardarServicio">Guardar orden</button></div>
            </div>
        </div>
    </form>
</div>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?><script src="<?= base_url('js/servicios/crear.js') ?>"></script><?= $this->endSection() ?>
