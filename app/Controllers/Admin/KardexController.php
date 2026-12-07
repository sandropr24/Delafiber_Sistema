<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\KardexModel;
use App\Models\MovimientoModel;
use App\Models\LocalModel;
use App\Services\StockTransferService;
use InvalidArgumentException;
use Throwable;

class KardexController extends BaseController
{
    protected $kardexModel;
    protected $movimientoModel;
    protected $localModel;

    public function __construct()
    {
        helper(['url', 'form']);
        $this->kardexModel     = model(KardexModel::class);
        $this->movimientoModel = model(MovimientoModel::class);
        $this->localModel      = model(LocalModel::class);
    }

    public function index()
    {
        $transferenciasPendientes = [];
        if (in_array(session()->get('rol'), ['Administrador', 'Operador'], true)) {
            $transferenciasPendientes = db_connect()->table('transferencias_stock ts')
                ->select('ts.idtransferencia, ts.cantidad, ts.fecha, p.nombre AS producto, um.abreviatura AS unidad, lo.nombrelocal AS origen, ld.nombrelocal AS destino')
                ->join('kardex ko', 'ko.idkardex = ts.idkardex_origen')
                ->join('kardex kd', 'kd.idkardex = ts.idkardex_destino')
                ->join('productos p', 'p.idproducto = ko.idproducto')
                ->join('unidadesmedida um', 'um.idunidad = p.idunidad', 'left')
                ->join('locales lo', 'lo.idlocal = ko.idlocal')
                ->join('locales ld', 'ld.idlocal = kd.idlocal')
                ->join('usuario_local ul', 'ul.idlocal = kd.idlocal')
                ->where('ul.idusuario', (int) session()->get('idusuario'))
                ->where('ts.estado', 'PENDIENTE')
                ->orderBy('ts.fecha', 'ASC')
                ->get()->getResultArray();
        }

        $data = [
            'titulo'  => 'Control de Inventario - Saldos Actuales',
            'stock'   => $this->kardexModel->obtenerStockGeneral(),
            'locales' => $this->localModel->orderBy('nombrelocal', 'ASC')->findAll(),
            'transferenciasPendientes' => $transferenciasPendientes,
            'productosTransferibles' => db_connect()->table('productos p')
                ->select('p.idproducto, p.nombre, um.abreviatura AS unidad')
                ->join('unidadesmedida um', 'um.idunidad = p.idunidad', 'left')
                ->where('p.tipo', 'PRODUCTO')
                ->where('p.estado', 1)
                ->where('p.controlastock', 1)
                ->orderBy('p.nombre')
                ->get()->getResultArray(),
        ];

        return view('kardex/index', $data);
    }

    public function transferir()
    {
        try {
            $resultado = (new StockTransferService())->transferir(
                (int) $this->request->getPost('idproducto'),
                (int) $this->request->getPost('idlocal_origen'),
                (int) $this->request->getPost('idlocal_destino'),
                (string) $this->request->getPost('cantidad'),
                (int) session()->get('idusuario')
            );
            $mensaje = 'Traspaso #' . $resultado['idtransferencia'] . ': ' .
                $resultado['cantidad'] . ' de ' . $resultado['producto'] . ' enviado de ' .
                $resultado['origen'] . ' a ' . $resultado['destino'] . '. Queda pendiente de recepción.';
            if ($resultado['series']) {
                $mensaje .= ' Series en tránsito: ' . implode(', ', $resultado['series']) . '.';
            }

            return redirect()->to(base_url('admin/kardex'))->with('mensaje', $mensaje);
        } catch (InvalidArgumentException $e) {
            return redirect()->to(base_url('admin/kardex'))->with('error', $e->getMessage())->withInput();
        } catch (Throwable $e) {
            log_message('error', 'Error al transferir stock: {message}', ['message' => $e->getMessage()]);
            return redirect()->to(base_url('admin/kardex'))
                ->with('error', 'No se pudo completar el traspaso. Revisa el historial de errores del sistema.');
        }
    }

    public function confirmarRecepcion(int $idTransferencia)
    {
        try {
            $resultado = (new StockTransferService())->confirmarRecepcion(
                $idTransferencia,
                (int) session()->get('idusuario')
            );
            $mensaje = 'Traspaso #' . $idTransferencia . ': recepción de ' . $resultado['cantidad'] . ' de ' .
                $resultado['producto'] . ' confirmada en ' . $resultado['destino'] . '.';

            return redirect()->to(base_url('admin/kardex'))->with('mensaje', $mensaje);
        } catch (InvalidArgumentException $e) {
            return redirect()->to(base_url('admin/kardex'))->with('error', $e->getMessage());
        } catch (Throwable $e) {
            log_message('error', 'Error al confirmar recepción de stock: {message}', ['message' => $e->getMessage()]);
            return redirect()->to(base_url('admin/kardex'))
                ->with('error', 'No se pudo confirmar la recepción. Revisa el historial de errores del sistema.');
        }
    }

    public function buscar_tabla()
    {
        if (!$this->request->isAJAX()) {
            return redirect()->to(base_url('admin/kardex'));
        }

        $q       = $this->request->getGet('q');
        $idlocal = $this->request->getGet('idlocal');

        $stock = $this->kardexModel->buscarStockFiltrado($q, $idlocal);

        return $this->response->setJSON($stock);
    }

    public function actualizarLimites($idkardex)
    {
        $registro = $this->kardexModel->find($idkardex);
        if (!$registro) {
            if ($this->request->isAJAX()) {
                return $this->response->setStatusCode(404)->setJSON(['ok' => false, 'mensaje' => 'Registro de kardex no encontrado.']);
            }
            return redirect()->to(base_url('admin/kardex'))->with('error', 'Registro de kardex no encontrado.');
        }

        $normalizar = static function ($valor): ?float {
            $texto = trim(str_replace(',', '.', (string) $valor));
            if ($texto === '' || !is_numeric($texto)) return null;
            $numero = (float) $texto;
            return is_finite($numero) ? $numero : null;
        };

        $minima = $normalizar($this->request->getPost('minima'));
        $maxima = $normalizar($this->request->getPost('maxima'));

        if ($minima === null || $maxima === null || $minima < 0 || $maxima < 0 || $maxima > 99999999.99 || $minima > 99999999.99) {
            $mensaje = 'Ingrese valores válidos para el mínimo y máximo.';
        } elseif ($maxima < $minima) {
            $mensaje = 'El máximo debe ser mayor o igual al mínimo.';
        } else {
            $actualizado = $this->kardexModel->update((int) $idkardex, [
                'minima' => round($minima, 2),
                'maxima' => round($maxima, 2),
            ]);
            if (!$actualizado) {
                $mensaje = 'No se pudieron guardar los límites de stock.';
            } else {
                $mensaje = 'Límites de stock actualizados correctamente.';
                if ($this->request->isAJAX()) {
                    return $this->response->setJSON(['ok' => true, 'mensaje' => $mensaje]);
                }
                return redirect()->to(base_url('admin/kardex'))->with('mensaje', $mensaje);
            }
        }

        if ($this->request->isAJAX()) {
            return $this->response->setStatusCode(422)->setJSON(['ok' => false, 'mensaje' => $mensaje]);
        }
        return redirect()->to(base_url('admin/kardex'))->with('error', $mensaje);
    }

    public function historial($idkardex)
    {
        $kardexInfo = $this->kardexModel->select('kardex.*, productos.nombre as producto, locales.nombrelocal as local, unidadesmedida.abreviatura as unidad')
            ->join('productos', 'productos.idproducto = kardex.idproducto')
            ->join('unidadesmedida', 'unidadesmedida.idunidad = productos.idunidad', 'left')
            ->join('locales', 'locales.idlocal = kardex.idlocal')
            ->where('kardex.idkardex', $idkardex)
            ->first();

        if (!$kardexInfo) {
            return redirect()->to(base_url('admin/kardex'))->with('error', 'Registro de kardex no encontrado.');
        }

        $data = [
            'titulo'      => 'Kardex Detallado: ' . $kardexInfo['producto'],
            'kardex'      => $kardexInfo,
            'movimientos' => $this->movimientoModel->obtenerHistorialPorKardex($idkardex)
        ];

        return view('kardex/historial', $data);
    }
}
