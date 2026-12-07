                <div class="card border shadow-sm rounded-3 mb-2 venta-cliente venta-cliente--barra">
                    <div class="card-body venta-barra-superior">
                        <!-- Local -->
                        <div class="venta-barra-grupo">
                            <label for="selectLocal" class="form-label">Local <span class="text-danger">*</span></label>
                            <select name="idlocal" id="selectLocal" class="form-select form-select-sm" required>
                                <option value="">Seleccione...</option>
                                <?php foreach ($locales ?? [] as $loc): ?>
                                    <option value="<?= $loc['idlocal'] ?>" <?= (int) $loc['idlocal'] === (int) $localInicial ? 'selected' : '' ?>><?= esc($loc['nombrelocal']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Cliente -->
                        <div class="venta-barra-grupo venta-barra-cliente">
                            <label for="buscarClienteVenta" class="form-label">Cliente <span class="text-danger">*</span> <kbd class="venta-atajo">F4</kbd></label>
                            <div class="input-group venta-cliente-busqueda">
                                <div class="venta-autocomplete">
                                    <input type="search" id="buscarClienteVenta" class="form-control form-control-sm" placeholder="Nombre o documento..." aria-label="Buscar y seleccionar cliente" role="combobox" aria-autocomplete="list" aria-controls="resultadosClientes" aria-expanded="false" autocomplete="off" required>
                                    <div id="resultadosClientes" class="venta-resultados" role="listbox" aria-label="Clientes" hidden></div>
                                </div>
                                <select name="idcliente" id="selectCliente" hidden aria-hidden="true" tabindex="-1">
                                    <option value="">Seleccione cliente...</option>
                                    <?php foreach ($clientes ?? [] as $cli): ?>
                                        <option value="<?= $cli['idpersona'] ?>" <?= (int) $cli['idpersona'] === (int) $clienteInicial ? 'selected' : '' ?>>
                                            <?= trim(esc($cli['nombres'] ?? '') . ' ' . esc($cli['apellidos'] ?? '')) ?: esc($cli['razonsocial'] ?? 'Sin Nombre') ?>
                                            · <?= esc($cli['numerodoc'] ?? '') ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#modalClienteExpress" title="Registrar cliente rápido" aria-label="Registrar un cliente rápido">
                                    <i class="bi bi-person-plus" aria-hidden="true"></i>
                                </button>
                                <button type="button" id="btnPublicoGeneral" data-cliente="<?= (int) $clienteInicial ?>" class="btn btn-sm btn-outline-secondary venta-publico-general" style="display: none;" <?= empty($clienteInicial) ? 'disabled title="Configure un cliente Público General para habilitar este acceso"' : '' ?>><i class="bi bi-people"></i></button>
                            </div>
                        </div>

                        <!-- Línea -->
                        <div class="venta-barra-grupo">
                            <label for="lineaVenta" class="form-label">Línea <span class="text-danger">*</span></label>
                            <select name="idlinea" id="lineaVenta" class="form-select form-select-sm" required>
                                <option value="">Seleccionar...</option>
                                <?php foreach ($lineas as $x): ?>
                                    <option value="<?= esc($x['idlinea']) ?>"><?= esc($x['nombre'] ?? $x['linea'] ?? $x['idlinea']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Canal -->
                        <div class="venta-barra-grupo">
                            <label for="canalVenta" class="form-label">Canal <span class="text-danger">*</span></label>
                            <select name="idcanal" id="canalVenta" class="form-select form-select-sm" required>
                                <option value="">Seleccionar...</option>
                                <?php foreach ($canales as $x): ?>
                                    <option value="<?= esc($x['idcanal']) ?>"><?= esc($x['nombre'] ?? $x['canal'] ?? $x['idcanal']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Estado -->
                        <details class="venta-opciones-extra" style="flex-basis: 100%; margin-top: .25rem;">
                            <summary class="small text-muted" style="cursor: pointer; user-select: none;">Opciones adicionales (Estado)</summary>
                            <div class="d-flex flex-wrap gap-2 mt-2">
                                <!-- Estado -->
                                <div class="venta-barra-grupo">
                                    <label for="estadoInicialVenta" class="form-label">Estado <span class="text-danger">*</span></label>
                                    <select name="idestado" id="estadoInicialVenta" class="form-select form-select-sm" required>
                                        <option value="">Seleccione</option>
                                        <?php foreach ($estadosVenta as $x): ?>
                                            <option value="<?= esc($x['idestado']) ?>" <?= (int) $x['idestado'] === (int) $estadoInicial ? 'selected' : '' ?>><?= esc($x['estado']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                        </details>

                        <input type="hidden" name="tipodocumento" value="NOTA_VENTA">
                    </div>
                </div>
