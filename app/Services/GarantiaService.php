<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class GarantiaService
{
    private GarantiaConsultaService $consultas;
    private GarantiaWorkflow $workflow;

    public function __construct(private ?BaseConnection $db = null, ?GarantiaConsultaService $consultas = null)
    {
        $this->db ??= db_connect();
        $this->consultas = $consultas ?? new GarantiaConsultaService($this->db);
        $this->workflow = new GarantiaWorkflow();
    }

    private function lock(string $sql): string
    {
        return $this->db->DBDriver === 'MySQLi' ? $sql . ' FOR UPDATE' : $sql;
    }

    private function actor(int $usuario): array
    {
        $actor = $this->db->query($this->lock('SELECT u.idusuario, r.rol FROM usuarios u JOIN roles r ON r.idrol = u.idrol WHERE u.idusuario = ? AND u.estado = 1'), [$usuario])->getRowArray();
        if (!$actor || !in_array($actor['rol'], ['Administrador', 'Operador'], true)) {
            throw new InvalidArgumentException('No tienes permiso para gestionar garantías.');
        }
        return $actor;
    }

    private function id($valor, bool $opcional = false): ?int
    {
        if ($opcional && ($valor === null || $valor === '')) return null;
        if (!is_scalar($valor) || !preg_match('/^[1-9][0-9]{0,9}$/D', (string) $valor) || (float) $valor > 2147483647) {
            throw new InvalidArgumentException('Selecciona un artículo, serie o proveedor válido.');
        }
        return (int) $valor;
    }

    private function transaccion(callable $accion)
    {
        if (!$this->db->transBegin()) throw new RuntimeException('No se pudo iniciar la operación de garantía.');
        try {
            $resultado = $accion();
            if (!$this->db->transStatus() || !$this->db->transCommit()) throw new RuntimeException('No se pudo confirmar la garantía.');
            return $resultado;
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    private function evento(int $id, string $estado, string $nota, int $usuario, ?int $proveedor): void
    {
        if (!$this->db->table('garantia_historial')->insert([
            'idgarantia' => $id, 'estado' => $estado, 'fecha' => date('Y-m-d H:i:s'),
            'observacion' => $nota, 'idusuario' => $usuario, 'idproveedor' => $proveedor,
        ])) throw new RuntimeException('No se pudo guardar el historial de garantía.');
    }

    public function validarVinculacionServicio(int $id, array $orden = [], bool $bloquear = false, ?int $usuario = null): array
    {
        $sql = 'SELECT g.*, v.idcliente, v.idlocal, v.fecha AS fecha_venta, v.fechaanulacion
            FROM garantias g JOIN detventa d ON d.iddetventa = g.iddetventa
            JOIN ventas v ON v.idventa = d.idventa WHERE g.idgarantia = ?';
        $garantia = $this->db->query($bloquear ? $this->lock($sql) : $sql, [$id])->getRowArray();
        if (!$garantia || $garantia['fechaanulacion'] !== null) throw new RuntimeException('La garantía no existe o su venta está anulada.');
        foreach (['idcliente', 'idlocal'] as $campo) {
            if (isset($orden[$campo]) && (int) $orden[$campo] !== (int) $garantia[$campo]) throw new RuntimeException('La garantía no pertenece al cliente y local de la orden.');
        }
        if ($usuario !== null && !(new PermissionService($this->db))->canUseLocation($usuario, (int) $garantia['idlocal'])) {
            throw new RuntimeException('No tienes acceso al local de esta garantía.');
        }
        $existente = !empty($orden['idorden']);
        if (!$existente && $garantia['estado'] === 'ENTREGADO_CLIENTE') throw new RuntimeException('Esta garantía ya fue entregada al cliente.');
        $fecha = $existente && !empty($orden['created_at']) ? substr($orden['created_at'], 0, 10) : date('Y-m-d');
        try {
            $vencimiento = $this->workflow->validarVigencia($garantia['fecha_venta'], (int) $garantia['garantiameses'], $fecha);
        } catch (InvalidArgumentException $e) {
            throw new RuntimeException($e->getMessage(), 0, $e);
        }
        if (empty($garantia['fechavencimiento']) || $garantia['fechavencimiento'] !== $vencimiento
            || substr($garantia['fechaingreso'], 0, 10) > $fecha) throw new RuntimeException('La vigencia de la garantía no está confirmada.');
        $articulo = $this->consultas->articulo((int) $garantia['iddetventa'], $garantia['idcomponenteventa'] ? (int) $garantia['idcomponenteventa'] : null);
        if (!$articulo || $articulo['tipo'] !== 'PRODUCTO' || (int) $articulo['idproducto'] !== (int) $garantia['idproducto']) {
            throw new RuntimeException('El artículo no está cubierto por esta garantía.');
        }
        if (($articulo['garantiameses'] === null && !(int) $garantia['plazo_verificado'])
            || ($articulo['garantiameses'] !== null && (int) $articulo['garantiameses'] !== (int) $garantia['garantiameses'])) {
            throw new RuntimeException('El plazo no corresponde a la cobertura verificada del artículo.');
        }
        if ($garantia['idserie']) {
            $serie = $this->db->table('series')->where('idserie', $garantia['idserie'])
                ->where('iddetventa', $garantia['iddetventa'])->where('idproducto', $garantia['idproducto'])->get()->getRowArray();
            if (!$serie || $serie['estado'] !== 'VENDIDO'
                || (!empty($orden['serie']) && trim($orden['serie']) !== $serie['numeroserie'])) {
                throw new RuntimeException('La serie del equipo no está cubierta por esta garantía.');
            }
            $garantia['serie_snapshot'] = $serie['numeroserie'];
        } elseif ((int) $articulo['controlaserie']) {
            throw new RuntimeException('La garantía requiere identificar la serie cubierta.');
        }
        return $garantia;
    }

    public function aprobarTrabajoTecnico(int $id, int $usuario, string $nota): int
    {
        $nota = $this->workflow->texto($nota, 'aprobación del trabajo técnico', 5);
        return $this->transaccion(function () use ($id, $usuario, $nota) {
            $this->actor($usuario);
            $permisos = new PermissionService($this->db);
            if (!$permisos->can($usuario, 'servicios.gestionar') || !$permisos->can($usuario, 'servicios.ver')) {
                throw new InvalidArgumentException('No tienes permisos para generar órdenes técnicas.');
            }
            // Todas las altas por garantía pasan por este bloqueo: incluso otros formularios
            // o reintentos deben recuperar la vinculación existente, nunca duplicarla.
            $caso = $this->db->query($this->lock('SELECT * FROM garantias WHERE idgarantia = ?'), [$id])->getRowArray();
            if (!$caso) throw new InvalidArgumentException('La garantía no existe.');
            $orden = $this->db->query($this->lock('SELECT * FROM ordenes_servicio WHERE idgarantia = ? ORDER BY idorden LIMIT 1'), [$id])->getRowArray();
            if ($orden) {
                if (!$permisos->canAccessService($usuario, $orden)) throw new InvalidArgumentException('No tienes acceso a la orden técnica ya vinculada.');
                return (int) $orden['idorden'];
            }
            if (!isset(GarantiaWorkflow::ETIQUETAS[$caso['estado']]) || $caso['estado'] === 'ENTREGADO_CLIENTE') {
                throw new InvalidArgumentException('Una garantía cerrada no admite aprobar un nuevo trabajo técnico.');
            }
            $garantia = $this->validarVinculacionServicio($id, [], true, $usuario);
            $falla = $this->workflow->texto($garantia['falla'], 'descripción de la falla', 5);
            $tecnico = $permisos->serviceTechnicianScope($usuario);
            if ($tecnico === 0) throw new InvalidArgumentException('Tu usuario no tiene una identidad técnica activa para recibir la orden.');
            $ahora = date('Y-m-d H:i:s');
            $ordenes = new \App\Models\OrdenServicioModel($this->db);
            $idOrden = $ordenes->insert([
                'idgarantia' => $id, 'idcliente' => $garantia['idcliente'], 'idlocal' => $garantia['idlocal'],
                'idventa' => null, 'idservicio' => null, 'precio_servicio' => null,
                'idtecnico' => $tecnico, 'cantidad_servicio' => '1.00', 'unidad_servicio_snapshot' => 'SERV',
                'titulo' => mb_substr('Garantía GAR-' . $id . ': ' . $garantia['producto_snapshot'], 0, 150),
                'descripcion' => $falla, 'equipo' => mb_substr((string) $garantia['producto_snapshot'], 0, 150),
                'serie' => $garantia['serie_snapshot'], 'estado' => 'PENDIENTE', 'idusuario_crea' => $usuario,
            ], true);
            if (!$idOrden) throw new RuntimeException('No se pudo registrar la orden técnica.');
            if (!$this->db->table('historial_orden_servicio')->insert([
                'idorden' => $idOrden, 'tipoevento' => 'CREACION', 'estado_anterior' => null, 'estado_nuevo' => 'PENDIENTE',
                'observacion' => mb_substr('Trabajo aprobado desde GAR-' . $id . '. ' . $nota, 0, 255),
                'idusuario' => $usuario, 'fecha' => $ahora,
            ])) throw new RuntimeException('No se pudo registrar el historial técnico.');
            if ($tecnico) {
                $notificaciones = new NotificationService($this->db);
                $notificaciones->notificarUsuarios(
                    $notificaciones->usuariosTecnico((int) $tecnico),
                    'servicio-asignado:' . $idOrden . ':' . $this->db->insertID(),
                    NotificationService::TYPE_SERVICE_ASSIGNED,
                    'Nueva orden de servicio asignada',
                    'OS-' . $idOrden . ': ' . mb_substr('Garantía GAR-' . $id . ': ' . $garantia['producto_snapshot'], 0, 150) . '.',
                    'admin/servicios/detalles/' . $idOrden
                );
            }
            $this->evento($id, $caso['estado'], mb_substr('Trabajo técnico aprobado. Orden OS-' . $idOrden . '. ' . $nota, 0, 255), $usuario, $caso['idproveedor'] ? (int) $caso['idproveedor'] : null);
            return (int) $idOrden;
        });
    }

    public function registrar(array $datos, int $usuario): int
    {
        $detalle = $this->id($datos['iddetventa'] ?? null);
        $componente = $this->id($datos['idcomponenteventa'] ?? null, true);
        $serieId = $this->id($datos['idserie'] ?? null, true);
        $falla = $this->workflow->texto($datos['falla'] ?? '', 'descripción de la falla', 5);
        $observacion = $this->workflow->texto($datos['observacion'] ?? '', 'observación');
        $token = $datos['request_token'] ?? '';
        if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/D', $token)) {
            throw new InvalidArgumentException('Recarga el formulario antes de registrar la garantía.');
        }
        return $this->transaccion(function () use ($datos, $usuario, $detalle, $componente, $serieId, $falla, $observacion, $token) {
            $actor = $this->actor($usuario);
            $anterior = $this->db->table('garantias')->where('request_token', $token)->get()->getRowArray();
            if ($anterior) {
                if ((int) $anterior['idusuario'] !== $usuario || (int) $anterior['iddetventa'] !== $detalle
                    || (int) $anterior['idcomponenteventa'] !== (int) $componente || (int) $anterior['idserie'] !== (int) $serieId) {
                    throw new InvalidArgumentException('El formulario ya se utilizó para otro caso.');
                }
                return (int) $anterior['idgarantia'];
            }
            // Serializa recepciones del mismo detalle y protege frente a anulaciones.
            $venta = $this->db->query($this->lock('SELECT v.* FROM ventas v JOIN detventa d ON d.idventa = v.idventa WHERE d.iddetventa = ?'), [$detalle])->getRowArray();
            if (!$venta || $venta['fechaanulacion'] !== null) throw new InvalidArgumentException('La venta no existe o fue anulada.');
            if (!$this->db->table('entregas')->where('idventa', $venta['idventa'])->where('estado', 'ENTREGADO')->countAllResults()) {
                throw new InvalidArgumentException('Primero debe estar confirmada la entrega de la venta.');
            }
            $articulo = $this->consultas->articulo($detalle, $componente);
            if (!$articulo || $articulo['tipo'] !== 'PRODUCTO') throw new InvalidArgumentException('Selecciona un producto físico incluido en esta venta.');
            $serie = null;
            if ($serieId) {
                $serie = $this->db->query($this->lock('SELECT * FROM series WHERE idserie = ?'), [$serieId])->getRowArray();
                if (!$serie || (int) $serie['iddetventa'] !== $detalle || (int) $serie['idproducto'] !== (int) $articulo['idproducto'] || $serie['estado'] !== 'VENDIDO') {
                    throw new InvalidArgumentException('La serie no corresponde a este artículo vendido.');
                }
            } elseif ((int) $articulo['controlaserie'] || $this->db->table('series')->where('iddetventa', $detalle)->where('idproducto', $articulo['idproducto'])->countAllResults()) {
                throw new InvalidArgumentException('Selecciona la serie del equipo vendido.');
            }
            $historico = $articulo['garantiameses'] === null;
            if ($historico) {
                if ($actor['rol'] !== 'Administrador') throw new InvalidArgumentException('Un administrador debe verificar el plazo de esta venta histórica.');
                $this->workflow->texto($observacion, 'observación de verificación del plazo histórico', 10);
                $meses = $datos['meses_verificados'] ?? '';
                if (!is_scalar($meses) || !ctype_digit((string) $meses)) throw new InvalidArgumentException('Indica los meses de garantía verificados en el comprobante original.');
                $meses = (int) $meses;
            } else $meses = (int) $articulo['garantiameses'];
            $vencimiento = $this->workflow->validarVigencia($venta['fecha'], $meses, date('Y-m-d'));
            $duplicado = $this->db->table('garantias')->where('iddetventa', $detalle)->where('estado !=', 'ENTREGADO_CLIENTE');
            if ($serieId) {
                $duplicado->where('idserie', $serieId);
            } else {
                $duplicado->where('idserie', null)->groupStart()->where('idproducto', $articulo['idproducto'])->orWhere('idproducto', null)->groupEnd();
            }
            if ($duplicado->countAllResults()) throw new InvalidArgumentException('Ya existe un caso abierto para esta serie o artículo del detalle de venta.');
            if (!$this->db->table('garantias')->insert([
                'iddetventa' => $detalle, 'idcomponenteventa' => $componente, 'idproducto' => $articulo['idproducto'],
                'idserie' => $serieId, 'producto_snapshot' => $articulo['producto'], 'serie_snapshot' => $serie['numeroserie'] ?? null,
                'fechaingreso' => date('Y-m-d H:i:s'), 'falla' => $falla, 'estado' => 'RECIBIDO', 'idproveedor' => null,
                'idusuario' => $usuario, 'observacion' => $observacion ?: null, 'garantiameses' => $meses,
                'fechavencimiento' => $vencimiento, 'plazo_verificado' => $historico ? 1 : 0, 'request_token' => $token,
            ])) throw new RuntimeException('No se pudo registrar el caso de garantía.');
            $id = (int) $this->db->insertID();
            $this->evento($id, 'RECIBIDO', $falla, $usuario, null);
            (new NotificationService($this->db))->notificarAdministradores(
                'garantia-recibida:' . $id,
                NotificationService::TYPE_WARRANTY_RECEIVED,
                'Nuevo reclamo de garantía',
                'Caso #' . $id . ': ' . $articulo['producto'] . '.',
                'admin/garantias/detalles/' . $id
            );
            return $id;
        });
    }

    public function cambiarEstado(int $id, string $actual, string $nuevo, $nota, $proveedor, int $usuario): void
    {
        $nota = $this->workflow->texto($nota, 'observación', 5);
        $this->workflow->validarTransicion($actual, $nuevo, $nota);
        $this->transaccion(function () use ($id, $actual, $nuevo, $nota, $proveedor, $usuario) {
            $this->actor($usuario);
            $caso = $this->db->query($this->lock('SELECT * FROM garantias WHERE idgarantia = ?'), [$id])->getRowArray();
            if (!$caso || $caso['estado'] !== $actual) throw new InvalidArgumentException('El caso cambió o no existe. Recarga el detalle.');
            $this->workflow->validarTransicion($caso['estado'], $nuevo, $nota);
            $idProveedor = $caso['idproveedor'] ? (int) $caso['idproveedor'] : null;
            if ($nuevo === 'ENVIADO_PROVEEDOR') {
                $idProveedor = $this->id($proveedor);
                if (!$this->db->table('proveedores')->where('idproveedor', $idProveedor)->countAllResults()) throw new InvalidArgumentException('Selecciona un proveedor existente.');
            }
            if (!$this->db->table('garantias')->where('idgarantia', $id)->update(['estado' => $nuevo, 'idproveedor' => $idProveedor])) {
                throw new RuntimeException('No se pudo actualizar el estado.');
            }
            $this->evento($id, $nuevo, $nota, $usuario, $idProveedor);
        });
    }
}
