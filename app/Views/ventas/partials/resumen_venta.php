                <div class="card resumen-venta">
                    <div class="card-header ventas-section-header">
                        <span class="ventas-resumen-icono"><i class="bi bi-receipt" aria-hidden="true"></i></span>
                        <div>
                            <h2>Resumen de venta</h2>
                            <p>Verifica los datos del cobro</p>
                        </div>
                    </div>
                    <div class="card-body p-4">
                        <!-- Selector de modalidad de entrega (compacto, integrado en el resumen) -->
                        <div class="venta-entrega-inline mb-3">
                            <label for="tipoentrega" class="form-label mb-1">Modalidad de entrega</label>
                            <select class="form-select form-select-sm" name="tipoentrega" id="tipoentrega" required>
                                <option value="" <?= $entregaFormulario['tipoentrega'] === '' ? 'selected' : '' ?>>Seleccione la modalidad</option>
                                <option value="RECOJO_TIENDA" <?= $entregaFormulario['tipoentrega'] === 'RECOJO_TIENDA' ? 'selected' : '' ?>>Recojo en tienda</option>
                                <option value="DOMICILIO" <?= $entregaFormulario['tipoentrega'] === 'DOMICILIO' ? 'selected' : '' ?>>Entrega a domicilio (sin costo)</option>
                            </select>
                            <!-- Campos de domicilio: sólo visibles al seleccionar DOMICILIO -->
                            <div id="camposEntrega" class="d-none mt-2">
                                <input class="form-control form-control-sm mb-1" name="direccion_entrega" id="direccion_entrega" maxlength="150" placeholder="Dirección" value="<?= esc($entregaFormulario['direccion_entrega'], 'attr') ?>">
                                <input class="form-control form-control-sm mb-1" name="referencia_entrega" id="referencia_entrega" maxlength="150" placeholder="Referencia" value="<?= esc($entregaFormulario['referencia_entrega'], 'attr') ?>">
                                <input class="form-control form-control-sm mb-1" name="telefono_entrega" id="telefono_entrega" inputmode="numeric" pattern="[0-9]{9}" maxlength="9" title="Revise el teléfono de entrega: debe contener exactamente 9 dígitos." placeholder="Teléfono (9 dígitos)" value="<?= esc($entregaFormulario['telefono_entrega'], 'attr') ?>">
                                <select class="form-select form-select-sm" name="idtecnico_entrega" id="idtecnico_entrega">
                                    <option value="">Sin técnico asignado</option>
                                    <?php foreach ($tecnicosEntrega as $tecnico): ?>
                                        <option value="<?= esc($tecnico['idtecnico']) ?>"><?= esc(trim($tecnico['nombres'] . ' ' . $tecnico['apellidos'])) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="ventas-separador mb-2"></div>
                        <dl class="ventas-resumen-datos">
                            <div>
                                <dt>Cliente</dt>
                                <dd id="resumenClienteVenta">Sin seleccionar</dd>
                            </div>
                            <div>
                                <dt>Local / sucursal</dt>
                                <dd id="resumenLocalVenta">Sin seleccionar</dd>
                            </div>
                            <div>
                                <dt>Entrega</dt>
                                <dd id="resumenEntregaVenta">Recojo en tienda</dd>
                            </div>
                        </dl>
                        <div class="ventas-separador"></div>
                        <div class="d-flex justify-content-between align-items-center mb-3 small">
                            <span class="text-secondary">Detalle</span><span id="contadorArticulos" class="ventas-etiqueta">0 artículos</span>
                        </div>
                        <div class="d-flex justify-content-between align-items-center mb-2 small">
                            <span class="text-secondary">Subtotal</span>
                            <span class="fw-semibold" id="lblSubtotal">S/ 0.00</span>
                        </div>
                        <div class="d-flex justify-content-between align-items-center mb-3 small">
                            <span class="text-secondary">Descuento</span>
                            <span class="fw-semibold text-danger" id="lblDescuento">- S/ 0.00</span>
                        </div>
                        <div class="ventas-total-panel">
                            <span>Total de la venta</span>
                            <strong id="lblTotal">S/ 0.00</strong>
                            <small>Importe final en soles (PEN)</small>
                            <input type="hidden" name="total" id="inputTotal" value="0.00">
                        </div>
                        <div class="d-flex justify-content-between align-items-center mb-3 p-2 bg-light rounded venta-vuelto"><span class="fw-semibold">Vuelto a entregar</span><strong id="lblVuelto" class="text-success fs-5" aria-live="polite">S/ 0.00</strong></div>
                        <p id="estadoCobro" class="small text-muted" aria-live="polite">Agregue artículos y complete el pago.</p><button id="btnConfirmarVenta" type="submit" disabled aria-keyshortcuts="F9" class="btn ventas-btn-principal w-100 d-flex align-items-center justify-content-center gap-2">
                            <i class="bi bi-check2-circle" aria-hidden="true"></i>
                            <span class="fw-semibold" id="textoConfirmarVenta">Registrar venta</span>
                            <kbd class="venta-atajo">F9</kbd>
                        </button>
                    </div>
                </div>
                <div class="ventas-nota-lateral"><i class="bi bi-box-seam" aria-hidden="true"></i>
                    <div><strong>Reserva de inventario</strong>
                        <p>Al registrar se reservan los artículos. La salida de stock se confirma desde Entregas.</p>
                    </div>
                </div>
