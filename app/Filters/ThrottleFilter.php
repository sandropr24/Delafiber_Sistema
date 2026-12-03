<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Throttle\ThrottlerInterface;

class ThrottleFilter implements FilterInterface
{
    public function __construct(private ?ThrottlerInterface $throttler = null) {}

    public function before(RequestInterface $request, $arguments = null)
    {
        assert($request instanceof IncomingRequest);

        [$clave, $maximo, $ventana] = array_pad($arguments ?? [], 3, null);
        if (
            ! is_string($clave)
            || ! ctype_digit((string) $maximo)
            || ! ctype_digit((string) $ventana)
            || (int) $maximo < 1
            || (int) $ventana < 1
        ) {
            throw new \LogicException('Configura throttle:clave,máximo,ventana[,email].');
        }

        // Sujeto por defecto: IP. En modo email se usa el email válido;
        // si falta o es inválido se cae a la IP (nunca se omite el límite).
        $sujeto = $request->getIPAddress();
        if (($arguments[3] ?? '') === 'email') {
            $email = $request->getPost('email');
            if (is_string($email) && filter_var(trim($email), FILTER_VALIDATE_EMAIL)) {
                $sujeto = mb_strtolower(trim($email));
            }
        }

        $throttler = $this->throttler ?? service('throttler');
        $llave     = 'web_' . hash('sha256', $clave . "\0" . $sujeto);

        if ($throttler->check($llave, (int) $maximo, (int) $ventana, 1)) {
            return null;
        }

        return $this->bloquear($request, max(1, $throttler->getTokenTime()));
    }

    private function bloquear(IncomingRequest $request, int $espera)
    {
        $mensaje = 'Demasiadas solicitudes. Intenta de nuevo en ' . $espera . ' segundos.';

        if ($request->isAJAX()) {
            return service('response')
                ->setStatusCode(429)
                ->setHeader('Retry-After', (string) $espera)
                ->setHeader('Cache-Control', 'no-store')
                ->setJSON([
                    'success' => false,
                    'mensaje' => $mensaje,
                    'csrf'    => ['name' => csrf_token(), 'hash' => csrf_hash()],
                ]);
        }

        $path   = $request->getUri()->getPath();
        $volver = match (true) {
            str_contains($path, 'cliente/registro') => 'cliente/registro',
            str_contains($path, 'cliente/login')    => 'cliente/login',
            str_contains($path, 'admin/login')      => 'admin/login',
            str_contains($path, 'checkout')         => 'checkout',
            default                                 => 'carrito',
        };

        return redirect()->to(base_url($volver), 303)->with('error', $mensaje);
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
