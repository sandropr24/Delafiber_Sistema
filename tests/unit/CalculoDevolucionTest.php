<?php

use App\Libraries\CalculoDevolucion;
use App\Libraries\DescuentoVenta;
use CodeIgniter\Test\CIUnitTestCase;

final class CalculoDevolucionTest extends CIUnitTestCase
{
    public function testDevolucionTotalConDescuentoGlobal(): void
    {
        $detalles = [
            ['precioventa' => '10.00', 'cantidad' => '1'],
            ['precioventa' => '20.00', 'cantidad' => '1'],
            ['precioventa' => '30.00', 'cantidad' => '1'],
        ];
        // Subtotal 60.00, descuento global 10.00 => total venta 50.00
        $prorrateo = DescuentoVenta::prorratear($detalles, '10.00');

        $lineas = [];
        foreach ($detalles as $i => $det) {
            $lineas[] = CalculoDevolucion::calcularLinea(
                $det['precioventa'],
                $det['cantidad'],
                $prorrateo[$i],
                $det['cantidad'],
                '0.00',
                '0.00',
                '18.00'
            );
        }

        $resumen = CalculoDevolucion::resumir($lineas, '18.00');
        $this->assertSame('50.00', $resumen['total']);
        $this->assertSame('42.37', $resumen['baseimponible']);
        $this->assertSame('7.63', $resumen['montoigv']);
    }

    public function testDevolucionParcialEnDosPasosCuadraAlCentimo(): void
    {
        // Línea: 3 x 25.00 = 75.00, descuento_linea = 10.00 => neto = 65.00
        $paso1 = CalculoDevolucion::calcularLinea('25.00', '3.00', '10.00', '1.00', '0.00', '0.00', '18.00');
        // Paso 1: 25.00 - round(10.00 * 1 / 3 = 3.33) = 21.67
        $this->assertSame('21.67', $paso1['total']);

        $paso2 = CalculoDevolucion::calcularLinea('25.00', '3.00', '10.00', '2.00', '1.00', $paso1['total'], '18.00');
        // Paso 2 completa la línea: 65.00 - 21.67 = 43.33
        $this->assertSame('43.33', $paso2['total']);
        $this->assertSame(6500, $paso1['total_centimos'] + $paso2['total_centimos']);
    }

    public function testLineaConDescuentoYPrecioNoRedondo3333(): void
    {
        // Línea: 3 x 33.33 = 99.99, descuento_linea = 10.00 => neto = 89.99
        $paso1 = CalculoDevolucion::calcularLinea('33.33', '3.00', '10.00', '1.00', '0.00', '0.00', '18.00');
        // 33.33 - 3.33 = 30.00
        $this->assertSame('30.00', $paso1['total']);

        $paso2 = CalculoDevolucion::calcularLinea('33.33', '3.00', '10.00', '2.00', '1.00', $paso1['total'], '18.00');
        // Completa los 3: 89.99 - 30.00 = 59.99
        $this->assertSame('59.99', $paso2['total']);
        $this->assertSame(8999, $paso1['total_centimos'] + $paso2['total_centimos']);
    }

    public function testDevolucionQueExcedeLoVendidoFalla(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('La cantidad devuelta acumulada supera la cantidad vendida.');
        CalculoDevolucion::calcularLinea('33.33', '3.00', '10.00', '2.01', '1.00', '30.00', '18.00');
    }

    public function testDistribucionReembolsoConSaldoPendiente(): void
    {
        // Venta de 100.00, pagó 40.00, saldo pendiente 60.00; devuelve 75.00
        $dist = CalculoDevolucion::distribuirReembolso('75.00', '60.00', '40.00');
        $this->assertSame('60.00', $dist['descuento_saldo']);
        $this->assertSame('15.00', $dist['reembolso_efectivo']);
    }

    public function testVentaConAdelantoDevuelveParteDeLaDeudaSinEgresoDeCaja(): void
    {
        // Venta ADELANTO_SALDO de 200.00, pagó 80.00, saldo pendiente 120.00; devuelve 50.00
        $dist = CalculoDevolucion::distribuirReembolso('50.00', '120.00', '80.00');
        $this->assertSame('50.00', $dist['descuento_saldo']);
        $this->assertSame('0.00', $dist['reembolso_efectivo']);
    }

    public function testReduccionDeCuotasPendientesDesdeLaUltima(): void
    {
        $cuotas = [
            ['idcuota' => 1, 'nrocuota' => 1, 'monto' => '50.00', 'montopagado' => '50.00', 'estado' => 'PAGADA'],
            ['idcuota' => 2, 'nrocuota' => 2, 'monto' => '50.00', 'montopagado' => '10.00', 'estado' => 'PARCIAL'],
            ['idcuota' => 3, 'nrocuota' => 3, 'monto' => '50.00', 'montopagado' => '0.00', 'estado' => 'PENDIENTE'],
        ];

        // Devolución absorbe 65.00: anula/paga cuota 3 (50.00 -> 0.00 PAGADA) y reduce cuota 2 (50.00 -> 35.00 PARCIAL)
        $actualizaciones = CalculoDevolucion::reducirCuotas($cuotas, '65.00');
        $this->assertSame([
            ['idcuota' => 3, 'monto' => '0.00', 'estado' => 'PAGADA'],
            ['idcuota' => 2, 'monto' => '35.00', 'estado' => 'PARCIAL'],
        ], $actualizaciones);
    }
}
