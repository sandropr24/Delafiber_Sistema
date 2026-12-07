<?php

namespace App\Controllers;

use App\Libraries\FiltrosTienda;
use App\Services\PedidoWebService;
use App\Services\TiendaCarritoService;
use App\Services\TiendaCatalogoService;
use App\Services\LoginAttemptService;
use InvalidArgumentException;

class TiendaController extends BaseController
{
    private function datosLayout(array $datos = []): array
    {
        if (!empty($datos['noIndex'])) {
            $this->response->setHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
        }
        if (!empty($datos['referrerPolicy'])) {
            $this->response->setHeader('Referrer-Policy', $datos['referrerPolicy']);
        }
        $carrito = session('tienda_carrito') ?? [];
        return $datos + [
            'carritoCantidad' => count($carrito),
            'clienteWeb' => session('cliente_web'),
            'categoriasTienda' => (new TiendaCatalogoService())->categorias(),
            'busquedaGlobal' => FiltrosTienda::normalizar($this->request->getGet() ?? [])['q'],
        ];
    }

    public function catalogo()
    {
        $filtros = FiltrosTienda::normalizar($this->request->getGet() ?? []);
        $pagina = $this->request->getGet('pagina');
        $pagina = is_scalar($pagina) ? max(1, (int) $pagina) : 1;
        $catalogo = new TiendaCatalogoService();
        $resultado = $catalogo->listar($filtros['q'], $filtros['tipo'], $pagina, $filtros['categoria'], 12, $filtros);
        return view('tienda/catalogo', $this->datosLayout($resultado + $filtros + [
            'filtrosCatalogo' => $filtros, 'marcasTienda' => $catalogo->marcas(),
            'ordenesCatalogo' => FiltrosTienda::ORDENES, 'titulo' => 'Catálogo | Delafiber',
        ]));
    }

    public function detalle(int $id)
    {
        $catalogo = new TiendaCatalogoService();
        $producto = $catalogo->obtener($id);
        if (!$producto) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }
        $componentes = $producto['tipo'] === 'COMBO' ? $catalogo->componentes($id) : [];
        return view('tienda/detalle', $this->datosLayout(compact('producto', 'componentes') + [
            'titulo' => $producto['nombre'] . ' | Delafiber',
            'descripcionPagina' => $producto['descripcion'] ?: $producto['nombre'] . '. Consulta características y coordina tu pedido con DELAFIBER.',
        ]));
    }

    public function carrito()
    {
        $resumen = (new TiendaCarritoService())->resolver(session('tienda_carrito') ?? []);
        if ($resumen['no_disponibles']) {
            $carrito = session('tienda_carrito') ?? [];
            foreach ($resumen['no_disponibles'] as $id) unset($carrito[$id]);
            session()->set('tienda_carrito', $carrito);
            session()->setFlashdata('error', 'Se retiraron articulos que ya no estan disponibles.');
        }
        return view('tienda/carrito', $this->datosLayout(compact('resumen') + ['titulo' => 'Carrito | Delafiber', 'noIndex' => true]));
    }

    public function agregarCarrito()
    {
        try {
            $id = $this->request->getPost('idproducto');
            if (!is_scalar($id) || !ctype_digit((string) $id) || strlen((string) $id) > 10 || (float) $id > 2147483647) {
                throw new InvalidArgumentException('El artículo no está disponible.');
            }
            $resultado = $this->servicioCarrito()->agregar(
                session('tienda_carrito') ?? [], (int) $id, $this->request->getPost('cantidad')
            );
            session()->set('tienda_carrito', $resultado['carrito']);
            $mensaje = 'Producto agregado al carrito.';
            if ($resultado['retirados']) $mensaje .= ' Se retiraron artículos que ya no están disponibles.';
            if ($this->request->isAJAX()) {
                $producto = $resultado['producto'];
                return $this->respuestaCarrito([
                    'success' => true, 'mensaje' => $mensaje,
                    'carrito' => [
                        'cantidad' => $resultado['resumen']['cantidad'],
                        'total' => $resultado['resumen']['total'],
                    ],
                    'producto' => [
                        'idproducto' => (int) $producto['idproducto'], 'nombre' => $producto['nombre'],
                        'cantidad_agregada' => $resultado['cantidad_agregada'],
                        'cantidad' => $producto['cantidad'], 'unidad' => $producto['unidad'] ?: 'unidad',
                        'imagen' => !empty($producto['imagen'])
                            ? base_url('uploads/productos/' . rawurlencode(basename($producto['imagen'])))
                            : null,
                    ],
                ]);
            }
            return redirect()->to(base_url('carrito'))->with('mensaje', $mensaje);
        } catch (\Throwable $e) {
            $mensaje = $e instanceof InvalidArgumentException ? $e->getMessage() : 'No se pudo actualizar el carrito.';
            if ($this->request->isAJAX()) {
                return $this->respuestaCarrito(['success' => false, 'mensaje' => $mensaje], $e instanceof InvalidArgumentException ? 422 : 500);
            }
            return redirect()->back()->with('error', $mensaje);
        }
    }

    protected function servicioCarrito(): TiendaCarritoService
    {
        return new TiendaCarritoService();
    }

    private function respuestaCarrito(array $datos, int $estado = 200)
    {
        return $this->response->setStatusCode($estado)->setHeader('Cache-Control', 'private, no-store')
            ->setJSON($datos + ['csrf' => ['name' => csrf_token(), 'hash' => csrf_hash()]]);
    }

    public function actualizarCarrito()
    {
        $cantidades = $this->request->getPost('cantidades');
        try {
            if (!is_array($cantidades)) throw new InvalidArgumentException('Carrito invalido.');
            $carrito = [];
            foreach ($cantidades as $id => $cantidad) {
                $idTexto = is_string($id) || is_int($id) ? (string) $id : '';
                if (!ctype_digit($idTexto) || strlen($idTexto) > 10 || (float) $idTexto <= 0 || (float) $idTexto > 2147483647) {
                    throw new InvalidArgumentException('Carrito invalido.');
                }
                if (!is_scalar($cantidad) || (float) $cantidad <= 0) {
                    throw new InvalidArgumentException('Revisa las cantidades ingresadas.');
                }
                $carrito[(int) $id] = TiendaCarritoService::cantidad($cantidad);
            }
            $resumen = (new TiendaCarritoService())->resolver($carrito);
            foreach ($resumen['no_disponibles'] as $id) {
                unset($carrito[$id]);
            }
            session()->set('tienda_carrito', $carrito);
            $mensaje = $resumen['no_disponibles']
                ? 'Carrito actualizado. Se retiraron artículos que ya no están disponibles.'
                : 'Carrito actualizado.';
            return redirect()->to(base_url('carrito'))->with('mensaje', $mensaje);
        } catch (\Throwable $e) {
            return redirect()->to(base_url('carrito'))->with('error', 'Revisa las cantidades ingresadas.');
        }
    }

    public function eliminarCarrito(int $id)
    {
        $carrito = session('tienda_carrito') ?? [];
        unset($carrito[$id]);
        session()->set('tienda_carrito', $carrito);
        return redirect()->to(base_url('carrito'))->with('mensaje', 'Articulo retirado.');
    }

    public function checkout()
    {
        $resumen = (new TiendaCarritoService())->resolver(session('tienda_carrito') ?? []);
        if (!$resumen['items']) return redirect()->to(base_url('carrito'))->with('error', 'Tu carrito esta vacio.');
        $cuenta = $this->cuentaActual();
        $tokenCheckout = (string) session('tienda_checkout_token');
        if (!preg_match('/^[a-f0-9]{64}$/D', $tokenCheckout)) {
            $tokenCheckout = bin2hex(random_bytes(32));
            session()->set('tienda_checkout_token', $tokenCheckout);
        }
        return view('tienda/checkout', $this->datosLayout(compact('resumen', 'cuenta', 'tokenCheckout') + ['titulo' => 'Finalizar pedido | Delafiber', 'noIndex' => true]));
    }

    public function confirmarCheckout()
    {
        $token = '';
        try {
            $datos = $this->request->getPost();
            $token = (string) ($datos['request_token'] ?? '');
            if (preg_match('/^[a-f0-9]{64}$/D', $token)) {
                $seguimientoPrevio = session('tienda_ultimo_pedido_' . $token);
                if (is_string($seguimientoPrevio) && preg_match('/^[a-f0-9]{64}$/D', $seguimientoPrevio)) {
                    return redirect()->to(base_url('seguimiento/' . $seguimientoPrevio))
                        ->with('mensaje', 'Pedido recibido correctamente. Guarda este enlace para consultar su estado.');
                }
            }
            $tokenSesion = (string) session('tienda_checkout_token');
            if (!preg_match('/^[a-f0-9]{64}$/D', $token) || !hash_equals($tokenSesion, $token)) {
                throw new InvalidArgumentException('La solicitud de compra expiro. Recarga el checkout.');
            }
            $resultado = (new PedidoWebService())->crear($datos, session('tienda_carrito') ?? [], $this->cuentaActual());
            session()->set('tienda_ultimo_pedido_' . $token, $resultado['token']);
            session()->remove('tienda_carrito');
            session()->remove('tienda_checkout_token');
            return redirect()->to(base_url('seguimiento/' . $resultado['token']))
                ->with('mensaje', 'Pedido recibido correctamente. Guarda este enlace para consultar su estado.');
        } catch (\Throwable $e) {
            if (preg_match('/^[a-f0-9]{64}$/D', $token)) {
                $seguimientoPrevio = session('tienda_ultimo_pedido_' . $token);
                if (is_string($seguimientoPrevio) && preg_match('/^[a-f0-9]{64}$/D', $seguimientoPrevio)) {
                    return redirect()->to(base_url('seguimiento/' . $seguimientoPrevio))
                        ->with('mensaje', 'Pedido recibido correctamente. Guarda este enlace para consultar su estado.');
                }
                if (db_connect()->table('pedido')->select('idpedido')->where('request_token', $token)->get()->getRowArray()) {
                    session()->remove('tienda_carrito');
                    session()->remove('tienda_checkout_token');
                    return redirect()->to(base_url('carrito'))
                        ->with('mensaje', 'Tu pedido ya fue registrado. Revisa tu correo para consultar el enlace de seguimiento.');
                }
            }
            log_message('error', 'Pedido web: ' . $e->getMessage());
            return redirect()->to(base_url('checkout'))->withInput()->with('error', $e instanceof InvalidArgumentException ? $e->getMessage() : 'No se pudo registrar el pedido. Intenta nuevamente.');
        }
    }

    public function seguimiento(string $token)
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $token)) throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        $pedido = db_connect()->table('pedido_web pw')
            ->select('p.idpedido, p.codigo, p.fecha, p.total, ep.estado, ep.codigo AS estado_codigo, pw.modalidad, pw.direccion_entrega, pw.nombre_contacto')
            ->join('pedido p', 'p.idpedido = pw.idpedido')
            ->join('estadopedido ep', 'ep.idestado = p.idestado')
            ->where('pw.token_seguimiento_hash', hash('sha256', $token))->get()->getRowArray();
        if (!$pedido) throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        $pedido = $this->estadoEfectivoSeguimiento((int) $pedido['idpedido'], $pedido);
        $pedido['items'] = db_connect()->table('detpedido')
            ->select("nombre_snapshot AS nombre, cantidad, (cantidad * preciounitario) AS importe")
            ->where('idpedido', (int) $pedido['idpedido'])
            ->get()->getResultArray();
        return view('tienda/seguimiento', $this->datosLayout(compact('pedido', 'token') + ['titulo' => $pedido['codigo'] . ' | Delafiber', 'noIndex' => true, 'referrerPolicy' => 'no-referrer']));
    }

    public function estadoSeguimiento(string $token)
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $token)) {
            return $this->response->setStatusCode(404)->setJSON(['error' => 'Pedido no encontrado']);
        }
        $pedido = db_connect()->table('pedido_web pw')
            ->select('p.idpedido, p.codigo, p.fecha, p.total, ep.estado, ep.codigo AS estado_codigo, pw.modalidad, pw.direccion_entrega, pw.nombre_contacto')
            ->join('pedido p', 'p.idpedido = pw.idpedido')
            ->join('estadopedido ep', 'ep.idestado = p.idestado')
            ->where('pw.token_seguimiento_hash', hash('sha256', $token))->get()->getRowArray();
        if (!$pedido) {
            return $this->response->setStatusCode(404)->setJSON(['error' => 'Pedido no encontrado']);
        }
        $pedido = $this->estadoEfectivoSeguimiento((int) $pedido['idpedido'], $pedido);
        return $this->response
            ->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, private, max-age=0')
            ->setHeader('Pragma', 'no-cache')
            ->setHeader('Expires', '0')
            ->setJSON([
                'estado_codigo' => $pedido['estado_codigo'],
                'estado' => $pedido['estado'],
            ]);
    }

    private function estadoEfectivoSeguimiento(int $idPedido, array $pedido): array
    {
        $entrega = db_connect()->table('ventas v')
            ->select('en.estado')
            ->join('entregas en', 'en.idventa = v.idventa')
            ->where('v.idpedido', $idPedido)
            ->orderBy('en.identrega', 'DESC')
            ->get(1)
            ->getRowArray();
        if (!$entrega) {
            return $pedido;
        }

        $estadoEntrega = strtoupper((string) ($entrega['estado'] ?? ''));
        if ($estadoEntrega === 'ENTREGADO') {
            $pedido['estado_codigo'] = 'ENTREGADO';
            $pedido['estado'] = 'Entregado';
        } elseif (in_array($estadoEntrega, ['EN_CAMINO', 'INCIDENCIA', 'RECHAZADO', 'REPROGRAMADO'], true)) {
            $pedido['estado_codigo'] = 'EN_PREPARACION';
            $pedido['estado'] = 'En preparación';
        } elseif ($estadoEntrega === 'CANCELADO') {
            $pedido['estado_codigo'] = 'CANCELADO';
            $pedido['estado'] = 'Cancelado';
        }
        return $pedido;
    }

    public function login()
    {
        if (session('cliente_web')) return redirect()->to(base_url('cuenta'));
        return view('tienda/login', $this->datosLayout(['titulo' => 'Ingresar | Delafiber', 'noIndex' => true]));
    }

    public function autenticar()
    {
        $email = $this->request->getPost('email');
        $clave = $this->request->getPost('clave');
        $email = is_string($email) ? mb_strtolower(trim($email)) : '';
        $clave = is_string($clave) ? $clave : '';
        $cuenta = strlen($email) <= 100 && strlen($clave) <= 72 ? $this->cuentaLogin($email) : null;
        $resultado = $this->intentosLogin()->intentar('cliente', $email, $this->request->getIPAddress(), $clave,
            $cuenta['clave_hash'] ?? null, (int) ($cuenta['activo'] ?? 0) === 1);
        if ($resultado !== LoginAttemptService::OK) return redirect()->to(base_url('cliente/login'))->with('error',
            $resultado === LoginAttemptService::BLOQUEADO ? 'Demasiados intentos fallidos. Espera cinco minutos.' : 'Correo o clave incorrectos.');
        session()->regenerate(true);
        session()->set('cliente_web', ['id' => (int) $cuenta['idcliente_cuenta'], 'email' => $cuenta['email']]);
        db_connect()->table('cliente_cuentas')->where('idcliente_cuenta', $cuenta['idcliente_cuenta'])->update(['ultimo_acceso' => date('Y-m-d H:i:s')]);
        return redirect()->to(base_url('cuenta'));
    }

    protected function cuentaLogin(string $email): ?array
    {
        return db_connect()->table('cliente_cuentas')->where('email', $email)->get()->getRowArray();
    }

    protected function intentosLogin(): LoginAttemptService { return new LoginAttemptService(); }

    public function registro()
    {
        if (session('cliente_web')) return redirect()->to(base_url('cuenta'));
        return view('tienda/registro', $this->datosLayout(['titulo' => 'Crear cuenta | Delafiber', 'noIndex' => true]));
    }

    public function registrar()
    {
        $datos = $this->request->getPost() ?? [];
        $servicio = $this->registroClientes();
        $errores = $servicio->errores($datos);
        if ($errores) {
            $campos = array_intersect_key($datos, array_flip(['nombre', 'email', 'tipodoc', 'numerodoc', 'telefono', 'direccion']));
            session()->setFlashdata('_ci_old_input', ['get' => [], 'post' => $campos]);
            return redirect()->to(base_url('cliente/registro'))->with('error', implode(' ', $errores));
        }
        $servicio->registrar($datos);
        return redirect()->to(base_url('cliente/registro'))->with('mensaje', \App\Services\ClienteRegistroService::MENSAJE);
    }

    protected function registroClientes(): \App\Services\ClienteRegistroService
    {
        return new \App\Services\ClienteRegistroService();
    }

    public function cuenta()
    {
        $cuenta = $this->cuentaActual();
        if (!$cuenta) return redirect()->to(base_url('cliente/login'))->with('error', 'Inicia sesion para ver tus pedidos.');
        $pedidos = db_connect()->table('pedido_web pw')->select('p.idpedido, p.codigo, p.fecha, p.total, e.estado, e.codigo AS estado_codigo, pw.modalidad')
            ->join('pedido p', 'p.idpedido = pw.idpedido')->join('estadopedido e', 'e.idestado = p.idestado')
            ->where('pw.idcliente_cuenta', $cuenta['idcliente_cuenta'])->orderBy('p.idpedido', 'DESC')->get()->getResultArray();
        return view('tienda/cuenta', $this->datosLayout(compact('cuenta', 'pedidos') + ['titulo' => 'Mi cuenta | Delafiber', 'noIndex' => true]));
    }

    public function logout()
    {
        session()->remove('cliente_web');
        session()->regenerate(true);
        return redirect()->to(base_url('/'));
    }

    private function cuentaActual(): ?array
    {
        $sesion = session('cliente_web');
        if (!$sesion || empty($sesion['id'])) return null;
        return db_connect()->table('cliente_cuentas c')->select('c.idcliente_cuenta, c.idpersona, c.email, p.nombres, p.apellidos, p.razonsocial, p.tipodoc, p.numerodoc, p.telefono, p.direccion')
            ->join('personas p', 'p.idpersona = c.idpersona')->where('c.idcliente_cuenta', (int) $sesion['id'])->where('c.activo', 1)->get()->getRowArray() ?: null;
    }
}
