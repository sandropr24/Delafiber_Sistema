<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\PersonaModel;
use CodeIgniter\HTTP\RedirectResponse;

class ClienteController extends BaseController
{
    protected PersonaModel $personaModel;

    public function __construct()
    {
        $this->personaModel = model(PersonaModel::class);
    }

    public function index(): string
    {
        $busqueda = $this->request->getGet('q');
        $busqueda = is_string($busqueda) ? mb_substr(trim($busqueda), 0, 100) : '';

        $consulta = $this->personaModel->builder()
            ->whereNotIn('idpersona', static function ($builder) {
                return $builder->select('idpersona')->from('usuarios');
            });

        if ($busqueda !== '') {
            $consulta->groupStart()
                ->like('nombres', $busqueda)
                ->orLike('apellidos', $busqueda)
                ->orLike('razonsocial', $busqueda)
                ->orLike("CONCAT_WS(' ', nombres, apellidos)", $busqueda)
                ->orLike('tipodoc', $busqueda)
                ->orLike('numerodoc', $busqueda)
                ->orLike('telefono', $busqueda)
                ->orLike('email', $busqueda)
                ->orLike('direccion', $busqueda)
                ->groupEnd();
        }

        $clientes = $consulta
            ->orderBy('idpersona', 'DESC')
            ->get()
            ->getResultArray();

        $data = [
            'titulo'   => 'Gestión de Clientes',
            'clientes' => $clientes,
            'busqueda' => $busqueda,
            'formCliente' => $this->formularioAnterior(),
        ];

        return view('clientes/index', $data);
    }

    public function consultarDocumento($tipo = null, $numero = null)
    {
        $tipo   = strtoupper(trim((string) $tipo));
        $numero = trim((string) $numero);

        if ($tipo === 'DNI' && (strlen($numero) !== 8 || !ctype_digit($numero))) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'El DNI debe contener 8 dígitos numéricos.'
            ]);
        }

        if ($tipo === 'RUC' && (strlen($numero) !== 11 || !ctype_digit($numero))) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'El RUC debe contener 11 dígitos numéricos.'
            ]);
        }

        if (!in_array($tipo, ['DNI', 'RUC'])) {
            return $this->response->setJSON([
                'success' => false,
                'message' => 'Tipo de documento no soportado para consulta automática.'
            ]);
        }

        $existente = $this->personaModel->where('numerodoc', $numero)->first();
        if ($existente) {
            $nombreCompleto = $tipo === 'RUC'
                ? ($existente['razonsocial'] ?? '')
                : trim(($existente['nombres'] ?? '') . ' ' . ($existente['apellidos'] ?? ''));

            return $this->response->setJSON([
                'success'         => true,
                'tipo'            => $tipo,
                'nombres'         => $existente['nombres'] ?? '',
                'apellidos'       => $existente['apellidos'] ?? '',
                'razonsocial'     => $existente['razonsocial'] ?? '',
                'nombre_completo' => $nombreCompleto,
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

        $endpoint = $tipo === 'DNI' ? '/api/v1/dni/' : '/api/v1/ruc/';
        $url      = 'https://dniruc.apisperu.com' . $endpoint . $numero . '?token=' . urlencode($token);

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Accept: application/json']);

        $response  = curl_exec($ch);
        $httpCode  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($httpCode === 200 && $response) {
            $data = json_decode($response, true);

            if (isset($data['success']) && $data['success'] === false) {
                return $this->response->setJSON([
                    'success' => false,
                    'message' => $data['message'] ?? "No se encontró el {$tipo}."
                ]);
            }

            if ($tipo === 'DNI') {
                $nombres   = trim((string) ($data['nombres'] ?? ''));
                $apellidos = trim(($data['apellidoPaterno'] ?? '') . ' ' . ($data['apellidoMaterno'] ?? ''));

                return $this->response->setJSON([
                    'success'         => true,
                    'tipo'            => 'DNI',
                    'nombres'         => $nombres,
                    'apellidos'       => $apellidos,
                    'razonsocial'     => '',
                    'nombre_completo' => trim($nombres . ' ' . $apellidos),
                    'telefono'        => '',
                    'direccion'       => ''
                ]);
            }

            $razonSocial = trim((string) ($data['razonSocial'] ?? ''));
            $direccion   = trim((string) ($data['direccion'] ?? ''));
            $telefono    = (!empty($data['telefonos']) && is_array($data['telefonos']))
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
                'tipo'            => 'RUC',
                'nombres'         => '',
                'apellidos'       => '',
                'razonsocial'     => $razonSocial !== '-' ? $razonSocial : '',
                'nombre_completo' => $razonSocial !== '-' ? $razonSocial : '',
                'telefono'        => $telefono !== '-' ? $telefono : '',
                'direccion'       => $direccion !== '-' ? $direccion : ''
            ]);
        }

        if ($httpCode === 404) {
            return $this->response->setJSON([
                'success' => false,
                'message' => "No se encontró el {$tipo} en RENIEC/SUNAT. Puedes ingresarlo manualmente."
            ]);
        }

        return $this->response->setJSON([
            'success' => false,
            'message' => "Error al consultar APIsPERU (HTTP {$httpCode}): {$curlError}"
        ]);
    }


    public function guardar(): RedirectResponse
    {
        $idPersonaRaw = trim((string) $this->request->getPost('idpersona'));
        if ($idPersonaRaw !== '' && !ctype_digit($idPersonaRaw)) {
            return redirect()->to(base_url('admin/clientes'))->with('error', 'El cliente indicado no es válido.');
        }

        $idPersona = $idPersonaRaw === '' ? null : (int) $idPersonaRaw;
        if ($idPersona !== null && !$this->esClienteEditable($idPersona)) {
            return redirect()->to(base_url('admin/clientes'))->with('error', 'El cliente no existe o no puede modificarse.');
        }

        try {
            $datosPersona = $this->personaModel->datosCliente($this->request->getPost());
        } catch (\InvalidArgumentException $e) {
            return redirect()->to(base_url('admin/clientes'))->withInput()->with('errors', ['datos' => $e->getMessage()]);
        }

        $reglas = $this->personaModel->reglasCliente((string) $datosPersona['tipodoc']);
        $reglas['numerodoc'] .= '|is_unique[personas.numerodoc,idpersona,' . ($idPersona ?: 'NULL') . ']';

        $mensajes = [
            'numerodoc' => [
                'is_unique' => 'El número de documento ya se encuentra registrado.',
                'regex_match' => 'Ingrese un DNI de 8 dígitos, RUC de 11 dígitos o documento extranjero de 5 a 20 caracteres alfanuméricos.',
            ],
            'nombres' => ['required' => 'Ingrese los nombres del cliente.'],
            'apellidos' => ['required' => 'Ingrese los apellidos del cliente.'],
            'razonsocial' => ['required' => 'Ingrese la razón social de la empresa.'],
        ];

        if (!$this->validateData($datosPersona, $reglas, $mensajes)) {
            return redirect()->to(base_url('admin/clientes'))
                ->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        if (!empty($idPersona)) {
            $datosPersona['idpersona'] = $idPersona;
        } else {
            $datosPersona['estado'] = 1;
        }

        if (!$this->personaModel->save($datosPersona)) {
            return redirect()->to(base_url('admin/clientes'))
                ->withInput()
                ->with('errors', $this->personaModel->errors());
        }

        $mensaje = !empty($idPersona) ? 'Cliente actualizado con éxito.' : 'Cliente registrado con éxito.';
        return redirect()->to(base_url('admin/clientes'))->with('mensaje', $mensaje);
    }

    public function cambiarEstado($id = null): RedirectResponse
    {
        $id = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false || !$this->esClienteEditable($id) || !$cliente = $this->personaModel->find($id)) {
            return redirect()->to(base_url('admin/clientes'))->with('error', 'El cliente no existe.');
        }

        $nuevoEstado = ((int) ($cliente['estado'] ?? 1) === 1) ? 0 : 1;
        $this->personaModel->update($id, ['estado' => $nuevoEstado]);

        return redirect()->to(base_url('admin/clientes'))->with('mensaje', 'Estado del cliente actualizado correctamente.');
    }

    private function esClienteEditable(int $idPersona): bool
    {
        if (!$this->personaModel->find($idPersona)) {
            return false;
        }

        return $this->personaModel->builder()->db()
            ->table('usuarios')
            ->where('idpersona', $idPersona)
            ->countAllResults() === 0;
    }

    private function formularioAnterior(): array
    {
        $datos = session()->get('_ci_old_input')['post'] ?? [];
        if (($datos['origen_formulario'] ?? '') !== 'cliente') {
            return [];
        }

        return array_filter(
            array_intersect_key($datos, array_flip(['idpersona', 'tipodoc', 'numerodoc', 'nombres', 'apellidos', 'razonsocial', 'telefono', 'email', 'direccion'])),
            static fn($valor) => is_scalar($valor)
        );
    }
}
