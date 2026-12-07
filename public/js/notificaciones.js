document.addEventListener("DOMContentLoaded", function () {
  const dropdown = document.getElementById("notificationDropdown");
  const lista = document.getElementById("notificationList");
  const contador = document.getElementById("notificationCount");
  const errorBanner = document.getElementById("notificationError");
  if (!dropdown || !lista || !contador || !dropdown.dataset.urlResumen) return;

  let actualizando = false;
  let intervalo = null;

  async function actualizarNotificaciones() {
    if (document.hidden || actualizando) return;
    actualizando = true;

    try {
      const respuesta = await fetch(dropdown.dataset.urlResumen, {
        headers: { "X-Requested-With": "XMLHttpRequest", Accept: "application/json" },
      });
      if (!respuesta.ok) throw new Error(`HTTP ${respuesta.status}`);
      const datos = await respuesta.json();
      lista.innerHTML = datos.html;
      contador.textContent = String(Number(datos.no_leidas) || 0);
      contador.classList.toggle("d-none", Number(datos.no_leidas) < 1);
      errorBanner?.classList.add("d-none");
    } catch (error) {
      console.error("No se pudieron actualizar las notificaciones:", error);
      errorBanner?.classList.remove("d-none");
    } finally {
      actualizando = false;
    }
  }

  actualizarNotificaciones();
  dropdown.addEventListener("show.bs.dropdown", function () {
    actualizarNotificaciones();
    if (intervalo === null) intervalo = window.setInterval(actualizarNotificaciones, 30000);
  });
  dropdown.addEventListener("hide.bs.dropdown", function () {
    if (intervalo !== null) window.clearInterval(intervalo);
    intervalo = null;
  });
  document.addEventListener("visibilitychange", function () {
    if (!document.hidden) actualizarNotificaciones();
  });
});
