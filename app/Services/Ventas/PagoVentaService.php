<?php

declare(strict_types=1);

namespace App\Services\Ventas;

use App\Libraries\CobroVenta;
use App\Libraries\DescuentoVenta;
use App\Libraries\ImportesCotizacion;
use App\Models\PagoVentaModel;
use App\Services\CronogramaCuotasService;
use App\Services\SoporteCobroService;
use App\Services\VoucherStorage;
use CodeIgniter\Database\BaseConnection;
use InvalidArgumentException;
use RuntimeException;

final class PagoVentaService
{
    public function __construct(private BaseConnection $db, private VoucherStorage $vouchers)
    {
    }

    public function preparar(array $dataVenta, array $detalles, array $pagos, array $archivosVoucher, string $formaPago, ?array $cotizacion, bool $hayRebajaManual = false): array
    {
        $importes = DescuentoVenta::calcular(
            $detalles,
            (string) ($dataVenta['tipodescuento'] ?? 'NINGUNO'),
            $dataVenta['valordescuento'] ?? '0',
            (string) ($dataVenta['motivodescuento'] ?? ''),
            $hayRebajaManual
        );
        $dataVenta = array_merge($dataVenta, $importes);
        if ($cotizacion) {
            $dataVenta = array_merge($dataVenta, ImportesCotizacion::desglosar($importes['total'], $cotizacion['porcentajeigv']), [
                'porcentajeigv' => $cotizacion['porcentajeigv'],
                'tipocambio' => $cotizacion['tipocambio'],
            ]);
        }
        if ($importes['tipodescuento'] !== 'NINGUNO') {
            $rol = $this->db->table('usuarios u')->select('roles.rol')->join('roles', 'roles.idrol = u.idrol')
                ->where('u.idusuario', (int) ($dataVenta['idvendedor'] ?? 0))->where('u.estado', 1)->get()->getRow('rol');
            if ($rol !== 'Administrador') {
                throw new InvalidArgumentException('Solo un administrador puede aplicar descuentos.');
            }
        }

        $preparados = $pagos
            ? (new SoporteCobroService($this->db, $this->vouchers))->preparar($pagos, $archivosVoucher, $dataVenta['total'], $formaPago === 'CONTADO')
            : [];
        $inicial = 0;
        foreach ($preparados as $pago) {
            $inicial += CobroVenta::centimos($pago['monto']);
        }
        if ($formaPago === 'ADELANTO_SALDO' && $inicial >= CobroVenta::centimos($dataVenta['total'])) {
            throw new InvalidArgumentException('Usa contado cuando el pago inicial cubre el total de la venta.');
        }
        $dataVenta['montoinicial'] = number_format($inicial / 100, 2, '.', '');
        $primeraFecha = (string) ($dataVenta['fechaprimervencimiento'] ?? '');
        unset($dataVenta['fechaprimervencimiento']);
        $cronograma = [];
        if ($formaPago === 'CUOTAS') {
            $cronograma = (new CronogramaCuotasService())->generar(
                $dataVenta['total'],
                $dataVenta['montoinicial'],
                $dataVenta['nrocuotas'] ?? null,
                (string) ($dataVenta['frecuenciacuotas'] ?? ''),
                $primeraFecha,
                substr((string) $dataVenta['fecha'], 0, 10)
            );
        } else {
            $dataVenta['nrocuotas'] = null;
            $dataVenta['frecuenciacuotas'] = null;
        }

        return ['venta' => $dataVenta, 'pagos' => $preparados, 'cronograma' => $cronograma];
    }

    public function registrar(int $idVenta, array $dataVenta, array $pagos, array $cronograma, array $apertura, array &$vouchersNuevos): void
    {
        foreach ($cronograma as $cuota) {
            if (!$this->db->table('cuotas')->insert(['idventa' => $idVenta] + $cuota)) {
                throw new RuntimeException('No se pudo guardar el cronograma de cuotas.');
            }
        }

        $modelo = new PagoVentaModel($this->db);
        foreach ($pagos as $pago) {
            $monto = (float) $pago['monto'];
            $voucher = null;
            if ($pago['archivo']) {
                $vouchersNuevos[] = $voucher = $this->vouchers->guardar($pago['archivo']);
            }
            if (!$modelo->insert([
                'idventa' => $idVenta,
                'idtipopago' => $pago['idtipopago'],
                'idusuariocobro' => $dataVenta['idcajero'],
                'idapertura' => $apertura['idapertura'],
                'idcuenta' => $pago['idcuenta'],
                'voucher' => $voucher,
                'monto' => $monto,
                'referencia' => $pago['referencia'] ?? null,
                'montorecibido' => $pago['montorecibido'] ?? $monto,
                'vuelto' => $pago['vuelto'] ?? 0.00,
                'fecha' => date('Y-m-d H:i:s'),
            ])) {
                throw new RuntimeException('No se pudo registrar el pago.');
            }
        }
    }
}
