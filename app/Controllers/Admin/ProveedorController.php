<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\ProveedorModel;

class ProveedorController extends BaseController
{
    protected $proveedorModel;

    public function __construct()
    {
        $this->proveedorModel = model(ProveedorModel::class);
    }

    public function index()
    {
        $busqueda = $this->request->getGet('q');
        $busqueda = is_string($busqueda) ? mb_substr(trim($busqueda), 0, 100) : '';
        $consulta = $this->proveedorModel->builder();

        if ($busqueda !== '') {
            $consulta->groupStart()
                ->like('ruc', $busqueda)
                ->orLike('razonsocial', $busqueda)
                ->orLike('nombrecomercial', $busqueda)
                ->orLike('telefono', $busqueda)
                ->orLike('email', $busqueda)
                ->orLike('direccion', $busqueda)
                ->groupEnd();
        }

        $data = [
            'titulo'      => 'Gestión de Proveedores',
            'proveedores' => $consulta->get()->getResultArray(),
            'busqueda'    => $busqueda,
        ];

        return view('proveedores/index', $data);
    }

    public function guardar()
    {
        $id = $this->request->getPost('idproveedor');

        $rules = [
            'ruc'         => 'required|exact_length[11]',
            'razonsocial' => 'required|max_length[150]',
        ];

        if (!$this->validate($rules)) {
            return redirect()->back()->withInput()->with('error', 'El RUC debe tener exactamente 11 dígitos y la Razón Social es obligatoria.');
        }

        $datos = [
            'ruc'             => $this->request->getPost('ruc'),
            'razonsocial'     => $this->request->getPost('razonsocial'),
            'nombrecomercial' => $this->request->getPost('nombrecomercial'),
            'telefono'        => $this->request->getPost('telefono'),
            'email'           => $this->request->getPost('email'),
            'direccion'       => $this->request->getPost('direccion'),
        ];

        if (empty($id)) {
            $this->proveedorModel->insert($datos);
            $mensaje = 'Proveedor registrado correctamente.';
        } else {
            $this->proveedorModel->update($id, $datos);
            $mensaje = 'Proveedor actualizado correctamente.';
        }

        return redirect()->to('admin/proveedores')->with('mensaje', $mensaje);
    }

    public function eliminar($id)
    {
        $this->proveedorModel->delete($id);
        return redirect()->to('admin/proveedores')->with('mensaje', 'Proveedor eliminado correctamente.');
    }
}
