<?php

use App\Services\ServicioConsultaService;
use CodeIgniter\Test\CIUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class ServicioAtencionTest extends CIUnitTestCase
{
    #[DataProvider('tiposValidos')]
    public function testTiposExcluyentesValidos(string $tipo, int $venta, int $garantia, bool $interna): void
    {
        ServicioConsultaService::validarTipoAtencion($tipo, $venta, $garantia, $interna);
        $this->assertSame($tipo, ServicioConsultaService::tipoAtencion(['idventa' => $venta, 'idgarantia' => $garantia, 'interna_autorizada_por' => $interna ? 7 : null]));
    }

    public static function tiposValidos(): array
    {
        return [['VENTA', 1, 0, false], ['INDEPENDIENTE', 0, 0, false], ['GARANTIA', 0, 2, false], ['INTERNO', 0, 0, true]];
    }

    #[DataProvider('combinacionesInvalidas')]
    public function testRechazaCombinacionesIncompatibles(string $tipo, int $venta, int $garantia, bool $interna): void
    {
        $this->expectException(RuntimeException::class);
        ServicioConsultaService::validarTipoAtencion($tipo, $venta, $garantia, $interna);
    }

    public static function combinacionesInvalidas(): array
    {
        return [
            ['VENTA', 0, 0, false], ['VENTA', 1, 2, false], ['VENTA', 1, 0, true],
            ['GARANTIA', 0, 0, false], ['GARANTIA', 0, 2, true], ['GARANTIA', 1, 2, false],
            ['INDEPENDIENTE', 1, 0, false], ['INDEPENDIENTE', 0, 2, false], ['INDEPENDIENTE', 0, 0, true],
            ['INTERNO', 0, 0, false], ['INTERNO', 1, 0, true], ['INTERNO', 0, 2, true],
            ['', 0, 0, false], ['OTRO', 0, 0, false], ['INDEPENDIENTE', -1, 0, false],
        ];
    }

    public function testGarantiasEInternosHistoricosNoSonAltasManuales(): void
    {
        foreach ([['GARANTIA', 0, 2, false], ['INTERNO', 0, 0, true]] as [$tipo, $venta, $garantia, $interna]) {
            try { ServicioConsultaService::validarRegistroManual($tipo, $venta, $garantia, $interna); $this->fail('No debe admitir este origen manualmente.'); }
            catch (RuntimeException $e) { $this->assertStringContainsString('registro manual', $e->getMessage()); }
            // El reconocimiento histórico sigue vigente para permisos y cobros.
            $this->assertSame($tipo, ServicioConsultaService::tipoAtencion(['idventa' => $venta, 'idgarantia' => $garantia, 'interna_autorizada_por' => $interna ? 7 : null]));
        }
        ServicioConsultaService::validarRegistroManual('VENTA', 1, 0, false);
        ServicioConsultaService::validarRegistroManual('INDEPENDIENTE', 0, 0, false);
    }
}
