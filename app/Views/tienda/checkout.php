<?= $this->extend('tienda/layout') ?>
<?= $this->section('contenido') ?>
<div class="retail-page checkout-page">
    <?php
    $tipoDocumentoActual = old('tipodoc', $cuenta['tipodoc'] ?? 'DNI');
    $reglaDocumento = match ($tipoDocumentoActual) {
        'RUC' => ['min' => 11, 'max' => 11, 'pattern' => '[0-9]{11}', 'inputmode' => 'numeric', 'ayuda' => 'Ingresa los 11 dígitos de tu RUC.'],
        'CE', 'PASAPORTE' => ['min' => 5, 'max' => 20, 'pattern' => '[A-Za-z0-9-]{5,20}', 'inputmode' => 'text', 'ayuda' => 'Usa de 5 a 20 letras, números o guiones.'],
        default => ['min' => 8, 'max' => 8, 'pattern' => '[0-9]{8}', 'inputmode' => 'numeric', 'ayuda' => 'Ingresa los 8 dígitos de tu DNI.'],
    };
    $modalidadActual = old('modalidad', 'RECOJO');
    $nombreCuenta = $cuenta ? trim(($cuenta['razonsocial'] ?: ($cuenta['nombres'] . ' ' . $cuenta['apellidos']))) : '';
    ?>
    <header class="page-title checkout-title">
        <p class="eyebrow">PAGO CONTRA ENTREGA</p>
        <h1>Completa tu pedido</h1>
        <p>No realizaremos ningún cobro en línea. Primero recibimos tu solicitud y confirmamos los detalles.</p>
    </header>

    <ol class="checkout-steps" aria-label="Proceso de compra">
        <li class="current"><span>1</span> Envías tu solicitud</li>
        <li><span>2</span> Validamos el pedido</li>
        <li><span>3</span> Coordinamos contigo</li>
    </ol>

    <form class="checkout" method="post" action="<?= base_url('checkout') ?>" data-checkout-form>
        <?= csrf_field() ?>
        <input type="hidden" name="request_token" value="<?= esc($tokenCheckout, 'attr') ?>">

        <section class="form-card" aria-labelledby="contact-title">
            <div class="form-section">
                <span class="section-number">01</span>
                <div>
                    <h2 id="contact-title">Datos de contacto y documento</h2>
                    <p>Los usaremos únicamente para coordinar y emitir tu pedido.</p>
                </div>
            </div>

            <div class="form-grid">
                <label class="field-full" for="nombre">
                    <span class="field-label">Nombre o razón social</span>
                    <input id="nombre" name="nombre" maxlength="150" autocomplete="name" required value="<?= esc(old('nombre', $nombreCuenta), 'attr') ?>">
                </label>

                <label for="email">
                    <span class="field-label">Correo electrónico</span>
                    <input id="email" type="email" name="email" maxlength="100" autocomplete="email" inputmode="email" required value="<?= esc(old('email', $cuenta['email'] ?? ''), 'attr') ?>">
                </label>

                <label for="telefono">
                    <span class="field-label">Teléfono</span>
                    <input id="telefono" type="tel" name="telefono" minlength="6" maxlength="20" pattern="[0-9+() -]{6,20}" autocomplete="tel" inputmode="tel" required value="<?= esc(old('telefono', $cuenta['telefono'] ?? ''), 'attr') ?>">
                    <small class="field-hint">Incluye el código de país si corresponde.</small>
                </label>

                <label for="tipodoc">
                    <span class="field-label">Tipo de documento</span>
                    <select id="tipodoc" name="tipodoc" autocomplete="off" required>
                        <?php foreach (['DNI', 'RUC', 'CE', 'PASAPORTE'] as $tipoDoc): ?>
                            <option value="<?= $tipoDoc ?>" <?= $tipoDocumentoActual === $tipoDoc ? 'selected' : '' ?>><?= $tipoDoc ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <label for="numerodoc">
                    <span class="field-label">Número de documento</span>
                    <input id="numerodoc" name="numerodoc" minlength="<?= $reglaDocumento['min'] ?>" maxlength="<?= $reglaDocumento['max'] ?>" pattern="<?= esc($reglaDocumento['pattern'], 'attr') ?>" autocomplete="off" inputmode="<?= $reglaDocumento['inputmode'] ?>" aria-describedby="documento-ayuda" required value="<?= esc(old('numerodoc', $cuenta['numerodoc'] ?? ''), 'attr') ?>">
                    <small class="field-hint" id="documento-ayuda" data-document-hint><?= esc($reglaDocumento['ayuda']) ?></small>
                </label>
            </div>

            <fieldset class="delivery-fieldset">
                <legend>
                    <span class="section-number">02</span>
                    <span>
                        <strong>Modalidad de entrega</strong>
                        <small>Elige cómo prefieres recibir tu pedido.</small>
                    </span>
                </legend>
                <div class="delivery">
                    <label class="delivery-option">
                        <input type="radio" name="modalidad" value="RECOJO" <?= $modalidadActual === 'RECOJO' ? 'checked' : '' ?>>
                        <span class="delivery-card-body">
                            <strong>Recojo en tienda</strong>
                            <small>Coordinaremos contigo el horario de recojo en tienda.</small>
                        </span>
                    </label>
                    <label class="delivery-option">
                        <input type="radio" name="modalidad" value="DOMICILIO" <?= $modalidadActual === 'DOMICILIO' ? 'checked' : '' ?>>
                        <span class="delivery-card-body">
                            <strong>Envío a domicilio</strong>
                            <small>Entrega sin costo. Confirmaremos cobertura y horario contigo.</small>
                        </span>
                    </label>
                </div>
            </fieldset>

            <div class="form-stack">
                <label for="direccion">
                    <span class="field-label">Dirección para entrega a domicilio <span class="optional" data-address-optional>Opcional para recojo</span></span>
                    <input id="direccion" name="direccion" <?= $modalidadActual === 'DOMICILIO' ? 'required minlength="8"' : '' ?> maxlength="200" autocomplete="street-address" aria-describedby="direccion-ayuda" value="<?= esc(old('direccion', $cuenta['direccion'] ?? ''), 'attr') ?>">
                    <small class="field-hint" id="direccion-ayuda">Será obligatoria únicamente si eliges entrega a domicilio.</small>
                </label>

                <label for="observaciones">
                    <span class="field-label">Observaciones <span class="optional">Opcional</span></span>
                    <textarea id="observaciones" name="observaciones" maxlength="500" rows="3" placeholder="Referencias o indicaciones para coordinar tu pedido"><?= esc(old('observaciones')) ?></textarea>
                </label>
            </div>
        </section>

        <aside class="summary checkout-summary" aria-labelledby="order-title">
            <p class="summary-kicker">PASO FINAL</p>
            <h2 id="order-title">Resumen del pedido</h2>

            <div class="summary-items">
                <?php foreach ($resumen['items'] as $item): ?>
                    <div class="summary-item">
                        <span class="summary-item-info">
                            <strong><?= esc($item['nombre']) ?></strong>
                            <small>Cantidad: <?= esc(\App\Services\TiendaCarritoService::formatearCantidad($item['cantidad'], $item['unidad'] ?? null)) ?></small>
                        </span>
                        <strong class="summary-item-price">S/ <?= number_format((float) $item['importe'], 2) ?></strong>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="total">
                <span>Total referencial</span>
                <strong>S/ <?= number_format((float) $resumen['total'], 2) ?></strong>
            </div>

            <button type="submit" class="checkout-submit">Confirmar pedido</button>
            <a class="edit-cart-link" href="<?= base_url('carrito') ?>"><span aria-hidden="true">←</span> Editar carrito</a>
            <p class="summary-note">Al confirmar, el pedido quedará pendiente. Delafiber validará stock, precio final y entrega contigo.</p>
        </aside>
    </form>
</div>
<?= $this->endSection() ?>