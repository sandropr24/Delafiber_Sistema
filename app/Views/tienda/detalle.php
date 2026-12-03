<?= $this->extend('tienda/layout') ?>
<?= $this->section('contenido') ?>
<div class="retail-page detail-page">
    <?php
    $tipos = ['PRODUCTO' => 'Producto', 'SERVICIO' => 'Servicio', 'COMBO' => 'Combo'];
    $admiteDecimal = $producto['tipo'] === 'PRODUCTO' && strtoupper((string) ($producto['unidad'] ?? '')) === 'M';
    $esCombo = $producto['tipo'] === 'COMBO';
    $esServicio = $producto['tipo'] === 'SERVICIO';
    $disponible = !isset($producto['disponible']) || (bool) $producto['disponible'];
    $nombresImagenes = array_filter(array_merge(
        [$producto['imagen'] ?? null],
        array_column($producto['imagenes_adicionales'] ?? [], 'imagen')
    ));
    $nombresImagenes = array_values(array_unique($nombresImagenes));
    $imagenesGaleria = array_map(
        static fn($nombre) => base_url('uploads/productos/' . rawurlencode(basename($nombre))),
        $nombresImagenes
    );
    $imagenUrl = $imagenesGaleria[0] ?? null;
    ?>
    <nav class="breadcrumb" aria-label="Migas de pan"><a href="<?= base_url('/') ?>#catalogo">Catálogo</a><span aria-hidden="true">/</span><a href="<?= base_url('/') . '?categoria=' . (int) $producto['idcategoria'] . '#catalogo' ?>"><?= esc($producto['categoria']) ?></a><span aria-hidden="true">/</span><span aria-current="page"><?= esc($producto['nombre']) ?></span></nav>
    <article class="detail">
        <div class="detail-visual">
            <div class="detail-image<?= !$disponible ? ' is-unavailable' : '' ?>">
                <span class="detail-type"><?= esc($tipos[$producto['tipo']]) ?></span>
                <?php if ($imagenUrl): ?><a class="detail-image-link" href="<?= esc($imagenUrl, 'attr') ?>" target="_blank" rel="noopener" data-image-zoom data-gallery-main aria-label="<?= esc('Ampliar imagen de ' . $producto['nombre'], 'attr') ?>"><img src="<?= esc($imagenUrl, 'attr') ?>" alt="<?= esc($producto['nombre'], 'attr') ?>" data-gallery-main-image decoding="async"><span class="detail-zoom-btn"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <circle cx="11" cy="11" r="7" />
                                <line x1="21" y1="21" x2="16.65" y2="16.65" />
                                <line x1="11" y1="8" x2="11" y2="14" />
                                <line x1="8" y1="11" x2="14" y2="11" />
                            </svg><span>Ampliar imagen</span></span></a><?php else: ?><div class="detail-no-image"><span class="image-placeholder" aria-hidden="true"><?= esc(substr($producto['tipo'], 0, 1)) ?></span>
                        <p>Imagen no disponible</p>
                    </div><?php endif; ?>
            </div>
            <p class="detail-image-note"><?= $imagenUrl ? 'Imagen referencial del artículo publicado.' : 'Imagen no disponible para este artículo.' ?></p>
            <?php if (count($imagenesGaleria) > 1): ?>
                <div class="detail-thumbnails" role="group" aria-label="Fotos del producto">
                    <?php foreach ($imagenesGaleria as $indiceImagen => $urlImagen): ?>
                            <?php $altImagen = $producto['nombre'] . ' - foto ' . ($indiceImagen + 1); ?>
                            <button type="button" class="detail-thumbnail<?= $indiceImagen === 0 ? ' is-active' : '' ?>" data-gallery-image data-gallery-src="<?= esc($urlImagen, 'attr') ?>" data-gallery-alt="<?= esc($altImagen, 'attr') ?>" aria-label="<?= esc('Mostrar foto ' . ($indiceImagen + 1), 'attr') ?>" aria-pressed="<?= $indiceImagen === 0 ? 'true' : 'false' ?>">
                                <img src="<?= esc($urlImagen, 'attr') ?>" alt="" loading="lazy" decoding="async">
                            </button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        <div class="detail-content">
            <p class="eyebrow"><?= esc($tipos[$producto['tipo']] ?? ucfirst(strtolower($producto['tipo']))) ?> · <?= esc($producto['categoria']) ?></p>
            <h1><?= esc($producto['nombre']) ?></h1>
            <?php if ($esServicio): ?>
                <span class="availability-note is-service">Atención sujeta a coordinación</span>
            <?php elseif ($disponible): ?>
                <span class="availability-note is-available">En stock / Disponible</span>
            <?php else: ?>
                <span class="availability-note is-out-of-stock">Agotado</span>
            <?php endif; ?>
            <p class="lead"><?= nl2br(esc($producto['descripcion'] ?: 'Consulta disponibilidad y condiciones con nuestro equipo.')) ?></p>
            <dl class="spec-list compact-spec-list">
                <?php if (!empty($producto['marca'])): ?><div>
                        <dt>Marca</dt>
                        <dd><?= esc($producto['marca']) ?></dd>
                    </div><?php endif; ?>
                <?php if (!empty($producto['modelo'])): ?><div>
                        <dt>Modelo</dt>
                        <dd><?= esc($producto['modelo']) ?></dd>
                    </div><?php endif; ?>
                <?php if (!empty($producto['unidad'])): ?><div>
                        <dt>Unidad de venta</dt>
                        <dd><?= esc($producto['unidad']) ?></dd>
                    </div><?php endif; ?>
                <?php if (!$esCombo && !$esServicio && (int) $producto['garantiameses'] > 0): ?><div>
                        <dt>Garantía</dt>
                        <dd><?= (int) $producto['garantiameses'] ?> <?= (int) $producto['garantiameses'] === 1 ? 'mes' : 'meses' ?></dd>
                    </div><?php endif; ?>
                <?php if ($esCombo): ?><div>
                        <dt>Garantía de equipos</dt>
                        <dd>Según cada componente</dd>
                    </div><?php endif; ?>
            </dl>
            <?php if (!empty($producto['especificaciones'])): ?>
                <?php
                $tituloEspecificaciones = $esServicio
                    ? 'Detalles del servicio'
                    : ($esCombo ? 'Detalles del combo' : 'Especificaciones técnicas');
                ?>
                <section class="detail-specifications" aria-labelledby="specifications-title">
                    <h2 id="specifications-title"><?= esc($tituloEspecificaciones) ?></h2>
                    <table class="detail-specification-table">
                        <tbody>
                            <?php foreach ($producto['especificaciones'] as $especificacion): ?>
                                <tr>
                                    <th scope="row"><?= esc($especificacion['nombre']) ?></th>
                                    <td><?= esc($especificacion['valor']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </section>
            <?php endif; ?>
            <div class="detail-buy<?= !$disponible ? ' is-unavailable' : '' ?>">
                <div class="detail-price"><span>Precio referencial</span><strong>S/ <?= number_format((float) $producto['precioventa'], 2) ?></strong><small>por <?= esc($producto['unidad'] ?: 'unidad') ?></small></div>
                <form method="post" action="<?= base_url('carrito/agregar') ?>" data-cart-add>
                    <?= csrf_field() ?>
                    <input type="hidden" name="idproducto" value="<?= (int) $producto['idproducto'] ?>">
                    <label for="cantidad" class="<?= !$disponible ? 'is-disabled' : '' ?>">Cantidad <input id="cantidad" type="number" name="cantidad" min="<?= $admiteDecimal ? '0.01' : '1' ?>" max="9999" step="<?= $admiteDecimal ? '0.01' : '1' ?>" value="1" inputmode="<?= $admiteDecimal ? 'decimal' : 'numeric' ?>" required <?= !$disponible ? 'disabled' : '' ?>></label>
                    <button type="submit" class="<?= !$disponible ? 'btn-out-of-stock' : '' ?>" <?= !$disponible ? 'disabled aria-disabled="true"' : '' ?>><?= !$disponible ? 'Agotado' : ($esServicio ? 'Agregar servicio' : 'Agregar al carrito') ?></button>
                </form>
                <p class="fine"><?= !$disponible ? 'Producto temporalmente sin stock disponible' : 'Sin cobros en línea · coordinación directa de entrega' ?></p>
            </div>
            <p class="detail-assurances" aria-label="Beneficios de compra"><span>Atención especializada</span><span>Garantía informada</span><span>Seguimiento incluido</span></p>
            <?php if ($esCombo): ?>
                <section class="combo-contents" aria-labelledby="combo-title">
                    <div class="section-row">
                        <div>
                            <p class="eyebrow">UNA SOLUCIÓN COMPLETA</p>
                            <h2 id="combo-title">¿Qué incluye este combo?</h2>
                        </div>
                    </div>
                    <?php if ($componentes): ?>
                        <p class="detail-section-note">Componentes publicados por cada unidad del combo. Confirmaremos la composición y disponibilidad al atender tu pedido.</p>
                        <ul class="component-list">
                            <?php foreach ($componentes as $componente): ?>
                                <li>
                                    <div><span class="component-type"><?= $componente['tipo'] === 'SERVICIO' ? 'Servicio' : 'Equipo / material' ?></span><a href="<?= base_url('producto/' . (int) $componente['idproducto']) ?>"><?= esc($componente['nombre']) ?></a><?php if (!empty($componente['modelo'])): ?><small>Modelo: <?= esc($componente['modelo']) ?></small><?php endif; ?><?php if ($componente['tipo'] === 'PRODUCTO' && (int) $componente['garantiameses'] > 0): ?><small>Garantía: <?= (int) $componente['garantiameses'] ?> <?= (int) $componente['garantiameses'] === 1 ? 'mes' : 'meses' ?></small><?php endif; ?></div><strong><?= esc(\App\Services\TiendaCarritoService::formatearCantidad($componente['cantidad'], $componente['unidad'] ?? null)) ?><small><?= esc($componente['unidad'] ?: 'unidad') ?></small></strong>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?><p class="detail-section-note">Consulta con nuestro equipo el detalle de equipos, materiales y servicios incluidos.</p><?php endif; ?>
                </section>
            <?php endif; ?>
            <details class="purchase-conditions">
                <summary>Entrega y condiciones del pedido</summary>
                <div>
                    <p><strong>Recojo en tienda:</strong> coordinamos contigo el local y horario.</p>
                    <p><strong>Entrega a domicilio sin costo:</strong> realizada por nuestros técnicos, previa confirmación de cobertura y horario.</p>
                    <p><?= $esServicio ? 'La fecha, el alcance y los materiales se definen antes de confirmar la atención.' : 'Confirmaremos el precio y la disponibilidad antes de procesar la venta.' ?></p>
                </div>
            </details>
        </div>
    </article>
    <?php $relacionados = $producto['relacionados'] ?? []; ?>
    <?php if (!empty($relacionados)): ?>
        <section class="related-products" aria-labelledby="related-title">
            <div class="related-header">
                <div>
                    <p class="eyebrow">Explora más opciones</p>
                    <h2 id="related-title">También te puede interesar</h2>
                </div>
                <?php
                $relacionadosPorTipo = !empty($producto['relacionadosPorTipo']);
                $filtroRelacionados = $relacionadosPorTipo
                    ? ['tipo' => $producto['tipo']]
                    : ['categoria' => (int) $producto['idcategoria']];
                $textoVerRelacionados = $relacionadosPorTipo
                    ? ['PRODUCTO' => 'Ver productos', 'SERVICIO' => 'Ver servicios', 'COMBO' => 'Ver combos'][$producto['tipo']]
                    : 'Ver categoría completa';
                ?>
                <a class="related-more-link" href="<?= base_url('/') . '?' . http_build_query($filtroRelacionados) ?>#catalogo"><?= esc($textoVerRelacionados) ?></a>
            </div>
            <div class="related-grid">
                <?php foreach ($relacionados as $rel): ?>
                    <?php
                    $relDisponible = !isset($rel['disponible']) || (bool) $rel['disponible'];
                    $relEsServicio = $rel['tipo'] === 'SERVICIO';
                    $relImagen = !empty($rel['imagen']) ? base_url('uploads/productos/' . rawurlencode(basename($rel['imagen']))) : null;
                    ?>
                    <article class="related-card<?= !$relDisponible ? ' is-unavailable' : '' ?>">
                        <a class="related-card-link" href="<?= base_url('producto/' . (int) $rel['idproducto']) ?>">
                            <div class="related-card-media">
                                <span class="related-card-type"><?= esc($tipos[$rel['tipo']] ?? ucfirst(strtolower((string) $rel['tipo']))) ?></span>
                                <?php if ($relImagen): ?>
                                    <img src="<?= esc($relImagen, 'attr') ?>" alt="<?= esc($rel['nombre'], 'attr') ?>" loading="lazy" decoding="async">
                                <?php else: ?>
                                    <div class="related-card-placeholder" aria-hidden="true"><?= esc(substr((string) $rel['tipo'], 0, 1)) ?></div>
                                <?php endif; ?>
                            </div>
                            <div class="related-card-body">
                                <div class="related-card-meta">
                                    <span><?= esc($rel['marca'] ?: $rel['categoria']) ?></span>
                                    <?php if ($relEsServicio): ?>
                                        <span class="related-status is-service">A coordinar</span>
                                    <?php elseif ($relDisponible): ?>
                                        <span class="related-status is-available">Disponible</span>
                                    <?php else: ?>
                                        <span class="related-status is-out">Agotado</span>
                                    <?php endif; ?>
                                </div>
                                <h3><?= esc($rel['nombre']) ?></h3>
                                <div class="related-card-footer">
                                    <div class="related-card-price">
                                        <strong>S/ <?= number_format((float) $rel['precioventa'], 2) ?></strong>
                                        <small>por <?= esc($rel['unidad'] ?: 'unidad') ?></small>
                                    </div>
                                    <span class="related-card-cta">Ver detalle</span>
                                </div>
                            </div>
                        </a>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>
    <?php if ($imagenUrl): ?>
        <dialog class="image-dialog" id="imagen-producto" aria-labelledby="imagen-producto-titulo">
            <div class="image-dialog-header">
                <h2 id="imagen-producto-titulo"><?= esc($producto['nombre']) ?></h2>
                <form method="dialog"><button type="submit" aria-label="Cerrar imagen" autofocus>×</button></form>
            </div>
            <img src="<?= esc($imagenUrl, 'attr') ?>" alt="<?= esc($producto['nombre'], 'attr') ?>" data-gallery-dialog-image>
        </dialog>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>