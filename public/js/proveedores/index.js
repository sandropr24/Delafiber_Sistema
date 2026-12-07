const URL_CONSULTAR_RUC = `${window.location.origin}/admin/proveedores/consultar-ruc/`;

function abrirModalNuevo() {
  document.getElementById("idproveedor").value = "";
  document.getElementById("ruc").value = "";
  document.getElementById("razonsocial").value = "";
  document.getElementById("nombrecomercial").value = "";
  document.getElementById("telefono").value = "";
  document.getElementById("email").value = "";
  document.getElementById("direccion").value = "";

  document.getElementById("tituloModal").innerHTML = '<i class="bi bi-truck text-primary"></i> Nuevo Proveedor';

  const modalElement = document.getElementById("modalProveedor");
  const myModal = bootstrap.Modal.getOrCreateInstance(modalElement);
  myModal.show();
}

function editarProveedor(prov) {
  document.getElementById("idproveedor").value = prov.idproveedor;
  document.getElementById("ruc").value = prov.ruc;
  document.getElementById("razonsocial").value = prov.razonsocial;
  document.getElementById("nombrecomercial").value = prov.nombrecomercial || "";
  document.getElementById("telefono").value = prov.telefono || "";
  document.getElementById("email").value = prov.email || "";
  document.getElementById("direccion").value = prov.direccion || "";

  document.getElementById("tituloModal").innerHTML = '<i class="bi bi-truck text-primary"></i> Editar Proveedor';

  const modalElement = document.getElementById("modalProveedor");
  const myModal = bootstrap.Modal.getOrCreateInstance(modalElement);
  myModal.show();
}

document.addEventListener("DOMContentLoaded", function () {
  const inputRuc = document.getElementById("ruc");
  if (!inputRuc) return;

  inputRuc.addEventListener("input", function () {
    this.value = this.value.replace(/[^0-9]/g, "");
    const ruc = this.value;

    if (ruc.length === 11) {
      const inputRazon = document.getElementById("razonsocial");
      const inputComercial = document.getElementById("nombrecomercial");
      const inputTelefono = document.getElementById("telefono");
      const inputDireccion = document.getElementById("direccion");

      inputRazon.value = "Consultando SUNAT...";
      inputRazon.readOnly = true;

      fetch(`${URL_CONSULTAR_RUC}${ruc}`, {
        headers: {
          "X-Requested-With": "XMLHttpRequest",
        },
      })
        .then((response) => response.json())
        .then((data) => {
          inputRazon.readOnly = false;
          if (data.success) {
            inputRazon.value = data.razonsocial || "";
            inputComercial.value = data.nombrecomercial || "";
            inputTelefono.value = data.telefono || "";
            inputDireccion.value = data.direccion || "";
          } else {
            inputRazon.value = "";
            void window.AppDialogs.alert(data.message || "No se encontraron datos para este RUC.");
          }
        })
        .catch(() => {
          inputRazon.readOnly = false;
          inputRazon.value = "";
          void window.AppDialogs.alert("Error de conexión al consultar el RUC.");
        });
    }
  });
});
