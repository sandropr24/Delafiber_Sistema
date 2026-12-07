<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('css/catalogos/index.css') ?>?v=3">
<?= $this->endSection() ?>
<?= $this->section('contenido') ?>
<?php /*** @var string $titulo*/ ?>

<div class="container-fluid df-page" id="viewCatalogos">
    <?= view('partials/ruta', ['uiSection' => 'Inventario', 'uiCurrent' => 'Catálogos', 'uiSectionUrl' => null]) ?>
    <div class="df-page-heading">
        <div>
            <h1 class="h3 fw-bold text-dark mb-1"><?= esc($titulo) ?></h1>
            <p class="text-muted small mb-0">Administra las categorías, subcategorías y marcas de tus productos desde un solo lugar.</p>
        </div>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-primary btn-sm shadow-sm" data-bs-toggle="modal" data-bs-target="#modalNuevaCategoria" onclick="limpiarModalCategoria()">
                <i class="bi bi-plus-lg me-1"></i> Nueva Categoría
            </button>
            <button type="button" class="btn btn-outline-primary btn-sm shadow-sm" data-bs-toggle="modal" data-bs-target="#modalNuevaMarca" onclick="limpiarModalMarca()">
                <i class="bi bi-plus-lg me-1"></i> Nueva Marca
            </button>
        </div>
    </div>

    <div class="catalogo-resumen d-flex flex-wrap gap-2 mb-3">
        <span class="catalogo-chip"><i class="bi bi-folder2-open"></i> <?= (int) ($totalCategorias ?? 0) ?> categorías</span>
        <span class="catalogo-chip"><i class="bi bi-tags"></i> <?= (int) ($totalMarcas ?? 0) ?> marcas</span>
    </div>
    <ul class="nav nav-tabs mb-3" id="catalogoTab" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active fw-bold" id="categorias-tab" data-bs-toggle="tab" data-bs-target="#categorias-pane" type="button" role="tab">
                <i class="bi bi-tags me-1"></i> Categorías
                <span class="badge bg-secondary-subtle text-secondary ms-1"><?= (int) ($totalCategorias ?? 0) ?></span>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link fw-bold" id="marcas-tab" data-bs-toggle="tab" data-bs-target="#marcas-pane" type="button" role="tab">
                <i class="bi bi-c-circle me-1"></i> Marcas
                <span class="badge bg-secondary-subtle text-secondary ms-1"><?= (int) ($totalMarcas ?? 0) ?></span>
            </button>
        </li>
    </ul>

    <div class="tab-content" id="catalogoTabContent">
        <div class="tab-pane fade show active" id="categorias-pane" role="tabpanel">
            <div class="card border rounded-3 shadow-sm overflow-hidden" style="border-color: #e0e0e0 !important;">
                <div class="catalogo-filtros d-flex flex-column flex-md-row gap-2 align-items-md-center p-3 border-bottom">
                    <div class="input-group catalogo-busqueda flex-grow-1">
                        <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                        <input type="search" id="buscarCategoriasInput" class="form-control" placeholder="Buscar categoría o subcategoría..." aria-label="Buscar categorías">
                    </div>
                    <select id="estadoCategoriasFiltro" class="form-select catalogo-estado" aria-label="Filtrar categorías por estado">
                        <option value="todos">Todos los estados</option>
                        <option value="activo">Activas</option>
                        <option value="inactivo">Inactivas</option>
                    </select>
                    <button type="button" id="limpiarCategoriasFiltro" class="btn btn-outline-secondary catalogo-limpiar"><i class="bi bi-arrow-counterclockwise me-1"></i> Limpiar</button>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light text-uppercase fs-7 text-secondary">
                            <tr>
                                <th style="width: 70px;" class="ps-4">ID</th>
                                <th>Nombre de Categoría</th>
                                <th>Categoría Padre</th>
                                <th class="text-center" style="width: 180px;">Productos</th>
                                <th class="text-center" style="width: 110px;">Estado</th>
                                <th style="width: 130px;" class="text-end pe-4">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                        </tbody>
                    </table>
                </div>
                <div class="card-footer bg-white py-3 d-flex justify-content-between align-items-center">
                    <span class="text-muted small" id="infoPaginacionCat">Cargando...</span>
                    <nav>
                        <ul class="pagination pagination-sm mb-0" id="paginacionCategorias"></ul>
                    </nav>
                </div>
            </div>
        </div>


        <div class="tab-pane fade" id="marcas-pane" role="tabpanel">
            <div class="card border rounded-3 shadow-sm overflow-hidden" style="border-color: #e0e0e0 !important;">
                <div class="catalogo-filtros d-flex flex-column flex-md-row gap-2 align-items-md-center p-3 border-bottom">
                    <div class="input-group catalogo-busqueda flex-grow-1">
                        <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                        <input type="search" id="buscarMarcasInput" class="form-control" placeholder="Buscar marca..." aria-label="Buscar marcas">
                    </div>
                    <select id="estadoMarcasFiltro" class="form-select catalogo-estado" aria-label="Filtrar marcas por estado">
                        <option value="todos">Todos los estados</option>
                        <option value="activo">Activas</option>
                        <option value="inactivo">Inactivas</option>
                    </select>
                    <button type="button" id="limpiarMarcasFiltro" class="btn btn-outline-secondary catalogo-limpiar"><i class="bi bi-arrow-counterclockwise me-1"></i> Limpiar</button>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light text-uppercase fs-7 text-secondary">
                            <tr>
                                <th style="width: 70px;" class="ps-4">ID</th>
                                <th>Nombre de Marca</th>
                                <th class="text-center" style="width: 130px;">Productos</th>
                                <th class="text-center" style="width: 110px;">Estado</th>
                                <th style="width: 130px;" class="text-end pe-4">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                        </tbody>
                    </table>
                </div>
                <div class="card-footer bg-white py-3 d-flex justify-content-between align-items-center">
                    <span class="text-muted small" id="infoPaginacionMarc">Cargando...</span>
                    <nav>
                        <ul class="pagination pagination-sm mb-0" id="paginacionMarcas"></ul>
                    </nav>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modalNuevaCategoria" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="<?= base_url('admin/catalogos/guardar-categoria') ?>" method="POST" class="modal-content border-0 shadow">
            <?= csrf_field() ?>
            <input type="hidden" name="idcategoria" id="edit_idcategoria">

            <div class="modal-header py-3">
                <h5 class="modal-title fw-bold" id="modalCategoriaTitulo">Nueva Categoría</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body py-3">
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Categoría Padre (Opcional)</label>
                    <select name="idcategoriapadre" id="edit_idcategoriapadre" class="form-select">
                        <option value="">Ninguna (Es categoría principal)</option>
                        <?php if (!empty($categoriasPadre)): ?>
                            <?php foreach ($categoriasPadre as $p): ?>
                                <option value="<?= (int) $p['idcategoria'] ?>">
                                    <?= esc($p['categoria']) ?><?= ((int) $p['estado'] === 0) ? ' (inactiva)' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                    <div class="form-text" id="ayudaPadre"></div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Nombre de Categoría <span class="text-danger">*</span></label>
                    <input type="text" name="categoria" id="edit_nombre_categoria" class="form-control"
                        placeholder="Ej. Redes, Impresoras y tintas..." required minlength="3" maxlength="80">
                </div>
            </div>
            <div class="modal-footer py-2 bg-light">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary btn-sm">Guardar Categoría</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="modalNuevaMarca" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="<?= base_url('admin/catalogos/guardar-marca') ?>" method="POST" class="modal-content border-0 shadow">
            <?= csrf_field() ?>
            <input type="hidden" name="idmarca" id="edit_idmarca">

            <div class="modal-header py-3">
                <h5 class="modal-title fw-bold" id="modalMarcaTitulo">Nueva Marca</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body py-3">
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Nombre de Marca <span class="text-danger">*</span></label>
                    <input type="text" name="marca" id="edit_nombre_marca" class="form-control" placeholder="Ej. TP-Link, Hikvision..." required minlength="2" maxlength="50">
                </div>
            </div>
            <div class="modal-footer py-2 bg-light">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary btn-sm">Guardar Marca</button>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script {csp-script-nonce}>
    const BASE_URL = "<?= rtrim(base_url(), '/') ?>";
</script>
<script src="<?= base_url('js/catalogos/index.js') ?>?v=3"></script>
<?= $this->endSection() ?>