<?= $this->extend('layouts/main') ?>

<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('css/productos/index.css') ?>?v=<?= filemtime(FCPATH . 'css/productos/index.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('contenido') ?>
<div class="container-fluid df-page" id="viewProductos" data-url-buscar="<?= site_url('admin/productos/buscar_tabla') ?>">
    <?= view('partials/ruta', ['uiSection' => 'Inventario', 'uiCurrent' => 'Productos', 'uiSectionUrl' => null]) ?>
    <div class="df-page-heading">
        <div>
            <h1>Catálogo de productos</h1>
            <p class="text-muted small mb-0">Equipos, servicios técnicos y combos que se pueden vender.</p>
        </div>
        <button type="button" class="btn btn-primary shadow-sm" data-bs-toggle="modal" data-bs-target="#modalProducto" onclick="limpiarFormulario()">
            <i class="bi bi-plus-lg me-1"></i> Nuevo Producto
        </button>
    </div>

    <?php if (session()->getFlashdata('errors')): ?>
        <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
            <ul class="mb-0 ps-3">
                <?php foreach (session()->getFlashdata('errors') as $error): ?>
                    <li><?= esc($error) ?></li>
                <?php endforeach; ?>
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="card border rounded-3 shadow-sm p-3 mb-4" style="border-color: #e0e0e0 !important;">
        <div class="row g-2 align-items-center">
            <div class="col-md-5">
                <div class="input-group">
                    <span class="input-group-text bg-light border-end-0"><i class="bi bi-search text-muted"></i></span>
                    <input type="text" id="inputBuscarTablaProductos" class="form-control border-start-0" placeholder="Buscar por nombre, modelo, código, marca o categoría...">
                </div>
            </div>
            <div class="col-md-3">
                <select id="filtroCategoria" class="form-select">
                    <option value="">Todas las categorías</option>
                    <?php foreach ($categoriasFiltro as $c): ?>
                        <option value="<?= (int) $c['idcategoria'] ?>">
                            <?= esc(!empty($c['categoriapadre']) ? $c['categoriapadre'] . ' › ' . $c['categoria'] : $c['categoria']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <select id="filtroTipo" class="form-select">
                    <option value="">Todos los tipos</option>
                    <option value="PRODUCTO">Producto</option>
                    <option value="SERVICIO">Servicio</option>
                    <option value="COMBO">Combo</option>
                </select>
            </div>
            <div class="col-md-2">
                <select id="filtroEstado" class="form-select">
                    <option value="">Todos</option>
                    <option value="1">Activos</option>
                    <option value="0">Inactivos</option>
                </select>
            </div>
        </div>
    </div>

    <div class="card border rounded-3 overflow-hidden shadow-sm" style="border-color: #e0e0e0 !important;">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr class="small text-uppercase text-secondary">
                        <th class="ps-4" style="width: 60px;">Foto</th>
                        <th>Producto</th>
                        <th>Tipo</th>
                        <th>Categoría</th>
                        <th>Marca</th>
                        <th>Código</th>
                        <th class="text-end" style="width: 110px; white-space: nowrap;">P. sugerido</th>
                        <th class="text-center" style="width: 100px;">Estado</th>
                        <th class="text-end pe-4" style="width: 90px;">Acciones</th>
                    </tr>
                </thead>
                <tbody id="tbodyProductos">
                    <?= $this->include('productos/_filas') ?>
                </tbody>
            </table>
        </div>
        <div id="paginacionProductos" class="border-top px-3 py-3" aria-live="polite">
            <?= $this->include('productos/_paginacion') ?>
        </div>
    </div>
</div>

<div class="modal fade" id="modalProducto" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl modal-dialog-scrollable producto-modal">
        <div class="modal-content border-0 shadow">
            <form action="<?= base_url('admin/productos/guardar') ?>" method="POST" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <input type="hidden" name="idproducto" id="idproducto">
                <input type="hidden" name="especificaciones_presentes" value="1">

                <div class="modal-header py-3 px-4 producto-modal-header">
                    <h5 class="modal-title fw-bold" id="modalTitulo">Nuevo Producto</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body px-4 py-4">
                    <div class="row g-3 producto-form-grid">
                        <div class="col-12 producto-section-heading"><span class="producto-step">01</span>
                            <div>
                                <div class="producto-section-title">Información general</div>
                                <div class="producto-section-subtitle">Datos para identificar el artículo en el catálogo</div>
                            </div>
                        </div>
                        <div class="col-12 col-md-4">
                            <label for="tipo" class="form-label small fw-semibold">Tipo <span class="text-danger">*</span></label>
                            <select class="form-select" id="tipo" name="tipo" required>
                                <option value="PRODUCTO">Producto</option>
                                <option value="SERVICIO">Servicio</option>
                                <option value="COMBO">Combo / Kit</option>
                            </select>
                        </div>

                        <div class="col-12 col-md-4">
                            <label for="idcategoria" class="form-label small fw-semibold">Categoría <span class="text-danger">*</span></label>
                            <select class="form-select" id="idcategoria" name="idcategoria" required>
                                <option value="">Seleccione una categoría</option>
                                <?php foreach ($categorias as $c): ?>
                                    <option value="<?= (int) $c['idcategoria'] ?>">
                                        <?= esc(!empty($c['categoriapadre']) ? $c['categoriapadre'] . ' › ' . $c['categoria'] : $c['categoria']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-12 col-md-4" data-oculto-en="SERVICIO">
                            <label for="idmarca" class="form-label small fw-semibold">Marca <span class="text-danger" id="asteriscoMarca">*</span></label>
                            <select class="form-select" id="idmarca" name="idmarca" required>
                                <option value="">Seleccione una marca</option>
                                <?php foreach ($marcas as $m): ?>
                                    <option value="<?= (int) $m['idmarca'] ?>"><?= esc($m['marca']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-12">
                            <div class="form-text mt-0 text-primary fw-medium" id="tipoAyuda"></div>
                        </div>

                        <div class="col-12 col-md-6">
                            <label for="nombre" class="form-label small fw-semibold">Nombre <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="nombre" name="nombre" required maxlength="150">
                        </div>

                        <div class="col-12 col-md-6">
                            <label for="descripcion" class="form-label small fw-semibold">Descripción</label>
                            <input type="text" class="form-control" id="descripcion" name="descripcion" maxlength="250">
                        </div>

                        <div class="col-12 col-md-4" data-oculto-en="SERVICIO,COMBO">
                            <label for="modelo" class="form-label small fw-semibold">Modelo</label>
                            <input type="text" class="form-control" id="modelo" name="modelo" maxlength="80">
                        </div>

                        <div class="col-12 col-md-4" data-oculto-en="SERVICIO,COMBO">
                            <label for="codigobarras" class="form-label small fw-semibold">Código</label>
                            <div class="input-group">
                                <input type="text" class="form-control" id="codigobarras" name="codigobarras" maxlength="13">
                                <button type="button" class="btn btn-outline-primary" id="btnEscanearCodigoProducto" aria-label="Escanear código de barras">
                                    <i class="bi bi-camera" aria-hidden="true"></i> Escanear
                                </button>
                            </div>
                            <div class="border rounded-3 p-2 mt-2 d-none" id="panelEscanerCodigoProducto">
                                <div id="lectorCodigoProducto" style="width:100%;min-height:220px"></div>
                                <div class="d-flex align-items-center justify-content-between gap-2 mt-2">
                                    <p class="small text-muted mb-0" id="estadoEscanerCodigoProducto" role="status" aria-live="polite"></p>
                                    <button type="button" class="btn btn-sm btn-outline-secondary" id="btnCerrarEscanerCodigoProducto">Cerrar</button>
                                </div>
                            </div>
                        </div>

                        <div class="col-12 producto-section-heading"><span class="producto-step">02</span>
                            <div>
                                <div class="producto-section-title">Inventario y condiciones</div>
                                <div class="producto-section-subtitle">Configura su control y los datos comerciales de referencia</div>
                            </div>
                        </div>
                        <div class="col-12 col-md-4" id="contenedorUnidad">
                            <label for="idunidad" class="form-label small fw-semibold">Unidad de medida <span class="text-danger">*</span></label>
                            <select class="form-select" id="idunidad" name="idunidad" required>
                                <option value="">Seleccione</option>
                                <?php foreach ($unidades as $u): ?>
                                    <option value="<?= (int) $u['idunidad'] ?>"><?= esc($u['etiqueta']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-6 col-md-3">
                            <label for="precioventa" class="form-label small fw-semibold">Precio sugerido (S/)</label>
                            <input type="number" step="0.01" min="0" class="form-control" id="precioventa" name="precioventa" value="0">
                        </div>

                        <div class="col-6 col-md-3">
                            <label for="garantiameses" class="form-label small fw-semibold">Garantía (meses)</label>
                            <input type="number" step="1" min="0" max="120" class="form-control" id="garantiameses" name="garantiameses" value="0">
                        </div>

                        <div class="col-12 col-md-6" data-oculto-en="SERVICIO,COMBO">
                            <div class="form-check form-switch mt-1">
                                <input class="form-check-input" type="checkbox" role="switch" id="controlastock" name="controlastock" value="1" checked>
                                <label class="form-check-label small fw-semibold" for="controlastock">Controla stock</label>
                            </div>
                        </div>

                        <div class="col-12 col-md-6" data-oculto-en="SERVICIO,COMBO">
                            <div class="form-check form-switch mt-1">
                                <input class="form-check-input" type="checkbox" role="switch" id="controlaserie" name="controlaserie" value="1">
                                <label class="form-check-label small fw-semibold" for="controlaserie">Lleva número de serie (garantías)</label>
                            </div>
                        </div>

                        <div class="col-12 d-none" id="contenedorSerieInicial" data-oculto-en="SERVICIO,COMBO">
                            <label for="serieinicial" class="form-label small fw-semibold">Número de serie inicial (opcional)</label>
                            <input type="text" class="form-control" id="serieinicial" name="serieinicial" maxlength="60" placeholder="Ej. SN-TP20260001">
                            <div class="form-text">La serie se registra sin stock. Estará disponible cuando se registre su ingreso en Compras.</div>
                        </div>

                        <div class="col-12 producto-section-heading"><span class="producto-step">03</span>
                            <div>
                                <div class="producto-section-title">Imagen del artículo</div>
                                <div class="producto-section-subtitle">Foto principal y galería opcional para la tienda</div>
                            </div>
                        </div>
                        <div class="col-12 col-md-8">
                            <label for="imagen" class="form-label small fw-semibold">Imagen principal (opcional)</label>
                            <input type="file" class="form-control" id="imagen" name="imagen" accept="image/png, image/jpeg, image/webp" onchange="previsualizarImagen(event)">
                            <small class="text-muted" style="font-size: 0.75rem;">JPG, PNG o WEBP. Máximo 2MB.</small>
                        </div>

                        <div class="col-12 col-md-4 text-center">
                            <label class="form-label small fw-semibold d-block">Vista previa</label>
                            <div class="d-flex align-items-center justify-content-center bg-light border rounded mx-auto" style="width: 116px; height: 116px; overflow: hidden;">
                                <img id="previewImg" src="" alt="Previsualización" class="w-100 h-100 object-fit-cover" style="display: none;">
                                <i id="previewIcon" class="bi bi-image fs-3 text-secondary"></i>
                            </div>
                        </div>

                        <div class="col-12">
                            <label for="imagenesAdicionales" class="form-label small fw-semibold">Fotos adicionales</label>
                            <input type="file" class="form-control" id="imagenesAdicionales" name="imagenes[]" accept="image/png, image/jpeg, image/webp" multiple>
                            <div class="form-text">Hasta 6 fotos adicionales; JPG, PNG o WEBP, máximo 2MB cada una.</div>
                            <div id="imagenesAdicionalesExistentes" class="producto-galeria-admin mt-2" aria-live="polite"></div>
                            <div id="imagenesAdicionalesPreview" class="producto-galeria-admin mt-2"></div>
                        </div>

                        <div class="col-12 producto-section-heading"><span class="producto-step">04</span>
                            <div>
                                <div class="producto-section-title">Especificaciones</div>
                                <div class="producto-section-subtitle">Añade solo características verificadas; se mostrarán en el detalle público</div>
                            </div>
                        </div>
                        <div class="col-12">
                            <div id="listaEspecificaciones" class="producto-especificaciones-admin"></div>
                            <button type="button" class="btn btn-sm btn-outline-primary mt-2" id="agregarEspecificacion">
                                <i class="bi bi-plus-lg me-1" aria-hidden="true"></i> Añadir característica
                            </button>
                            <div class="form-text">Hasta 20 características; cada nombre admite 80 caracteres y cada valor 500.</div>
                        </div>

                        <div class="col-12 d-none" id="panelComponentesCombo">
                            <div class="border rounded-3 p-3 bg-light">
                                <h6 class="fw-semibold mb-2">Componentes del combo</h6>
                                <div class="row g-2 align-items-end">
                                    <div class="col-12 col-md-7">
                                        <label class="form-label small" for="comboProducto">Producto o servicio</label>
                                        <select id="comboProducto" class="form-select">
                                            <option value="">Seleccione un componente</option>
                                            <?php foreach ($componentesDisponibles as $componente): ?>
                                                <option value="<?= (int) $componente['idproducto'] ?>"><?= esc($componente['nombre']) ?> (<?= esc($componente['tipo']) ?>)</option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-6 col-md-3">
                                        <label class="form-label small" for="comboCantidad">Cantidad</label>
                                        <input id="comboCantidad" type="number" min="0.01" max="99999999" step="0.01" class="form-control" value="1">
                                    </div>
                                    <div class="col-6 col-md-2">
                                        <button type="button" id="btnAgregarComponente" class="btn btn-outline-primary w-100">Agregar</button>
                                    </div>
                                </div>
                                <div class="table-responsive mt-3">
                                    <table class="table table-sm table-bordered align-middle mb-1">
                                        <thead>
                                            <tr>
                                                <th>Componente</th>
                                                <th style="width: 120px">Cantidad</th>
                                                <th style="width: 70px">Acción</th>
                                            </tr>
                                        </thead>
                                        <tbody id="tablaComponentesCombo">
                                            <tr>
                                                <td colspan="3" class="text-muted text-center">Sin componentes</td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                                <input type="hidden" id="componentes_combo" name="componentes_combo" value="[]">
                                <div class="form-text">El combo no tiene stock propio. Sus componentes físicos descontarán stock al venderse cuando integremos la lógica de ventas.</div>
                            </div>
                        </div>

                        <div class="col-12" id="divEstado" style="display: none;">
                            <label for="estado" class="form-label small fw-semibold">Estado</label>
                            <select class="form-select" id="estado" name="estado">
                                <option value="1">Activo</option>
                                <option value="0">Inactivo</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="modal-footer px-4 py-3 bg-light">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary px-4">Guardar Producto</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script {csp-script-nonce}>
    const BASE_URL = "<?= base_url() ?>";
    const COMPONENTES_POR_COMBO = <?= json_encode($componentesPorCombo, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const FORM_PREVIO = <?= json_encode(session()->getFlashdata('form') ?: null, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>
<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
<script src="<?= base_url('js/productos/crear.js') ?>?v=<?= filemtime(FCPATH . 'js/productos/crear.js') ?>"></script>
<?= $this->endSection() ?>
