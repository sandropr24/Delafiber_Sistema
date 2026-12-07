<?php

namespace App\Controllers;

class CuentaController extends BaseController
{
    public function detallePedido(string $id)
    {
        if (!ctype_digit($id) || (int) $id <= 0) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $sesion = session('cliente_web');
        if (!$sesion || empty($sesion['id'])) {
            return redirect()->to(base_url('cliente/login'))->with('error', 'Inicia sesion para ver el detalle de tu pedido.');
        }

        $db = db_connect();
        $cuenta = $db->table('cliente_cuentas')
            ->select('idcliente_cuenta')
            ->where('idcliente_cuenta', (int) $sesion['id'])
            ->where('activo', 1)
            ->get()
            ->getRowArray();
        if (!$cuenta) {
            session()->remove('cliente_web');
            return redirect()->to(base_url('cliente/login'))->with('error', 'Inicia sesion nuevamente.');
        }

        $pedido = $db->table('pedido_web pw')
            ->select('p.idpedido, p.codigo, p.fecha, p.total, p.observaciones, e.estado, e.codigo AS estado_codigo, pw.modalidad, pw.direccion_entrega, pw.nombre_contacto, pw.telefono_contacto AS telefono')
            ->join('pedido p', 'p.idpedido = pw.idpedido')
            ->join('estadopedido e', 'e.idestado = p.idestado')
            ->where('pw.idpedido', (int) $id)
            ->where('pw.idcliente_cuenta', (int) $cuenta['idcliente_cuenta'])
            ->get()
            ->getRowArray();
        if (!$pedido) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $pedido['items'] = $db->table('detpedido')
            ->select("nombre_snapshot AS nombre, cantidad, (cantidad * preciounitario) AS importe")
            ->where('idpedido', (int) $pedido['idpedido'])
            ->get()
            ->getResultArray();

        return view('tienda/seguimiento', [
            'pedido' => $pedido,
            'carritoCantidad' => count(session('tienda_carrito') ?? []),
            'clienteWeb' => session('cliente_web'),
            'categoriasTienda' => (new \App\Services\TiendaCatalogoService())->categorias(),
            'busquedaGlobal' => '',
            'titulo' => $pedido['codigo'] . ' | Delafiber',
            'noIndex' => true,
            'referrerPolicy' => 'no-referrer',
        ]);
    }
}