document.addEventListener("DOMContentLoaded", function () {
  const view = document.getElementById("viewKardex");
  if (!view) return;

  const urlBuscar = view.dataset.urlBuscar;
  const urlLimites = view.dataset.urlLimites;
  const inputBuscar = document.getElementById("inputBuscarKardex");
  const selectLocal = document.getElementById("selectLocal");
  const tbody = document.getElementById("tbodyKardex");
  if (!urlBuscar || !tbody) return;

  const baseUrl = typeof BASE_URL !== "undefined" ? BASE_URL : "/";
  let temporizador;
  let solicitudActual = null;
  let numeroSolicitud = 0;

  function numero(valor) {
    const n = Number(valor);
    return Number.isFinite(n) ? n : 0;
  }

  function cantidad(valor, unidad) {
    const n = numero(valor);
    const u = String(unidad || "").trim().toUpperCase();
    if (["UND", "PAR", "CJA", "KIT", "ROL", "JGO", "PQT"].includes(u)) {
      return n.toFixed(0);
    }
    if (u === "M") return n.toFixed(2);
    return n.toFixed(2).replace(/\.?0+$/, "");
  }

  function moneda(valor) {
    return numero(valor).toLocaleString("es-PE", {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2,
    });
  }

  function escapar(valor) {
    const div = document.createElement("div");
    div.textContent = String(valor ?? "");
    return div.innerHTML;
  }

  function mensaje(texto) {
    tbody.innerHTML = `<tr><td colspan="8" class="text-center py-5 text-muted">${escapar(texto)}</td></tr>`;
  }

  function actualizarResumen(registros) {
    let criticos = 0;
    let totalValor = 0;
    registros.forEach((item) => {
      const stock = numero(item.stockactual);
      if (stock <= numero(item.minima)) criticos += 1;
      totalValor += stock * numero(item.costopromedio);
    });

    const totalRegistros = document.getElementById("contadorRegistrosKardex");
    const contadorCritico = document.getElementById("contadorStockCritico");
    const valorInventario = document.getElementById("valorTotalInventario");
    if (totalRegistros) totalRegistros.textContent = String(registros.length);
    if (contadorCritico) contadorCritico.textContent = String(criticos);
    if (valorInventario) valorInventario.textContent = `S/ ${moneda(totalValor)}`;
  }

  function dibujar(registros, actualizarResumenGeneral) {
    if (actualizarResumenGeneral && Array.isArray(registros)) actualizarResumen(registros);
    if (!Array.isArray(registros) || registros.length === 0) {
      mensaje("No se encontraron registros de stock coincidentes.");
      return;
    }

    tbody.innerHTML = "";
    const fragmento = document.createDocumentFragment();

    registros.forEach((item, index) => {
      const stock = numero(item.stockactual);
      const minimo = numero(item.minima);
      const maximo = numero(item.maxima);
      const costo = numero(item.costopromedio);
      const unidad = item.unidad || "";
      const critico = stock <= minimo;
      const clase = critico ? "danger" : "success";
      const id = encodeURIComponent(String(item.idkardex));
      const urlHistorial = `${String(baseUrl).replace(/\/+$/, "")}/admin/kardex/historial/${id}`;
      const datosEditar = `data-id="${escapar(item.idkardex)}" data-producto="${escapar(item.producto)}" data-local="${escapar(item.local)}" data-stock="${stock}" data-minima="${minimo}" data-maxima="${maximo}"`;

      const fila = document.createElement("tr");
      fila.style.borderBottom = "1px solid #f0f0f0";
      fila.innerHTML = `
        <td class="px-4 text-muted fw-semibold">${index + 1}</td>
        <td><span class="fw-semibold text-dark">${escapar(item.producto)}</span></td>
        <td><span class="text-secondary">${escapar(item.local)}</span></td>
        <td class="text-center">
          <span class="badge bg-${clase}-subtle text-${clase} border border-${clase}-subtle px-3 py-2 fw-bold rounded-pill">
            ${cantidad(stock, unidad)}
          </span>
        </td>
        <td class="text-end fw-semibold text-dark" style="white-space:nowrap;">S/ ${moneda(costo)}</td>
        <td class="text-end fw-bold text-secondary" style="white-space:nowrap;">S/ ${moneda(stock * costo)}</td>
        <td class="text-center">
          <span class="badge bg-light text-secondary border px-2 py-1">
            Min: ${cantidad(minimo, unidad)} | Máx: ${cantidad(maximo, unidad)}
          </span>
        </td>
        <td class="text-center px-4 align-middle">
          <div class="d-flex align-items-center justify-content-center flex-nowrap gap-1">
          <button type="button" class="btn btn-sm btn-light text-primary border-0 shadow-sm btn-editar-limites" title="Editar límites de stock" data-bs-toggle="modal" data-bs-target="#modalLimitesKardex" ${datosEditar}>
            <i class="bi bi-pencil-square fs-5"></i>
          </button>
          <a href="${urlHistorial}" class="btn btn-sm btn-light text-primary border-0 shadow-sm" title="Ver Historial de Movimientos en Kardex">
            <i class="bi bi-eye fs-5"></i>
          </a>
          </div>
        </td>`;
      fragmento.appendChild(fila);
    });
    tbody.appendChild(fragmento);
  }

  async function buscar() {
    if (solicitudActual) solicitudActual.abort();
    solicitudActual = new AbortController();
    const actual = ++numeroSolicitud;
    const busqueda = inputBuscar ? inputBuscar.value.trim() : "";
    const idLocal = selectLocal ? selectLocal.value : "";
    const params = new URLSearchParams({
      q: busqueda,
      idlocal: idLocal,
    });

    try {
      const separador = urlBuscar.includes("?") ? "&" : "?";
      const respuesta = await fetch(urlBuscar + separador + params.toString(), {
        headers: { "X-Requested-With": "XMLHttpRequest", Accept: "application/json" },
        signal: solicitudActual.signal,
      });
      if (!respuesta.ok) throw new Error(`HTTP ${respuesta.status}`);
      const datos = await respuesta.json();
      if (actual === numeroSolicitud) dibujar(datos, !busqueda && !idLocal);
    } catch (error) {
      if (error.name === "AbortError" || actual !== numeroSolicitud) return;
      console.error("Error al filtrar Kardex:", error);
      mensaje("No se pudo consultar el inventario. Intenta nuevamente.");
    }
  }

  if (inputBuscar) {
    inputBuscar.addEventListener("input", function () {
      clearTimeout(temporizador);
      temporizador = setTimeout(buscar, 300);
    });
  }
  if (selectLocal) {
    selectLocal.addEventListener("change", function () {
      clearTimeout(temporizador);
      buscar();
    });
  }
  window.setInterval(function () {
    if (!document.hidden) buscar();
  }, 15000);
  document.addEventListener("visibilitychange", function () {
    if (!document.hidden) buscar();
  });

  const modal = document.getElementById("modalLimitesKardex");
  const form = document.getElementById("formLimitesKardex");
  const minimoInput = document.getElementById("limiteMinimo");
  const maximoInput = document.getElementById("limiteMaximo");
  const error = document.getElementById("errorLimitesKardex");
  let idKardex = 0;
  let stockKardex = 0;
  let eraCritico = false;

  document.addEventListener("click", function (evento) {
    const boton = evento.target.closest(".btn-editar-limites");
    if (!boton) return;
    idKardex = Number(boton.dataset.id || 0);
    stockKardex = Number(boton.dataset.stock || 0);
    eraCritico = stockKardex <= Number(boton.dataset.minima || 0);
    document.getElementById("limitesProducto").textContent = boton.dataset.producto || "";
    document.getElementById("limitesLocal").textContent = boton.dataset.local || "";
    minimoInput.value = boton.dataset.minima || "0";
    maximoInput.value = boton.dataset.maxima || "0";
    error.classList.add("d-none");
  });

  if (form) {
    form.addEventListener("submit", async function (evento) {
      evento.preventDefault();
      error.classList.add("d-none");
      if (Number(maximoInput.value) < Number(minimoInput.value)) {
        error.textContent = "El máximo debe ser mayor o igual al mínimo.";
        error.classList.remove("d-none");
        return;
      }

      const boton = document.getElementById("guardarLimitesKardex");
      boton.disabled = true;
      try {
        const respuesta = await fetch(`${String(urlLimites).replace(/\/+$/, "")}/${idKardex}`, {
          method: "POST",
          body: new FormData(form),
          headers: { "X-Requested-With": "XMLHttpRequest", Accept: "application/json" },
        });
        const datos = await respuesta.json();
        if (!respuesta.ok || !datos.ok) throw new Error(datos.mensaje || "No se pudo guardar.");

        if (window.bootstrap && modal) window.bootstrap.Modal.getOrCreateInstance(modal).hide();

        const nuevoMinimo = Number(minimoInput.value);
        const ahoraEsCritico = stockKardex <= nuevoMinimo;
        const contador = document.getElementById("contadorStockCritico");
        if (contador && eraCritico !== ahoraEsCritico) {
          contador.textContent = String(Math.max(0, Number(contador.textContent) + (ahoraEsCritico ? 1 : -1)));
        }
        buscar();
      } catch (excepcion) {
        error.textContent = excepcion.message;
        error.classList.remove("d-none");
      } finally {
        boton.disabled = false;
      }
    });
  }
});
