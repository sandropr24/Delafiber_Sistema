const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const vm = require('node:vm');
const source = readFileSync('public/js/servicios/detalles.js', 'utf8');

function formulario({ estado = 'EN_PROCESO', anticipado = false, nota = '', resultado = '' } = {}) {
    const eventos = {};
    const boton = { name: 'estado', value: estado, addEventListener: (tipo, fn) => { eventos[`boton:${tipo}`] = fn; } };
    const enviados = [];
    const avisos = [];
    const form = {
        dataset: { anticipado: anticipado ? 'si' : 'no' },
        querySelectorAll: () => [boton],
        addEventListener: (tipo, fn) => { eventos[tipo] = fn; },
        querySelector: selector => {
            if (selector.includes('button')) return boton;
            if (selector.includes('observacion')) return { value: nota, focus() {} };
            if (selector.includes('resultado')) return { value: resultado };
            return null;
        },
        appendChild: campo => enviados.push(campo),
    };
    let enviado = false;
    vm.runInNewContext(source, {
        document: {
            addEventListener: (_, fn) => fn(),
            querySelectorAll: () => [form],
            getElementById: () => null,
            createElement: () => ({}),
        },
        window: { confirm: () => true },
        HTMLFormElement: { prototype: { submit() { enviado = true; } } },
        alert: mensaje => avisos.push(mensaje),
    });
    return { eventos, boton, enviados, avisos, enviado: () => enviado };
}

test('event.submitter conserva el estado tras la confirmación asíncrona', async () => {
    const f = formulario({ estado: 'FINALIZADO', resultado: 'Trabajo realizado' });
    await f.eventos.submit({ submitter: f.boton, preventDefault() {} });
    assert.equal(f.enviado(), true);
    assert.equal(f.enviados[0].value, 'FINALIZADO');
});

test('recupera el botón pulsado cuando no hay event.submitter', async () => {
    const f = formulario({ estado: 'CANCELADO', nota: 'Cliente desiste' });
    f.eventos['boton:click']();
    await f.eventos.submit({ preventDefault() {} });
    assert.equal(f.enviado(), true);
    assert.equal(f.enviados[0].value, 'CANCELADO');
});

test('no inventa una operación al enviar sin botón', async () => {
    const f = formulario();
    await f.eventos.submit({ preventDefault() {} });
    assert.equal(f.enviado(), false);
    assert.equal(f.avisos.length, 1);
});

test('inicio anticipado usa indicación del servidor y exige diez caracteres', async () => {
    const corto = formulario({ anticipado: true, nota: 'Corto' });
    await corto.eventos.submit({ submitter: corto.boton, preventDefault() {} });
    assert.equal(corto.enviado(), false);
    const valido = formulario({ anticipado: true, nota: 'Cliente solicita iniciar antes' });
    await valido.eventos.submit({ submitter: valido.boton, preventDefault() {} });
    assert.equal(valido.enviado(), true);
});

test('cancelar en proceso no exige resultado técnico', async () => {
    const f = formulario({ estado: 'CANCELADO', nota: 'Cliente cancela' });
    await f.eventos.submit({ submitter: f.boton, preventDefault() {} });
    assert.equal(f.enviado(), true);
});
