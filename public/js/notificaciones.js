document.addEventListener("DOMContentLoaded", function () {
  const dropdown = document.getElementById("notificationDropdown");
  const lista = document.getElementById("notificationList");
  const contador = document.getElementById("notificationCount");
  if (!dropdown || !lista || !contador || !dropdown.dataset.urlResumen) return;

  let actualizando = false;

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
    } catch (error) {
      console.error("No se pudieron actualizar las notificaciones:", error);
    } finally {
      actualizando = false;
    }
  }

  window.setInterval(actualizarNotificaciones, 15000);
  document.addEventListener("visibilitychange", function () {
    if (!document.hidden) actualizarNotificaciones();
  });
});
