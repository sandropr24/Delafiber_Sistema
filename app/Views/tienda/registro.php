<?= $this->extend('tienda/layout') ?>
<?= $this->section('contenido') ?>
<div class="retail-page register-page">
    <?php
    $tipoDocumentoActual = old('tipodoc', 'DNI');
    $reglaDocumento = match ($tipoDocumentoActual) {
        'RUC' => ['min' => 11, 'max' => 11, 'pattern' => '[0-9]{11}', 'inputmode' => 'numeric', 'placeholder' => 'Ej. 20123456789', 'ayuda' => 'Ingresa los 11 dígitos de tu RUC.'],
        'CE', 'PASAPORTE' => ['min' => 5, 'max' => 20, 'pattern' => '[A-Za-z0-9-]{5,20}', 'inputmode' => 'text', 'placeholder' => 'Ej. A1234567', 'ayuda' => 'Usa de 5 a 20 letras, números o guiones.'],
        default => ['min' => 8, 'max' => 8, 'pattern' => '[0-9]{8}', 'inputmode' => 'numeric', 'placeholder' => 'Ej. 12345678', 'ayuda' => 'Ingresa los 8 dígitos de tu DNI.'],
    };
    ?>
    <div class="auth-layout register-layout auth-single">
        <section class="auth-card wide" aria-labelledby="register-title">
            <header class="auth-header">
                <span class="auth-badge">CLIENTES DELAFIBER</span>
                <h1 id="register-title">Crea tu cuenta</h1>
                <p>Completa tus datos para gestionar tus pedidos desde un solo lugar.</p>
            </header>
            <form method="post" action="<?= base_url('cliente/registro') ?>">
                <?= csrf_field() ?>
                <label for="nombre">Nombre o razón social<input id="nombre" name="nombre" maxlength="150" autocomplete="name" placeholder="Ej. Juan Pérez o Empresa S.A.C." required value="<?= esc(old('nombre'), 'attr') ?>"></label>
                <label for="email">Correo electrónico<input id="email" type="email" name="email" maxlength="100" autocomplete="email" inputmode="email" placeholder="tu@correo.com" required value="<?= esc(old('email'), 'attr') ?>"></label>
                <div class="form-grid">
                    <label for="tipodoc">Tipo de documento<select id="tipodoc" name="tipodoc" required><?php foreach (['DNI', 'RUC', 'CE', 'PASAPORTE'] as $tipoDoc): ?><option value="<?= $tipoDoc ?>" <?= $tipoDocumentoActual === $tipoDoc ? 'selected' : '' ?>><?= $tipoDoc ?></option><?php endforeach; ?></select></label>
                    <label for="numerodoc">Número de documento<input id="numerodoc" name="numerodoc" minlength="<?= $reglaDocumento['min'] ?>" maxlength="<?= $reglaDocumento['max'] ?>" pattern="<?= esc($reglaDocumento['pattern'], 'attr') ?>" autocomplete="off" inputmode="<?= $reglaDocumento['inputmode'] ?>" placeholder="<?= esc($reglaDocumento['placeholder'], 'attr') ?>" aria-describedby="documento-ayuda" required value="<?= esc(old('numerodoc'), 'attr') ?>"><small class="field-hint" id="documento-ayuda" data-document-hint><?= esc($reglaDocumento['ayuda']) ?></small></label>
                </div>
                <label for="telefono">Teléfono<input id="telefono" type="tel" name="telefono" minlength="6" maxlength="20" autocomplete="tel" inputmode="tel" placeholder="Ej. 999 888 777" required value="<?= esc(old('telefono'), 'attr') ?>"></label>
                <label for="direccion">Dirección<input id="direccion" name="direccion" minlength="5" maxlength="150" autocomplete="street-address" placeholder="Av., Jr. o Calle, número y distrito" required value="<?= esc(old('direccion'), 'attr') ?>"></label>
                <label for="clave">Contraseña <span class="label-hint">Mínimo 8 caracteres</span><span class="password-field"><input id="clave" type="password" name="clave" minlength="8" maxlength="72" autocomplete="new-password" placeholder="Mínimo 8 caracteres" required><button type="button" class="password-toggle" data-password-toggle="clave" aria-label="Mostrar contraseña" aria-pressed="false"><svg class="icon-eye" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z" />
                                <circle cx="12" cy="12" r="3" />
                            </svg><svg class="icon-eye-off" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94" />
                                <path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19" />
                                <line x1="1" y1="1" x2="23" y2="23" />
                            </svg></button></span></label>
                <button type="submit" class="auth-submit">Crear mi cuenta</button>
            </form>
            <div class="auth-links">
                <p class="auth-switch">¿Ya tienes una cuenta? <a href="<?= base_url('cliente/login') ?>">Ingresa aquí</a></p>
            </div>
        </section>
    </div>
</div>
<script>
    document.querySelectorAll('[data-password-toggle]').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var input = document.getElementById(btn.getAttribute('data-password-toggle'));
            if (!input) return;
            var show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            btn.classList.toggle('is-visible', show);
            btn.setAttribute('aria-pressed', show ? 'true' : 'false');
            btn.setAttribute('aria-label', show ? 'Ocultar contraseña' : 'Mostrar contraseña');
        });
    });
</script>
<?= $this->endSection() ?>