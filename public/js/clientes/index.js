function adaptarCamposDoc() {
  const tipo = document.getElementById("tipodoc").value;
  const juridica = tipo === "RUC";
  const consultable = tipo === "DNI" || tipo === "RUC";

  document.getElementById("contenedorNombres").hidden = juridica;
  document.getElementById("contenedorApellidos").hidden = juridica;
  document.getElementById("contenedorRazonSocial").hidden = !juridica;

  for (const id of ["nombres", "apellidos"]) {
    const campo = document.getElementById(id);
    campo.disabled = juridica;
    campo.required = !juridica;
  }
  const razonSocial = document.getElementById("razonsocial");
  razonSocial.disabled = !juridica;
  razonSocial.required = juridica;

  const documento = document.getElementById("numerodoc");
  const longitud = tipo === "DNI" ? 8 : juridica ? 11 : null;
  const maxLength = longitud ?? 20;
  const minLength = longitud ?? 5;
  if (maxLength > documento.maxLength) {
    documento.maxLength = maxLength;
    documento.minLength = minLength;
  } else {
    documento.minLength = minLength;
    documento.maxLength = maxLength;
  }
  documento.pattern = longitud ? `[0-9]{${longitud}}` : "[A-Za-z0-9]{5,20}";
  documento.inputMode = longitud ? "numeric" : "text";
  documento.title = longitud ? `Ingrese exactamente ${longitud} dígitos para ${tipo}.` : "Ingrese entre 5 y 20 caracteres alfanuméricos.";

  const btnConsultar = document.getElementById("btnConsultarDoc");
  if (btnConsultar) {
    btnConsultar.hidden = !consultable;
  }
  limpiarEstadoConsulta();
}

function limpiarEstadoConsulta() {
  const estado = document.getElementById("estadoConsultaDoc");
  if (estado) {
    estado.textContent = "";
    estado.className = "text-muted d-block mt-1";
  }
}

async function consultarDocumentoCliente() {
  const tipo = document.getElementById("tipodoc").value;
  const numero = document.getElementById("numerodoc").value.trim();
  const estado = document.getElementById("estadoConsultaDoc");
  const btn = document.getElementById("btnConsultarDoc");

  if (tipo !== "DNI" && tipo !== "RUC") return;

  if ((tipo === "DNI" && numero.length !== 8) || (tipo === "RUC" && numero.length !== 11)) {
    if (estado) {
      estado.className = "text-danger d-block mt-1";
      estado.textContent = tipo === "DNI" ? "Ingrese 8 dígitos para consultar DNI." : "Ingrese 11 dígitos para consultar RUC.";
    }
    return;
  }

  const baseUrl = document.getElementById("clienteConfig")?.dataset.baseUrl || "/";
  if (btn) btn.disabled = true;
  if (estado) {
    estado.className = "text-primary d-block mt-1";
    estado.textContent = `Consultando ${tipo}...`;
  }

  try {
    const res = await fetch(`${baseUrl}admin/clientes/consultar-documento/${tipo}/${numero}`);
    const data = await res.json();

    if (!data.success) {
      if (estado) {
        estado.className = "text-danger d-block mt-1";
        estado.textContent = data.message || "No se encontraron datos.";
      }
      return;
    }

    if (tipo === "DNI") {
      document.getElementById("nombres").value = data.nombres || "";
      document.getElementById("apellidos").value = data.apellidos || "";
    } else {
      document.getElementById("razonsocial").value = data.razonsocial || "";
      if (data.telefono) document.getElementById("telefono").value = data.telefono;
      if (data.direccion) document.getElementById("direccion").value = data.direccion;
    }

    if (estado) {
      estado.className = "text-success d-block mt-1";
      estado.textContent = "Datos completados correctamente.";
    }
  } catch (error) {
    if (estado) {
      estado.className = "text-danger d-block mt-1";
      estado.textContent = "Error de conexión al consultar el documento.";
    }
  } finally {
    if (btn) btn.disabled = false;
  }
}

function limpiarFormulario() {
  document.getElementById("modalTitulo").textContent = "Nuevo Cliente";
  for (const id of ["idpersona", "numerodoc", "nombres", "apellidos", "razonsocial", "telefono", "email", "direccion"]) {
    document.getElementById(id).value = "";
  }
  document.getElementById("tipodoc").value = "DNI";
  adaptarCamposDoc();
}

function editarCliente(cliente) {
  limpiarFormulario();
  document.getElementById("modalTitulo").textContent = cliente.idpersona ? "Editar Cliente" : "Nuevo Cliente";
  for (const id of ["idpersona", "numerodoc", "nombres", "apellidos", "telefono", "email", "direccion"]) {
    document.getElementById(id).value = cliente[id] ?? "";
  }
  document.getElementById("tipodoc").value = cliente.tipodoc || "DNI";
  document.getElementById("razonsocial").value =
    cliente.razonsocial || (cliente.tipodoc === "RUC" ? `${cliente.nombres || ""} ${cliente.apellidos || ""}`.trim() : "");
  adaptarCamposDoc();
  bootstrap.Modal.getOrCreateInstance(document.getElementById("modalCliente")).show();
}

document.getElementById("numerodoc")?.addEventListener("input", function () {
  const tipo = document.getElementById("tipodoc").value;
  const valor = this.value.trim();

  if ((tipo === "DNI" && valor.length === 8) || (tipo === "RUC" && valor.length === 11)) {
    consultarDocumentoCliente();
  } else {
    limpiarEstadoConsulta();
  }
});

const formularioCliente = JSON.parse(document.getElementById("clienteConfig").dataset.form);
if (Object.keys(formularioCliente).length) {
  editarCliente(formularioCliente);
} else {
  adaptarCamposDoc();
}
