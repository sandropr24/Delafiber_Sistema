document.addEventListener('DOMContentLoaded', () => {
    const normalizar = valor => String(valor || '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase();

    document.querySelectorAll('form[data-busqueda-en-vivo]').forEach(formulario => {
        const entrada = formulario.querySelector('input[name="q"]');
        const tabla = document.querySelector(formulario.dataset.tabla);
        const cuerpo = tabla?.tBodies[0];
        const filas = cuerpo ? [...cuerpo.querySelectorAll('tr[data-fila-busqueda]')] : [];
        const filaVacia = cuerpo?.querySelector('[data-fila-vacia]');
        const mensajeVacio = filaVacia?.querySelector('[data-mensaje-vacio]');
        if (!entrada || !cuerpo || !filaVacia) return;

        const mensajeInicial = mensajeVacio?.dataset.mensajeInicial || '';
        const filtrar = () => {
            const palabras = normalizar(entrada.value).trim().split(/\s+/).filter(Boolean);
            let coincidencias = 0;

            filas.forEach(fila => {
                const contenido = normalizar([...fila.cells].map(celda => celda.textContent).join(' '));
                const coincide = palabras.every(palabra => contenido.includes(palabra));
                fila.classList.toggle('d-none', !coincide);
                if (coincide) coincidencias++;
            });

            filaVacia.classList.toggle('d-none', coincidencias > 0);
            if (mensajeVacio) {
                mensajeVacio.textContent = palabras.length
                    ? `No se encontraron coincidencias para “${entrada.value.trim()}”.`
                    : mensajeInicial;
            }

            const contador = formulario.dataset.contador
                ? document.querySelector(formulario.dataset.contador)
                : formulario.querySelector('[data-contador-busqueda]');
            if (contador) {
                const etiqueta = coincidencias === 1 ? contador.dataset.singular : contador.dataset.plural;
                contador.textContent = `${coincidencias} ${etiqueta}`;
            }
        };

        entrada.addEventListener('input', filtrar);
        formulario.addEventListener('submit', evento => {
            evento.preventDefault();
            filtrar();
        });
        filtrar();
    });
});
