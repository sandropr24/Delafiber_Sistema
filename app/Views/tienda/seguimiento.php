<?= $this->extend('tienda/layout') ?>
<?= $this->section('contenido') ?>
<div class="retail-page tracking-page">
    <?php
    $estadoCodigo = strtoupper((string) ($pedido['estado_codigo'] ?? 'PENDIENTE'));
    $estados = [
        'PENDIENTE' => ['Solicitud recibida', 'Estamos validando el stock, el precio y las condiciones de entrega.'],
        'CONFIRMADO' => ['Pedido confirmado', 'Nuestro equipo confirmó tu pedido y coordinará contigo los siguientes pasos.'],
        'EN_PREPARACION' => ['En preparación / Listo', 'Estamos alistando tus productos para entrega o recojo en tienda.'],
        'LISTO' => ['En preparación / Listo', 'Tu pedido está listo para ser entregado o recogido según tu modalidad.'],
        'CONVERTIDO' => ['Pedido procesado', 'Tu pedido fue convertido en venta y continúa con el proceso de atención.'],
        'ENTREGADO' => ['Pedido entregado', 'Tu pedido fue entregado satisfactoriamente. ¡Gracias por tu compra!'],
        'CANCELADO' => ['Pedido cancelado', 'Este pedido fue cancelado. Si necesitas ayuda, comunícate con Delafiber.'],
    ];
    $estadoActual = $estados[$estadoCodigo] ?? [$pedido['estado'] ?? 'En seguimiento', 'Consulta aquí la información actualizada de tu pedido.'];

    $etapas = [
        ['id' => 'recibido', 'titulo' => 'Recibido', 'detalle' => 'Solicitud registrada'],
        ['id' => 'confirmado', 'titulo' => 'Confirmado', 'detalle' => 'Stock y precio validados'],
        ['id' => 'preparacion', 'titulo' => 'En preparación / Listo', 'detalle' => 'Alistando pedido'],
        ['id' => 'entregado', 'titulo' => 'Entregado', 'detalle' => 'Pedido completado'],
    ];

    $indiceEtapa = match ($estadoCodigo) {
        'PENDIENTE' => 0,
        'CONFIRMADO' => 1,
        'EN_PREPARACION', 'LISTO', 'CONVERTIDO' => 2,
        'ENTREGADO' => 3,
        'CANCELADO' => -1,
        default => 0,
    };

    $itemsPedido = $pedido['items'] ?? ($items ?? []);
    ?>
    <section class="tracking" aria-labelledby="tracking-title">
        <header class="tracking-head">
            <div class="tracking-head-main">
                <p class="eyebrow">SEGUIMIENTO DE PEDIDO</p>
                <div class="tracking-code-row">
                    <h1 id="tracking-title"><?= esc($pedido['codigo']) ?></h1>
                    <button type="button" class="copy-code-btn" data-copy-code="<?= esc($pedido['codigo'], 'attr') ?>" aria-label="Copiar código de pedido">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect>
                            <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path>
                        </svg>
                        <span>Copiar</span>
                    </button>
                </div>
                <p class="tracking-date">Solicitud recibida el <?= esc(date('d/m/Y \a \l\a\s H:i', strtotime($pedido['fecha']))) ?>.</p>
            </div>
            <span class="status status-<?= esc(strtolower($estadoCodigo), 'attr') ?>"><?= esc($pedido['estado']) ?></span>
        </header>

        <?php if ($indiceEtapa >= 0): ?>
            <div class="tracking-progress" aria-label="Progreso del pedido">
                <ol class="progress-steps">
                    <?php foreach ($etapas as $idx => $etapa): ?>
                        <?php
                        $clasePaso = $idx < $indiceEtapa ? 'is-done' : ($idx === $indiceEtapa ? 'is-current' : 'is-upcoming');
                        ?>
                        <li class="progress-step <?= $clasePaso ?>">
                            <span class="step-node" aria-hidden="true">
                                <?php if ($idx < $indiceEtapa): ?>
                                    ✓
                                <?php else: ?>
                                    <?= $idx + 1 ?>
                                <?php endif; ?>
                            </span>
                            <span class="step-copy">
                                <strong><?= esc($etapa['titulo']) ?></strong>
                                <small><?= esc($etapa['detalle']) ?></small>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ol>
            </div>
        <?php endif; ?>

        <div class="tracking-state state-<?= esc(strtolower($estadoCodigo), 'attr') ?>">
            <span class="state-icon" aria-hidden="true"><?= $estadoCodigo === 'CANCELADO' ? '×' : '✓' ?></span>
            <div>
                <h2><?= esc($estadoActual[0]) ?></h2>
                <p><?= esc($estadoActual[1]) ?></p>
            </div>
        </div>

        <div class="tracking-grid">
            <div class="tracking-main-col">
                <?php if (!empty($itemsPedido) && is_array($itemsPedido)): ?>
                    <section class="tracking-card" aria-labelledby="items-title">
                        <p class="summary-kicker">PRODUCTOS</p>
                        <h2 id="items-title">Resumen de productos</h2>
                        <div class="tracking-items">
                            <?php foreach ($itemsPedido as $item): ?>
                                <div class="tracking-item">
                                    <span class="tracking-item-info">
                                        <strong><?= esc($item['nombre'] ?? $item['descripcion'] ?? 'Producto') ?></strong>
                                        <?php if (isset($item['cantidad'])): ?>
                                            <small>Cantidad: <?= esc(\App\Services\TiendaCarritoService::formatearCantidad($item['cantidad'], $item['unidad'] ?? null)) ?></small>
                                        <?php endif; ?>
                                    </span>
                                    <?php if (isset($item['importe'])): ?>
                                        <strong class="tracking-item-price">S/ <?= number_format((float) $item['importe'], 2) ?></strong>
                                    <?php elseif (isset($item['subtotal'])): ?>
                                        <strong class="tracking-item-price">S/ <?= number_format((float) $item['subtotal'], 2) ?></strong>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </section>
                <?php endif; ?>

                <section class="tracking-card" aria-labelledby="delivery-title">
                    <p class="summary-kicker">DETALLES</p>
                    <h2 id="delivery-title">Información de entrega</h2>
                    <dl class="tracking-details">
                        <div>
                            <dt>Contacto</dt>
                            <dd><?= esc($pedido['nombre_contacto']) ?></dd>
                        </div>
                        <div>
                            <dt>Modalidad</dt>
                            <dd><?= esc(ucfirst(strtolower($pedido['modalidad']))) ?></dd>
                        </div>
                        <?php if (!empty($pedido['direccion_entrega'])): ?>
                            <div>
                                <dt>Dirección</dt>
                                <dd><?= esc($pedido['direccion_entrega']) ?></dd>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($pedido['telefono'])): ?>
                            <div>
                                <dt>Teléfono</dt>
                                <dd><?= esc($pedido['telefono']) ?></dd>
                            </div>
                        <?php endif; ?>
                    </dl>
                </section>
            </div>

            <aside class="tracking-total">
                <p class="summary-kicker">IMPORTE</p>
                <span>Total referencial</span>
                <strong>S/ <?= number_format((float) $pedido['total'], 2) ?></strong>
                <small>El importe final se confirma durante la atención de tu pedido.</small>
            </aside>
        </div>

        <div class="tracking-actions">
            <a class="button secondary" href="<?= base_url('/') ?>"><span aria-hidden="true">←</span> Volver a la tienda</a>
        </div>
    </section>
</div>
<script>
    (function() {
        var estadoActual = <?= json_encode((string) ($estadoCodigo ?? 'PENDIENTE'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        var estadoUrl = <?= json_encode(isset($token) ? base_url('seguimiento/' . $token . '/estado') : '', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        if (!estadoUrl) return;

        var consultarEstado = async function() {
            if (document.hidden) return;
            try {
                var respuesta = await fetch(estadoUrl + '?_=' + Date.now(), {
                    cache: 'no-store',
                    credentials: 'same-origin',
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                });
                if (!respuesta.ok) return;
                var datos = await respuesta.json();
                if (datos.estado_codigo && datos.estado_codigo !== estadoActual) {
                    window.location.reload();
                }
            } catch (error) {
                console.warn('No se pudo actualizar el seguimiento:', error);
            }
        };

        consultarEstado();
        window.setInterval(consultarEstado, 30000);
        document.addEventListener('visibilitychange', function() {
            if (!document.hidden) consultarEstado();
        });
    })();

    (function() {
        var btn = document.querySelector('[data-copy-code]');
        if (!btn) return;
        var label = btn.querySelector('span');
        var originalText = label ? label.textContent : 'Copiar';
        btn.addEventListener('click', function() {
            var code = btn.getAttribute('data-copy-code') || '';
            if (!code) return;
            var markCopied = function() {
                btn.classList.add('is-copied');
                if (label) label.textContent = '¡Copiado!';
                setTimeout(function() {
                    btn.classList.remove('is-copied');
                    if (label) label.textContent = originalText;
                }, 1800);
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(code).then(markCopied).catch(function() {});
            } else {
                var tmp = document.createElement('textarea');
                tmp.value = code;
                tmp.setAttribute('readonly', '');
                tmp.style.position = 'absolute';
                tmp.style.left = '-9999px';
                document.body.appendChild(tmp);
                tmp.select();
                try {
                    document.execCommand('copy');
                    markCopied();
                } catch (e) {}
                document.body.removeChild(tmp);
            }
        });
    })();
</script>
<?= $this->endSection() ?>