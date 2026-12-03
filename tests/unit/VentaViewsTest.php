<?php

use CodeIgniter\Test\CIUnitTestCase;

final class VentaViewsTest extends CIUnitTestCase
{
    public function testEntregaSeRenderizaConLosDatosPreparadosPorLaVistaPrincipal(): void
    {
        $html = view('ventas/partials/entrega_venta', [
            'entregaFormulario' => [
                'tipoentrega' => 'DOMICILIO',
                'direccion_entrega' => 'Avenida Principal 123',
                'telefono_entrega' => '999999999',
                'referencia_entrega' => 'Puerta azul',
            ],
            'tecnicosEntrega' => [
                ['idtecnico' => 7, 'nombres' => 'Ana', 'apellidos' => 'Prueba'],
            ],
        ], ['saveData' => false]);

        $this->assertStringContainsString('value="DOMICILIO" selected', $html);
        $this->assertStringContainsString('Avenida&#x20;Principal&#x20;123', $html);
        $this->assertStringContainsString('999999999', $html);
        $this->assertStringContainsString('Ana Prueba', $html);
    }
}
