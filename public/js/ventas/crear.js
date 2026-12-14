import { $, $$, leer, money, alertar } from "./modules/utils.js";
import {
  inicializarInventario,
  mostrarDisponibilidad,
  validarDetalleVenta,
} from "./modules/inventario.js";
import {
  inicializarCarrito,
  filas,
  descuentoVenta,
  totalizar,
} from "./modules/carrito.js";
import { inicializarPagos, actualizarConfirmacion, sincronizarCaja } from "./modules/pagos.js";
import {
  inicializarClienteBorrador,
  restaurarBorrador,
  guardarBorrador,
} from "./modules/cliente-borrador.js";

function iniciarVenta() {
  const combosRaw = leer("combos", []);
  const combos = Array.isArray(combosRaw)
    ? combosRaw.reduce((acc, componente) => {
        (acc[String(componente.idcombo)] ||= []).push(componente);
        return acc;
      }, {})
    : combosRaw || {};
  const estado = {
    stock: leer("stock"),
    series: leer("series"),
    combos,
    activo: null,
    local: $("selectLocal"),
    carrito: $("carritoBody"),
    buscador: $("buscarArticulo"),
    selectores: [$("selectProducto"), $("selectServicio"), $("selectCombo")],
  };
  inicializarInventario(estado, filas);
  inicializarCarrito(estado);
  inicializarPagos({ filas, descuentoVenta });
  inicializarClienteBorrador(estado);
  restaurarBorrador().catch(error => console.error("Error al restaurar venta", error));
  sincronizarCaja();
  mostrarDisponibilidad();
  totalizar();
  function actualizarResumenVenta() {
    const cliente = $("selectCliente");
    const resumenCliente = $("resumenClienteVenta");
    if (resumenCliente && cliente) {
      resumenCliente.textContent = cliente.value
        ? cliente.selectedOptions[0]?.textContent.trim().replace(/\s+/g, " ") || "Sin seleccionar"
        : "Sin seleccionar";
    }
    const resumenLocal = $("resumenLocalVenta");
    if (resumenLocal) {
      resumenLocal.textContent =
        estado.local?.selectedOptions[0]?.textContent.trim() || "Sin seleccionar";
    }
    const resumenEntrega = $("resumenEntregaVenta");
    if (resumenEntrega) {
      resumenEntrega.textContent = {
        DOMICILIO: "Entrega a domicilio",
        RECOJO_TIENDA: "Recojo en tienda",
      }[$("tipoentrega")?.value] || "Por confirmar";
    }
  }
  $("formVenta").addEventListener("change", actualizarResumenVenta);
  actualizarResumenVenta();
  document.addEventListener("keydown", (event) => {
    if (
      event.repeat ||
      event.ctrlKey ||
      event.altKey ||
      event.metaKey ||
      document.querySelector(".modal.show, .swal2-container")
    )
      return;
    if (!["F2", "F4", "F9"].includes(event.key)) return;
    event.preventDefault();
    if (event.key === "F2") estado.buscador.focus();
    if (event.key === "F4") $("buscarClienteVenta").focus();
    if (event.key === "F9") {
      actualizarConfirmacion();
      if (!$("btnConfirmarVenta").disabled)
        $("formVenta").requestSubmit($("btnConfirmarVenta"));
    }
  });
  let enviando = false;
  window.addEventListener("pageshow", () => {
    enviando = false;
    $("btnConfirmarVenta").dataset.sending = "0";
    totalizar();
  });
  $("formVenta")?.addEventListener("submit", (event) => {
    if (enviando || $("btnGuardarClienteExpress")?.disabled) {
      event.preventDefault();
      return;
    }
    $("mensajeVenta").classList.add("d-none");
    if (!validarDetalleVenta(event)) return;
    if (!$("selectCliente")?.value || $("selectCliente").value === "false") {
      event.preventDefault();
      return alertar("Cliente requerido", "Seleccione un cliente válido.");
    }
    const validacionDescuento = descuentoVenta();
    if (validacionDescuento.error) {
      event.preventDefault();
      return alertar("Descuento inválido", validacionDescuento.error);
    }
    const total = Number($("inputTotal").value || 0);
    const pagado = $$(".input-monto-pago").reduce(
      (sum, input) => sum + Number(input.value || 0),
      0,
    );
    if (total <= 0) {
      event.preventDefault();
      return alertar("Carrito vacío", "Debe agregar al menos un artículo.");
    }
    if ($("tipoentrega")?.value === "DOMICILIO") {
      if (!$("direccion_entrega")?.value.trim()) {
        event.preventDefault();
        return alertar(
          "Dirección requerida",
          "Ingrese la dirección de entrega.",
        );
      }
      if (!$("telefono_entrega")?.value.trim()) {
        event.preventDefault();
        return alertar(
          "Teléfono requerido",
          "Ingrese el teléfono de contacto.",
        );
      }
    }
    const formaPago = $("formaPago")?.value || "CONTADO";
    const contraentrega = $("cobroContraentrega")?.checked && $("tipoentrega")?.value === "DOMICILIO";
    const totalCentimos = Math.round(total * 100);
    const pagadoCentimos = Math.round(pagado * 100);
    const pagoValido = formaPago === "CONTADO"
      ? pagadoCentimos === totalCentimos
      : formaPago === "CUOTAS"
        ? pagadoCentimos < totalCentimos
        : pagadoCentimos < totalCentimos && (pagadoCentimos > 0 || contraentrega);
    if (!pagoValido) {
      event.preventDefault();
      return alertar(
        "Pago incorrecto",
        formaPago === "CONTADO"
          ? `Los pagos (${money(pagado)}) deben coincidir con el total (${money(total)}).`
          : formaPago === "CUOTAS"
            ? "El pago inicial debe ser menor al total y el saldo debe quedar distribuido en cuotas."
            : "Registra un adelanto menor al total o marca el cobro contraentrega a domicilio.",
        "error",
      );
    }
    for (const input of $$(".pago-recibido")) {
      if (
        Number(input.value) <
        Number(input.closest("tr").querySelector(".input-monto-pago").value)
      ) {
        event.preventDefault();
        return alertar(
          "Efectivo insuficiente",
          "El recibido debe cubrir el monto aplicado.",
        );
      }
    }
    guardarBorrador();
    enviando = true;
    $("btnConfirmarVenta").dataset.sending = "1";
    $("btnConfirmarVenta").disabled = true;
    $("textoConfirmarVenta").textContent = "Registrando venta…";
  });
}

if (document.readyState === "loading")
  document.addEventListener("DOMContentLoaded", iniciarVenta, { once: true });
else iniciarVenta();
