const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const vm = require('node:vm');

const source = readFileSync('public/js/productos/crear.js', 'utf8');
const { combinarArchivosGaleria, quitarArchivoGaleria } = vm.runInNewContext(
    `${source}\n({ combinarArchivosGaleria, quitarArchivoGaleria });`,
    { document: { addEventListener() {} } },
);

test('acumula fotos seleccionadas en varias selecciones', () => {
    const primera = [{ name: 'frente.jpg' }];
    const segunda = [{ name: 'lado.jpg' }];

    assert.deepEqual(combinarArchivosGaleria(primera, segunda, 6), [
        ...primera,
        ...segunda,
    ]);
});

test('rechaza una selección que supera el límite sin perder las anteriores', () => {
    const seleccionadas = [{ name: 'foto-1.jpg' }, { name: 'foto-2.jpg' }];
    const nuevas = [{ name: 'foto-3.jpg' }];

    assert.equal(combinarArchivosGaleria(seleccionadas, nuevas, 2), null);
    assert.equal(seleccionadas.length, 2);
});

test('quita solo la foto indicada de las seleccionadas', () => {
    const seleccionadas = [
        { name: 'frente.jpg' },
        { name: 'equivocada.jpg' },
        { name: 'lado.jpg' },
    ];

    assert.deepEqual(quitarArchivoGaleria(seleccionadas, 1), [
        seleccionadas[0],
        seleccionadas[2],
    ]);
});
