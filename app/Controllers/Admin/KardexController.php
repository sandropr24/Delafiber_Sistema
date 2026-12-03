<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\KardexModel;
use App\Models\MovimientoModel;
use App\Models\LocalModel;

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
        $data = [
            'titulo'  => 'Control de Inventario - Saldos Actuales',
            'stock'   => $this->kardexModel->obtenerStockGeneral(),
            'locales' => $this->localModel->orderBy('nombrelocal', 'ASC')->findAll(),
        ];

        return view('kardex/index', $data);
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
