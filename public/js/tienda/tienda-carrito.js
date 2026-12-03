document.addEventListener("DOMContentLoaded", () => {
  const checkoutForm = document.querySelector("[data-checkout-form]");
  if (checkoutForm) {
    const tipoDoc = checkoutForm.querySelector("#tipodoc");
    const numeroDoc = checkoutForm.querySelector("#numerodoc");
    const ayudaDoc = checkoutForm.querySelector("[data-document-hint], #documento-ayuda");
    const direccion = checkoutForm.querySelector("#direccion");
    const modalidades = Array.from(checkoutForm.querySelectorAll('input[name="modalidad"]'));
    const botonEnviar = checkoutForm.querySelector('button[type="submit"]');
    const textoOriginalBoton = botonEnviar ? botonEnviar.textContent : "";

    const reglasDocumento = {
      RUC: {
        min: 11,
        max: 11,
        pattern: "[0-9]{11}",
        inputmode: "numeric",
        ayuda: "Ingresa los 11 dígitos de tu RUC.",
      },
      CE: {
        min: 5,
        max: 20,
        pattern: "[A-Za-z0-9-]{5,20}",
        inputmode: "text",
        ayuda: "Usa de 5 a 20 letras, números o guiones.",
      },
      PASAPORTE: {
        min: 5,
        max: 20,
        pattern: "[A-Za-z0-9-]{5,20}",
        inputmode: "text",
        ayuda: "Usa de 5 a 20 letras, números o guiones.",
      },
      DNI: {
        min: 8,
        max: 8,
        pattern: "[0-9]{8}",
        inputmode: "numeric",
        ayuda: "Ingresa los 8 dígitos de tu DNI.",
      },
    };

    const sincronizarDocumento = () => {
      if (!tipoDoc || !numeroDoc) return;
      const regla = reglasDocumento[tipoDoc.value] || reglasDocumento.DNI;
      numeroDoc.minLength = regla.min;
      numeroDoc.maxLength = regla.max;
      numeroDoc.pattern = regla.pattern;
      numeroDoc.inputMode = regla.inputmode;
      if (ayudaDoc) ayudaDoc.textContent = regla.ayuda;
    };

    const sincronizarModalidad = () => {
      if (!direccion) return;
      const seleccionada = modalidades.find((radio) => radio.checked);
      const esDomicilio = seleccionada?.value === "DOMICILIO";
      direccion.required = esDomicilio;
      if (esDomicilio) {
        direccion.setAttribute("minlength", "8");
      } else {
        direccion.removeAttribute("minlength");
      }
    };

    tipoDoc?.addEventListener("change", sincronizarDocumento);
    modalidades.forEach((radio) => radio.addEventListener("change", sincronizarModalidad));
    sincronizarDocumento();
    sincronizarModalidad();

    let enviandoCheckout = false;
    checkoutForm.addEventListener("submit", (event) => {
      if (enviandoCheckout || !checkoutForm.reportValidity()) {
        event.preventDefault();
        return;
      }
      enviandoCheckout = true;
      checkoutForm.setAttribute("aria-busy", "true");
      if (botonEnviar) {
        botonEnviar.disabled = true;
        botonEnviar.textContent = "Confirmando…";
      }
    });

    window.addEventListener("pageshow", () => {
      enviandoCheckout = false;
      checkoutForm.removeAttribute("aria-busy");
      if (botonEnviar) {
        botonEnviar.disabled = false;
        botonEnviar.textContent = textoOriginalBoton;
      }
    });
  }

  const formularios = Array.from(document.querySelectorAll("[data-cart-add]"));
  const aviso = document.querySelector("[data-cart-feedback]");
  if (!aviso) return;

  const fondo = document.querySelector("[data-cart-backdrop]");
  const disparadores = Array.from(
    document.querySelectorAll("[data-cart-toggle]"),
  );
  const $ = (selector) => aviso.querySelector(selector);
  const elementos = {
    titulo: $("[data-cart-feedback-title]"),
    mensaje: $("[data-cart-announcement]"),
    producto: $("[data-cart-product]"),
    imagen: $("[data-cart-product-image]"),
    nombre: $("[data-cart-product-name]"),
    cantidad: $("[data-cart-product-quantity]"),
    total: $("[data-cart-total]"),
    cerrar: $("[data-cart-dismiss]"),
    continuar: $("[data-cart-continue]"),
    recargar: $("[data-cart-reload]"),
  };
  const moneda = new Intl.NumberFormat("es-PE", {
    style: "currency",
    currency: "PEN",
  });
  let procesando = false;
  let bloqueado = false;
  let ultimoBoton = null;
  let temporizadorCierre = null;

  const abrir = (disparador = null) => {
    window.clearTimeout(temporizadorCierre);
    if (disparador) ultimoBoton = disparador;
    aviso.hidden = false;
    if (fondo) fondo.hidden = false;
    document.body.classList.add("cart-drawer-open");
    disparadores.forEach((elemento) =>
      elemento.setAttribute("aria-expanded", "true"),
    );
    window.requestAnimationFrame(() => {
      aviso.classList.add("is-open");
      fondo?.classList.add("is-open");
      (elementos.cerrar.hidden ? elementos.recargar : elementos.cerrar).focus({
        preventScroll: true,
      });
    });
  };

  const ocultar = () => {
    if (bloqueado) return;
    aviso.classList.remove("is-open");
    fondo?.classList.remove("is-open");
    document.body.classList.remove("cart-drawer-open");
    disparadores.forEach((elemento) =>
      elemento.setAttribute("aria-expanded", "false"),
    );
    temporizadorCierre = window.setTimeout(() => {
      aviso.hidden = true;
      if (fondo) fondo.hidden = true;
      ultimoBoton?.focus({ preventScroll: true });
    }, 250);
  };

  const mostrar = (texto, error = false, requiereRevision = false) => {
    aviso.classList.toggle("is-error", error);
    elementos.titulo.textContent = error
      ? "Revisa tu carrito"
      : "Producto agregado";
    elementos.mensaje.setAttribute("role", error ? "alert" : "status");
    elementos.mensaje.setAttribute("aria-live", error ? "assertive" : "polite");
    elementos.mensaje.textContent = texto;
    elementos.producto.hidden = true;
    elementos.total.hidden = true;
    elementos.cerrar.hidden = requiereRevision;
    elementos.continuar.hidden = requiereRevision;
    elementos.recargar.hidden = !requiereRevision;
    abrir();
  };

  disparadores.forEach((disparador) => {
    disparador.addEventListener("click", (event) => {
      event.preventDefault();
      aviso.classList.contains("is-open") ? ocultar() : abrir(disparador);
    });
  });
  elementos.cerrar.addEventListener("click", ocultar);
  elementos.continuar.addEventListener("click", ocultar);
  fondo?.addEventListener("click", ocultar);
  elementos.recargar.addEventListener("click", () => window.location.reload());

  aviso.addEventListener("keydown", (event) => {
    if (event.key === "Escape" && !bloqueado) {
      event.preventDefault();
      ocultar();
      return;
    }
    if (event.key !== "Tab") return;
    const enfocables = Array.from(
      aviso.querySelectorAll("a[href], button:not([disabled]):not([hidden])"),
    );
    if (!enfocables.length) return;
    const primero = enfocables[0];
    const ultimo = enfocables[enfocables.length - 1];
    if (event.shiftKey && document.activeElement === primero) {
      event.preventDefault();
      ultimo.focus();
    } else if (!event.shiftKey && document.activeElement === ultimo) {
      event.preventDefault();
      primero.focus();
    }
  });

  if (
    !formularios.length ||
    typeof window.fetch !== "function" ||
    typeof window.FormData !== "function"
  )
    return;

  const actualizarCsrf = (csrf) => {
    if (
      !csrf ||
      typeof csrf.name !== "string" ||
      typeof csrf.hash !== "string" ||
      !csrf.hash
    )
      return false;
    const campos = Array.from(
      document.querySelectorAll('input[type="hidden"]'),
    ).filter((campo) => campo.name === csrf.name);
    campos.forEach((campo) => {
      campo.value = csrf.hash;
    });
    return campos.length > 0;
  };

  const datosValidos = (datos) =>
    datos.success === true &&
    Number.isInteger(datos.carrito?.cantidad) &&
    datos.carrito.cantidad >= 1 &&
    typeof datos.carrito.total === "string" &&
    /^\d{1,14}\.\d{2}$/.test(datos.carrito.total) &&
    typeof datos.producto?.nombre === "string" &&
    typeof datos.producto.cantidad_agregada === "string" &&
    /^\d{1,4}\.\d{2}$/.test(datos.producto.cantidad_agregada) &&
    Number(datos.producto.cantidad_agregada) > 0 &&
    (datos.producto.imagen === null ||
      typeof datos.producto.imagen === "string") &&
    typeof datos.producto.unidad === "string" &&
    typeof datos.mensaje === "string";

  formularios.forEach((formulario) => {
    formulario.addEventListener("submit", async (event) => {
      event.preventDefault();
      if (procesando || bloqueado || !formulario.reportValidity()) return;
      procesando = true;
      ultimoBoton =
        event.submitter || formulario.querySelector('button[type="submit"]');
      const devolverFoco = document.activeElement === ultimoBoton;
      const textoBoton = ultimoBoton?.textContent;
      const botones = formularios
        .flatMap((form) =>
          Array.from(form.querySelectorAll('button[type="submit"]')),
        )
        .map((boton) => ({ boton, deshabilitado: boton.disabled }));
      botones.forEach(({ boton }) => {
        boton.disabled = true;
      });
      formulario.setAttribute("aria-busy", "true");
      if (ultimoBoton) ultimoBoton.textContent = "Agregando…";

      try {
        const respuesta = await window.fetch(formulario.action, {
          method: "POST",
          body: new window.FormData(formulario),
          credentials: "same-origin",
          signal:
            typeof window.AbortSignal?.timeout === "function"
              ? window.AbortSignal.timeout(20000)
              : undefined,
          headers: {
            "X-Requested-With": "XMLHttpRequest",
            Accept: "application/json",
          },
        });
        if (respuesta.status === 403) {
          bloqueado = true;
          mostrar(
            "La sesión de esta página venció o cambió en otra pestaña. Recarga la página antes de agregar más productos.",
            true,
            true,
          );
          return;
        }
        if (
          respuesta.redirected ||
          !respuesta.headers.get("content-type")?.includes("application/json")
        ) {
          throw new Error("Respuesta inesperada");
        }

        const datos = await respuesta.json();
        const csrfActualizado = actualizarCsrf(datos.csrf);
        if (
          [422, 429].includes(respuesta.status) &&
          datos.success === false &&
          typeof datos.mensaje === "string" &&
          csrfActualizado
        ) {
          mostrar(datos.mensaje, true);
          return;
        }
        if (!respuesta.ok || !datosValidos(datos) || !csrfActualizado) {
          throw new Error("No se pudo confirmar el carrito");
        }

        document.querySelectorAll("[data-cart-count]").forEach((contador) => {
          contador.textContent = String(datos.carrito.cantidad);
          contador.setAttribute(
            "aria-label",
            `${datos.carrito.cantidad} ${datos.carrito.cantidad === 1 ? "artículo distinto" : "artículos distintos"}`,
          );
        });
        mostrar(datos.mensaje);
        elementos.nombre.textContent = datos.producto.nombre;
        const cantidadAgregada = Number(datos.producto.cantidad_agregada);
        const unidad = datos.producto.unidad.trim().toUpperCase();
        const cantidadMostrada = ["M", "METRO", "METROS"].includes(unidad)
          ? cantidadAgregada.toFixed(2)
          : cantidadAgregada.toFixed(0);
        elementos.cantidad.textContent = `+${cantidadMostrada} ${datos.producto.unidad}`;
        if (datos.producto.imagen) {
          elementos.imagen.src = datos.producto.imagen;
          elementos.imagen.alt = datos.producto.nombre;
          elementos.imagen.hidden = false;
        } else {
          elementos.imagen.removeAttribute("src");
          elementos.imagen.alt = "";
          elementos.imagen.hidden = true;
        }
        elementos.producto.hidden = false;
        elementos.total.textContent = `Total referencial del carrito: ${moneda.format(Number(datos.carrito.total))}`;
        elementos.total.hidden = false;
      } catch {
        bloqueado = true;
        mostrar(
          "No pudimos confirmar si el producto se agregó. Revisa tu carrito antes de volver a intentarlo y recarga esta página para continuar.",
          true,
          true,
        );
      } finally {
        procesando = false;
        formulario.removeAttribute("aria-busy");
        if (ultimoBoton) ultimoBoton.textContent = textoBoton;
        botones.forEach(({ boton, deshabilitado }) => {
          boton.disabled = bloqueado || deshabilitado;
        });
        if (
          devolverFoco &&
          !bloqueado &&
          document.activeElement === document.body
        ) {
          ultimoBoton?.focus({ preventScroll: true });
        }
      }
    });
  });

  window.addEventListener("pageshow", (event) => {
    if (event.persisted) window.location.reload();
  });
});
