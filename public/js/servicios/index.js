document.addEventListener('DOMContentLoaded', () => {
    // La búsqueda se ejecuta en servidor sobre todas las páginas.
    document.getElementById('filtrarEstado')?.addEventListener('change', evento => {
        evento.target.form?.requestSubmit();
    });
});
