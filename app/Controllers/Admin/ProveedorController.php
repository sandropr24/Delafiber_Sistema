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

    public function consultarRuc($ruc = null)
    {
        if (!$ruc || strlen($ruc) !== 11 || !ctype_digit($ruc)) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'El RUC debe contener 11 dígitos numéricos.'
            ]);
        }

        $existente = $this->proveedorModel->where('ruc', $ruc)->first();
        if ($existente) {
            return $this->response->setJSON([
                'success'         => true,
                'razonsocial'     => $existente['razonsocial'] ?? '',
                'nombrecomercial' => $existente['nombrecomercial'] ?? '',
                'telefono'        => $existente['telefono'] ?? '',
                'direccion'       => $existente['direccion'] ?? ''
            ]);
        }

        $token = trim((string) env('APISPERU_TOKEN'));
        if (empty($token)) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Token de APIsPERU no configurado en el archivo .env.'
            ]);
        }

        $dominio = 'dniruc.apisperu.com';
        $ruta    = '/api/v1/ruc/';
        $url     = 'https://' . $dominio . $ruta . $ruc . '?token=' . urlencode($token);

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Accept: application/json'
        ]);

        $response  = curl_exec($ch);
        $httpCode  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($httpCode === 200 && $response) {
            $data = json_decode($response, true);

            if (isset($data['success']) && $data['success'] === false) {
                return $this->response->setJSON([
                    'success' => false,
                    'message' => $data['message'] ?? 'No se encontró el RUC en SUNAT.'
                ]);
            }

            $razonSocial     = trim((string) ($data['razonSocial'] ?? ''));
            $nombreComercial = trim((string) ($data['nombreComercial'] ?? ''));
            $direccion       = trim((string) ($data['direccion'] ?? ''));
            $telefono        = (!empty($data['telefonos']) && is_array($data['telefonos']))
                ? trim((string) $data['telefonos'][0])
                : '';

            $ubigeoTexto = array_filter([
                $data['distrito'] ?? '',
                $data['provincia'] ?? '',
                $data['departamento'] ?? ''
            ], fn($v) => $v !== '' && $v !== '-');

            if ($direccion !== '' && $direccion !== '-' && !empty($ubigeoTexto)) {
                $direccion .= ' - ' . implode(', ', $ubigeoTexto);
            }

            return $this->response->setJSON([
                'success'         => true,
                'razonsocial'     => $razonSocial !== '-' ? $razonSocial : '',
                'nombrecomercial' => $nombreComercial !== '-' ? $nombreComercial : '',
                'telefono'        => $telefono !== '-' ? $telefono : '',
                'direccion'       => $direccion !== '-' ? $direccion : ''
            ]);
        }

        return $this->response->setJSON([
            'success' => false,
            'message' => "Error al consultar APIsPERU (HTTP {$httpCode}): {$curlError} {$response}"
        ]);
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
