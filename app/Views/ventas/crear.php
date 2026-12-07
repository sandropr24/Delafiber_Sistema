<?= $this->extend('layouts/main') ?>
<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= base_url('css/ventas/crear.css') ?>?v=<?= filemtime(FCPATH . 'css/ventas/crear.css') ?>">
<link rel="stylesheet" href="<?= base_url('css/ventas/interfaz.css') ?>?v=<?= filemtime(FCPATH . 'css/ventas/interfaz.css') ?>">
<?php
/** @var array<string> $requestToken **/
?>
<style>
    .series-seleccionadas {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
        gap: .35rem;
        align-items: start;
    }

    .series-seleccionadas small,
    .series-seleccionadas .form-text,
    .series-seleccionadas p {
        grid-column: 1 / -1;
        font-size: .72rem;
        color: #6c757d;
        margin: 0;
    }
</style>
<?= $this->endSection() ?>
<?= $this->section('contenido') ?>
<?php
$pedidoId = (int) ($pedidoSeleccionado['idpedido'] ?? 0);
$cotizacionId = (int) ($cotizacionSeleccionada['idcotizacion'] ?? 0);
$oldVenta = session()->get('_ci_old_input')['post'] ?? [];
if (!empty($iniciarPedido) || (int) ($oldVenta['idpedido'] ?? 0) !== $pedidoId || (int) ($oldVenta['idcotizacion'] ?? 0) !== $cotizacionId || in_array($oldVenta['origen_formulario'] ?? '', ['pedido', 'cotizacion'], true)) $oldVenta = [];
$entregaFormulario = ['tipoentrega' => 'RECOJO_TIENDA', 'direccion_entrega' => '', 'telefono_entrega' => '', 'referencia_entrega' => ''];
foreach ([$datosPedido ?? [], $oldVenta] as $origenEntrega) {
    foreach (array_keys($entregaFormulario) as $campo) {
        if (array_key_exists($campo, $origenEntrega) && (is_scalar($origenEntrega[$campo]) || $origenEntrega[$campo] === null)) {
            $entregaFormulario[$campo] = (string) ($origenEntrega[$campo] ?? '');
        }
    }
}
?>


<div class="container-fluid df-ventas df-venta">
    <nav class="ventas-breadcrumb" aria-label="Ruta de navegación">
        <a href="<?= base_url('admin/ventas') ?>">Ventas</a>
        <i class="bi bi-chevron-right" aria-hidden="true"></i>
        <span aria-current="page">Nueva venta</span>
    </nav>
    <header class="ventas-page-heading">
        <div>
            <h1>Nueva venta</h1>
            <p>Selecciona al cliente, agrega sus artículos y registra el pago.</p>
            <?php if (!empty($pedidoSeleccionado)): ?><span class="ventas-etiqueta mt-2">Pedido <?= esc($pedidoSeleccionado['codigo']) ?></span><?php endif; ?>
            <?php if (!empty($cotizacionSeleccionada)): ?><span class="ventas-etiqueta mt-2">Cotización <?= esc($cotizacionSeleccionada['numero']) ?></span><?php endif; ?>
        </div>
        <div class="ventas-heading-acciones">
            <?php if (!empty($pedidoSeleccionado)): ?>
                <a class="btn btn-light border" href="<?= base_url('admin/ventas/crear') . '?pedido=' . (int) $pedidoSeleccionado['idpedido'] . '&amp;desde_pedido=1' ?>">Recargar pedido</a>
                <a class="btn btn-light border" href="<?= base_url('admin/ventas/crear') ?>">Venta directa</a>
            <?php endif; ?>
            <?php if (empty($pedidoSeleccionado) && !empty($cotizacionSeleccionada)): ?>
                <a class="btn btn-light border" href="<?= base_url('admin/ventas/crear') . '?cotizacion=' . (int) $cotizacionSeleccionada['idcotizacion'] . '&amp;desde_cotizacion=1' ?>">Recargar cotización</a>
                <a class="btn btn-light border" href="<?= base_url('admin/ventas/crear') ?>">Venta directa</a>
            <?php endif; ?>
            <button type="button" id="descartarBorrador" class="btn ventas-btn-secundario"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i> Limpiar venta</button>
            <a href="<?= base_url('admin/ventas') ?>" class="btn ventas-btn-secundario">
                <i class="bi bi-arrow-left" aria-hidden="true"></i> Volver al historial
            </a>
        </div>
    </header>

    <form action="<?= base_url('admin/ventas/guardar') ?>" method="POST" enctype="multipart/form-data" autocomplete="off" id="formVenta">
        <?= csrf_field() ?>
        <input type="hidden" name="request_token" value="<?= esc($requestToken, 'attr') ?>">
        <?php if (!empty($cotizacionSeleccionada)): ?><input type="hidden" name="idcotizacion" value="<?= (int) $cotizacionSeleccionada['idcotizacion'] ?>"><?php endif; ?>
        <?php if (!empty($pedidoSeleccionado)): ?>
            <input type="hidden" name="idpedido" value="<?= (int) $pedidoSeleccionado['idpedido'] ?>">
            <?php if (!empty($avisosPedido)): ?><div class="venta-mensaje mb-3" role="alert"><?php foreach ($avisosPedido as $aviso): ?><p class="mb-0"><?= esc($aviso) ?></p><?php endforeach; ?></div><?php endif; ?>
        <?php endif; ?>
        <div id="mensajeVenta" class="venta-mensaje d-none" role="alert" tabindex="-1"></div>
        <div id="avisoBorrador" class="venta-aviso-borrador" role="status" hidden>
            <div><strong>Artículos pendientes</strong><span id="detalleBorrador">Revisa el carrito.</span></div>
            <button type="button" id="limpiarBorrador" class="btn btn-sm btn-light border">Descartar borrador / Limpiar</button>
            <button type="button" id="cerrarAvisoBorrador" class="btn btn-sm" aria-label="Cerrar aviso de borrador">&times;</button>
        </div>
        <div class="df-venta-grid">
            <div class="venta-principal">
                <?= $this->include('ventas/partials/datos_venta') ?>

                <?= $this->include('ventas/partials/catalogo_venta') ?>
                <?= view('pedidos/_solicitud_web', ['datosWeb' => $pedidoSeleccionado['datos_web'] ?? null, 'observacionesPedido' => $pedidoSeleccionado['observaciones'] ?? null]) ?>
                <?= $this->include('ventas/partials/metodos_pago_venta') ?>
            </div>
            <aside class="venta-cobro" aria-label="Resumen y confirmación de la venta">
                <?= view('ventas/partials/resumen_venta', ['entregaFormulario' => $entregaFormulario, 'tecnicosEntrega' => $tecnicosEntrega]) ?>
            </aside>
        </div>
    </form>
</div>

<?= $this->include('ventas/partials/modal_cliente_express') ?>

<div id="ventaConfig" data-cuentas="<?= esc(json_encode($cuentasDestino ?? []), 'attr') ?>" data-precios-editables="1" data-user="<?= (int) session()->get('idusuario') ?>" data-pedido="<?= $pedidoId ?>" data-cotizacion="<?= $cotizacionId ?>" data-iniciar-pedido="<?= !empty($iniciarPedido) ? '1' : '0' ?>" data-pedido-datos="<?= esc(json_encode($datosPedido ?? []), 'attr') ?>" data-old="<?= esc(json_encode($oldVenta), 'attr') ?>" data-stock='<?= esc($stockPorLocal ?? "{}", 'attr') ?>' data-series='<?= esc($seriesDisponibles ?? "{}", 'attr') ?>' data-combos='<?= esc(json_encode($comboComponentes ?? []), 'attr') ?>' data-url-detalle="<?= esc(base_url('admin/ventas/articulo'), 'attr') ?>"></div>

<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script {csp-script-nonce}>
    (() => {
        const form = document.getElementById('formClienteExpress');
        if (!form) return;

        const tipo = form.querySelector('[name="tipodoc"]');
        const documento = form.querySelector('[name="documento"]');
        const nombreInput = form.querySelector('[name="nombre"]');
        const telefonoInput = form.querySelector('[name="telefono"]');
        const btnConsultar = document.getElementById('btnConsultarDocExpress');
        const estadoConsulta = document.getElementById('estadoConsultaExpress');
        const baseUrl = <?= json_encode(base_url()) ?>;

        function actualizarDocumento() {
            const esRuc = tipo.value === 'RUC';
            const longitud = esRuc ? 11 : 8;

            documento.setAttribute('maxlength', String(longitud));
            documento.setAttribute('minlength', String(longitud));
            documento.setAttribute('pattern', `[0-9]{${longitud}}`);
            documento.title = `Ingrese exactamente ${longitud} dígitos para ${tipo.value}.`;

            if (esRuc) {
                nombreInput.removeAttribute('pattern');
                nombreInput.title = 'Ingrese la razón social.';
            } else {
                nombreInput.setAttribute('pattern', '[^0-9]+');
                nombreInput.title = 'El nombre no debe contener números.';
            }

            if (estadoConsulta) {
                estadoConsulta.textContent = '';
                estadoConsulta.className = 'text-muted d-block mt-1';
            }
        }

        async function consultarDocumentoExpress() {
            const tipoVal = tipo.value;
            const numVal = documento.value.trim();
            const longitud = tipoVal === 'RUC' ? 11 : 8;

            if (numVal.length !== longitud) {
                estadoConsulta.className = 'text-danger d-block mt-1';
                estadoConsulta.textContent = `Ingrese ${longitud} dígitos para consultar ${tipoVal}.`;
                return;
            }

            btnConsultar.disabled = true;
            estadoConsulta.className = 'text-primary d-block mt-1';
            estadoConsulta.textContent = `Consultando ${tipoVal}...`;

            try {
                const res = await fetch(`${baseUrl}admin/clientes/consultar-documento/${tipoVal}/${numVal}`);
                const data = await res.json();

                if (!data.success) {
                    estadoConsulta.className = 'text-danger d-block mt-1';
                    estadoConsulta.textContent = data.message || 'No se encontraron datos.';
                    return;
                }

                if (data.nombre_completo) {
                    nombreInput.value = data.nombre_completo;
                }
                if (data.telefono) {
                    telefonoInput.value = data.telefono.replace(/[^0-9]/g, '').slice(0, 9);
                }

                estadoConsulta.className = 'text-success d-block mt-1';
                estadoConsulta.textContent = 'Datos completados correctamente.';
            } catch (error) {
                estadoConsulta.className = 'text-danger d-block mt-1';
                estadoConsulta.textContent = 'Error de conexión al consultar el documento.';
            } finally {
                btnConsultar.disabled = false;
            }
        }

        tipo.addEventListener('change', actualizarDocumento);
        btnConsultar?.addEventListener('click', consultarDocumentoExpress);
        documento.addEventListener('input', () => {
            documento.value = documento.value.replace(/[^0-9]/g, '');
            const longitud = tipo.value === 'RUC' ? 11 : 8;
            if (documento.value.length === longitud) {
                consultarDocumentoExpress();
            } else {
                estadoConsulta.textContent = '';
            }
        });
        form.addEventListener('reset', () => setTimeout(actualizarDocumento, 0));
        actualizarDocumento();
    })();
</script>
<script type="module" src="<?= base_url('js/ventas/crear.js') ?>?v=<?= filemtime(FCPATH . 'js/ventas/crear.js') ?>"></script>
<?= $this->endSection() ?>