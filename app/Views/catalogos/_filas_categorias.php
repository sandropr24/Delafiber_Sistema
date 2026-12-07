<?php if (!empty($categorias)): ?>
    <?php foreach ($categorias as $cat): ?>
        <?php
        $activa = ((int) ($cat['estado'] ?? 1) === 1);
        $esPadre = ($cat['nivel'] === 0);
        $tieneHijos = (!empty($cat['total_hijos']) && (int)$cat['total_hijos'] > 0);
        ?>
        <tr class="<?= $activa ? '' : 'text-muted' ?> <?= $esPadre ? 'fila-padre' : 'fila-hija hijo-de-' . $cat['idcategoriapadre'] . ' d-none' ?>"
            <?= $esPadre ? 'data-id="' . $cat['idcategoria'] . '" data-nombre="' . esc($cat['categoria'], 'attr') . '"' : '' ?>>

            <td class="ps-4 fw-bold text-muted"><?= $esPadre ? (int) $cat['idcategoria'] : '' ?></td>
            <td>
                <div class="catalogo-categoria-nombre <?= $esPadre ? 'catalogo-categoria-principal' : 'catalogo-categoria-hija' ?>">
                    <?php if ($esPadre): ?>
                        <?php if ($tieneHijos): ?>
                            <button type="button" class="btn-toggle-hijos" aria-expanded="false" aria-label="Mostrar subcategorías de <?= esc($cat['categoria'], 'attr') ?>" title="Mostrar u ocultar subcategorías">
                                <i class="bi bi-chevron-right" aria-hidden="true"></i>
                            </button>
                        <?php else: ?>
                            <span class="catalogo-expansor-placeholder" aria-hidden="true"></span>
                        <?php endif; ?>
                    <?php else: ?>
                        <i class="bi bi-arrow-return-right catalogo-conector-hijo" aria-hidden="true"></i>
                    <?php endif; ?>
                    <span class="<?= $esPadre ? 'fw-bold text-dark' : 'fw-semibold text-secondary' ?>"><?= esc($cat['categoria']) ?></span>
                    <span class="badge <?= $esPadre ? 'catalogo-etiqueta-principal' : 'catalogo-etiqueta-hija' ?>">
                        <?= $esPadre ? 'Principal' : 'Subcategoría' ?>
                    </span>
                    <?php if ($esPadre && $tieneHijos): ?>
                        <span class="catalogo-resumen-hijos">
                            <?= (int) $cat['total_hijos'] ?> <?= (int) $cat['total_hijos'] === 1 ? 'subcategoría' : 'subcategorías' ?>
                        </span>
                    <?php endif; ?>
                </div>
            </td>
            <td>
                <?php if (!$esPadre && !empty($cat['categoriapadre'])): ?>
                    <span class="catalogo-categoria-padre">
                        <i class="bi bi-folder2" aria-hidden="true"></i>
                        <?= esc($cat['categoriapadre']) ?>
                    </span>
                <?php endif; ?>
            </td>
            <td class="text-center">
                <?php if ($esPadre): ?>
                    <div class="catalogo-conteo-productos">
                        <?php $totalProductos = (int) $cat['total_productos']; ?>
                        <span class="badge bg-light text-dark border">
                            <?= $totalProductos ?> <?= $totalProductos === 1 ? 'producto directo' : 'productos directos' ?>
                        </span>
                        <?php if ((int) ($cat['productos_hijos'] ?? 0) > 0): ?>
                            <small><?= (int) $cat['productos_hijos'] ?> <?= (int) $cat['productos_hijos'] === 1 ? 'producto' : 'productos' ?> en subcategorías</small>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <span class="badge bg-light text-dark border">
                        <?= (int) $cat['total_productos'] ?> <?= (int) $cat['total_productos'] === 1 ? 'producto' : 'productos' ?>
                    </span>
                <?php endif; ?>
            </td>
            <td class="text-center">
                <form action="<?= base_url('admin/catalogos/cambiar-estado-categoria/' . $cat['idcategoria']) ?>" method="POST" class="d-inline form-cambiar-estado" data-elemento="categoría" data-nombre="<?= esc($cat['categoria'], 'attr') ?>" data-accion="<?= $activa ? 'desactivar' : 'activar' ?>">
                    <?= csrf_field() ?>
                    <button type="submit" title="<?= $activa ? 'Desactivar' : 'Activar' ?> categoría"
                        class="badge border <?= $activa ? 'bg-success-subtle text-success border-success-subtle' : 'bg-danger-subtle text-danger border-danger-subtle' ?> px-2 py-1 fw-semibold">
                        <?= $activa ? 'Activo' : 'Inactivo' ?>
                    </button>
                </form>
            </td>
            <td class="text-end pe-4" style="white-space: nowrap;">
                <?php if ($esPadre && $activa): ?>
                    <button type="button"
                        class="btn btn-sm btn-light text-success border catalogo-accion"
                        onclick="nuevaSubcategoria(<?= (int) $cat['idcategoria'] ?>)"
                        title="Agregar subcategoría">
                        <i class="bi bi-node-plus fs-5"></i>
                    </button>
                <?php endif; ?>
                <button type="button"
                    class="btn btn-sm btn-light text-primary border catalogo-accion"
                    onclick="editarCategoria(<?= esc(json_encode($cat, JSON_HEX_APOS | JSON_HEX_QUOT)) ?>)"
                    title="Editar Categoría">
                    <i class="bi bi-pencil-square fs-5"></i>
                </button>
            </td>
        </tr>
    <?php endforeach; ?>
<?php else: ?>
    <tr>
        <td colspan="6" class="text-center text-muted py-5">
            <i class="bi bi-tags fs-1 text-secondary-emphasis d-block mb-2"></i>
            <p class="mb-0">No hay categorías registradas aún.</p>
        </td>
    </tr>
<?php endif; ?>