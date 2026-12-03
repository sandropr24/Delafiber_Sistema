                <div class="card venta-entrega">
                    <div class="card-header ventas-section-header">
                        <span class="ventas-paso" aria-hidden="true">03</span>
                        <div>
                            <h2>Entrega</h2>
                            <p>Define cómo recibirá el cliente sus artículos.</p>
                        </div>
                    </div>
                    <div class="card-body">
                        <label for="tipoentrega" class="form-label">Modalidad de entrega</label>
                        <select class="form-select" name="tipoentrega" id="tipoentrega" required>
                            <option value="" <?= $entregaFormulario['tipoentrega'] === '' ? 'selected' : '' ?>>Seleccione la modalidad</option>
                            <option value="RECOJO_TIENDA" <?= $entregaFormulario['tipoentrega'] === 'RECOJO_TIENDA' ? 'selected' : '' ?>>Recojo en tienda</option>
                            <option value="DOMICILIO" <?= $entregaFormulario['tipoentrega'] === 'DOMICILIO' ? 'selected' : '' ?>>Entrega a domicilio (sin costo)</option>
                        </select>
                        <p class="venta-entrega-nota">Los artículos se reservan al registrar. La salida se confirma en Entregas.</p>
                        <div id="camposEntrega" class="d-none">
                            <div>
                                <label for="direccion_entrega" class="form-label">Dirección</label>
                                <input class="form-control" name="direccion_entrega" id="direccion_entrega" maxlength="150" value="<?= esc($entregaFormulario['direccion_entrega'], 'attr') ?>">
                            </div>
                            <div>
                                <label for="referencia_entrega" class="form-label">Referencia</label>
                                <input class="form-control" name="referencia_entrega" id="referencia_entrega" maxlength="150" value="<?= esc($entregaFormulario['referencia_entrega'], 'attr') ?>">
                            </div>
                            <div>
                                <label for="telefono_entrega" class="form-label">Teléfono</label>
                                <input class="form-control" name="telefono_entrega" id="telefono_entrega" inputmode="numeric" pattern="[0-9]{9}" maxlength="9" title="Revise el teléfono de entrega: debe contener exactamente 9 dígitos." value="<?= esc($entregaFormulario['telefono_entrega'], 'attr') ?>">
                            </div>
                            <div>
                                <label for="idtecnico_entrega" class="form-label">Técnico <span class="ventas-opcional">Opcional</span></label>
                                <select class="form-select" name="idtecnico_entrega" id="idtecnico_entrega">
                                    <option value="">Sin asignar</option>
                                    <?php foreach ($tecnicosEntrega as $tecnico): ?>
                                        <option value="<?= esc($tecnico['idtecnico']) ?>"><?= esc(trim($tecnico['nombres'] . ' ' . $tecnico['apellidos'])) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>
