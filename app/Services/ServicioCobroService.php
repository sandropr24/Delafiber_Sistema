<?php

namespace App\Services;

use App\Libraries\CobroVenta;
use App\Models\PagoVentaModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\HTTP\Files\UploadedFile;
use RuntimeException;
use Throwable;

class ServicioCobroService
{
    public function __construct(private ?BaseConnection $db = null)
    {
        $this->db ??= db_connect();
    }

    private function lock(string $sql): string
    {
        return $this->db->DBDriver === 'MySQLi' ? $sql . ' FOR UPDATE' : $sql;
    }

    private function materiales(int $orden): array
    {
        return $this->db->table('consumos_servicio cs')->select('cs.*, k.idproducto, cs.costo_unitario AS costounitario')
            ->join('kardex k', 'k.idkardex = cs.idkardex')
            ->join('anulaciones_consumo_servicio ac', 'ac.idconsumo = cs.idconsumo', 'left')
            ->where('cs.idorden', $orden)->where('cs.facturable', 1)->where('ac.idconsumo', null)->get()->getResultArray();
    }

    public function resumen(array $orden): array
    {
        $tipo = ServicioConsultaService::tipoAtencion($orden);
        $total = $tipo === 'INDEPENDIENTE' && $orden['precio_servicio'] !== null
            ? $this->importe($orden['precio_servicio'], $orden['cantidad_servicio']) : 0;
        foreach ($this->materiales((int) $orden['idorden']) as $material) {
            $total += $this->importe($material['precio_unitario'], $material['cantidad']);
        }
        $saldo = 0;
        $anulada = false;
        foreach (array_unique(array_filter([$orden['idventa'] ?? null, $orden['idventa_cobro'] ?? null])) as $venta) {
            $actual = (new CobroPosteriorService($this->db))->saldo((int) $venta);
            $saldo += CobroVenta::centimos($actual['saldo']);
            $anulada = $anulada || $actual['fechaanulacion'] !== null;
        }
        if (empty($orden['idventa_cobro'])) $saldo += $total;
        return ['total' => number_format($total / 100, 2, '.', ''), 'saldo' => number_format($saldo / 100, 2, '.', ''), 'anulada' => $anulada];
    }

    private function importe($precio, $cantidad): int
    {
        if ($precio === null) throw new RuntimeException('Falta confirmar un precio histórico.');
        return intdiv(CobroVenta::centimos($precio) * CobroVenta::centimos($cantidad) + 50, 100);
    }

    public function validarEntrega(array $orden): void
    {
        $tipo = ServicioConsultaService::tipoAtencion($orden);
        if ($tipo === 'GARANTIA') (new ServicioConsultaService($this->db))->garantiaParaOrden((int) $orden['idgarantia'], $orden, true);
        $resumen = $this->resumen($orden);
        if ($resumen['anulada']) throw new RuntimeException('La venta está anulada.');
        if ($tipo === 'INDEPENDIENTE' && ($orden['precio_servicio'] === null || CobroVenta::centimos($orden['precio_servicio']) <= 0)) throw new RuntimeException('Confirma el precio del servicio antes de entregar.');
        if (CobroVenta::centimos($resumen['saldo']) > 0) throw new RuntimeException('Debes completar el pago antes de entregar la orden.');
    }

    public function cobrar(int $id, int $usuario, array $datos, array $pago, string $token, ?UploadedFile $archivo = null): int
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $token)) throw new RuntimeException('Actualiza el formulario de cobro.');
        $permisos = new PermissionService($this->db);
        if (!$permisos->can($usuario, 'servicios.gestionar')) throw new RuntimeException('No tienes permiso para cobrar esta orden.');
        $vouchers = new VoucherStorage();
        $guardados = [];
        $this->db->transBegin();
        try {
            $orden = $this->db->query($this->lock('SELECT * FROM ordenes_servicio WHERE idorden = ?'), [$id])->getRowArray();
            if (!$orden || !$permisos->canAccessService($usuario, $orden) || empty($orden['idlocal'])) throw new RuntimeException('No tienes acceso a la orden o a su local.');
            $tipo = ServicioConsultaService::tipoAtencion($orden);
            if ($tipo === 'GARANTIA') (new ServicioConsultaService($this->db))->garantiaParaOrden((int) $orden['idgarantia'], $orden, true);
            // También verifica el rol activo en BD, sin confiar en el rol de sesión.
            $caja = new CajaService($this->db);
            $caja->usuario($usuario, true);
            foreach (array_filter([$orden['idventa'], $orden['idventa_cobro']]) as $venta) {
                $actual = $this->db->query($this->lock('SELECT fechaanulacion FROM ventas WHERE idventa = ?'), [$venta])->getRowArray();
                if (!$actual || $actual['fechaanulacion'] !== null) throw new RuntimeException('La venta está anulada.');
            }
            $anterior = (new PagoVentaModel($this->db))->where('token_operacion', $token)->first();
            if ($anterior) {
                if ((int) $anterior['idventa'] !== (int) $orden['idventa_cobro'] || (int) $anterior['idusuariocobro'] !== $usuario) throw new RuntimeException('El formulario pertenece a otro cobro.');
                $this->db->transCommit();
                return (int) $orden['idventa_cobro'];
            }
            if ($orden['estado'] !== ServicioWorkflow::FINALIZADO) throw new RuntimeException('Finaliza el servicio antes de cobrar.');
            if ($orden['idventa_cobro']) throw new RuntimeException('Esta orden ya tiene una venta de cobro.');
            if ($tipo === 'INDEPENDIENTE' && (empty($orden['idservicio']) || $orden['precio_servicio'] === null || CobroVenta::centimos($orden['precio_servicio']) <= 0)) {
                throw new RuntimeException('Confirma el servicio y su precio en la ficha antes de cobrar.');
            }
            $total = $this->resumen($orden)['total'];
            if (CobroVenta::centimos($total) <= 0) throw new RuntimeException('No hay un importe pendiente para facturar.');
            $caja->bloquearCobro((int) ($datos['idapertura'] ?? 0), (int) $orden['idlocal'], $usuario);
            $preparados = (new SoporteCobroService($this->db, $vouchers))->preparar([$pago], [$archivo], $total, true);
            $actual = $preparados[0];
            $voucher = null;
            if ($actual['archivo']) $guardados[] = $voucher = $vouchers->guardar($actual['archivo']);
            $venta = (new VentaService($this->db))->registrarServicio($orden, $this->materiales($id), $datos, $total, $usuario, $token, $tipo === 'INDEPENDIENTE');
            if (!(new PagoVentaModel($this->db))->insert([
                'idventa' => $venta, 'idtipopago' => $actual['idtipopago'], 'idapertura' => (int) $datos['idapertura'],
                'idusuariocobro' => $usuario, 'idcuenta' => $actual['idcuenta'], 'referencia' => $actual['referencia'],
                'monto' => $actual['monto'], 'montorecibido' => $actual['montorecibido'], 'vuelto' => $actual['vuelto'],
                'fecha' => date('Y-m-d H:i:s'), 'token_operacion' => $token,
                'voucher' => $voucher,
            ])) throw new RuntimeException('No se pudo registrar el pago.');
            if (!$this->db->table('ordenes_servicio')->where('idorden', $id)->update(['idventa_cobro' => $venta])) throw new RuntimeException('No se pudo vincular el cobro.');
            if (!$this->db->table('historial_orden_servicio')->insert([
                'idorden' => $id, 'tipoevento' => 'COBRO', 'estado_anterior' => $orden['estado'], 'estado_nuevo' => $orden['estado'],
                'observacion' => 'Cobro registrado en venta N.º ' . $venta, 'idusuario' => $usuario, 'fecha' => date('Y-m-d H:i:s'),
            ])) throw new RuntimeException('No se pudo registrar el historial.');
            if (!$this->db->transStatus() || !$this->db->transCommit()) throw new RuntimeException('No se pudo confirmar el cobro.');
            return $venta;
        } catch (Throwable $e) {
            $this->db->transRollback();
            $vouchers->descartar($guardados);
            throw $e;
        }
    }
}
