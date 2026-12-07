<?php

use App\Controllers\TiendaController;
use App\Services\ClienteRegistroService;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\Test\CIUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class ClienteRegistroControllerTest extends CIUnitTestCase
{
    #[DataProvider('resultados')]
    public function testRegistroSiempreRespondeIgualSinAutenticarNiGuardarPassword(bool $resultado): void
    {
        helper(['url', 'form']);
        session()->remove(['cliente_web', '_ci_old_input']);
        $servicio = $this->getMockBuilder(ClienteRegistroService::class)->disableOriginalConstructor()->onlyMethods(['registrar', 'errores'])->getMock();
        $servicio->method('errores')->willReturn([]);
        $servicio->expects($this->once())->method('registrar')->with([])->willReturn($resultado);
        $controller = $this->getMockBuilder(TiendaController::class)->onlyMethods(['registroClientes'])->getMock();
        $controller->method('registroClientes')->willReturn($servicio);
        $request = $this->getMockBuilder(IncomingRequest::class)->disableOriginalConstructor()->onlyMethods(['getPost'])->getMock();
        $request->method('getPost')->willReturn([]);
        $controller->initController($request, service('response'), service('logger'));
        $r = $controller->registrar();
        $this->assertStringEndsWith('/cliente/registro', $r->getHeaderLine('Location'));
        $this->assertSame(ClienteRegistroService::MENSAJE, session()->getFlashdata('mensaje'));
        $this->assertFalse(session()->has('cliente_web'));
        $this->assertFalse(session()->has('_ci_old_input'));
        session()->remove('mensaje');
    }

    public static function resultados(): array { return [[true], [false]]; }

    public function testRegistroInvalidoConservaLosCamposPeroNoLaPassword(): void
    {
        helper(['url', 'form']);
        session()->remove(['cliente_web', '_ci_old_input', 'error']);
        $datos = ['nombre' => 'Ana', 'email' => 'incorrecto', 'tipodoc' => 'DNI', 'numerodoc' => '123', 'telefono' => '999999999', 'direccion' => 'Av. Uno', 'clave' => 'secreto123'];
        $servicio = $this->getMockBuilder(ClienteRegistroService::class)->disableOriginalConstructor()->onlyMethods(['errores', 'registrar'])->getMock();
        $servicio->expects($this->once())->method('errores')->with($datos)->willReturn(['Ingresa un correo electrónico válido.']);
        $servicio->expects($this->never())->method('registrar');
        $controller = $this->getMockBuilder(TiendaController::class)->onlyMethods(['registroClientes'])->getMock();
        $controller->method('registroClientes')->willReturn($servicio);
        $request = $this->getMockBuilder(IncomingRequest::class)->disableOriginalConstructor()->onlyMethods(['getPost'])->getMock();
        $request->method('getPost')->willReturn($datos);
        $controller->initController($request, service('response'), service('logger'));

        $controller->registrar();

        $anteriores = session()->getFlashdata('_ci_old_input')['post'];
        $this->assertSame('Ana', $anteriores['nombre']);
        $this->assertArrayNotHasKey('clave', $anteriores);
        $this->assertSame('Ingresa un correo electrónico válido.', session()->getFlashdata('error'));
    }
}
