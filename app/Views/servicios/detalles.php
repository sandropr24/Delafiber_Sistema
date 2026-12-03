<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?><link rel="stylesheet" href="<?= base_url('css/servicios/index.css') ?>"><?= $this->endSection() ?>
<?= $this->section('contenido') ?>
<?php
$estados = $etiquetas;
$estado = $orden['estado'];
$tipoAtencion = \App\Services\ServicioConsultaService::tipoAtencion($orden);
$sinPrecio = $tipoAtencion === 'INDEPENDIENTE' && (!$orden['idservicio'] || $orden['precio_servicio'] === null || (float) $orden['precio_servicio'] <= 0);
$accion = match ($estado) {
    'PENDIENTE' => ['Programar orden', 'programacionServicio'],
    'PROGRAMADO' => ['Iniciar trabajo', 'accionServicio'],
    'EN_PROCESO' => ['Finalizar servicio', 'accionServicio'],
    'FINALIZADO' => $sinPrecio ? ['Confirmar servicio del catálogo', 'fichaServicio'] : ((float) $cobro['saldo'] > 0 ? ['Completar cobro antes de entregar', 'cobroServicio'] : ['Entregar al cliente', 'accionServicio']),
    default => null,
};
$codigo = 'OS-' . str_pad((string) $orden['idorden'], 5, '0', STR_PAD_LEFT);
$etiquetasEventos = [
    'CREACION' => 'Orden registrada', 'CAMBIO_ESTADO' => 'Estado actualizado',
    'REPROGRAMACION' => 'Programación actualizada', 'CONSUMO_MATERIAL' => 'Material registrado',
    'ANULACION_CONSUMO' => 'Consumo anulado'
];
?>
<div class="container-fluid df-page df-servicios">
    <?= view('partials/ruta', ['uiSection' => 'Servicios', 'uiCurrent' => 'Detalle de orden', 'uiSectionUrl' => 'admin/servicios']) ?>
    <div class="df-page-heading"><div><h1 class="h3 fw-bold mb-1">Orden <?= esc($codigo) ?></h1><p class="text-muted small mb-0"><?= esc($orden['titulo']) ?></p></div><div class="d-flex gap-2 align-items-center"><span class="df-sv-status df-sv-status-<?= esc($estado, 'attr') ?>"><?= esc($estados[$estado] ?? $estado) ?></span><a class="btn btn-light border" href="<?= base_url('admin/servicios') ?>"><i class="bi bi-arrow-left me-1"></i>Volver</a></div></div>
    <div class="row g-4 align-items-start">
        <div class="col-12"><div class="card df-sv-card"><div class="card-body d-flex flex-wrap gap-3 justify-content-between align-items-center">
            <div><strong><?= esc(\App\Services\ServicioConsultaService::TIPOS_ATENCION[$tipoAtencion]) ?></strong><div class="small text-muted"><?= $estado === 'ENTREGADO' ? 'Atención entregada al cliente.' : 'Completa la siguiente acción para avanzar.' ?></div></div>
            <?php if ($accion && $puedeGestionar): ?><a class="btn df-sv-btn" data-accion-servicio href="#<?= $accion[1] ?>"><?= esc($accion[0]) ?></a><?php endif; ?>
        </div></div></div>
        <?php if ($ventaAnulada): ?><div class="col-12"><div class="alert alert-danger">La venta está anulada. No se permiten avances, cobros ni consumos.</div></div><?php endif; ?>
        <?php if (!empty($bloqueoAtencion)): ?><div class="col-12"><div class="alert alert-warning"><?= esc($bloqueoAtencion) ?></div></div><?php endif; ?>
        <div class="col-lg-7"><div class="card df-sv-card mb-4"><div class="card-header df-sv-section-title">Información de la orden</div><div class="card-body p-3 p-lg-4"><dl class="row mb-0 df-sv-description">
            <dt class="col-sm-4">Cliente</dt><dd class="col-sm-8"><?= esc($orden['cliente']) ?></dd>
            <dt class="col-sm-4">Servicio</dt><dd class="col-sm-8"><?= esc($orden['servicio'] ?: 'Servicio personalizado') ?></dd>
            <dt class="col-sm-4">Cantidad atendida</dt><dd class="col-sm-8"><?= esc(number_format((float) $orden['cantidad_servicio'], 2) . ' ' . $orden['unidad_servicio_snapshot']) ?></dd>
            <dt class="col-sm-4">Trabajo</dt><dd class="col-sm-8"><?= esc($orden['titulo']) ?></dd>
            <dt class="col-sm-4">Descripción</dt><dd class="col-sm-8"><?= nl2br(esc($orden['descripcion'] ?: 'Sin descripción')) ?></dd>
            <dt class="col-sm-4">Equipo</dt><dd class="col-sm-8"><details><summary>Ver equipo, marca y serie</summary><?php foreach (['equipo', 'marca_modelo', 'serie'] as $campo): ?><div><?= esc($orden[$campo] ?: 'Sin registrar') ?></div><?php endforeach; ?></details></dd>
            <dt class="col-sm-4">Diagnóstico</dt><dd class="col-sm-8"><?= nl2br(esc($orden['diagnostico'] ?: 'Sin registrar')) ?></dd>
            <?php if ($tipoAtencion === 'INDEPENDIENTE' && $sinPrecio): ?><dt class="col-sm-4">Servicio personalizado</dt><dd class="col-sm-8">Debe confirmarse un servicio del catálogo y su precio antes de cobrar. Puedes finalizar sin cobrar.</dd><?php endif; ?>
            <dt class="col-sm-4">Dirección</dt><dd class="col-sm-8"><?= esc($orden['direccion'] ?: 'No indicada') ?></dd>
            <dt class="col-sm-4">Teléfono</dt><dd class="col-sm-8"><?= esc($orden['telefono'] ?: 'No indicado') ?></dd>
            <dt class="col-sm-4">Observaciones</dt><dd class="col-sm-8"><details><summary>Ver observaciones</summary><?= nl2br(esc($orden['observaciones'] ?: 'Sin observaciones')) ?></details></dd>
            <dt class="col-sm-4">Venta vinculada</dt><dd class="col-sm-8"><?php if ($orden['idventa'] && $puedeVerVenta): ?><a href="<?= base_url('admin/ventas/detalles/' . $orden['idventa']) ?>">Venta N.º <?= (int) $orden['idventa'] ?></a><?php elseif ($orden['idventa']): ?>Venta N.º <?= (int) $orden['idventa'] ?><?php else: ?><span class="text-muted">Sin vincular</span><?php endif; ?></dd>
            <?php if ($orden['resultado']): ?><dt class="col-sm-4">Trabajo realizado</dt><dd class="col-sm-8"><?= nl2br(esc($orden['resultado'])) ?></dd><?php endif; ?>
        </dl></div></div>
        <div class="card df-sv-card mb-4">
            <div class="card-header df-sv-section-title"><i class="bi bi-box-seam me-2"></i>Materiales utilizados</div>
            <div class="card-body p-3 p-lg-4">
                <p class="small text-muted mb-3">Registra solo materiales adicionales usados en este trabajo. Los productos vendidos se controlan desde Entregas.</p>
                <?php if (!empty($materiales)): ?>
                    <div class="table-responsive mb-3"><table class="table table-sm align-middle mb-0">
                        <thead class="table-light"><tr><th>Material</th><th>Almacén</th><th class="text-end">Cantidad</th><th class="text-end">Movimiento</th><th class="text-end">Estado</th></tr></thead>
                        <tbody><?php foreach ($materiales as $m): ?><tr>
                            <td><?= esc($m['nombre_snapshot'] ?: $m['producto']) ?><div class="small text-muted"><?= esc($m['fecha']) ?> · <?= $m['facturable'] ? 'Facturable · S/ ' . esc($m['precio_unitario']) . ' / unidad' : 'Interno' ?></div></td>
                            <td><?= esc($m['nombrelocal']) ?></td>
                            <td class="text-end <?= $m['idanulacionconsumo'] ? 'text-decoration-line-through text-muted' : '' ?>"><?= number_format((float) $m['cantidad'], 2) ?></td>
                            <td class="text-end">#<?= (int) $m['idmovimiento'] ?></td>
                            <td class="text-end"><?php if ($m['idanulacionconsumo']): ?>
                                <span class="badge text-bg-secondary" title="<?= esc($m['motivo_anulacion'], 'attr') ?>">Anulado #<?= (int) $m['idmovimiento_anulacion'] ?></span>
                            <?php elseif ($estado === 'EN_PROCESO' && $puedeAnularConsumo): ?>
                                <form action="<?= base_url('admin/servicios/anular-material/' . $orden['idorden'] . '/' . $m['idconsumo']) ?>" method="post" class="df-sv-confirm-form" data-confirmacion="¿Anular este consumo y devolver el material al stock?">
                                    <?= csrf_field() ?><input type="hidden" name="token_operacion" value="<?= esc($tokensAnulacion[(int) $m['idconsumo']], 'attr') ?>">
                                    <input name="motivo" class="form-control form-control-sm mb-1" minlength="5" maxlength="255" required placeholder="Motivo de anulación" value="<?= esc(old('motivo', ''), 'attr') ?>">
                                    <button class="btn btn-sm btn-outline-danger" type="submit">Anular</button>
                                </form>
                            <?php else: ?><span class="badge text-bg-success">Activo</span><?php endif; ?></td>
                        </tr><?php endforeach; ?></tbody>
                    </table></div>
                <?php else: ?><div class="text-muted small mb-3">Todavía no se han utilizado materiales adicionales.</div><?php endif; ?>
                <?php if ($estado === 'EN_PROCESO' && $puedeConsumir): ?>
                    <form action="<?= base_url('admin/servicios/registrar-material/' . $orden['idorden']) ?>" method="post" id="formConsumoServicio">
                        <?= csrf_field() ?>
                        <input type="hidden" name="token_operacion" value="<?= esc($tokenConsumo, 'attr') ?>">
                        <div class="row g-3">
                            <div class="col-12"><label class="form-label" for="buscarMaterialServicio">Material y almacén <span class="text-danger">*</span></label>
                                <input id="buscarMaterialServicio" class="form-control" type="text" list="materialesServicioOpciones" data-url="<?= base_url('admin/servicios/buscar-materiales') ?>" value="<?= esc($materialRecuperado['nombre'] ?? '', 'attr') ?>" placeholder="Escribe material o almacén" autocomplete="off" required><datalist id="materialesServicioOpciones"></datalist><input id="materialKardex" name="idkardex" type="hidden" value="<?= (int) ($materialRecuperado['idkardex'] ?? 0) ?>">
                                <div id="stockDisponibleServicio" class="form-text" aria-live="polite">Selecciona un material para consultar su disponibilidad.</div>
                            </div>
                            <div class="col-md-4"><label for="cantidadConsumo" class="form-label">Cantidad <span class="text-danger">*</span></label>
                                <input id="cantidadConsumo" name="cantidad" class="form-control" type="number" min="0.01" step="0.01" required placeholder="0.00" value="<?= esc(old('cantidad', ''), 'attr') ?>">
                            </div>
                            <div class="col-md-8"><label for="observacionConsumo" class="form-label">Observación</label>
                                <input id="observacionConsumo" name="observacion" class="form-control" maxlength="255" placeholder="Ej.: cable instalado en oficina" value="<?= esc(old('observacion', ''), 'attr') ?>">
                            </div>
                            <div class="col-12 form-check ms-2"><input class="form-check-input" id="materialFacturable" type="checkbox" name="facturable" value="1" <?= old('facturable') === '1' ? 'checked' : '' ?>><label class="form-check-label" for="materialFacturable">Material facturable al precio vigente al consumir</label></div>
                            <div class="col-12"><button class="btn df-sv-btn" type="submit">
                                <i class="bi bi-box-arrow-up me-1"></i> Registrar consumo
                            </button></div>
                        </div>
                    </form>
                <?php else: ?><p class="small text-muted mb-0"><?= $estado === 'EN_PROCESO' ? 'No tienes permiso para registrar consumos.' : 'Para registrar consumos, la orden debe estar <strong>En proceso</strong>.' ?></p><?php endif; ?>
            </div>
        </div>
        <div class="card df-sv-card"><div class="card-header df-sv-section-title">Historial y seguimiento</div><div class="card-body p-3 p-lg-4"><div class="df-sv-timeline">
            <?php foreach ($historial as $evento): ?><div class="df-sv-event"><div class="d-flex flex-wrap justify-content-between gap-2"><strong><?= esc($etiquetasEventos[$evento['tipoevento']] ?? ucfirst(strtolower(str_replace('_', ' ', $evento['tipoevento'])))) ?></strong><span class="text-muted small"><?= esc(date('d/m/Y H:i', strtotime($evento['fecha']))) ?></span></div><div class="text-muted small mb-1">Por <?= esc($evento['nombreusuario']) ?><?php if ($evento['estado_nuevo']): ?> · <?= esc($estados[$evento['estado_nuevo']] ?? $evento['estado_nuevo']) ?><?php endif; ?></div><div class="small"><?= esc($evento['observacion'] ?: 'Sin observaciones') ?></div></div><?php endforeach; ?>
        </div></div></div></div>
        <div class="col-lg-5"><details class="card df-sv-card mb-4"><summary class="card-header df-sv-section-title">Programación y técnico</summary><div class="card-body p-3 p-lg-4"><dl class="row mb-0 df-sv-description"><dt class="col-5">Técnico</dt><dd class="col-7"><?= $orden['idtecnico'] ? esc(trim($orden['tecnico'])) : 'Sin asignar' ?></dd><dt class="col-5">Inicio</dt><dd class="col-7"><?= esc($orden['fecha_inicio'] ?: 'Sin programar') ?></dd><dt class="col-5">Fin estimado</dt><dd class="col-7"><?= esc($orden['fecha_fin'] ?: 'Sin programar') ?></dd><?php foreach (['fecha_inicio_real' => 'Inicio real', 'fecha_finalizacion' => 'Finalización', 'fecha_entrega' => 'Entrega'] as $campo => $texto): if (!$orden[$campo]) continue; ?><dt class="col-5"><?= $texto ?></dt><dd class="col-7"><?= esc($orden[$campo]) ?></dd><?php endforeach; ?></dl></div></details>
        <?= view('servicios/_ficha_cobro', get_defined_vars()) ?>
        <?php if ($puedeGestionar && in_array($estado, ['PENDIENTE', 'PROGRAMADO'], true)): ?>
            <details class="card df-sv-card mb-4" id="programacionServicio" <?= $estado === 'PENDIENTE' ? 'open' : '' ?>><summary class="card-header df-sv-section-title"><?= $estado === 'PENDIENTE' ? 'Programar orden' : 'Reprogramar orden' ?></summary><div class="card-body p-3 p-lg-4"><form method="post" action="<?= base_url('admin/servicios/reprogramar/' . $orden['idorden']) ?>" class="df-sv-confirm-form" data-confirmacion="¿Confirmas la programación de esta orden?">
                <?= csrf_field() ?>
                <div class="mb-3"><label for="idtecnico" class="form-label">Técnico *</label><select class="form-select" id="idtecnico" name="idtecnico" required><option value="">Selecciona un técnico</option><?php foreach ($tecnicos as $t): ?><option value="<?= (int) $t['idtecnico'] ?>" <?= (int) old('idtecnico', $orden['idtecnico']) === (int) $t['idtecnico'] ? 'selected' : '' ?>><?= esc($t['nombres'] . ' ' . $t['apellidos']) ?></option><?php endforeach; ?></select></div>
                <div class="mb-3"><label for="fecha_inicio" class="form-label">Inicio *</label><input type="datetime-local" class="form-control" id="fecha_inicio" name="fecha_inicio" required value="<?= esc(old('fecha_inicio', $orden['fecha_inicio'] ? date('Y-m-d\TH:i', strtotime($orden['fecha_inicio'])) : ''), 'attr') ?>"></div>
                <div class="mb-3"><label for="fecha_fin" class="form-label">Fin *</label><input type="datetime-local" class="form-control" id="fecha_fin" name="fecha_fin" required value="<?= esc(old('fecha_fin', $orden['fecha_fin'] ? date('Y-m-d\TH:i', strtotime($orden['fecha_fin'])) : ''), 'attr') ?>"></div>
                <div class="mb-3"><label for="notaProgramacion" class="form-label">Motivo / observación</label><textarea id="notaProgramacion" class="form-control" name="observacion" rows="2" maxlength="255" placeholder="Opcional"><?= esc(old('observacion', '')) ?></textarea></div>
                <button type="submit" class="btn df-sv-btn w-100">Guardar programación</button>
            </form></div></details>
        <?php endif; ?>
        <?php if ($puedeGestionar && in_array($estado, ['PENDIENTE', 'PROGRAMADO', 'EN_PROCESO', 'FINALIZADO'], true)): ?>
            <div class="card df-sv-card" id="accionServicio"><div class="card-header df-sv-section-title">Actualizar el trabajo</div><div class="card-body p-3 p-lg-4"><form action="<?= base_url('admin/servicios/cambiar-estado/' . $orden['idorden']) ?>" method="post" class="df-sv-confirm-form" data-anticipado="<?= $estado === 'PROGRAMADO' && $orden['fecha_inicio'] > date('Y-m-d H:i:s') ? 'si' : 'no' ?>" data-confirmacion="¿Confirmas el cambio de estado de esta orden?">
                <?= csrf_field() ?>
                <?php if ($estado === 'EN_PROCESO'): ?><div class="mb-3"><label for="resultadoEstado" class="form-label">Resultado técnico (para finalizar)</label><textarea class="form-control" id="resultadoEstado" name="resultado" rows="5" maxlength="5000" placeholder="Describe detalladamente el trabajo realizado"><?= esc(old('resultado', '')) ?></textarea></div><?php endif; ?>
                <div class="mb-3"><label for="notaEstado" class="form-label">Observación / motivo</label><textarea class="form-control" id="notaEstado" name="observacion" rows="3" maxlength="255" placeholder="Describe el avance o el motivo de la actualización"><?= esc(old('observacion', '')) ?></textarea><div class="form-text">Para cancelar se requiere un texto de al menos 5 caracteres. La cancelación no devuelve materiales automáticamente.</div></div>
                <?php if ($estado === 'PROGRAMADO'): ?><p class="form-text mb-2">Si el servicio comienza antes de la hora programada, indica el motivo (mínimo 10 caracteres).</p><?php endif; ?>
                <div class="d-flex flex-wrap gap-2">
                    <?php if ($estado === 'PROGRAMADO'): ?><button type="submit" class="btn df-sv-btn btn-sm" name="estado" value="EN_PROCESO">Iniciar trabajo</button><?php endif; ?>
                    <?php if ($estado === 'EN_PROCESO'): ?><button type="submit" class="btn df-sv-btn btn-sm" name="estado" value="FINALIZADO">Finalizar servicio</button><?php endif; ?>
                    <?php if ($estado === 'FINALIZADO'): ?><button type="submit" class="btn df-sv-btn" name="estado" value="ENTREGADO" <?= $sinPrecio || (float) $cobro['saldo'] > 0 ? 'disabled' : '' ?>>Entregar al cliente</button><?php endif; ?>
                    <?php if (in_array($estado, ['PENDIENTE', 'PROGRAMADO', 'EN_PROCESO'], true)): ?><button type="submit" class="btn btn-outline-danger btn-sm" name="estado" value="CANCELADO">Cancelar orden</button><?php endif; ?>
                </div>
            </form></div></div>
        <?php endif; ?>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?><script src="<?= base_url('js/servicios/detalles.js') ?>"></script><?= $this->endSection() ?>
