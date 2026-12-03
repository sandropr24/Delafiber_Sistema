const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { test } = require('node:test');
const { runInNewContext } = require('node:vm');
const { resolve } = require('node:path');

function classList() {
    const clases = new Set();
    return {
        contains: clase => clases.has(clase),
        toggle(clase, forzar) {
            const agregar = forzar ?? !clases.has(clase);
            if (agregar) clases.add(clase);
            else clases.delete(clase);
            return agregar;
        },
    };
}

function buscador(contenidos) {
    const eventosFormulario = {};
    const eventosEntrada = {};
    const entrada = { value: '', addEventListener: (nombre, callback) => { eventosEntrada[nombre] = callback; } };
    const filas = contenidos.map(contenido => ({
        cells: [{ textContent: contenido }],
        classList: classList(),
    }));
    const mensaje = { textContent: '', dataset: { mensajeInicial: 'No hay registros.' } };
    const filaVacia = {
        classList: classList(),
        querySelector: () => mensaje,
    };
    const cuerpo = {
        querySelectorAll: () => filas,
        querySelector: () => filaVacia,
    };
    const tabla = { tBodies: [cuerpo] };
    const contador = { textContent: '', dataset: { singular: 'registro', plural: 'registros' } };
    const formulario = {
        dataset: { tabla: '#tabla', contador: '#contador' },
        querySelector(selector) {
            return selector === 'input[name="q"]' ? entrada : null;
        },
        addEventListener: (nombre, callback) => { eventosFormulario[nombre] = callback; },
    };
    let inicio;
    const document = {
        addEventListener: (nombre, callback) => { if (nombre === 'DOMContentLoaded') inicio = callback; },
        querySelectorAll: () => [formulario],
        querySelector: selector => selector === '#tabla' ? tabla : selector === '#contador' ? contador : null,
    };

    runInNewContext(readFileSync(resolve(__dirname, '../../public/js/directorio/busqueda-en-vivo.js'), 'utf8'), { document });
    inicio();

    return { entrada, filas, filaVacia, mensaje, contador, eventosEntrada, eventosFormulario };
}

test('filtra en vivo por todas las palabras, sin distinguir acentos, y restaura filas al borrar', () => {
    const vista = buscador(['José Tasayco', 'Jose Romani', 'Maribel Ascona']);
    vista.entrada.value = 'jose tasa';
    vista.eventosEntrada.input();

    assert.equal(vista.filas[0].classList.contains('d-none'), false);
    assert.equal(vista.filas[1].classList.contains('d-none'), true);
    assert.equal(vista.filas[2].classList.contains('d-none'), true);
    assert.equal(vista.contador.textContent, '1 registro');

    vista.entrada.value = '';
    vista.eventosEntrada.input();
    assert.ok(vista.filas.every(fila => !fila.classList.contains('d-none')));
});

test('muestra el estado sin coincidencias al escribir y evita recargar al enviar', () => {
    const vista = buscador(['José Tasayco']);
    vista.entrada.value = 'proveedor inexistente';
    vista.eventosEntrada.input();

    assert.equal(vista.filaVacia.classList.contains('d-none'), false);
    assert.match(vista.mensaje.textContent, /proveedor inexistente/);
    assert.equal(vista.contador.textContent, '0 registros');

    let prevenido = false;
    vista.eventosFormulario.submit({ preventDefault: () => { prevenido = true; } });
    assert.equal(prevenido, true);
});
