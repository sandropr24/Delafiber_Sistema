document.addEventListener("DOMContentLoaded", () => {
  const header = document.querySelector(".store-header");
  if (header) {
    const actualizarHeader = () => {
      header.classList.toggle("is-scrolled", window.scrollY > 8);
    };
    actualizarHeader();
    window.addEventListener("scroll", actualizarHeader, { passive: true });
  }

  document.querySelectorAll("[data-password-toggle]").forEach((btn) => {
    btn.addEventListener("click", (event) => {
      event.preventDefault();
      event.stopPropagation();
      const input = document.getElementById(btn.getAttribute("data-password-toggle"));
      if (!input) return;
      const show = input.type === "password";
      input.type = show ? "text" : "password";
      btn.classList.toggle("is-visible", show);
      btn.setAttribute("aria-pressed", show ? "true" : "false");
      btn.setAttribute("aria-label", show ? "Ocultar contraseña" : "Mostrar contraseña");
    });
  });

  const ampliarImagen = document.querySelector("[data-image-zoom]");
  const imagenDialogo = document.querySelector("#imagen-producto");
  const enlaceImagenPrincipal = document.querySelector("[data-gallery-main]");
  const imagenPrincipal = document.querySelector("[data-gallery-main-image]");
  const imagenDialogoPrincipal = document.querySelector("[data-gallery-dialog-image]");
  document.querySelectorAll("[data-gallery-image]").forEach((boton) => {
    boton.addEventListener("click", () => {
      const src = boton.dataset.gallerySrc;
      const alt = boton.dataset.galleryAlt;
      if (!src || !alt || !imagenPrincipal || !enlaceImagenPrincipal) return;
      imagenPrincipal.src = src;
      imagenPrincipal.alt = alt;
      enlaceImagenPrincipal.href = src;
      enlaceImagenPrincipal.setAttribute("aria-label", "Ampliar imagen de " + alt);
      if (imagenDialogoPrincipal) {
        imagenDialogoPrincipal.src = src;
        imagenDialogoPrincipal.alt = alt;
      }
      document.querySelectorAll("[data-gallery-image]").forEach((otra) => {
        const seleccionada = otra === boton;
        otra.classList.toggle("is-active", seleccionada);
        otra.setAttribute("aria-pressed", seleccionada ? "true" : "false");
      });
    });
  });

  if (ampliarImagen && imagenDialogo && typeof imagenDialogo.showModal === "function") {
    ampliarImagen.addEventListener("click", (event) => {
      if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
      event.preventDefault();
      imagenDialogo.showModal();
    });
    imagenDialogo.addEventListener("click", (event) => {
      if (event.target !== imagenDialogo) return;
      const limites = imagenDialogo.getBoundingClientRect();
      if (event.clientX < limites.left || event.clientX > limites.right || event.clientY < limites.top || event.clientY > limites.bottom) {
        imagenDialogo.close();
      }
    });
  }

  const tipoDocumento = document.querySelector("#tipodoc");
  const numeroDocumento = document.querySelector("#numerodoc");
  const ayudaDocumento = document.querySelector("[data-document-hint]");
  if (tipoDocumento && numeroDocumento) {
    const reglasDocumento = {
      DNI: {
        min: 8,
        max: 8,
        pattern: "[0-9]{8}",
        inputMode: "numeric",
        ayuda: "Ingresa los 8 dígitos de tu DNI.",
      },
      RUC: {
        min: 11,
        max: 11,
        pattern: "[0-9]{11}",
        inputMode: "numeric",
        ayuda: "Ingresa los 11 dígitos de tu RUC.",
      },
      CE: {
        min: 5,
        max: 20,
        pattern: "[A-Za-z0-9-]{5,20}",
        inputMode: "text",
        ayuda: "Usa de 5 a 20 letras, números o guiones.",
      },
      PASAPORTE: {
        min: 5,
        max: 20,
        pattern: "[A-Za-z0-9-]{5,20}",
        inputMode: "text",
        ayuda: "Usa de 5 a 20 letras, números o guiones.",
      },
    };
    const actualizarDocumento = () => {
      const regla = reglasDocumento[tipoDocumento.value] ?? reglasDocumento.DNI;
      numeroDocumento.minLength = regla.min;
      numeroDocumento.maxLength = regla.max;
      numeroDocumento.pattern = regla.pattern;
      numeroDocumento.inputMode = regla.inputMode;
      numeroDocumento.title = regla.ayuda;
      if (ayudaDocumento) ayudaDocumento.textContent = regla.ayuda;
    };
    tipoDocumento.addEventListener("change", actualizarDocumento);
    actualizarDocumento();
  }

  const checkout = document.querySelector("[data-checkout-form]");
  if (!checkout) return;

  const direccion = checkout.querySelector("#direccion");
  const opcional = checkout.querySelector("[data-address-optional]");
  const modalidades = checkout.querySelectorAll('input[name="modalidad"]');
  const actualizarEntrega = () => {
    const domicilio = checkout.querySelector('input[name="modalidad"]:checked')?.value === "DOMICILIO";
    direccion.required = domicilio;
    direccion.setAttribute("aria-required", domicilio ? "true" : "false");
    opcional.textContent = domicilio ? "Obligatoria" : "Opcional para recojo";
    modalidades.forEach((radio) => radio.closest("label")?.classList.toggle("selected", radio.checked));
  };

  modalidades.forEach((radio) => radio.addEventListener("change", actualizarEntrega));
  actualizarEntrega();
});
