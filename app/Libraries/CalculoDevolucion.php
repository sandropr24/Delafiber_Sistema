<?php

namespace App\Libraries;

use InvalidArgumentException;

final class CalculoDevolucion
{
    /**
     * Calcula el monto neto y desglose (base e IGV) de una línea a devolver en céntimos enteros.
     *
     * @return array{cantidad:string,total:string,baseimponible:string,montoigv:string,total_centimos:int}
     */
    public static function calcularLinea(
        $precioVenta,
        $cantidadVendida,
        $descuentoLinea,
        $cantidadNueva,
        $cantidadYaDevuelta,
        $totalYaReembolsadoLinea,
        $porcentajeIgv
    ): array {
        $precioCent = ImportesCotizacion::unidades($precioVenta, 2);
        $vendidaCent = ImportesCotizacion::unidades($cantidadVendida, 2);
        $descuentoCent = ImportesCotizacion::unidades($descuentoLinea, 2);
        $nuevaCent = ImportesCotizacion::unidades($cantidadNueva, 2);
        $yaDevueltaCent = ImportesCotizacion::unidades($cantidadYaDevuelta, 2);
        $yaReembolsadoCent = ImportesCotizacion::unidades($totalYaReembolsadoLinea, 2);

        if ($vendidaCent <= 0 || $nuevaCent <= 0) {
            throw new InvalidArgumentException('La cantidad a devolver debe ser mayor que cero.');
        }

        $acumuladaCent = $yaDevueltaCent + $nuevaCent;
        if ($acumuladaCent > $vendidaCent) {
            throw new InvalidArgumentException('La cantidad devuelta acumulada supera la cantidad vendida.');
        }

        $brutoTotalLinea = intdiv($precioCent * $vendidaCent + 50, 100);
        $netoTotalLinea = max(0, $brutoTotalLinea - $descuentoCent);

        if ($acumuladaCent === $vendidaCent) {
            $totalLineaCent = $netoTotalLinea - $yaReembolsadoCent;
        } else {
            $brutoParcial = intdiv($precioCent * $nuevaCent + 50, 100);
            $descuentoParcial = intdiv($descuentoCent * $nuevaCent + intdiv($vendidaCent, 2), $vendidaCent);
            $totalLineaCent = $brutoParcial - $descuentoParcial;
            $restanteLinea = $netoTotalLinea - $yaReembolsadoCent;
            if ($totalLineaCent > $restanteLinea) {
                $totalLineaCent = $restanteLinea;
            }
        }

        if ($totalLineaCent < 0) {
            throw new InvalidArgumentException('El monto a reembolsar de la línea no puede ser negativo.');
        }

        $totalTexto = ImportesCotizacion::texto($totalLineaCent);
        $desglose = ImportesCotizacion::desglosar($totalTexto, $porcentajeIgv);

        return [
            'cantidad' => ImportesCotizacion::texto($nuevaCent),
            'total' => $totalTexto,
            'baseimponible' => $desglose['baseimponible'],
            'montoigv' => $desglose['montoigv'],
            'total_centimos' => $totalLineaCent,
        ];
    }

    /**
     * Suma las líneas y calcula el desglose total con el IGV de la venta.
     *
     * @param array<int, array{total_centimos:int}> $lineas
     * @return array{total:string,baseimponible:string,montoigv:string,total_centimos:int}
     */
    public static function resumir(array $lineas, $porcentajeIgv): array
    {
        if (!$lineas) {
            throw new InvalidArgumentException('Debes incluir al menos una línea en la devolución.');
        }

        $totalCent = 0;
        foreach ($lineas as $linea) {
            $totalCent += (int) ($linea['total_centimos'] ?? 0);
        }

        $totalTexto = ImportesCotizacion::texto($totalCent);
        $desglose = ImportesCotizacion::desglosar($totalTexto, $porcentajeIgv);

        return [
            'total' => $totalTexto,
            'baseimponible' => $desglose['baseimponible'],
            'montoigv' => $desglose['montoigv'],
            'total_centimos' => $totalCent,
        ];
    }

    /**
     * Divide el monto de la devolución entre reducción de deuda pendiente y reembolso efectivo en caja.
     *
     * @return array{descuento_saldo:string,reembolso_efectivo:string}
     */
    public static function distribuirReembolso($totalDevolucion, $saldoPendienteVenta, $pagadoNetoVenta): array
    {
        $devolucionCent = ImportesCotizacion::unidades($totalDevolucion, 2);
        $saldoCent = ImportesCotizacion::unidades($saldoPendienteVenta, 2);
        $pagadoCent = ImportesCotizacion::unidades($pagadoNetoVenta, 2);

        $descuentoSaldoCent = min($devolucionCent, $saldoCent);
        $reembolsoEfectivoCent = min($pagadoCent, $devolucionCent - $descuentoSaldoCent);

        return [
            'descuento_saldo' => ImportesCotizacion::texto($descuentoSaldoCent),
            'reembolso_efectivo' => ImportesCotizacion::texto($reembolsoEfectivoCent),
        ];
    }

    /**
     * Reduce cuotas pendientes desde la última hacia atrás por el monto absorbido por la devolución.
     *
     * @param array<int, array{idcuota:int|string,nrocuota?:int|string,monto:string|int|float,montopagado:string|int|float,estado:string}> $cuotas
     * @return array<int, array{idcuota:int,monto:string,estado:string}>
     */
    public static function reducirCuotas(array $cuotas, $montoAbsorbido): array
    {
        $restanteCent = ImportesCotizacion::unidades($montoAbsorbido, 2);
        if ($restanteCent <= 0 || !$cuotas) {
            return [];
        }

        usort($cuotas, static fn (array $a, array $b): int => (int) ($b['nrocuota'] ?? 0) <=> (int) ($a['nrocuota'] ?? 0));

        $actualizaciones = [];
        foreach ($cuotas as $cuota) {
            if ($restanteCent <= 0) {
                break;
            }
            $montoCent = ImportesCotizacion::unidades($cuota['monto'], 2);
            $pagadoCent = ImportesCotizacion::unidades($cuota['montopagado'] ?? '0.00', 2);
            $pendienteCent = max(0, $montoCent - $pagadoCent);
            if ($pendienteCent <= 0) {
                continue;
            }

            $reduccionCent = min($restanteCent, $pendienteCent);
            $nuevoMontoCent = $montoCent - $reduccionCent;
            $restanteCent -= $reduccionCent;

            $nuevoEstado = $nuevoMontoCent <= $pagadoCent
                ? 'PAGADA'
                : ($pagadoCent > 0 ? 'PARCIAL' : 'PENDIENTE');

            $actualizaciones[] = [
                'idcuota' => (int) $cuota['idcuota'],
                'monto' => ImportesCotizacion::texto($nuevoMontoCent),
                'estado' => $nuevoEstado,
            ];
        }

        return $actualizaciones;
    }
}
