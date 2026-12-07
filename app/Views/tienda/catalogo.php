<?= $this->extend('tienda/layout') ?>
<?= $this->section('contenido') ?>

<?php
/**
 * @var string $q
 * @var string $precio_min
 * @var string $precio_max
 */
?>

<?php
$tipos = ['PRODUCTO' => 'Producto', 'SERVICIO' => 'Servicio', 'COMBO' => 'Combo'];
$parametros = array_intersect_key($filtrosCatalogo, array_flip(['q', 'tipo', 'categoria', 'marca', 'precio_min', 'precio_max', 'orden']));
$urlCatalogo = static fn(array $cambios = []) => base_url('/') . '?' . http_build_query(array_filter(array_replace($parametros, $cambios), static fn($valor) => $valor !== '' && $valor !== 0)) . '#catalogo';
$filtrosActivos = [];
if ($q !== '') $filtrosActivos[] = ['texto' => 'Búsqueda: ' . $q, 'url' => $urlCatalogo(['q' => ''])];
if ($tipo !== '') $filtrosActivos[] = ['texto' => $tipos[$tipo], 'url' => $urlCatalogo(['tipo' => ''])];
if ($categoria > 0) {
    $nombresCategorias = array_column($categoriasTienda, 'categoria', 'idcategoria');
    $filtrosActivos[] = ['texto' => $nombresCategorias[$categoria] ?? 'Categoría seleccionada', 'url' => $urlCatalogo(['categoria' => 0])];
}
if ($marca > 0) {
    $nombresMarcas = array_column($marcasTienda, 'marca', 'idmarca');
    $filtrosActivos[] = ['texto' => $nombresMarcas[$marca] ?? 'Marca seleccionada', 'url' => $urlCatalogo(['marca' => 0])];
}
if ($precio_min !== '' || $precio_max !== '') {
    $rango = ($precio_min !== '' ? 'Desde S/ ' . $precio_min : '') . ($precio_min !== '' && $precio_max !== '' ? ' · ' : '') . ($precio_max !== '' ? 'Hasta S/ ' . $precio_max : '');
    $filtrosActivos[] = ['texto' => $rango, 'url' => $urlCatalogo(['precio_min' => '', 'precio_max' => ''])];
}
?>
<?php if (!$filtrosActivos && $pagina === 1 && $orden === 'nombre_asc'): ?>
    <section class="tech-hero" aria-label="Soluciones tecnológicas Delafiber" style="background-image: linear-gradient(90deg, rgba(22, 6, 20, 0.92) 0%, rgba(22, 6, 20, 0.72) 48%, rgba(11, 31, 58, 0.15) 100%), url('<?= esc(base_url('img/banner.webp'), 'attr') ?>');">
        <div class="tech-hero-copy">
            <span class="tech-hero-badge">SOLUCIONES TECNOLÓGICAS</span>
            <h1>Equipa tu hogar o negocio con tecnología confiable</h1>
            <p>Redes de alta velocidad, videovigilancia IP y soporte técnico especializado con respaldo directo.</p>
            <div class="tech-hero-actions">
                <a class="tech-hero-btn-primary" href="#catalogo">Explorar catálogo</a>
                <a class="tech-hero-btn-secondary" href="<?= esc($urlCatalogo(['tipo' => 'SERVICIO']), 'attr') ?>">Ver servicios</a>
            </div>
        </div>
    </section>

    <section class="benefits trust-bar" aria-label="Beneficios de compra">
        <div class="trust-item">
            <span class="trust-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 3l7 3v5c0 4.5-3 8.4-7 10-4-1.6-7-5.5-7-10V6l7-3z"></path>
                    <path d="m9.5 12 1.8 1.8 3.7-3.8"></path>
                </svg>
            </span>
            <p><strong>Garantía directa</strong><small>Respaldo real en cada equipo</small></p>
        </div>
        <div class="trust-item">
            <span class="trust-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M3 7h11v9H3z"></path>
                    <path d="M14 10h4l3 3v3h-7z"></path>
                    <circle cx="7.5" cy="17.5" r="1.5"></circle>
                    <circle cx="17.5" cy="17.5" r="1.5"></circle>
                </svg>
            </span>
            <p><strong>Envíos rápidos</strong><small>Despacho ágil y coordinado</small></p>
        </div>
        <div class="trust-item">
            <span class="trust-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="6" y="2.5" width="12" height="19" rx="2.5"></rect>
                    <path d="M10 6h4"></path>
                    <path d="M9.5 12.5 11.5 14.5 15 10.5"></path>
                </svg>
            </span>
            <p><strong>Pago con Yape / Plin</strong><small>Simple, rápido y sin comisiones</small></p>
        </div>
        <div class="trust-item">
            <span class="trust-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M4 13v-2a8 8 0 0 1 16 0v2"></path>
                    <rect x="2.5" y="12.5" width="3.5" height="6" rx="1.5"></rect>
                    <rect x="18" y="12.5" width="3.5" height="6" rx="1.5"></rect>
                    <path d="M18 18.5a3.5 3.5 0 0 1-3.5 3H12"></path>
                </svg>
            </span>
            <p><strong>Soporte especializado</strong><small>Asesoría técnica en tu compra</small></p>
        </div>
    </section>

    <?php $categoriasDestacadas = array_slice(array_values(array_filter($categoriasTienda, static fn($item) => empty($item['idcategoriapadre']))), 0, 8); ?>
    <?php if ($categoriasDestacadas): ?>
        <nav class="store-category-strip" aria-label="Categorías destacadas">
            <?php foreach ($categoriasDestacadas as $destacada): ?>
                <a href="<?= esc($urlCatalogo(['categoria' => (int) $destacada['idcategoria']]), 'attr') ?>"><?= esc($destacada['categoria']) ?> <span aria-hidden="true">›</span></a>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>
<?php endif; ?>

<?php foreach ($avisos as $aviso): ?><div class="notice" role="status"><?= esc($aviso) ?></div><?php endforeach; ?>
<div class="store-catalog-layout">
    <form id="filtros-catalogo" class="filters catalog-filters" method="get" action="<?= base_url('/') ?>#catalogo" aria-label="Filtros del catálogo">
        <div class="filters-heading"><strong>Filtrar productos</strong></div>
        <?php if ($q !== ''): ?><input type="hidden" name="q" value="<?= esc($q, 'attr') ?>"><?php endif; ?>
        <?php foreach (
            [
                ['tipo', 'Tipo de solución', $tipo, ['' => 'Todos', 'PRODUCTO' => 'Productos', 'SERVICIO' => 'Servicios', 'COMBO' => 'Combos']],
                ['categoria', 'Categorías', $categoria, [0 => 'Todas'] + array_column($categoriasTienda, 'categoria', 'idcategoria')],
                ['marca', 'Marcas', $marca, [0 => 'Todas las marcas'] + array_column($marcasTienda, 'marca', 'idmarca')]
            ] as [$campo, $titulo, $actual, $opciones]
        ): ?>
            <fieldset class="retail-filter-group">
                <legend><?= esc($titulo) ?></legend>
                <div class="retail-filter-options">
                    <?php foreach ($opciones as $valor => $etiqueta): ?>
                        <label><input type="radio" name="<?= esc($campo, 'attr') ?>" value="<?= esc((string) $valor, 'attr') ?>" <?= (string) $actual === (string) $valor ? 'checked' : '' ?>><span><?= esc($etiqueta) ?></span></label>
                    <?php endforeach; ?>
                </div>
            </fieldset>
        <?php endforeach; ?>
        <fieldset class="price-filter">
            <legend>Precio referencial (S/)</legend>
            <div><label class="sr-only" for="precio-min">Precio mínimo en soles</label><input id="precio-min" type="number" name="precio_min" min="0" max="99999999.99" step="0.01" inputmode="decimal" placeholder="Desde" value="<?= esc($precio_min, 'attr') ?>"><span aria-hidden="true">—</span><label class="sr-only" for="precio-max">Precio máximo en soles</label><input id="precio-max" type="number" name="precio_max" min="0" max="99999999.99" step="0.01" inputmode="decimal" placeholder="Hasta" value="<?= esc($precio_max, 'attr') ?>"></div>
        </fieldset>
        <label for="catalog-order"><span>Ordenar por</span><select id="catalog-order" name="orden"><?php foreach ($ordenesCatalogo as $valor => $etiqueta): ?><option value="<?= esc($valor, 'attr') ?>" <?= $orden === $valor ? 'selected' : '' ?>><?= esc($etiqueta) ?></option><?php endforeach; ?></select></label>
        <div class="filter-actions"><button type="submit">Ver resultados</button><?php if ($filtrosActivos || $orden !== 'nombre_asc'): ?><a class="clear-link" href="<?= base_url('/') ?>#catalogo">Limpiar filtros</a><?php endif; ?></div>
    </form>

    <section id="catalogo" aria-labelledby="catalog-title">
        <div class="catalog-head">
            <div>

                <h1 id="catalog-title"><?= $q !== '' ? 'Resultados para “' . esc($q) . '”' : ($filtrosActivos ? 'Tu selección' : 'Encuentra tu tecnología') ?></h1>
            </div>
            <p><strong><?= (int) $total ?></strong> <?= (int) $total === 1 ? 'resultado' : 'resultados' ?></p>
        </div>
        <?php if ($filtrosActivos): ?><nav class="active-filters" aria-label="Filtros aplicados"><?php foreach ($filtrosActivos as $filtro): ?><a href="<?= esc($filtro['url'], 'attr') ?>" aria-label="<?= esc('Quitar filtro: ' . $filtro['texto'], 'attr') ?>"><?= esc($filtro['texto']) ?><span aria-hidden="true">×</span></a><?php endforeach; ?></nav><?php endif; ?>
        <div class="product-grid">
            <?php foreach ($items as $item): ?>
                <?php $disponible = !array_key_exists('disponible', $item) || (bool) $item['disponible']; ?>
                <article class="product-card<?= $disponible ? '' : ' is-unavailable' ?>">
                    <a class="product-image" href="<?= base_url('producto/' . $item['idproducto']) ?>" aria-label="Ver <?= esc($item['nombre'], 'attr') ?>">
                        <?php if ($item['tipo'] !== 'PRODUCTO'): ?><span class="type-badge"><?= esc($tipos[$item['tipo']] ?? ucfirst(strtolower($item['tipo']))) ?></span><?php endif; ?>
                        <?php if ($item['imagen']): ?><img src="<?= base_url('uploads/productos/' . rawurlencode(basename($item['imagen']))) ?>" alt="<?= esc($item['nombre'], 'attr') ?>" loading="lazy" decoding="async"><?php else: ?><span class="image-placeholder" aria-hidden="true"><?= esc(substr($item['tipo'], 0, 1)) ?></span><?php endif; ?>
                    </a>
                    <div class="product-body">
                        <div class="product-badges">
                            <span class="product-category"><?= esc($item['categoria']) ?></span>
                            <?php if ($item['tipo'] === 'PRODUCTO' && (int) $item['garantiameses'] > 0): ?><span class="product-warranty"><?= (int) $item['garantiameses'] ?> <?= (int) $item['garantiameses'] === 1 ? 'mes' : 'meses' ?> de garantía</span><?php endif; ?>
                            <?php if (!$disponible): ?><span class="product-out-of-stock">Agotado</span><?php endif; ?>
                        </div>
                        <h3><a href="<?= base_url('producto/' . $item['idproducto']) ?>"><?= esc($item['nombre']) ?></a></h3>
                        <?php if ($item['marca'] || $item['modelo']): ?><span class="product-model"><?= esc(implode(' · ', array_filter([$item['marca'], $item['modelo']]))) ?></span><?php endif; ?>
                        <div class="price-row">
                            <div><span>Precio referencial</span><strong>S/ <?= number_format((float) $item['precioventa'], 2) ?></strong><small>por <?= esc($item['unidad'] ?: 'unidad') ?></small></div>
                        </div>
                        <div class="card-actions"><a class="detail-link" href="<?= base_url('producto/' . $item['idproducto']) ?>">Ver detalle</a>
                            <?php if ($disponible): ?>
                                <form method="post" action="<?= base_url('carrito/agregar') ?>" data-cart-add><?= csrf_field() ?><input type="hidden" name="idproducto" value="<?= (int) $item['idproducto'] ?>"><input type="hidden" name="cantidad" value="1"><button type="submit" aria-label="Agregar <?= esc($item['nombre'], 'attr') ?> al carrito">Agregar</button></form>
                            <?php else: ?>
                                <button type="button" class="btn-out-of-stock" disabled aria-disabled="true">Agotado</button>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
            <?php if (!$items): ?><div class="empty"><span class="empty-mark" aria-hidden="true">⌕</span>
                    <h2>No encontramos coincidencias</h2>
                    <p>Prueba con otro término o consulta todas nuestras soluciones.</p><a class="button" href="<?= base_url('/') ?>">Ver todo el catálogo</a>
                </div><?php endif; ?>
        </div>
        <?php if ($paginas > 1): ?><nav class="pager" aria-label="Paginación del catálogo"><?php if ($pagina > 1): ?><a rel="prev" href="<?= esc($urlCatalogo(['pagina' => $pagina - 1]), 'attr') ?>"><span aria-hidden="true">←</span> Anterior</a><?php else: ?><span class="pager-disabled">Anterior</span><?php endif; ?><span aria-current="page">Página <strong><?= $pagina ?></strong> de <?= $paginas ?></span><?php if ($pagina < $paginas): ?><a rel="next" href="<?= esc($urlCatalogo(['pagina' => $pagina + 1]), 'attr') ?>">Siguiente <span aria-hidden="true">→</span></a><?php else: ?><span class="pager-disabled">Siguiente</span><?php endif; ?></nav><?php endif; ?>
    </section>
</div>
<?= $this->endSection() ?>