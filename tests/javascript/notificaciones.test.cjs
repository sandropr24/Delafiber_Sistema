const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');
const { test } = require('node:test');
const { runInNewContext } = require('node:vm');

function iniciar() {
    const eventos = {};
    let intervalo = null;
    const solicitudes = [];
    const contador = {
        textContent: '0',
        classList: { toggle: (nombre, ocultar) => { contador.oculto = ocultar; } },
        oculto: false,
    };
    const lista = { innerHTML: '' };
    const error = { classList: { add: () => {}, remove: () => {} } };
    const dropdown = {
        dataset: { urlResumen: '/admin/notificaciones/resumen' },
        addEventListener: (nombre, accion) => { eventos[nombre] = accion; },
    };
    const document = {
        hidden: false,
        getElementById: selector => ({
            notificationDropdown: dropdown,
            notificationList: lista,
            notificationCount: contador,
            notificationError: error,
        })[selector] ?? null,
        addEventListener: (nombre, accion) => { eventos[nombre] = accion; },
    };
    const window = {
        setInterval: (accion, tiempo) => {
            intervalo = { accion, tiempo };
            return 1;
        },
    };
    const fetch = async (url, opciones) => {
        solicitudes.push({ url, opciones });
        return {
            ok: true,
            json: async () => ({ html: '<div>Actualizada</div>', no_leidas: 2 }),
        };
    };
    const URLSearchParams = class {
        constructor(valores) {
            this.valores = valores;
        }
        toString() {
            return '_t=123456';
        }
    };
    runInNewContext(readFileSync(resolve(__dirname, '../../public/js/notificaciones.js'), 'utf8'), {
        document,
        window,
        fetch,
        URLSearchParams,
        Date,
        console,
    });
    eventos.DOMContentLoaded();
    return { eventos, solicitudes, intervalo, lista, contador };
}

test('consulta las notificaciones al cargar y mantiene el sondeo abierto', () => {
    const pagina = iniciar();
    assert.equal(pagina.solicitudes.length, 1);
    assert.match(pagina.solicitudes[0].url, /^\/admin\/notificaciones\/resumen\?_t=/);
    assert.equal(pagina.solicitudes[0].opciones.cache, 'no-store');
    assert.equal(pagina.solicitudes[0].opciones.credentials, 'same-origin');
    assert.equal(pagina.intervalo.tiempo, 30000);
});

test('abrir el menú fuerza una consulta inmediata', async () => {
    const pagina = iniciar();
    await new Promise(resolve => setTimeout(resolve, 0));
    pagina.eventos['show.bs.dropdown']();
    assert.equal(pagina.solicitudes.length, 2);
});
