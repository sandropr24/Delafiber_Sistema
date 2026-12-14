document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-accion-servicio]').forEach(enlace => {
        enlace.addEventListener('click', () => {
            const destino = document.getElementById(enlace.hash.slice(1));
            if (!destino) return;
            if (destino.tagName === 'DETAILS') destino.open = true;
            const desplegable = destino.closest('details');
            if (desplegable) desplegable.open = true;
            destino.querySelector('input:not([type="hidden"]), select, textarea, button')?.focus({ preventScroll: true });
        });
    });
    document.querySelectorAll('.df-sv-confirm-form').forEach(form => {
        form.addEventListener('invalid', evento => {
            const desplegable = evento.target.closest('details');
            if (desplegable) desplegable.open = true;
        }, true);
        let ultimoBoton;
        form.querySelectorAll('button[type="submit"]').forEach(boton => {
            boton.addEventListener('click', () => { ultimoBoton = boton; });
        });
        form.addEventListener('submit', async evento => {
            if (form.dataset.enviando === 'si') { evento.preventDefault(); return; }
            evento.preventDefault();
            const boton = evento.submitter || ultimoBoton;
            const estado = boton?.value || '';
            if (!boton && form.querySelector('button[name="estado"]')) {
                await window.AppDialogs.alert('Selecciona la operación que deseas realizar.');
                return;
            }
            const texto = form.dataset.confirmacion || '¿Confirmar esta operación?';
            const mensaje = estado === 'CANCELADO' ? 'La orden quedará cancelada.' : texto;
            const nota = form.querySelector('textarea[name="observacion"]')?.value.trim() || '';
            const resultado = form.querySelector('textarea[name="resultado"]')?.value.trim() || '';
            const inicio = form.querySelector('input[name="fecha_inicio"]');
            const fin = form.querySelector('input[name="fecha_fin"]');
            if (inicio && fin) {
                const desde = new Date(inicio.value);
                const hasta = new Date(fin.value);
                if (!Number.isFinite(desde.getTime())) {
                    await window.AppDialogs.alert('Indica una fecha de inicio válida. El servidor verificará el horario.');
                    inicio.focus();
                    return;
                }
                if (!Number.isFinite(hasta.getTime()) || hasta.getTime() <= desde.getTime()) {
                    await window.AppDialogs.alert('La hora de término debe ser posterior a la de inicio.');
                    fin.focus();
                    return;
                }
            }

            if (estado === 'CANCELADO' && nota.length < 5) {
                await window.AppDialogs.alert('Escribe al menos 5 caracteres para justificar esta operación.');
                return;
            }
            if (estado === 'EN_PROCESO' && form.dataset.anticipado === 'si' && nota.length < 10) {
                await window.AppDialogs.alert('Para iniciar anticipadamente escribe una observación de al menos 10 caracteres.');
                form.querySelector('[name="observacion"]')?.focus();
                return;
            }
            if (estado === 'FINALIZADO' && resultado.length < 5) {
                await window.AppDialogs.alert('Describe el resultado técnico con al menos 5 caracteres.');
                return;
            }
            const confirmado = await window.AppDialogs.confirm(mensaje, {
                title: 'Confirmar operación',
                confirmButtonText: 'Confirmar',
                cancelButtonText: 'Volver',
                confirmButtonColor: '#35035b',
            });
            if (!confirmado) return;
            form.dataset.enviando = 'si';
            if (boton?.name === 'estado') {
                const campo = document.createElement('input');
                campo.type = 'hidden';
                campo.name = 'estado';
                campo.value = boton.value;
                form.appendChild(campo);
            }
            HTMLFormElement.prototype.submit.call(form);
        });
    });
});

// Ayuda visual de disponibilidad. El servidor vuelve a validar bajo bloqueo de BD.
const material = document.getElementById('materialKardex');
const buscarMaterial = document.getElementById('buscarMaterialServicio');
const opcionesMaterial = document.getElementById('materialesServicioOpciones');
const cantidad = document.getElementById('cantidadConsumo');
const informacion = document.getElementById('stockDisponibleServicio');
const consumo = document.getElementById('formConsumoServicio');
if (material && cantidad && informacion && consumo) {
    let encontrados = new Map();
    let temporizador;
    const mostrarStock = () => {
        const elegido = encontrados.get(buscarMaterial?.value || '');
        const disponible = Number(elegido?.disponible || 0);
        material.value = elegido?.id || '';
        informacion.textContent = material.value
            ? `Disponible sin reservas: ${disponible.toFixed(2)}`
            : 'Selecciona un material para consultar su disponibilidad.';
        cantidad.max = material.value ? disponible.toFixed(2) : '';
    };
    buscarMaterial?.addEventListener('input', () => {
        material.value = '';
        mostrarStock();
        clearTimeout(temporizador);
        const texto = buscarMaterial.value.trim();
        if (texto.length < 2) { opcionesMaterial.replaceChildren(); return; }
        temporizador = setTimeout(async () => {
            try {
                const respuesta = await fetch(`${buscarMaterial.dataset.url}?q=${encodeURIComponent(texto)}`, { headers: { Accept: 'application/json' } });
                if (!respuesta.ok) return;
                const filas = await respuesta.json();
                encontrados = new Map();
                opcionesMaterial.replaceChildren();
                filas.forEach(fila => {
                    const etiqueta = `${fila.texto} · Disp.: ${fila.disponible} · #${fila.id}`;
                    encontrados.set(etiqueta, fila);
                    const opcion = document.createElement('option');
                    opcion.value = etiqueta;
                    opcionesMaterial.appendChild(opcion);
                });
                mostrarStock();
            } catch (_) { opcionesMaterial.replaceChildren(); }
        }, 250);
    });
    buscarMaterial?.addEventListener('change', mostrarStock);
    consumo.addEventListener('submit', async evento => {
        if (consumo.dataset.enviando === 'si') { evento.preventDefault(); return; }
        evento.preventDefault();
        const elegido = encontrados.get(buscarMaterial?.value || '');
        // Un material recuperado con old() se vuelve a validar en el servidor.
        const disponible = elegido ? Number(elegido.disponible) : Infinity;
        const solicitado = Number(cantidad.value);
        if (!material.value || !Number.isFinite(solicitado) || solicitado <= 0 || solicitado > disponible) {
            await window.AppDialogs.alert('La cantidad debe ser mayor que cero y no superar el stock disponible.');
            return;
        }
        if (!(await window.AppDialogs.confirm('¿Confirmas la salida física de este material del Kardex?'))) return;
        consumo.dataset.enviando = 'si';
        consumo.querySelector('button[type="submit"]')?.setAttribute('disabled', 'disabled');
        HTMLFormElement.prototype.submit.call(consumo);
    });
}
