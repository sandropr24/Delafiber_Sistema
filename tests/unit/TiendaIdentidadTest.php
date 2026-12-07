<?php

use App\Services\ClienteRegistroService;
use App\Services\PedidoCorreoTransportador;
use App\Services\PedidoWebCorreoService;
use App\Services\PedidoWebService;
use App\Services\PedidoWebWhatsAppService;
use CodeIgniter\Test\CIUnitTestCase;
use Tests\Support\Libraries\MemoryDatabaseTrait;

final class TiendaIdentidadTest extends CIUnitTestCase
{
    use MemoryDatabaseTrait;

    private function correo(): PedidoCorreoTransportador
    {
        return new class implements PedidoCorreoTransportador {
            public array $mensajes = [];
            public bool $fallar = false;
            public function enviar(string $destino, string $asunto, string $mensaje): void
            {
                if ($this->fallar) throw new RuntimeException('Fallo simulado');
                $this->mensajes[] = compact('destino', 'mensaje');
            }
        };
    }

    private function datos(): array
    {
        return [
            'email' => 'cliente@example.com', 'nombre' => 'Cliente de prueba', 'clave' => bin2hex(random_bytes(16)),
            'tipodoc' => 'DNI', 'numerodoc' => '00000001', 'telefono' => '999 999 999',
            'direccion' => 'Avenida Principal 123',
        ];
    }

    public function testRegistroQuedaActivoSinEnviarCorreo(): void
    {
        [$db, $estado] = $this->memoryDatabase(['personas' => [], 'cliente_cuentas' => []]);
        $correo = $this->correo();
        $servicio = new ClienteRegistroService($db);
        $datos = $this->datos();
        $this->assertTrue($servicio->registrar($datos));
        $cuenta = $estado->tablas['cliente_cuentas'][0];
        $persona = $estado->tablas['personas'][0];
        $this->assertSame(1, $cuenta['activo']);
        $this->assertSame('999 999 999', $persona['telefono']);
        $this->assertSame('Avenida Principal 123', $persona['direccion']);
        $this->assertNull($cuenta['email_verificado_en']);
        $this->assertTrue(password_verify($datos['clave'], $cuenta['clave_hash']));
        $this->assertNull($cuenta['verificacion_token_hash']);
        $this->assertNull($cuenta['verificacion_expira_en']);
        $this->assertSame([], $correo->mensajes);
    }

    public function testDniAjenoNoSeApropiaNiModificaLaPersonaYNoEnviaCorreo(): void
    {
        $original = ['idpersona' => 7, 'tipodoc' => 'DNI', 'numerodoc' => '00000001', 'email' => 'titular@example.com', 'nombres' => 'Titular'];
        [$db, $estado] = $this->memoryDatabase(['personas' => [$original], 'cliente_cuentas' => []]);
        $correo = $this->correo();
        $this->assertFalse((new ClienteRegistroService($db))->registrar($this->datos()));
        $this->assertSame([$original], $estado->tablas['personas']);
        $this->assertSame([], $estado->tablas['cliente_cuentas']);
        $this->assertSame([], $correo->mensajes);
    }

    public function testCorreoDuplicadoNoCambiaLaCuenta(): void
    {
        [$db, $estado] = $this->memoryDatabase(['personas' => [], 'cliente_cuentas' => []]);
        $servicio = new ClienteRegistroService($db);
        $servicio->registrar($this->datos());
        $antes = $estado->tablas;
        $this->assertFalse($servicio->registrar($this->datos()));
        $this->assertSame($antes, $estado->tablas);
    }

    public function testRegistroValidaLongitudSegunTipoDeDocumento(): void
    {
        [$db] = $this->memoryDatabase(['personas' => [], 'cliente_cuentas' => []]);
        $servicio = new ClienteRegistroService($db);
        $this->assertNotEmpty($servicio->errores(array_replace($this->datos(), ['tipodoc' => 'RUC', 'numerodoc' => '12345678'])));
        $this->assertSame([], $servicio->errores(array_replace($this->datos(), ['tipodoc' => 'RUC', 'numerodoc' => '20123456789'])));
    }

    public function testInvitadoNoSeVinculaPorDniYConservaContactoYHashDeSeguimiento(): void
    {
        $titular = ['idpersona' => 7, 'numerodoc' => '00000001', 'nombres' => 'Titular'];
        [$db, $estado] = $this->memoryDatabase([
            'personas' => [$titular], 'pedido' => [], 'pedido_web' => [], 'detpedido' => [], 'historial_pedido' => [],
            'usuarios' => [], 'roles' => [], 'usuario_local' => [],
            'productos' => [['idproducto' => 1, 'tipo' => 'PRODUCTO', 'nombre' => 'Equipo', 'precioventa' => '10.00', 'imagen' => null, 'controlaserie' => 0, 'unidad' => 'UND', 'estado' => 1]],
            'locales' => [['idlocal' => 1]], 'estadopedido' => [['idestado' => 1, 'codigo' => 'PENDIENTE']],
        ]);
        $correo = $this->correo();
        $service = new PedidoWebService($db, new PedidoWebCorreoService($db, $correo), new PedidoWebWhatsAppService(null, ''));
        $r = $service->crear($this->datos() + ['telefono' => '999999999', 'modalidad' => 'RECOJO', 'request_token' => str_repeat('a', 64)], [1 => '1']);
        $this->assertNull($estado->tablas['pedido'][0]['idpersona']);
        $this->assertSame([$titular], $estado->tablas['personas']);
        $this->assertSame('cliente@example.com', $estado->tablas['pedido_web'][0]['email_contacto']);
        $this->assertSame(hash('sha256', $r['token']), $estado->tablas['pedido_web'][0]['token_seguimiento_hash']);
        $this->assertCount(1, $correo->mensajes);
        $r = $service->crear($this->datos() + ['telefono' => '999999999', 'modalidad' => 'RECOJO', 'request_token' => str_repeat('b', 64)], [1 => '1'], ['idcliente_cuenta' => 2, 'idpersona' => 7]);
        $this->assertSame(7, $estado->tablas['pedido'][1]['idpersona']);
    }
}
