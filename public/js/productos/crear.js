let componentesCombo = [];
let archivosGaleriaSeleccionados = [];

function combinarArchivosGaleria(seleccionados, nuevos, limite) {
  const combinados = seleccionados.concat(Array.from(nuevos || []));
  return combinados.length <= limite ? combinados : null;
}

function quitarArchivoGaleria(seleccionados, indice) {
  return seleccionados.filter((_, posicion) => posicion !== indice);
}

function actualizarComponentesCombo() {
  const tabla = document.getElementById("tablaComponentesCombo");
  const campo = document.getElementById("componentes_combo");
  if (campo) campo.value = JSON.stringify(componentesCombo);
  if (!tabla) return;
  tabla.replaceChildren();
  if (!componentesCombo.length) {
    const tr = tabla.insertRow();
    const td = tr.insertCell();
    td.colSpan = 3;
    td.className = "text-center text-muted";
    td.textContent = "Sin componentes";
    return;
  }
  componentesCombo.forEach((item, indice) => {
    const tr = tabla.insertRow();
    const nombre = document.getElementById("comboProducto")?.querySelector(`option[value="${item.idproducto}"]`)?.textContent || `#${item.idproducto}`;
    tr.insertCell().textContent = nombre;
    tr.insertCell().textContent = item.cantidad;
    const boton = document.createElement("button");
    boton.type = "button";
    boton.className = "btn btn-sm btn-outline-danger";
    boton.textContent = "Quitar";
    boton.addEventListener("click", () => {
      componentesCombo.splice(indice, 1);
      actualizarComponentesCombo();
    });
    tr.insertCell().appendChild(boton);
  });
}

function cargarComponentesCombo(id, previo = null) {
  const fuente = previo ?? (typeof COMPONENTES_POR_COMBO !== "undefined" ? COMPONENTES_POR_COMBO[id] : []);
  componentesCombo = Array.isArray(fuente) ? fuente.map((item) => ({
    idproducto: Number(item.idproducto),
    cantidad: String(item.cantidad),
  })) : [];
  actualizarComponentesCombo();
}

const $ = (id) => document.getElementById(id);

const AYUDA_TIPO = {
  PRODUCTO: "Equipo físico: puede controlar stock y número de serie.",
  SERVICIO:
    "Servicio técnico: solo necesita nombre, categoría, unidad; precio sugerido opcional.",
  COMBO: "Kit o combo: elige componentes, cantidades y un precio propio; sin stock ni serie propios.",
};

function mostrarVistaPrevia(src) {
  const img = $("previewImg");
  const icon = $("previewIcon");

  if (!img || !icon) return;

  if (src) {
    img.src = src;
    img.style.display = "block";
    icon.style.display = "none";
  } else {
    img.src = "";
    img.style.display = "none";
    icon.style.display = "block";
    const tipo = $("tipo")?.value || "PRODUCTO";
    icon.className = "bi fs-3 text-secondary " +
      (tipo === "SERVICIO" ? "bi-tools" : tipo === "COMBO" ? "bi-box-seam" : "bi-box");
  }
}

function limpiarPrevisualizacionesGaleria() {
  const contenedor = $("imagenesAdicionalesPreview");
  if (!contenedor) return;
  contenedor.querySelectorAll("img[data-object-url]").forEach((img) => {
    URL.revokeObjectURL(img.src);
  });
  contenedor.replaceChildren();
}

function mostrarPrevisualizacionesGaleria(files) {
  const contenedor = $("imagenesAdicionalesPreview");
  if (!contenedor) return;
  limpiarPrevisualizacionesGaleria();
  Array.from(files || []).forEach((file, indice) => {
    const item = document.createElement("div");
    item.className = "producto-galeria-item";
    const img = document.createElement("img");
    img.src = URL.createObjectURL(file);
    img.dataset.objectUrl = "true";
    img.alt = "Vista previa: " + file.name;
    const nombre = document.createElement("small");
    nombre.className = "d-block text-truncate mt-1";
    nombre.textContent = file.name;
    const quitar = document.createElement("button");
    quitar.type = "button";
    quitar.className = "producto-galeria-quitar";
    quitar.textContent = "×";
    quitar.title = "Quitar esta foto";
    quitar.setAttribute("aria-label", "Quitar foto " + file.name);
    quitar.addEventListener("click", () => {
      archivosGaleriaSeleccionados = quitarArchivoGaleria(
        archivosGaleriaSeleccionados,
        indice,
      );
      sincronizarArchivosGaleria();
    });
    item.append(quitar, img, nombre);
    contenedor.appendChild(item);
  });
}

function sincronizarArchivosGaleria() {
  const input = $("imagenesAdicionales");
  const transferencia = new DataTransfer();
  archivosGaleriaSeleccionados.forEach((file) => transferencia.items.add(file));
  input.files = transferencia.files;
  mostrarPrevisualizacionesGaleria(archivosGaleriaSeleccionados);
}

function agregarImagenesGaleria(files) {
  const contenedor = $("imagenesAdicionalesExistentes");
  const existentes = contenedor
    ? Array.from(contenedor.children).filter((item) =>
        !item.querySelector('input[name="imagenes_a_eliminar[]"]:checked'),
      ).length
    : 0;
  const limite = Math.max(0, 6 - existentes);
  const combinados = combinarArchivosGaleria(
    archivosGaleriaSeleccionados,
    files,
    limite,
  );

  if (combinados) {
    archivosGaleriaSeleccionados = combinados;
  } else {
    void window.AppDialogs.alert(
      "La galería admite hasta 6 fotos adicionales. Marca una foto existente para quitarla o selecciona menos fotos.",
    );
  }

  sincronizarArchivosGaleria();
}

function limpiarSeleccionGaleria() {
  archivosGaleriaSeleccionados = [];
  const input = $("imagenesAdicionales");
  if (input) input.value = "";
  limpiarPrevisualizacionesGaleria();
}

function mostrarImagenesExistentes(imagenes, eliminadas = []) {
  const contenedor = $("imagenesAdicionalesExistentes");
  if (!contenedor) return;
  contenedor.replaceChildren();
  const idsEliminados = new Set((Array.isArray(eliminadas) ? eliminadas : [eliminadas]).map(String));
  (Array.isArray(imagenes) ? imagenes : []).forEach((imagen) => {
    if (!imagen || !imagen.idproducto_imagen || !imagen.imagen) return;
    const item = document.createElement("div");
    item.className = "producto-galeria-item";
    const img = document.createElement("img");
    img.src = BASE_URL.replace(/\/?$/, "/") + "uploads/productos/" + encodeURIComponent(imagen.imagen);
    img.alt = "Foto adicional del producto";
    const label = document.createElement("label");
    const checkbox = document.createElement("input");
    checkbox.type = "checkbox";
    checkbox.name = "imagenes_a_eliminar[]";
    checkbox.value = String(imagen.idproducto_imagen);
    checkbox.checked = idsEliminados.has(checkbox.value);
    const texto = document.createElement("span");
    texto.textContent = "Quitar esta foto";
    label.append(checkbox, texto);
    item.append(img, label);
    contenedor.appendChild(item);
  });
}

function agregarFilaEspecificacion(nombre = "", valor = "") {
  const lista = $("listaEspecificaciones");
  if (!lista || lista.children.length >= 20) return;
  const fila = document.createElement("div");
  fila.className = "producto-especificacion-row";

  const campoNombre = document.createElement("input");
  campoNombre.type = "text";
  campoNombre.name = "especificacion_nombre[]";
  campoNombre.className = "form-control";
  campoNombre.maxLength = 80;
  campoNombre.placeholder = "Característica";
  campoNombre.value = nombre;
  campoNombre.setAttribute("aria-label", "Nombre de la característica");

  const campoValor = document.createElement("input");
  campoValor.type = "text";
  campoValor.name = "especificacion_valor[]";
  campoValor.className = "form-control";
  campoValor.maxLength = 500;
  campoValor.placeholder = "Valor (por ejemplo, doble banda 2.4 y 5 GHz)";
  campoValor.value = valor;
  campoValor.setAttribute("aria-label", "Valor de la característica");

  const quitar = document.createElement("button");
  quitar.type = "button";
  quitar.className = "btn btn-outline-danger";
  quitar.textContent = "Quitar";
  quitar.setAttribute("aria-label", "Quitar característica");
  quitar.addEventListener("click", () => {
    fila.remove();
    actualizarBotonEspecificacion();
  });

  fila.append(campoNombre, campoValor, quitar);
  lista.appendChild(fila);
  actualizarBotonEspecificacion();
}

function actualizarBotonEspecificacion() {
  const lista = $("listaEspecificaciones");
  const boton = $("agregarEspecificacion");
  if (lista && boton) boton.disabled = lista.children.length >= 20;
}

function mostrarEspecificaciones(datos, valoresPrevios) {
  const lista = $("listaEspecificaciones");
  if (!lista) return;
  lista.replaceChildren();
  if (Array.isArray(datos)) {
    datos.forEach((dato) => agregarFilaEspecificacion(dato.nombre || "", dato.valor || ""));
  } else if (Array.isArray(valoresPrevios?.nombres) && Array.isArray(valoresPrevios?.valores)) {
    valoresPrevios.nombres.forEach((nombre, indice) => agregarFilaEspecificacion(nombre || "", valoresPrevios.valores[indice] || ""));
  }
  if (!lista.children.length) agregarFilaEspecificacion();
  actualizarBotonEspecificacion();
}

function previsualizarImagen(event) {
  const input = event.target;

  if (input.files && input.files[0]) {
    const reader = new FileReader();

    reader.onload = (e) => {
      mostrarVistaPrevia(e.target.result);
    };

    reader.readAsDataURL(input.files[0]);
  } else {
    mostrarVistaPrevia(null);
  }
}

function asegurarOpcion(select, valor, texto) {
  if (!select || !valor) return;

  const existe = [...select.options].some((opcion) => opcion.value == valor);

  if (!existe) {
    select.add(
      new Option((texto || "Registro #" + valor) + " (inactiva)", valor),
    );
  }
}

function asignarValor(id, valor) {
  const campo = $(id);

  if (campo) {
    campo.value = valor ?? "";
  }
}

function asignarCheckbox(id, valor) {
  const campo = $(id);

  if (campo) {
    campo.checked = String(valor) === "1";
  }
}

function aplicarTipo(reiniciar = true) {
  const tipo = $("tipo")?.value || "PRODUCTO";

  document.querySelectorAll("[data-oculto-en]").forEach((el) => {
    const ocultar = el.dataset.ocultoEn.split(",").includes(tipo);

    el.classList.toggle("d-none", ocultar);

    el.querySelectorAll("input, select").forEach((campo) => {
      campo.disabled = ocultar;

      if (!ocultar || !reiniciar) return;

      if (campo.type === "checkbox") {
        campo.checked = false;
      } else if (campo.type !== "file") {
        campo.value = "";
      }
    });
  });

  if (tipo === "SERVICIO" || tipo === "COMBO") {
    mostrarVistaPrevia(null);
  }

  if (tipo === "PRODUCTO" && reiniciar && $("controlastock")) {
    $("controlastock").checked = true;
  }

  if (tipo === "SERVICIO" && reiniciar && !$("idunidad")?.value) {
    const opcion = [...$("idunidad").options].find((o) =>
      /servicio/i.test(o.text),
    );

    if (opcion) {
      $("idunidad").value = opcion.value;
    }
  }

  $("panelComponentesCombo")?.classList.toggle("d-none", tipo !== "COMBO");
  if ($("tipoAyuda")) {
    $("tipoAyuda").textContent = AYUDA_TIPO[tipo] || "";
  }
}

function actualizarCampoSerie() {
  const contenedor = $("contenedorSerieInicial");
  const campo = $("serieinicial");
  const visible =
    $("tipo")?.value === "PRODUCTO" && $("controlaserie")?.checked;
  if (contenedor) contenedor.classList.toggle("d-none", !visible);
  if (campo) {
    campo.disabled = !visible;
    if (!visible) campo.value = "";
  }
}

function limpiarFormulario() {
  const modal = $("modalProducto");
  const formulario = modal?.querySelector("form");

  if (formulario) {
    formulario.reset();
  }

  if ($("modalTitulo")) {
    $("modalTitulo").textContent = "Nuevo Producto";
  }

  asignarValor("idproducto", "");
  asignarValor("tipo", "PRODUCTO");
  asignarValor("idcategoria", "");
  asignarValor("idmarca", "");
  asignarValor("nombre", "");
  asignarValor("descripcion", "");
  asignarValor("modelo", "");
  asignarValor("codigobarras", "");
  asignarValor("idunidad", "");
  asignarValor("preciocosto", "0");
  asignarValor("monedacosto", "USD");
  asignarValor("precioventa", "");
  asignarValor("garantiameses", "0");
  asignarValor("estado", "1");

  asignarCheckbox("controlastock", 1);
  asignarCheckbox("controlaserie", 0);

  if ($("imagen")) {
    $("imagen").value = "";
  }

  if ($("divEstado")) {
    $("divEstado").style.display = "none";
  }

  mostrarVistaPrevia(null);
  limpiarSeleccionGaleria();
  mostrarImagenesExistentes([]);
  mostrarEspecificaciones([]);
  aplicarTipo(true);
  actualizarCampoSerie();
}

function cargarFormulario(d) {
  if (!d || typeof d !== "object") {
    console.error("Datos del producto no válidos.");
    return;
  }

  const esEdicion = Boolean(d.idproducto);

  if ($("modalTitulo")) {
    $("modalTitulo").textContent = esEdicion
      ? "Editar Producto"
      : "Nuevo Producto";
  }

  asignarValor("idproducto", d.idproducto || "");
  asignarValor("tipo", d.tipo || "PRODUCTO");

  asegurarOpcion($("idcategoria"), d.idcategoria, d.categoria);
  asegurarOpcion($("idmarca"), d.idmarca, d.marca);

  asignarValor("idcategoria", d.idcategoria || "");
  asignarValor("idmarca", d.idmarca || "");

  asignarValor("nombre", d.nombre || "");
  asignarValor("descripcion", d.descripcion || "");
  asignarValor("modelo", d.modelo || "");
  asignarValor("codigobarras", d.codigobarras || "");
  asignarValor("idunidad", d.idunidad || "");

  asignarValor("preciocosto", d.preciocosto ?? "0");
  asignarValor("monedacosto", d.monedacosto || "USD");
  asignarValor("precioventa", d.precioventa ?? "");
  asignarValor("garantiameses", d.garantiameses ?? "0");

  if ($("imagen")) {
    $("imagen").value = "";
  }
  limpiarSeleccionGaleria();

  aplicarTipo(false);
  cargarComponentesCombo(d.idproducto);

  asignarCheckbox("controlastock", d.controlastock);
  asignarCheckbox("controlaserie", d.controlaserie);
  asignarValor("serieinicial", d.serieinicial || "");
  actualizarCampoSerie();

  if (d.tipo === "SERVICIO") {
    asignarValor("idmarca", "");
  }

  if ($("divEstado")) {
    $("divEstado").style.display = esEdicion ? "block" : "none";
  }

  asignarValor("estado", d.estado ?? "1");

  const rutaImagen = d.imagen
    ? BASE_URL.replace(/\/?$/, "/") +
      "uploads/productos/" +
      encodeURIComponent(d.imagen)
    : null;

  mostrarVistaPrevia(rutaImagen);
  mostrarImagenesExistentes(d.imagenes_adicionales || [], d.imagenes_a_eliminar || []);
  mostrarEspecificaciones(
    Array.isArray(d.especificacion_nombre)
      ? null
      : d.especificaciones || [],
    {
      nombres: d.especificacion_nombre,
      valores: d.especificacion_valor,
    },
  );
}

function abrirModalProducto() {
  const modal = $("modalProducto");

  if (!modal) {
    console.error("No se encontró el modal de productos.");
    return;
  }

  bootstrap.Modal.getOrCreateInstance(modal).show();
}

function editarProducto(producto) {
  try {
    cargarFormulario(producto);
    abrirModalProducto();
  } catch (error) {
    console.error("Error al abrir la edición:", error);
  }
}

document.addEventListener("DOMContentLoaded", function () {
  const viewContainer = $("viewProductos");

  if (!viewContainer) return;

  const tbody = $("tbodyProductos");
  const panelEscaner = $("panelEscanerCodigoProducto");
  const estadoEscaner = $("estadoEscanerCodigoProducto");
  let lectorCodigo = null;

  async function detenerEscanerCodigo(ocultar = true) {
    const lector = lectorCodigo;
    lectorCodigo = null;

    if (lector) {
      try {
        if (lector.isScanning) await lector.stop();
        lector.clear();
      } catch (error) {
        console.warn("No se pudo detener el lector de código:", error);
      }
    }

    if (ocultar) panelEscaner?.classList.add("d-none");
  }

  async function iniciarEscanerCodigo() {
    const campoCodigo = $("codigobarras");

    if (!window.Html5Qrcode || !panelEscaner || !estadoEscaner) {
      await window.AppDialogs.alert("El lector no está disponible. Comprueba tu conexión e inténtalo nuevamente.");
      return;
    }
    if (!window.isSecureContext) {
      await window.AppDialogs.alert("Abre DELAFIBER mediante HTTPS para utilizar la cámara.");
      return;
    }

    await detenerEscanerCodigo(false);
    panelEscaner.classList.remove("d-none");
    estadoEscaner.textContent = "Solicitando permiso para utilizar la cámara...";

    try {
      const lector = new Html5Qrcode("lectorCodigoProducto", {
        verbose: false,
      });
      lectorCodigo = lector;

      const alLeer = (texto) => {
        if (lectorCodigo !== lector) return;
        const codigo = texto.trim();

        if (!codigo || codigo.length > campoCodigo.maxLength) {
          estadoEscaner.textContent =
            "El código leído supera los 13 caracteres permitidos.";
          return;
        }

        campoCodigo.value = codigo;
        campoCodigo.dispatchEvent(new Event("input", { bubbles: true }));
        void detenerEscanerCodigo();
        campoCodigo.focus();
      };
      const config = { fps: 15 };

      try {
        await lector.start(
          { facingMode: "environment" },
          config,
          alLeer,
          () => {},
        );
      } catch {
        const camaras = await Html5Qrcode.getCameras();
        if (!camaras?.length) throw new Error("No se encontraron cámaras.");
        await lector.start(camaras[0].id, config, alLeer, () => {});
      }

      estadoEscaner.textContent = "Apunta al código de barras del producto.";
    } catch (error) {
      estadoEscaner.textContent =
        "No se pudo iniciar la cámara. Comprueba los permisos y la conexión HTTPS.";
      await detenerEscanerCodigo(false);
      console.error("Error al iniciar el lector de producto:", error);
    }
  }

  $("btnEscanearCodigoProducto")?.addEventListener("click", () => {
    void iniciarEscanerCodigo();
  });
  $("btnCerrarEscanerCodigoProducto")?.addEventListener("click", () => {
    void detenerEscanerCodigo();
  });
  $("modalProducto")?.addEventListener("hidden.bs.modal", () => {
    void detenerEscanerCodigo();
  });
  window.addEventListener("pagehide", () => {
    void detenerEscanerCodigo();
  });

  $("btnAgregarComponente")?.addEventListener("click", () => {
    const idproducto = Number($("comboProducto")?.value || 0);
    const cantidad = Number($("comboCantidad")?.value || 0);

    if (!Number.isInteger(idproducto) || idproducto <= 0) {
      void window.AppDialogs.alert("Selecciona un producto o servicio.");
      return;
    }
    if (!Number.isFinite(cantidad) || cantidad <= 0) {
      void window.AppDialogs.alert("Ingresa una cantidad mayor que cero.");
      return;
    }
    const existente = componentesCombo.find(item => item.idproducto === idproducto);
    if (existente) {
      existente.cantidad = String(Number(existente.cantidad) + cantidad);
    } else {
      componentesCombo.push({ idproducto, cantidad: String(cantidad) });
    }
    actualizarComponentesCombo();
    $("comboProducto").value = "";
    $("comboCantidad").value = "1";
  });


  $("tipo")?.addEventListener("change", () => {
    aplicarTipo(true);
    if ($("tipo").value !== "PRODUCTO") void detenerEscanerCodigo();
  });

  aplicarTipo(true);
  actualizarCampoSerie();
  $("controlaserie")?.addEventListener("change", actualizarCampoSerie);
  $("tipo")?.addEventListener("change", actualizarCampoSerie);
  $("imagenesAdicionales")?.addEventListener("change", (event) => {
    agregarImagenesGaleria(event.target.files);
  });
  $("agregarEspecificacion")?.addEventListener("click", () => {
    agregarFilaEspecificacion();
  });

  if (typeof FORM_PREVIO !== "undefined" && FORM_PREVIO) {
    cargarFormulario(FORM_PREVIO);
    if (FORM_PREVIO.tipo === "COMBO" && FORM_PREVIO.componentes_combo) {
      try { cargarComponentesCombo(null, JSON.parse(FORM_PREVIO.componentes_combo)); } catch (e) { console.error(e); }
    }
    abrirModalProducto();
  }

  if (tbody) {
    tbody.addEventListener("click", function (event) {
      const boton = event.target.closest(".btn-editar-producto");

      if (!boton || !tbody.contains(boton)) return;

      try {
        const producto = JSON.parse(boton.dataset.producto);

        editarProducto(producto);
      } catch (error) {
        console.error("No se pudieron cargar los datos del producto:", error);
      }
    });
  }

  const urlBuscar = viewContainer.getAttribute("data-url-buscar");

  let temporizador = null;
  let ultimaPeticion = 0;
  let paginaActual = 1;
  let porPagina = 10;
  const contenedorPaginacion = $("paginacionProductos");

  function buscar() {
    if (!tbody || !urlBuscar) return;

    const params = new URLSearchParams({
      q: $("inputBuscarTablaProductos")?.value.trim() || "",
      categoria: $("filtroCategoria")?.value || "",
      tipo: $("filtroTipo")?.value || "",
      estado: $("filtroEstado")?.value || "",
      pagina: String(paginaActual),
      por_pagina: String(porPagina),
    });

    const numero = ++ultimaPeticion;

    fetch(urlBuscar + "?" + params.toString(), {
      headers: {
        "X-Requested-With": "XMLHttpRequest",
      },
    })
      .then((res) => {
        if (!res.ok) {
          throw new Error("HTTP " + res.status);
        }

        return res.json();
      })
      .then((datos) => {
        if (numero === ultimaPeticion) {
          tbody.innerHTML = datos.filas;
          if (contenedorPaginacion) contenedorPaginacion.innerHTML = datos.paginacion;
          paginaActual = datos.pagina;
        }
      })
      .catch((error) => {
        console.error("Error al buscar productos:", error);
      });
  }

  $("inputBuscarTablaProductos")?.addEventListener("input", () => {
    clearTimeout(temporizador);
    paginaActual = 1;
    temporizador = setTimeout(buscar, 300);
  });

  ["filtroCategoria", "filtroTipo", "filtroEstado"].forEach((id) => {
    $(id)?.addEventListener("change", () => {
      clearTimeout(temporizador);
      paginaActual = 1;
      buscar();
    });
  });

  contenedorPaginacion?.addEventListener("click", (event) => {
    const boton = event.target.closest("button[data-pagina]");
    if (!boton || boton.disabled) return;
    const nuevaPagina = Number(boton.dataset.pagina);
    if (!Number.isInteger(nuevaPagina) || nuevaPagina < 1) return;
    clearTimeout(temporizador);
    paginaActual = nuevaPagina;
    buscar();
  });

  contenedorPaginacion?.addEventListener("change", (event) => {
    if (event.target.id !== "porPaginaProductos") return;
    porPagina = Number(event.target.value) || 10;
    paginaActual = 1;
    clearTimeout(temporizador);
    buscar();
  });
});
