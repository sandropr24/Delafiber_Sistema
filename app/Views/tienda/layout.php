<!doctype html>
<html lang="es">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= esc($titulo ?? 'Tienda Delafiber') ?></title>
    <meta name="description" content="<?= esc($descripcionPagina ?? 'Equipos, servicios técnicos y combos DELAFIBER. Explora el catálogo y coordina tu pedido sin pagos en línea.', 'attr') ?>">
    <?php if (!empty($noIndex)): ?>
        <meta name="robots" content="noindex, nofollow, noarchive"><?php endif; ?>
    <?php if (!empty($referrerPolicy)): ?>
        <meta name="referrer" content="<?= esc($referrerPolicy, 'attr') ?>"><?php endif; ?>
    <link rel="icon" href="<?= base_url('favicon.ico') ?>">
    <link rel="stylesheet" href="<?= base_url('css/tienda/tienda.css') ?>?v=<?= filemtime(FCPATH . 'css/tienda/tienda.css') ?>">
</head>

<body>
    <?php
    $tipoActivo = $tipo ?? '';
    $categoriaActiva = (int) ($categoria ?? 0);
    $categoriasPrincipales = array_values(array_filter($categoriasTienda, static fn($item) => empty($item['idcategoriapadre'])));
    $subcategoriasPorPadre = [];
    foreach ($categoriasTienda as $categoriaMenu) if (!empty($categoriaMenu['idcategoriapadre'])) $subcategoriasPorPadre[(int) $categoriaMenu['idcategoriapadre']][] = $categoriaMenu;
    ?>
    <?php
    /** @var string $busquedaGlobal */
    ?>
    <a class="skip-link" href="#contenido">Saltar al contenido</a>
    <header class="store-header">
        <div class="utility-bar">
            <div><span>Compra segura y atención especializada</span><span>Precios en soles (S/)</span></div>
        </div>
        <div class="header-inner header-main">
            <a class="brand" href="<?= base_url('/') ?>" aria-label="Delafiber, ir al catálogo"><img src="<?= base_url('img/Delafiber.png') ?>" width="1080" height="208" alt="Delafiber"><span>Tienda</span></a>
            <form class="header-search" method="get" action="<?= base_url('/') ?>" role="search">
                <?php foreach (['tipo', 'categoria', 'marca', 'precio_min', 'precio_max', 'orden'] as $campoFiltro): ?><?php if (isset($filtrosCatalogo[$campoFiltro]) && $filtrosCatalogo[$campoFiltro] !== '' && $filtrosCatalogo[$campoFiltro] !== 0): ?><input type="hidden" name="<?= esc($campoFiltro, 'attr') ?>" value="<?= esc($filtrosCatalogo[$campoFiltro], 'attr') ?>"><?php endif; ?><?php endforeach; ?>
                <label class="sr-only" for="global-search">Buscar en la tienda</label>
                <input id="global-search" type="search" name="q" maxlength="100" value="<?= esc($busquedaGlobal, 'attr') ?>" placeholder="Buscar productos, marcas o categorías">
                <button type="submit" aria-label="Buscar"><svg aria-hidden="true" viewBox="0 0 24 24">
                        <circle cx="11" cy="11" r="6.5"></circle>
                        <path d="m16 16 4 4"></path>
                    </svg></button>
            </form>
            <nav class="account-nav" aria-label="Cuenta y carrito">
                <?php if ($clienteWeb): ?>
                    <?php
                    $nombreCliente = is_array($clienteWeb)
                        ? ($clienteWeb['nombres'] ?? $clienteWeb['nombre'] ?? $clienteWeb['cliente'] ?? $clienteWeb['razonsocial'] ?? '')
                        : ($clienteWeb->nombres ?? $clienteWeb->nombre ?? $clienteWeb->cliente ?? $clienteWeb->razonsocial ?? '');
                    $primerNombre = explode(' ', trim((string) $nombreCliente))[0] ?? '';
                    ?>
                    <a class="account-link <?= url_is('cuenta*') ? 'active' : '' ?>" href="<?= base_url('cuenta') ?>" <?= url_is('cuenta*') ? 'aria-current="page"' : '' ?>>
                        <span class="account-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="12" cy="8" r="4"></circle>
                                <path d="M4.5 20a7.5 7.5 0 0 1 15 0"></path>
                            </svg>
                        </span>
                        <span class="account-text">
                            <small><?= $primerNombre !== '' ? 'Hola, ' . esc($primerNombre) : 'Sesión activa' ?></small>
                            <strong>Mi cuenta</strong>
                        </span>
                    </a>
                <?php else: ?>
                    <a class="account-link <?= url_is('cliente/login') || url_is('cliente/registro') ? 'active' : '' ?>" href="<?= base_url('cliente/login') ?>" <?= url_is('cliente/login') || url_is('cliente/registro') ? 'aria-current="page"' : '' ?>>
                        <span class="account-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="12" cy="8" r="4"></circle>
                                <path d="M4.5 20a7.5 7.5 0 0 1 15 0"></path>
                            </svg>
                        </span>
                        <span class="account-text">
                            <small>Identifícate</small>
                            <strong>Mi cuenta</strong>
                        </span>
                    </a>
                <?php endif; ?>

                <a class="cart-link <?= url_is('carrito') || url_is('checkout') ? 'active' : '' ?>" href="<?= base_url('carrito') ?>" data-cart-toggle aria-controls="cart-drawer" aria-expanded="false" <?= url_is('carrito') || url_is('checkout') ? 'aria-current="page"' : '' ?>>
                    <span class="cart-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="9" cy="20" r="1.5"></circle>
                            <circle cx="17" cy="20" r="1.5"></circle>
                            <path d="M3 4h2l2.4 11.2a1.5 1.5 0 0 0 1.5 1.2h8.8a1.5 1.5 0 0 0 1.46-1.15L21 7.5H6.2"></path>
                        </svg>
                    </span>
                    <span class="cart-label">Carrito</span>
                    <strong class="cart-badge" data-cart-count aria-label="<?= (int) $carritoCantidad ?> <?= (int) $carritoCantidad === 1 ? 'artículo distinto' : 'artículos distintos' ?>"><?= (int) $carritoCantidad ?></strong>
                </a>
            </nav>
        </div>
        <nav class="category-nav" aria-label="Categorías de la tienda">
            <div class="category-nav-inner">
                <div class="mega-menu" data-mega-menu>
                    <button class="mega-trigger" type="button" aria-expanded="false" aria-controls="mega-panel" data-mega-trigger>Categorías <span aria-hidden="true">⌄</span></button>
                    <div class="mega-panel" id="mega-panel" data-mega-panel hidden>
                        <div class="mega-sidebar" role="tablist" aria-label="Categorías principales">
                            <?php foreach ($categoriasPrincipales as $indice => $principal): ?>
                                <button type="button" role="tab" id="mega-tab-<?= (int) $principal['idcategoria'] ?>" aria-controls="mega-content-<?= (int) $principal['idcategoria'] ?>" aria-selected="<?= $indice === 0 ? 'true' : 'false' ?>" tabindex="<?= $indice === 0 ? '0' : '-1' ?>" data-mega-tab="<?= (int) $principal['idcategoria'] ?>"><?= esc($principal['categoria']) ?><span aria-hidden="true">›</span></button>
                            <?php endforeach; ?>
                        </div>
                        <div class="mega-content">
                            <?php foreach ($categoriasPrincipales as $indice => $principal): $hijas = $subcategoriasPorPadre[(int) $principal['idcategoria']] ?? []; ?>
                                <section class="mega-section" role="tabpanel" id="mega-content-<?= (int) $principal['idcategoria'] ?>" aria-labelledby="mega-tab-<?= (int) $principal['idcategoria'] ?>" data-mega-content="<?= (int) $principal['idcategoria'] ?>" <?= $indice === 0 ? '' : 'hidden' ?>>
                                    <div class="mega-heading">
                                        <h2><?= esc($principal['categoria']) ?></h2><a href="<?= base_url('/') . '?' . http_build_query(['categoria' => (int) $principal['idcategoria']]) ?>#catalogo">Ver toda la categoría</a>
                                    </div>
                                    <?php if ($hijas): ?>
                                        <div class="mega-subcategories">
                                            <?php foreach ($hijas as $hija): ?>
                                                <a href="<?= base_url('/') . '?' . http_build_query(['categoria' => (int) $hija['idcategoria']]) ?>#catalogo"><?= esc($hija['categoria']) ?></a>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php else: ?><p>Explora los artículos disponibles en esta categoría.</p><?php endif; ?>
                                </section>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                <div class="category-quick-links">
                    <a class="<?= url_is('/') && $tipoActivo === '' && $categoriaActiva === 0 ? 'active' : '' ?>" href="<?= base_url('/') ?>" <?= url_is('/') && $tipoActivo === '' && $categoriaActiva === 0 ? 'aria-current="page"' : '' ?>>Inicio</a>
                    <a class="<?= url_is('/') && $tipoActivo === 'SERVICIO' ? 'active' : '' ?>" href="<?= base_url('/') . '?tipo=SERVICIO' ?>" <?= url_is('/') && $tipoActivo === 'SERVICIO' ? 'aria-current="page"' : '' ?>>Servicios</a>
                    <a class="<?= url_is('/') && $tipoActivo === 'COMBO' ? 'active' : '' ?>" href="<?= base_url('/') . '?tipo=COMBO' ?>" <?= url_is('/') && $tipoActivo === 'COMBO' ? 'aria-current="page"' : '' ?>>Combos</a>
                </div>
            </div>
        </nav>
    </header>
    <main class="store-main" id="contenido" tabindex="-1">
        <?php if (session()->getFlashdata('mensaje')): ?><div class="notice success" role="status"><strong>Listo.</strong> <?= esc(session()->getFlashdata('mensaje')) ?></div><?php endif; ?>
        <?php if (session()->getFlashdata('error')): ?><div class="notice error" role="alert"><strong>Revisa lo siguiente.</strong> <?= esc(session()->getFlashdata('error')) ?></div><?php endif; ?>
        <?= $this->renderSection('contenido') ?>
    </main>
    <footer class="store-footer">
        <div class="footer-inner">
            <div class="footer-brand"><strong>DELAFIBER</strong><span>Tecnología, conectividad y soporte para mantenerte siempre en marcha.</span></div>
            <div class="footer-column"><strong>Compra</strong>
                <nav aria-label="Navegación de compra"><a href="<?= base_url('/') ?>">Catálogo</a><a href="<?= base_url('/') . '?tipo=PRODUCTO' ?>">Productos</a><a href="<?= base_url('/') . '?tipo=SERVICIO' ?>">Servicios</a><a href="<?= base_url('carrito') ?>">Carrito</a></nav>
            </div>
            <div class="footer-column"><strong>Tu cuenta</strong>
                <nav aria-label="Navegación de cuenta"><?php if ($clienteWeb): ?><a href="<?= base_url('cuenta') ?>">Mis pedidos</a><?php else: ?><a href="<?= base_url('cliente/login') ?>">Ingresar</a><a href="<?= base_url('cliente/registro') ?>">Crear cuenta</a><?php endif; ?><a href="<?= base_url('carrito') ?>">Finalizar compra</a></nav>
            </div>
            <div class="footer-trust"><strong>Compra con confianza</strong>
                <p>Atención especializada, garantía informada y seguimiento de cada pedido.</p>
            </div>
            <p class="footer-legal">© <?= date('Y') ?> Delafiber. Precios y disponibilidad sujetos a confirmación.</p>
        </div>
    </footer>
    <div class="cart-drawer-backdrop" data-cart-backdrop hidden></div>
    <aside class="cart-feedback" data-cart-feedback hidden id="cart-drawer" role="dialog" aria-modal="true" aria-labelledby="cart-drawer-title" tabindex="-1">
        <div class="cart-feedback-heading"><strong id="cart-drawer-title" data-cart-feedback-title>Tu carrito</strong><button type="button" class="cart-feedback-close" data-cart-dismiss aria-label="Cerrar carrito">×</button></div>
        <p class="cart-feedback-message" data-cart-announcement role="status" aria-live="polite" aria-atomic="true">Tienes <?= (int) $carritoCantidad ?> <?= (int) $carritoCantidad === 1 ? 'artículo distinto' : 'artículos distintos' ?> en tu selección.</p>
        <div class="cart-feedback-product" data-cart-product hidden>
            <img data-cart-product-image src="" alt="" hidden>
            <div><strong data-cart-product-name></strong><span data-cart-product-quantity></span></div>
        </div>
        <p class="cart-feedback-total" data-cart-total hidden></p>
        <div class="cart-feedback-actions">
            <button type="button" class="button secondary" data-cart-continue>Seguir comprando</button>
            <button type="button" class="button secondary" data-cart-reload hidden>Recargar página</button>
            <a class="button" href="<?= base_url('carrito') ?>">Ver carrito</a>
        </div>
        <small>Precios referenciales. No se ha realizado ningún cobro.</small>
    </aside>
    <?php
    $whatsappRaw = (string) (env('TIENDA_WHATSAPP') ?: env('WHATSAPP_NUMERO') ?: env('app.whatsapp') ?: '51918417593');
    $whatsappNumero = preg_replace('/\D+/', '', $whatsappRaw) ?: '51918417593';
    if (isset($producto) && is_array($producto) && !empty($producto['nombre'])) {
        $whatsappMensaje = sprintf(
            'Hola Delafiber, quisiera consultar por: %s (S/ %s)',
            (string) $producto['nombre'],
            number_format((float) ($producto['precioventa'] ?? 0), 2)
        );
    } else {
        $whatsappMensaje = 'Hola Delafiber, quisiera hacer una consulta sobre sus productos y servicios.';
    }
    $whatsappUrl = 'https://wa.me/' . $whatsappNumero . '?text=' . rawurlencode($whatsappMensaje);
    ?>
    <a class="whatsapp-float" href="<?= esc($whatsappUrl, 'attr') ?>" target="_blank" rel="noopener noreferrer" aria-label="Consultar por WhatsApp">
        <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
            <path d="M12.04 2C6.58 2 2.13 6.45 2.13 11.91c0 1.75.46 3.45 1.32 4.95L2.05 22l5.25-1.38c1.45.79 3.08 1.21 4.74 1.21 5.46 0 9.91-4.45 9.91-9.91C21.95 6.45 17.5 2 12.04 2zm5.77 14.01c-.24.68-1.41 1.3-1.95 1.38-.51.08-1.15.11-1.85-.11-.43-.14-.98-.32-1.69-.63-2.98-1.29-4.92-4.29-5.07-4.49-.15-.2-1.21-1.61-1.21-3.07 0-1.46.77-2.18 1.04-2.48.27-.3.59-.37.79-.37.2 0 .4 0 .57.01.18.01.43-.07.67.51.24.59.84 2.04.91 2.19.07.15.12.32.02.52-.1.2-.15.32-.3.5-.15.17-.31.39-.45.52-.15.15-.3.31-.13.61.17.3.77 1.27 1.65 2.05 1.13 1.01 2.09 1.32 2.39 1.47.3.15.47.12.65-.07.17-.2.74-.86.94-1.16.2-.3.4-.25.67-.15.27.1 1.73.82 2.03.96.3.15.5.22.57.35.07.12.07.72-.17 1.4z" />
        </svg>
        <span>WhatsApp</span>
    </a>
    <script src="<?= base_url('js/tienda/tienda.js') ?>?v=<?= filemtime(FCPATH . 'js/tienda/tienda.js') ?>" defer></script>
    <script src="<?= base_url('js/tienda/tienda-carrito.js') ?>?v=<?= filemtime(FCPATH . 'js/tienda/tienda-carrito.js') ?>" defer></script>
    <script src="<?= base_url('js/tienda/tienda-megamenu.js') ?>?v=<?= filemtime(FCPATH . 'js/tienda/tienda-megamenu.js') ?>" defer></script>
    <?= $this->renderSection('scripts') ?>
</body>

</html>