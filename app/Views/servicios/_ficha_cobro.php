<?php if ($puedeGestionar && !in_array($estado, ['CANCELADO', 'ENTREGADO'], true) && !$orden['idventa_cobro']): ?>
<details class="card df-sv-card mb-4" id="fichaServicio">
    <summary class="card-header df-sv-section-title">Ficha técnica y diagnóstico</summary>
    <div class="card-body p-3">
        <form method="post" action="<?= base_url('admin/servicios/guardar-ficha/' . $orden['idorden']) ?>">
            <?= csrf_field() ?>
            <?php if (!$orden['idlocal']): ?>
                <label for="fichaLocal" class="form-label">Local de la orden histórica *</label>
                <select name="idlocal" id="fichaLocal" class="form-select mb-3" required><option value="">Selecciona</option><?php foreach ($locales as $local): ?><option value="<?= (int) $local['idlocal'] ?>" <?= (int) old('idlocal') === (int) $local['idlocal'] ? 'selected' : '' ?>><?= esc($local['nombrelocal']) ?></option><?php endforeach; ?></select>
            <?php endif; ?>
            <?php foreach (['equipo' => 'Equipo', 'marca_modelo' => 'Marca / modelo', 'serie' => 'Serie del equipo'] as $campo => $texto): ?>
                <label for="ficha_<?= $campo ?>" class="form-label"><?= $texto ?></label><input id="ficha_<?= $campo ?>" name="<?= $campo ?>" class="form-control mb-3" maxlength="150" value="<?= esc(old($campo, $orden[$campo] ?? ''), 'attr') ?>">
            <?php endforeach; ?>
            <label for="fichaDescripcion" class="form-label">Descripción de la falla *</label><textarea id="fichaDescripcion" name="descripcion" class="form-control mb-3" maxlength="5000" required><?= esc(old('descripcion', $orden['descripcion'] ?? '')) ?></textarea>
            <label for="fichaDiagnostico" class="form-label">Diagnóstico</label><textarea id="fichaDiagnostico" name="diagnostico" class="form-control mb-3" rows="4" maxlength="5000"><?= esc(old('diagnostico', $orden['diagnostico'] ?? '')) ?></textarea>
            <?php if ($tipoAtencion === 'INDEPENDIENTE' && (!$orden['idservicio'] || $orden['precio_servicio'] === null)): ?>
                <label for="fichaServicio" class="form-label">Servicio a cobrar</label><select class="form-select mb-3" id="fichaServicio" name="idservicio"><option value="">Sin confirmar precio todavía</option><?php foreach ($serviciosCatalogo as $servicio): ?><option value="<?= (int) $servicio['idproducto'] ?>" <?= (int) old('idservicio', $orden['idservicio']) === (int) $servicio['idproducto'] ? 'selected' : '' ?>><?= esc($servicio['nombre'] . ' · S/ ' . $servicio['precioventa']) ?></option><?php endforeach; ?></select>
                <p class="small text-muted">Puedes guardar el diagnóstico y finalizar sin confirmar el precio. Para cobrar una orden independiente, asocia el servicio del catálogo.</p>
            <?php endif; ?>
            <button class="btn df-sv-btn" type="submit">Guardar ficha</button>
        </form>
    </div>
</details>
<?php endif; ?>
<div class="card df-sv-card mb-4" id="cobroServicio">
    <div class="card-header df-sv-section-title">Cobro y entrega</div>
    <div class="card-body p-3">
        <?php if ($orden['idgarantia'] || $orden['interna_autorizada_por']): ?>
            <p><?= $orden['idgarantia'] ? 'Garantía vinculada N.º ' . (int) $orden['idgarantia'] : 'Orden interna autorizada por usuario N.º ' . (int) $orden['interna_autorizada_por'] ?>. El servicio está cubierto; los materiales adicionales facturables deben pagarse antes de entregar.</p>
        <?php endif; ?>
            <p>Importe de esta orden: <strong>S/ <?= esc($cobro['total']) ?></strong><br>Saldo requerido para entregar: <strong>S/ <?= esc($cobro['saldo']) ?></strong></p>
            <p class="small text-muted">Se puede finalizar sin cobrar. Los materiales internos no se facturan. El saldo incluye la venta de origen, cuando existe.</p>
            <?php foreach (['idventa' => 'Venta de origen', 'idventa_cobro' => 'Venta de cobro'] as $campo => $texto): ?>
                <?php if ($orden[$campo]): ?><p><?= esc($texto) ?> N.º <?= (int) $orden[$campo] ?><?php if ($puedeVerVenta): ?> · <a href="<?= base_url('admin/ventas/detalles/' . $orden[$campo]) ?>">Ver pagos / cobrar saldo</a><?php endif; ?></p><?php endif; ?>
            <?php endforeach; ?>
            <?php if ($puedeCobrar && !$ventaAnulada && !$sinPrecio && $estado === 'FINALIZADO' && !$orden['idventa_cobro'] && (float) $cobro['total'] > 0): ?>
                <form method="post" enctype="multipart/form-data" action="<?= base_url('admin/servicios/cobrar/' . $orden['idorden']) ?>" class="df-sv-confirm-form" data-confirmacion="¿Registrar el cobro de esta orden? No se generará otra salida de stock.">
                    <?= csrf_field() ?><input type="hidden" name="token_cobro" value="<?= esc(old('token_cobro', $tokenCobro), 'attr') ?>">
                    <label for="cobroApertura" class="form-label">Tu caja abierta *</label><select id="cobroApertura" name="idapertura" class="form-select mb-3" required><option value="">Selecciona</option><?php foreach ($aperturas as $apertura): if ((int) $apertura['idlocal'] !== (int) $orden['idlocal']) continue; ?><option value="<?= (int) $apertura['idapertura'] ?>" <?= (int) old('idapertura') === (int) $apertura['idapertura'] ? 'selected' : '' ?>><?= esc($apertura['caja']) ?></option><?php endforeach; ?></select>
                    <?php foreach (['idlinea' => [$lineas, 'idlinea', 'nombre', 'Línea'], 'idcanal' => [$canales, 'idcanal', 'canal', 'Canal']] as $campo => [$opciones, $clave, $nombre, $texto]): ?>
                        <label class="form-label" for="cobro_<?= $campo ?>"><?= $texto ?> *</label><select id="cobro_<?= $campo ?>" name="<?= $campo ?>" class="form-select mb-3" required><option value="">Selecciona</option><?php foreach ($opciones as $opcion): ?><option value="<?= (int) $opcion[$clave] ?>" <?= (int) old($campo) === (int) $opcion[$clave] ? 'selected' : '' ?>><?= esc($opcion[$nombre]) ?></option><?php endforeach; ?></select>
                    <?php endforeach; ?>
                    <label for="cobroMedio" class="form-label">Medio de pago *</label><select id="cobroMedio" name="idtipopago" class="form-select mb-3" required><option value="">Selecciona</option><?php foreach ($medios as $medio): ?><option value="<?= (int) $medio['idtipopago'] ?>" <?= (int) old('idtipopago') === (int) $medio['idtipopago'] ? 'selected' : '' ?>><?= esc($medio['tipopago']) ?></option><?php endforeach; ?></select>
                    <label for="cobroMonto" class="form-label">Importe *</label><input id="cobroMonto" class="form-control mb-3" name="monto" type="number" step="0.01" min="0.01" value="<?= esc(old('monto', $cobro['total']), 'attr') ?>" required>
                    <label for="cobroRecibido" class="form-label">Efectivo recibido</label><input id="cobroRecibido" name="montorecibido" class="form-control mb-3" type="number" step="0.01" min="0" value="<?= esc(old('montorecibido', $cobro['total']), 'attr') ?>">
                    <label for="cobroCuenta" class="form-label">Cuenta destino (pagos electrónicos)</label><select id="cobroCuenta" name="idcuenta" class="form-select mb-3"><option value="">Sin cuenta</option><?php foreach ($cuentas as $cuenta): ?><option value="<?= (int) $cuenta['idcuenta'] ?>" <?= (int) old('idcuenta') === (int) $cuenta['idcuenta'] ? 'selected' : '' ?>><?= esc($cuenta['banco'] . ' · ' . $cuenta['numerocuenta']) ?></option><?php endforeach; ?></select>
                    <label for="cobroReferencia" class="form-label">Referencia electrónica</label><input id="cobroReferencia" name="referencia" class="form-control mb-3" maxlength="50" value="<?= esc(old('referencia', ''), 'attr') ?>">
                    <label for="cobroVoucher" class="form-label">Voucher electrónico (vuelve a adjuntarlo si hubo un error)</label><input id="cobroVoucher" name="voucher" type="file" class="form-control mb-3" accept="image/jpeg,image/png,application/pdf">
                    <button class="btn df-sv-btn" type="submit">Cobrar el total de la orden</button>
                </form>
            <?php endif; ?>
    </div>
</div>
