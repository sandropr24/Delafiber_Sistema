<?php

use App\Libraries\DescuentoVenta;
use CodeIgniter\Test\CIUnitTestCase;

final class DescuentoVentaProrrateoTest extends CIUnitTestCase
{
    public function testProrratearTresLineasConResiduoYAsignacionALaMayor(): void
    {
        $detalles = [
            ['precioventa' => '10.00', 'cantidad' => '1'],
            ['precioventa' => '20.00', 'cantidad' => '1'],
            ['precioventa' => '30.00', 'cantidad' => '1'],
        ];
        $resultado = DescuentoVenta::prorratear($detalles, '10.00');
        $this->assertSame(['1.66', '3.33', '5.01'], $resultado);
        $this->assertSame(1000, array_sum(array_map(static fn ($v) => (int) round((float) $v * 100), $resultado)));
    }

    public function testProrratearUnaSolaLinea(): void
    {
        $detalles = [
            ['precioventa' => '50.00', 'cantidad' => '2'],
        ];
        $this->assertSame(['15.00'], DescuentoVenta::prorratear($detalles, '15.00'));
    }

    public function testTopeSinCostoDentroDelLimite(): void
    {
        $detalles = [['precioventa' => '100.00', 'cantidad' => '1']];
        $prorrateo = DescuentoVenta::prorratear($detalles, '20.00');
        DescuentoVenta::validarTopeSinCosto($detalles, ['0.00'], $prorrateo, 0.20);
        $this->assertTrue(true);
    }

    public function testTopeSinCostoSuperaLimite(): void
    {
        $detalles = [['precioventa' => '100.00', 'cantidad' => '1']];
        $prorrateo = DescuentoVenta::prorratear($detalles, '20.01');
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('El descuento supera el máximo permitido para servicios sin costo registrado.');
        DescuentoVenta::validarTopeSinCosto($detalles, ['0.00'], $prorrateo, 0.20);
    }

    public function testTopeSinCostoVentaMixta(): void
    {
        $detalles = [
            ['precioventa' => '100.00', 'cantidad' => '1'],
            ['precioventa' => '100.00', 'cantidad' => '1'],
        ];
        // Descuento total 40.00 -> 20.00 por línea (20% de la línea sin costo: válido aunque el total sea 40.00)
        $prorrateo = DescuentoVenta::prorratear($detalles, '40.00');
        DescuentoVenta::validarTopeSinCosto($detalles, ['50.00', '0.00'], $prorrateo, 0.20);
        $this->assertSame(['20.00', '20.00'], $prorrateo);
    }

    public function testProrrateaDescuentoDeComboEntreSusComponentes(): void
    {
        $componentes = [
            ['precioventa' => '75.00', 'cantidad' => '1'],
            ['precioventa' => '25.00', 'cantidad' => '1'],
        ];
        $resultado = DescuentoVenta::prorratearComponentes($componentes, '10.00');

        $this->assertSame(['7.50', '2.50'], $resultado);
    }

    public function testTopeSinCostoEvaluaServicioDentroDeCombo(): void
    {
        $detalles = [['precioventa' => '100.00', 'cantidad' => '1']];
        $componentes = [[
            ['idproducto' => 1, 'cantidad' => '1.00', 'precioventa' => '50.00', 'costounitario' => '50.00'],
            ['idproducto' => 2, 'cantidad' => '1.00', 'precioventa' => '50.00', 'costounitario' => '0.00'],
        ]];
        $descuentosComponentes = [[
            1 => '10.00',
            2 => '10.01',
        ]];

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('El descuento supera el máximo permitido para servicios sin costo registrado.');
        DescuentoVenta::validarTopeSinCosto(
            $detalles,
            ['100.00'],
            ['20.01'],
            0.20,
            $descuentosComponentes,
            $componentes
        );
    }
}
