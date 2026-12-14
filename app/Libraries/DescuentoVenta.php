<?php

namespace App\Libraries;

final class DescuentoVenta
{
    private static function centimos($valor, string $campo): int
    {
        $texto = trim((string) $valor);
        if (!preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D', $texto)) {
            throw new \InvalidArgumentException("{$campo} debe tener como máximo dos decimales.");
        }
        [$entero, $decimal] = array_pad(explode('.', $texto, 2), 2, '');
        return (int) $entero * 100 + (int) str_pad($decimal, 2, '0');
    }

    public static function calcular(array $detalles, string $tipo, $valor, string $motivo, bool $permitirMotivo = false): array
    {
        if (!$detalles) {
            throw new \InvalidArgumentException('Agrega al menos un artículo.');
        }

        $subtotalCentimos = 0;
        foreach ($detalles as $item) {
            $precio = self::centimos($item['precioventa'] ?? '', 'El precio de venta');
            $cantidad = self::centimos($item['cantidad'] ?? '', 'La cantidad');
            if ($precio <= 0 || $cantidad <= 0) {
                throw new \InvalidArgumentException('La cantidad y el precio deben ser mayores que cero.');
            }
            $subtotalCentimos += intdiv($precio * $cantidad + 50, 100);
            if ($subtotalCentimos > 9999999999) {
                throw new \InvalidArgumentException('El importe de la venta supera el máximo permitido.');
            }
        }

        if ($tipo === 'NINGUNO') {
            if (self::centimos($valor, 'El descuento') !== 0 || (!$permitirMotivo && trim($motivo) !== '')) {
                throw new \InvalidArgumentException('Selecciona un tipo de descuento para aplicarlo.');
            }
            $descuentoCentimos = 0;
            $valorNormalizado = '0.00';
            $motivo = trim($motivo);
        } elseif (in_array($tipo, ['PORCENTAJE', 'MONTO'], true)) {
            $unidades = self::centimos($valor, 'El valor del descuento');
            if ($unidades <= 0) {
                throw new \InvalidArgumentException('Ingresa un descuento mayor que cero.');
            }
            $motivo = trim($motivo);
            $longitudMotivo = function_exists('mb_strlen') ? mb_strlen($motivo) : strlen($motivo);
            if ($longitudMotivo < 5 || $longitudMotivo > 300) {
                throw new \InvalidArgumentException('El motivo del descuento debe tener entre 5 y 300 caracteres.');
            }
            if ($tipo === 'PORCENTAJE') {
                if ($unidades > 10000) {
                    throw new \InvalidArgumentException('El descuento no puede superar el 100 %.');
                }
                $descuentoCentimos = intdiv($subtotalCentimos * $unidades + 5000, 10000);
            } else {
                $descuentoCentimos = $unidades;
            }
            $valorNormalizado = number_format($unidades / 100, 2, '.', '');
        } else {
            throw new \InvalidArgumentException('Tipo de descuento no válido.');
        }

        if ($descuentoCentimos >= $subtotalCentimos) {
            throw new \InvalidArgumentException('El descuento debe ser menor que el subtotal de la venta.');
        }

        return [
            'subtotal' => number_format($subtotalCentimos / 100, 2, '.', ''),
            'descuento' => number_format($descuentoCentimos / 100, 2, '.', ''),
            'total' => number_format(($subtotalCentimos - $descuentoCentimos) / 100, 2, '.', ''),
            'tipodescuento' => $tipo,
            'valordescuento' => $valorNormalizado,
            'motivodescuento' => $motivo !== '' ? $motivo : null,
        ];
    }

    public static function prorratear(array $detalles, string $descuento): array
    {
        $descuentoCentimos = self::centimos($descuento, 'El descuento');
        if ($descuentoCentimos === 0) {
            return array_fill_keys(array_keys($detalles), '0.00');
        }

        $importes = [];
        $subtotalCentimos = 0;
        $maxIndice = null;
        $maxImporte = -1;
        foreach ($detalles as $indice => $item) {
            $precio = self::centimos($item['precioventa'] ?? '', 'El precio de venta');
            $cantidad = self::centimos($item['cantidad'] ?? '', 'La cantidad');
            $importe = intdiv($precio * $cantidad + 50, 100);
            $importes[$indice] = $importe;
            $subtotalCentimos += $importe;
            if ($importe > $maxImporte) {
                $maxImporte = $importe;
                $maxIndice = $indice;
            }
        }

        $asignados = [];
        $acumulado = 0;
        foreach ($importes as $indice => $importe) {
            $linea = $subtotalCentimos > 0 ? intdiv($descuentoCentimos * $importe, $subtotalCentimos) : 0;
            $asignados[$indice] = $linea;
            $acumulado += $linea;
        }
        if ($maxIndice !== null) {
            $asignados[$maxIndice] += $descuentoCentimos - $acumulado;
        }

        $resultado = [];
        foreach ($asignados as $indice => $centimos) {
            $resultado[$indice] = number_format($centimos / 100, 2, '.', '');
        }
        return $resultado;
    }

    public static function prorratearComponentes(array $componentes, string $descuento): array
    {
        $descuentoCentimos = self::centimos($descuento, 'El descuento');
        if ($descuentoCentimos === 0) {
            return array_fill_keys(array_keys($componentes), '0.00');
        }

        $importes = [];
        $subtotalCentimos = 0;
        $maxIndice = null;
        $maxImporte = -1;
        foreach ($componentes as $indice => $componente) {
            $precio = self::centimos($componente['precioventa'] ?? '0.00', 'El precio del componente');
            $cantidad = self::centimos($componente['cantidad'] ?? '0.00', 'La cantidad del componente');
            $importe = intdiv($precio * $cantidad + 50, 100);
            $importes[$indice] = $importe;
            $subtotalCentimos += $importe;
            if ($importe > $maxImporte) {
                $maxImporte = $importe;
                $maxIndice = $indice;
            }
        }

        if ($subtotalCentimos <= 0) {
            $claves = array_keys($componentes);
            if (!$claves) {
                return [];
            }
            $resultado = array_fill_keys($claves, '0.00');
            $resultado[$claves[array_key_last($claves)]] = number_format($descuentoCentimos / 100, 2, '.', '');
            return $resultado;
        }

        $asignados = [];
        $acumulado = 0;
        foreach ($importes as $indice => $importe) {
            $asignados[$indice] = intdiv($descuentoCentimos * $importe, $subtotalCentimos);
            $acumulado += $asignados[$indice];
        }
        if ($maxIndice !== null) {
            $asignados[$maxIndice] += $descuentoCentimos - $acumulado;
        }

        $resultado = [];
        foreach ($asignados as $indice => $centimos) {
            $resultado[$indice] = number_format($centimos / 100, 2, '.', '');
        }
        return $resultado;
    }

    public static function validarTopeSinCosto(
        array $detalles,
        array $costos,
        array $descuentosLinea,
        float $porcentajeMax = 0.20,
        array $descuentosComponentes = [],
        array $componentesPorDetalle = []
    ): void
    {
        $subtotalSinCosto = 0;
        $descuentoSinCosto = 0;
        foreach ($detalles as $indice => $item) {
            if (isset($componentesPorDetalle[$indice]) && $componentesPorDetalle[$indice]) {
                foreach ($componentesPorDetalle[$indice] as $componenteIndice => $componente) {
                    if ((float) ($componente['costounitario'] ?? 0) <= 0) {
                        $precio = self::centimos($componente['precioventa'] ?? '0.00', 'El precio del componente');
                        $cantidad = self::centimos($componente['cantidad'] ?? '0.00', 'La cantidad del componente');
                        $subtotalSinCosto += intdiv($precio * $cantidad + 50, 100);
                        $descuentoSinCosto += self::centimos(
                            $descuentosComponentes[$indice][$componente['idproducto']] ?? '0.00',
                            'El descuento del componente'
                        );
                    }
                }
                continue;
            }
            if ((float) ($costos[$indice] ?? 0) <= 0) {
                $precio = self::centimos($item['precioventa'] ?? '', 'El precio de venta');
                $cantidad = self::centimos($item['cantidad'] ?? '', 'La cantidad');
                $subtotalSinCosto += intdiv($precio * $cantidad + 50, 100);
                $descuentoSinCosto += self::centimos($descuentosLinea[$indice] ?? '0.00', 'El descuento');
            }
        }
        if ($subtotalSinCosto > 0) {
            $tasa = (int) round($porcentajeMax * 10000);
            $limiteCentimos = intdiv($subtotalSinCosto * $tasa + 5000, 10000);
            if ($descuentoSinCosto > $limiteCentimos) {
                throw new \InvalidArgumentException('El descuento supera el máximo permitido para servicios sin costo registrado.');
            }
        }
    }
}
