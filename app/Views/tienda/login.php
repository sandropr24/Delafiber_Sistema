<?= $this->extend('tienda/layout') ?>
<?= $this->section('contenido') ?>
<div class="retail-page login-page">
    <div class="auth-layout auth-single">
        <section class="auth-card" aria-labelledby="login-title">
            <header class="auth-header">
                <span class="auth-badge">CLIENTES DELAFIBER</span>
                <h1 id="login-title">Ingresa a tu cuenta</h1>
                <p>Accede con tu correo para ver tus pedidos y agilizar tus compras.</p>
            </header>
            <form method="post" action="<?= base_url('cliente/login') ?>">
                <?= csrf_field() ?>
                <label for="email">Correo electrónico<input id="email" type="email" name="email" maxlength="100" autocomplete="email" inputmode="email" placeholder="tu@correo.com" required value="<?= esc(old('email'), 'attr') ?>"></label>
                <label for="clave">Contraseña<span class="password-field"><input id="clave" type="password" name="clave" maxlength="72" autocomplete="current-password" placeholder="Ingresa tu contraseña" required><button type="button" class="password-toggle" data-password-toggle="clave" aria-label="Mostrar contraseña" aria-pressed="false"><svg class="icon-eye" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z" />
                                <circle cx="12" cy="12" r="3" />
                            </svg><svg class="icon-eye-off" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94" />
                                <path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19" />
                                <line x1="1" y1="1" x2="23" y2="23" />
                            </svg></button></span></label>
                <button type="submit" class="auth-submit">Ingresar a mi cuenta</button>
            </form>
            <div class="auth-links">
                <p class="auth-switch">¿Aún no tienes cuenta? <a href="<?= base_url('cliente/registro') ?>">Regístrate</a></p>
                <p class="auth-guest-track">¿Compraste como invitado? <a href="<?= base_url('seguimiento') ?>">Consulta tu pedido aquí</a></p>
            </div>
        </section>
    </div>
</div>
<?= $this->endSection() ?>