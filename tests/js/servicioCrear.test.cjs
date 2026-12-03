const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const vm = require('node:vm');
const source = readFileSync('public/js/servicios/crear.js', 'utf8');

function pantalla() {
    const elemento = (value = '', dataset = {}) => ({
        value, dataset, eventos: {}, classList: { add() {}, remove() {} },
        addEventListener(tipo, funcion) { this.eventos[tipo] = funcion; },
        removeAttribute(nombre) { delete this[nombre]; },
        focus() {}, closest() { return null; },
    });
    const ids = {};
    ['formServicio', 'idcliente', 'buscarClienteServicio', 'clientesServicioOpciones', 'idservicio', 'titulo',
        'direccion', 'telefono', 'idtecnico', 'fecha_inicio', 'fecha_fin', 'btnGuardarServicio', 'ventaOrigen',
        'cantidadServicio', 'cantidadServicioAyuda', 'tipoAtencion', 'servicioPersonalizadoAyuda'].forEach(id => { ids[id] = elemento(); });
    ids.idcliente.value = '1';
    ids.idservicio.value = '5';
    ids.idservicio.selectedOptions = [{ dataset: { nombre: 'Servicio inicial', pendiente: '0.50', unidad: 'SERV' } }];
    ids.titulo.dataset.autogenerado = 'si';
    ids.cantidadServicio.value = '0.50';
    ids.tipoAtencion.value = 'VENTA';
    ids.tipoAtencion.dataset.url = 'http://example.com/admin/servicios/crear';
    ids.ventaOrigen.dataset.url = ids.tipoAtencion.dataset.url;
    const location = { href: 'http://example.com/admin/servicios/crear?tipo=VENTA' };
    vm.runInNewContext(source, {
        document: {
            addEventListener: (_, fn) => fn(),
            getElementById: id => ids[id] || null,
            querySelector: selector => ({ value: selector.includes('idventa') ? '4' : 'VENTA' }),
        },
        window: { location, confirm: () => true }, URL, AbortController,
    });
    return { ids, location };
}

test('autocompleta título y limita la cantidad al pendiente del servicio', () => {
    const { ids } = pantalla();
    assert.equal(ids.titulo.value, 'Servicio inicial');
    assert.equal(ids.cantidadServicio.max, '0.50');
    ids.idservicio.selectedOptions = [{ dataset: { nombre: 'Otro servicio', pendiente: '0.25', unidad: 'SERV' } }];
    ids.idservicio.eventos.change();
    assert.equal(ids.titulo.value, 'Otro servicio');
    assert.equal(ids.cantidadServicio.value, '0.25');
});

test('conserva el título modificado manualmente al cambiar servicio', () => {
    const { ids } = pantalla();
    ids.titulo.value = 'Trabajo personalizado';
    ids.titulo.eventos.input();
    ids.idservicio.selectedOptions = [{ dataset: { nombre: 'Otro servicio', pendiente: '2.00' } }];
    ids.idservicio.eventos.change();
    assert.equal(ids.titulo.value, 'Trabajo personalizado');
});

test('la selección de venta conserva el tipo excluyente', () => {
    const { ids, location } = pantalla();
    ids.ventaOrigen.value = '21';
    ids.ventaOrigen.eventos.change();
    const destino = new URL(location.href);
    assert.equal(destino.searchParams.get('tipo'), 'VENTA');
    assert.equal(destino.searchParams.get('venta'), '21');
});

test('cambiar el tipo descarta referencias incompatibles de origen', () => {
    const { ids, location } = pantalla();
    location.href += '&venta=21';
    ids.tipoAtencion.value = 'INDEPENDIENTE';
    ids.tipoAtencion.eventos.change();
    const destino = new URL(location.href);
    assert.equal(destino.searchParams.get('tipo'), 'INDEPENDIENTE');
    assert.equal(destino.searchParams.has('venta'), false);
});

test('abre secciones desplegables con campos inválidos', () => {
    const { ids } = pantalla();
    const seccion = { open: false };
    ids.formServicio.eventos.invalid({ target: { closest: () => seccion } });
    assert.equal(seccion.open, true);
});
