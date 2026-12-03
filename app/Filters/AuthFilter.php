<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class AuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $idUsuario = (int) session()->get('idusuario');

        if ($idUsuario <= 0) {
            return $this->denegar($request, 'admin/login');
        }

        $usuarioActual = \Config\Database::connect()->table('usuarios u')
            ->select('u.estado, r.rol')
            ->join('roles r', 'r.idrol = u.idrol')
            ->where('u.idusuario', $idUsuario)
            ->get()
            ->getRowArray();

        if (! $usuarioActual || (int) $usuarioActual['estado'] !== 1) {
            session()->remove(['idusuario', 'rol']);
            return $this->denegar($request, 'admin/login', 'Tu cuenta ha sido desactivada o no existe.');
        }

        $rolActual = $usuarioActual['rol'];
        if (session()->get('rol') !== $rolActual) {
            session()->set('rol', $rolActual);
        }

        if (! empty($arguments) && ! in_array($rolActual, $arguments, true)) {
            return $this->denegar($request, 'admin/dashboard', 'No tiene permiso para esa sección.', 403);
        }

        return null;
    }

    private function denegar(RequestInterface $request, string $destino, ?string $mensaje = null, int $codigo = 401)
    {
        if ($request instanceof IncomingRequest && $request->isAJAX()) {
            return service('response')
                ->setStatusCode($codigo)
                ->setJSON(['success' => false, 'message' => $mensaje ?? 'Sesión expirada.']);
        }

        $redirect = redirect()->to($destino);

        return $mensaje !== null ? $redirect->with('error', $mensaje) : $redirect;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
