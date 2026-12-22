<?php

declare(strict_types=1);

namespace App\Services;

use App\Services\Ventas\ComprobanteService;
use App\Services\Ventas\PagoVentaService;
use App\Services\Ventas\StockSerieService;
use App\Services\Ventas\VentaConsultaService;
use App\Services\Ventas\VentaRegistroService;
use CodeIgniter\Database\BaseConnection;

class VentaService
{
    private VentaConsultaService $consultas;
    private VentaRegistroService $registro;

    public function __construct(?BaseConnection $db = null, ?VoucherStorage $vouchers = null)
    {
        $db ??= db_connect();
        $vouchers ??= new VoucherStorage();
        $stock = new StockSerieService($db);
        $this->consultas = new VentaConsultaService($db, $stock);
        $this->registro = new VentaRegistroService(
            $db,
            $vouchers,
            new ComprobanteService($db),
            new PagoVentaService($db, $vouchers),
            $stock
        );
    }

    public function registrarServicio(array $orden, array $materiales, array $datos, string $total, int $usuario, string $token, bool $incluirServicio = true): int
    {
        return $this->registro->registrarServicio($orden, $materiales, $datos, $total, $usuario, $token, $incluirServicio);
    }

    public function historial(array $filtros, bool $puedeAutorizar, int $idUsuario = 0): array
    {
        return $this->consultas->historial($filtros, $puedeAutorizar, $idUsuario);
    }

    public function carteraCuotas(string $estado, string $q, int $idUsuario = 0): array
    {
        return $this->consultas->carteraCuotas($estado, $q, $idUsuario);
    }

    public function prepararFormulario(int $idUsuario, int $idPedido, int $idCotizacion, bool $desdePedido, bool $desdeCotizacion): array
    {
        return $this->consultas->prepararFormulario($idUsuario, $idPedido, $idCotizacion, $desdePedido, $desdeCotizacion);
    }

    public function obtenerDetalle(int $idventa, int $idUsuario = 0): ?array
    {
        return $this->consultas->obtenerDetalle($idventa, $idUsuario);
    }

    public function registrar($dataVenta, $detalles, $pagos, $entrega = null, array $archivosVoucher = []): bool
    {
        return $this->registro->registrar($dataVenta, $detalles, $pagos, $entrega, $archivosVoucher);
    }
}
