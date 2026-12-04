<?= $this->extend('layouts/main') ?>

<?= $this->section('contenido') ?>

<?php
$formatearCantidad = static function ($valor, $unidad) {
    $numero = (float) $valor;
    $abreviatura = strtoupper(trim((string) $unidad));
    $enteras = ['UND', 'PAR', 'CJA', 'KIT', 'ROL', 'JGO', 'PQT'];
    if (in_array($abreviatura, $enteras, true)) {
        return number_format($numero, 0, '.', '');
    }
    return $abreviatura === 'M'
        ? number_format($numero, 2, '.', '')
        : rtrim(rtrim(number_format($numero, 2, '.', ''), '0'), '.');
};
$mensaje = session()->getFlashdata('mensaje');
$error = session()->getFlashdata('error');
?>


<div class="container-fluid df-page" id="viewKardex" data-url-buscar="<?= base_url('admin/kardex/buscar_tabla') ?>" data-url-limites="<?= base_url('admin/kardex/limites') ?>">
    <?= view('partials/ruta', ['uiSection' => 'Inventario', 'uiCurrent' => 'Kardex', 'uiSectionUrl' => null]) ?>
    <div class="df-page-heading">
        <div>
            <h1 class="h3 fw-bold text-dark mb-1"><?= esc($titulo) ?></h1>
            <p class="text-muted small mb-0">El inventario se actualiza automáticamente cada 15 segundos.</p>
        </div>
        <?php if (in_array(session()->get('rol'), ['Administrador', 'Operador'], true)): ?>
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalTransferenciaStock">
                <i class="bi bi-arrow-left-right me-1" aria-hidden="true"></i> Transferir stock
            </button>
        <?php endif; ?>
    </div>
    <?php if ($mensaje): ?>
        <div class="alert alert-success alert-dismissible fade show mt-3" role="status">
            <?= esc($mensaje) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
        </div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show mt-3" role="alert">
            <?= esc($error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
        </div>
    <?php endif; ?>

    <?php if (in_array(session()->get('rol'), ['Administrador', 'Operador'], true)): ?>
        <div class="card border rounded-3 shadow-sm mb-4">
            <div class="card-header py-3 px-4 bg-light">
                <h6 class="m-0 fw-bold text-dark">
                    <i class="bi bi-hourglass-split text-warning me-2" aria-hidden="true"></i>
                    Transferencias pendientes de recepción
                    <span class="badge bg-warning text-dark ms-1"><?= count($transferenciasPendientes) ?></span>
                </h6>
            </div>
            <?php if ($transferenciasPendientes): ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="text-uppercase fs-7 text-secondary" style="background-color: #f8f9fa;">
                            <tr>
                                <th class="py-3 px-4">Traspaso</th>
                                <th class="py-3">Producto</th>
                                <th class="py-3 text-center">Cantidad</th>
                                <th class="py-3">Origen</th>
                                <th class="py-3">Destino</th>
                                <th class="py-3">Enviado</th>
                                <th class="py-3 text-center">Acción</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($transferenciasPendientes as $transferencia): ?>
                                <tr>
                                    <td class="px-4 fw-semibold">#<?= (int) $transferencia['idtransferencia'] ?></td>
                                    <td><?= esc($transferencia['producto']) ?></td>
                                    <td class="text-center"><?= esc($formatearCantidad($transferencia['cantidad'], $transferencia['unidad'] ?? '')) ?></td>
                                    <td><?= esc($transferencia['origen']) ?></td>
                                    <td><?= esc($transferencia['destino']) ?></td>
                                    <td><?= esc(date('d/m/Y H:i', strtotime($transferencia['fecha']))) ?></td>
                                    <td class="text-center">
                                        <form method="post" action="<?= base_url('admin/kardex/confirmar-recepcion/' . (int) $transferencia['idtransferencia']) ?>">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn btn-sm btn-success">
                                                <i class="bi bi-check2-circle me-1" aria-hidden="true"></i>Confirmar recepción
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="card-body text-muted small">No hay transferencias pendientes para tus locales.</div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="card border-0 shadow-sm rounded-3 p-3 bg-white border-start border-primary border-4">
                <div class="text-muted small text-uppercase fw-semibold">Total Registros</div>
                <div class="h4 fw-bold text-dark mb-0 mt-1" id="contadorRegistrosKardex"><?= !empty($stock) ? count($stock) : 0 ?></div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card border-0 shadow-sm rounded-3 p-3 bg-white border-start border-danger border-4">
                <div class="text-muted small text-uppercase fw-semibold">Stock en Alerta / Crítico</div>
                <div class="h4 fw-bold text-danger mb-0 mt-1" id="contadorStockCritico">
                    <?php
                    $criticos = 0;
                    if (!empty($stock)) {
                        foreach ($stock as $item) {
                            if ($item['stockactual'] <= $item['minima']) $criticos++;
                        }
                    }
                    echo $criticos;
                    ?>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card border-0 shadow-sm rounded-3 p-3 bg-white border-start border-success border-4">
                <div class="text-muted small text-uppercase fw-semibold">Valor Total Inventario</div>
                <div class="h4 fw-bold text-success mb-0 mt-1" id="valorTotalInventario">
                    <?php
                    $totalValor = 0;
                    if (!empty($stock)) {
                        foreach ($stock as $item) {
                            $totalValor += ($item['stockactual'] * $item['costopromedio']);
                        }
                    }
                    echo 'S/ ' . number_format($totalValor, 2);
                    ?>
                </div>
            </div>
        </div>
    </div>

    <div class="card border rounded-3 shadow-sm p-3 mb-4" style="border-color: #e0e0e0 !important;">
        <div class="row g-2 align-items-center">
            <div class="col-md-7">
                <div class="input-group">
                    <span class="input-group-text bg-light border-end-0"><i class="bi bi-search text-muted"></i></span>
                    <input type="text" id="inputBuscarKardex" class="form-control border-start-0" placeholder="Buscar por producto o local...">
                </div>
            </div>
            <div class="col-md-5">
                <div class="input-group">
                    <label class="input-group-text bg-light" for="selectLocal"><i class="bi bi-building text-muted me-1"></i> Local</label>
                    <select class="form-select" id="selectLocal">
                        <option value="">Todos los locales</option>
                        <?php foreach ($locales as $loc): ?>
                            <option value="<?= $loc['idlocal'] ?>"><?= esc($loc['nombrelocal']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>
    </div>

    <div class="card border rounded-3 overflow-hidden shadow-sm" style="border-color: #e0e0e0 !important;">
        <div class="card-header py-3 px-4" style="background-color: #f8f9fa; border-bottom: 1px solid #e0e0e0;">
            <h6 class="m-0 fw-bold text-dark">
                <i class="bi bi-box-seam text-primary me-2" aria-hidden="true"></i> Stock actual en almacenes
            </h6>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" width="100%" cellspacing="0">
                    <thead class="text-uppercase fs-7 text-secondary tracking-wider" style="background-color: #f1f3f5; border-bottom: 2px solid #dee2e6;">
                        <tr>
                            <th class="py-3 px-4" style="width: 50px;">#</th>
                            <th class="py-3">Producto</th>
                            <th class="py-3">Local / Almacén</th>
                            <th class="py-3 text-center" style="width: 120px;">Stock Actual</th>
                            <th class="py-3 text-end" style="width: 130px;">Costo Prom.</th>
                            <th class="py-3 text-end" style="width: 130px;">Valor Total</th>
                            <th class="py-3 text-center" style="width: 150px;">Mín / Máx</th>
                            <th class="py-3 text-center" style="width: 130px;">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white" id="tbodyKardex">
                        <?php if (!empty($stock)): ?>
                            <?php foreach ($stock as $key => $item): ?>
                                <tr style="border-bottom: 1px solid #f0f0f0;">
                                    <td class="px-4 text-muted fw-semibold"><?= $key + 1 ?></td>
                                    <td>
                                        <span class="fw-semibold text-dark"><?= esc($item['producto']) ?></span>
                                    </td>
                                    <td>
                                        <span class="text-secondary"><?= esc($item['local']) ?></span>
                                    </td>
                                    <td class="text-center">
                                        <?php $esCritico = $item['stockactual'] <= $item['minima']; ?>
                                        <span class="badge bg-<?= $esCritico ? 'danger' : 'success' ?>-subtle text-<?= $esCritico ? 'danger' : 'success' ?> border border-<?= $esCritico ? 'danger' : 'success' ?>-subtle px-3 py-2 fw-bold rounded-pill">
                                            <?= $formatearCantidad($item['stockactual'], $item['unidad'] ?? '') ?>
                                        </span>
                                    </td>
                                    <td class="text-end fw-semibold text-dark" style="white-space: nowrap;">
                                        S/ <?= number_format($item['costopromedio'], 2) ?>
                                    </td>
                                    <td class="text-end fw-bold text-secondary" style="white-space: nowrap;">
                                        S/ <?= number_format($item['stockactual'] * $item['costopromedio'], 2) ?>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge bg-light text-secondary border px-2 py-1">
                                            Min: <?= $formatearCantidad($item['minima'], $item['unidad'] ?? '') ?> | Máx: <?= $formatearCantidad($item['maxima'], $item['unidad'] ?? '') ?>
                                        </span>
                                    </td>
                                    <td class="text-center px-4 align-middle">
                                        <div class="d-flex align-items-center justify-content-center flex-nowrap gap-1">
                                            <button type="button" class="btn btn-sm btn-light text-primary border-0 shadow-sm btn-editar-limites"
                                                title="Editar límites de stock" data-bs-toggle="modal" data-bs-target="#modalLimitesKardex"
                                                data-id="<?= (int) $item['idkardex'] ?>" data-producto="<?= esc($item['producto'], 'attr') ?>"
                                                data-local="<?= esc($item['local'], 'attr') ?>" data-stock="<?= esc($item['stockactual'], 'attr') ?>" data-minima="<?= esc($item['minima'], 'attr') ?>"
                                                data-maxima="<?= esc($item['maxima'], 'attr') ?>">
                                                <i class="bi bi-pencil-square fs-5"></i>
                                            </button>
                                            <a href="<?= base_url('admin/kardex/historial/' . $item['idkardex']) ?>" class="btn btn-sm btn-light text-primary border-0 shadow-sm" title="Ver Historial de Movimientos en Kardex">
                                                <i class="bi bi-eye fs-5"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="8" class="text-center py-5 text-muted">
                                    <div class="my-3">
                                        <i class="bi bi-box-seam fs-1 d-block mb-3" aria-hidden="true"></i>
                                        <p class="mb-0">No hay registros de stock disponibles en los almacenes.</p>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php if (in_array(session()->get('rol'), ['Administrador', 'Operador'], true)): ?>
<div class="modal fade" id="modalTransferenciaStock" tabindex="-1" aria-labelledby="tituloTransferenciaStock" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="post" action="<?= base_url('admin/kardex/transferir') ?>">
                <div class="modal-header">
                    <h5 class="modal-title" id="tituloTransferenciaStock">Transferir stock entre locales</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label" for="transferenciaProducto">Producto</label>
                        <select class="form-select" id="transferenciaProducto" name="idproducto" required>
                            <option value="">Selecciona un producto</option>
                            <?php foreach ($productosTransferibles as $producto): ?>
                                <option value="<?= (int) $producto['idproducto'] ?>">
                                    <?= esc($producto['nombre']) ?> (<?= esc($producto['unidad'] ?? '') ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="row g-3">
                        <div class="col-sm-6">
                            <label class="form-label" for="transferenciaOrigen">Local de origen</label>
                            <select class="form-select" id="transferenciaOrigen" name="idlocal_origen" required>
                                <option value="">Selecciona origen</option>
                                <?php foreach ($locales as $local): ?>
                                    <option value="<?= (int) $local['idlocal'] ?>"><?= esc($local['nombrelocal']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label" for="transferenciaDestino">Local de destino</label>
                            <select class="form-select" id="transferenciaDestino" name="idlocal_destino" required>
                                <option value="">Selecciona destino</option>
                                <?php foreach ($locales as $local): ?>
                                    <option value="<?= (int) $local['idlocal'] ?>"><?= esc($local['nombrelocal']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="mt-3">
                        <label class="form-label" for="transferenciaCantidad">Cantidad a transferir</label>
                        <input type="number" class="form-control" id="transferenciaCantidad" name="cantidad"
                            min="0.01" max="99999999.99" step="0.01" value="<?= esc(old('cantidad')) ?>" required>
                    </div>
                    <div class="alert alert-info small mt-3 mb-0">
                        Solo se enviará stock disponible, sin afectar unidades reservadas. El stock se descontará del origen
                        y quedará pendiente; el destino lo recibirá en su Kardex cuando confirme la recepción.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Enviar transferencia</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="modal fade" id="modalLimitesKardex" tabindex="-1" aria-labelledby="tituloLimitesKardex" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form id="formLimitesKardex">
                <div class="modal-header">
                    <h5 class="modal-title" id="tituloLimitesKardex">Editar límites de stock</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <div class="fw-semibold" id="limitesProducto"></div>
                        <div class="small text-muted" id="limitesLocal"></div>
                    </div>
                    <div class="row g-3">
                        <div class="col-sm-6">
                            <label class="form-label" for="limiteMinimo">Stock mínimo</label>
                            <input type="number" class="form-control" id="limiteMinimo" name="minima" min="0" max="99999999.99" step="0.01" required>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label" for="limiteMaximo">Stock máximo</label>
                            <input type="number" class="form-control" id="limiteMaximo" name="maxima" min="0" max="99999999.99" step="0.01" required>
                        </div>
                    </div>
                    <div class="alert alert-info small mt-3 mb-0">Se mostrará una alerta cuando el stock sea menor o igual al mínimo configurado.</div>
                    <div class="text-danger small mt-2 d-none" id="errorLimitesKardex" role="alert"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary" id="guardarLimitesKardex">Guardar límites</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('js/kardex/index.js') ?>"></script>
<?= $this->endSection() ?>