<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use InvalidArgumentException;
use RuntimeException;

class PedidoWebService
{
    public function __construct(
        private ?BaseConnection $db = null,
        private ?PedidoWebCorreoService $correos = null,
        private ?PedidoWebWhatsAppService $whatsApp = null
    )
    {
        $this->db ??= db_connect();
        $this->correos ??= new PedidoWebCorreoService($this->db);
        $this->whatsApp ??= new PedidoWebWhatsAppService();
    }

    public function crear(array $datos, array $carrito, ?array $cuenta = null): array
    {
        $resumen = (new TiendaCarritoService($this->db))->resolver($carrito);
        if (!$resumen['items'] || $resumen['no_disponibles']) {
            throw new InvalidArgumentException('El carrito contiene articulos no disponibles. Revisalo antes de continuar.');
        }
        $modalidad = (string) ($datos['modalidad'] ?? '');
        if (!in_array($modalidad, ['RECOJO', 'DOMICILIO'], true)) {
            throw new InvalidArgumentException('Selecciona una modalidad de entrega valida.');
        }
        $nombre = mb_substr(trim((string) ($datos['nombre'] ?? '')), 0, 150);
        $email = mb_strtolower(mb_substr(trim((string) ($datos['email'] ?? '')), 0, 100));
        $telefono = mb_substr(trim((string) ($datos['telefono'] ?? '')), 0, 20);
        $tipodoc = (string) ($datos['tipodoc'] ?? '');
        $documento = mb_substr(trim((string) ($datos['numerodoc'] ?? '')), 0, 20);
        $direccion = mb_substr(trim((string) ($datos['direccion'] ?? '')), 0, 200);
        $observaciones = mb_substr(trim((string) ($datos['observaciones'] ?? '')), 0, 500);
        if (mb_strlen($nombre) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL) || !preg_match('/^[0-9+() -]{6,20}$/D', $telefono)) {
            throw new InvalidArgumentException('Completa nombre, correo y telefono validos.');
        }
        $documentoValido = match ($tipodoc) {
            'DNI' => preg_match('/^[0-9]{8}$/D', $documento) === 1,
            'RUC' => preg_match('/^[0-9]{11}$/D', $documento) === 1,
            'CE', 'PASAPORTE' => preg_match('/^[A-Za-z0-9-]{5,20}$/D', $documento) === 1,
            default => false,
        };
        if (!$documentoValido) {
            throw new InvalidArgumentException('Completa un documento valido.');
        }
        if ($modalidad === 'DOMICILIO' && mb_strlen($direccion) < 8) {
            throw new InvalidArgumentException('Indica la direccion de entrega.');
        }
        $requestToken = (string) ($datos['request_token'] ?? '');
        if (!preg_match('/^[a-f0-9]{64}$/D', $requestToken)) {
            throw new InvalidArgumentException('La solicitud de compra no es valida. Recarga el checkout.');
        }

        $this->db->transBegin();
        try {
            $idPersona = $this->persona($cuenta);
            $local = $this->db->table('locales')->select('idlocal')->orderBy("CASE WHEN tipolocal = 'TIENDA' THEN 0 ELSE 1 END", '', false)->orderBy('idlocal')->get(1)->getRowArray();
            $estado = $this->db->table('estadopedido')->select('idestado')->where('codigo', 'PENDIENTE')->get()->getRowArray();
            if (!$local || !$estado) {
                throw new RuntimeException('No existe un local o estado pendiente configurado.');
            }
            $this->validarExistencias($resumen['items']);
            $ahora = date('Y-m-d H:i:s');
            $this->db->table('pedido')->insert([
                'tipopedido' => 'TIENDA_WEB', 'idestado' => $estado['idestado'], 'fecha' => $ahora,
                'idlocal' => $local['idlocal'], 'idusuario' => null, 'idpersona' => $idPersona,
                'subtotal' => $resumen['total'], 'descuento' => 0, 'total' => $resumen['total'],
                'tipodescuento' => 'NINGUNO', 'valordescuento' => 0,
                'observaciones' => $observaciones ?: null, 'request_token' => $requestToken,
                'updated_at' => $ahora, 'revision' => 1,
            ]);
            $idPedido = (int) $this->db->insertID();
            $codigo = 'PED-' . str_pad((string) $idPedido, 6, '0', STR_PAD_LEFT);
            $this->db->table('pedido')->where('idpedido', $idPedido)->update(['codigo' => $codigo]);
            foreach ($resumen['items'] as $item) {
                $this->db->table('detpedido')->insert([
                    'idpedido' => $idPedido, 'idproducto' => $item['idproducto'], 'cantidad' => $item['cantidad'],
                    'preciounitario' => $item['precioventa'], 'nombre_snapshot' => $item['nombre'],
                    'config_snapshot' => json_encode(['tipo' => $item['tipo'], 'origen' => 'TIENDA_WEB'], JSON_THROW_ON_ERROR),
                ]);
            }
            $token = bin2hex(random_bytes(32));
            $this->db->table('pedido_web')->insert([
                'idpedido' => $idPedido, 'idcliente_cuenta' => $cuenta['idcliente_cuenta'] ?? null,
                'modalidad' => $modalidad, 'direccion_entrega' => $modalidad === 'DOMICILIO' ? $direccion : null,
                'nombre_contacto' => $nombre, 'email_contacto' => $email, 'telefono_contacto' => $telefono,
                'token_seguimiento_hash' => hash('sha256', $token), 'creado_en' => $ahora,
            ]);
            $this->db->table('historial_pedido')->insert([
                'idpedido' => $idPedido, 'idusuario' => null, 'evento' => 'CREACION_WEB',
                'estado_anterior' => null, 'estado_nuevo' => 'PENDIENTE', 'motivo' => 'Pedido creado en Tienda web.', 'fecha' => $ahora,
            ]);
            (new NotificationService($this->db))->notificarUsuariosDeLocal(
                (int) $local['idlocal'],
                ['Administrador', 'Vendedor'],
                'pedido-web:' . $idPedido,
                NotificationService::TYPE_WEB_ORDER,
                'Nuevo pedido web por despachar',
                $codigo . ' requiere revisión y coordinación de entrega.',
                'admin/pedidos/detalles/' . $idPedido
            );
            if (!$this->db->transStatus() || !$this->db->transCommit()) {
                throw new RuntimeException('No se pudo confirmar el pedido.');
            }
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
        $correoEnviado = $this->correos->recibido($idPedido, $token);
        $whatsAppEnviado = $this->whatsApp->nuevo([
            'codigo' => $codigo,
            'cliente' => $nombre,
            'total' => $resumen['total'],
            'telefono' => $telefono,
            'modalidad' => $modalidad,
        ]);
        return [
            'idpedido' => $idPedido,
            'codigo' => $codigo,
            'token' => $token,
            'correo_enviado' => $correoEnviado,
            'whatsapp_enviado' => $whatsAppEnviado,
        ];
    }

    private function persona(?array $cuenta): ?int
    {
        // La cuenta viene exclusivamente de cuentaActual(), no del formulario.
        return $cuenta && !empty($cuenta['idpersona']) ? (int) $cuenta['idpersona'] : null;
    }

    private function validarExistencias(array $items): void
    {
        $cantidades = [];
        foreach ($items as $item) {
            $id = (int) $item['idproducto'];
            $cantidad = (float) $item['cantidad'];
            if ($item['tipo'] === 'COMBO') {
                $componentes = $this->db->table('combo_detalle cd')
                    ->select('cd.idproducto, cd.cantidad, p.nombre, p.controlastock, p.estado')
                    ->join('productos p', 'p.idproducto = cd.idproducto')
                    ->where('cd.idcombo', $id)->get()->getResultArray();
                if (!$componentes) {
                    throw new InvalidArgumentException($item['nombre'] . ' no está disponible.');
                }
                foreach ($componentes as $componente) {
                    if ((int) $componente['estado'] !== 1) {
                        throw new InvalidArgumentException($item['nombre'] . ' contiene componentes que ya no están disponibles.');
                    }
                    if ((int) $componente['controlastock'] === 1) {
                        $cantidadComponente = $cantidad * (float) $componente['cantidad'];
                        $cantidades[(int) $componente['idproducto']]['nombre'] = $componente['nombre'];
                        $cantidades[(int) $componente['idproducto']]['total'] =
                            ($cantidades[(int) $componente['idproducto']]['total'] ?? 0) + $cantidadComponente;
                    }
                }
            } elseif ((int) ($item['controlastock'] ?? 0) === 1) {
                $cantidades[$id]['nombre'] = $item['nombre'];
                $cantidades[$id]['total'] = ($cantidades[$id]['total'] ?? 0) + $cantidad;
            }
        }

        ksort($cantidades);
        foreach ($cantidades as $idProducto => $datos) {
            $driver = strtolower((string) ($this->db->DBDriver ?? ''));
            if (str_contains($driver, 'mysql')) {
                $kardexFilas = $this->db->query(
                    'SELECT idkardex, stockactual FROM kardex
                     WHERE idproducto = ? ORDER BY idlocal, idkardex FOR UPDATE',
                    [(int) $idProducto]
                )->getResultArray();
            } else {
                $kardexFilas = $this->db->table('kardex k')
                    ->select('k.idkardex, k.stockactual')
                    ->where('k.idproducto', (int) $idProducto)
                    ->orderBy('k.idlocal')->orderBy('k.idkardex')
                    ->get()->getResultArray();
            }
            if (!$kardexFilas) {
                throw new InvalidArgumentException('Stock no disponible para ' . $datos['nombre'] . '.');
            }

            $idsKardex = array_map(static fn($fila) => (int) $fila['idkardex'], $kardexFilas);
            $reservas = $this->db->table('reservas_stock')
                ->select('idkardex, SUM(cantidad) AS total')
                ->whereIn('idkardex', $idsKardex)
                ->where('estado', 'RESERVADO')
                ->groupBy('idkardex')
                ->get()->getResultArray();
            $reservasPorKardex = [];
            foreach ($reservas as $reserva) {
                $reservasPorKardex[(int) $reserva['idkardex']] = (float) $reserva['total'];
            }
            $disponible = 0.0;
            foreach ($kardexFilas as $kardex) {
                $idKardex = (int) $kardex['idkardex'];
                $disponible += max(0, (float) $kardex['stockactual'] - ($reservasPorKardex[$idKardex] ?? 0));
            }
            $disponible = round($disponible, 2);
            $solicitado = round((float) $datos['total'], 2);
            if ($disponible + 0.00001 < $solicitado) {
                throw new InvalidArgumentException(
                    'Stock disponible insuficiente para ' . $datos['nombre'] .
                    '. Disponible: ' . number_format($disponible, 2) .
                    '; solicitado: ' . number_format($solicitado, 2) . '.'
                );
            }
        }
    }
}
