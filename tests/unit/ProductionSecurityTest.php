<?php

use App\Filters\ProductionSecurityFilter;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\Test\CIUnitTestCase;
use Config\App;
use Config\Cookie;
use Config\Filters;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\LoggerInterface;

final class ProductionSecurityTest extends CIUnitTestCase
{
    private array $temporales = [];

    protected function tearDown(): void
    {
        foreach ($this->temporales as $directorio) {
            $archivos = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($directorio, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($archivos as $archivo) {
                if ($archivo->isDir() && !$archivo->isLink()) rmdir($archivo->getPathname());
                else unlink($archivo->getPathname());
            }
            rmdir($directorio);
        }
        parent::tearDown();
    }

    #[DataProvider('configuraciones')]
    public function testBloqueaSoloProduccionInsegura(string $entorno, string $url, bool $segura, bool $forzar, bool $bloquear): void
    {
        $app = new App();
        $app->baseURL = $url;
        $app->forceGlobalSecureRequests = $forzar;
        $cookie = new Cookie();
        $cookie->secure = $segura;
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($bloquear ? $this->once() : $this->never())->method('critical');
        $respuesta = (new ProductionSecurityFilter($app, $cookie, $logger, $entorno))->before($this->createMock(RequestInterface::class));
        if ($bloquear) $this->assertSame(500, $respuesta->getStatusCode());
        else $this->assertNull($respuesta);
    }

    public static function configuraciones(): array
    {
        return [
            ['production', 'http://example.com/', true, true, true],
            ['production', 'https://example.com/', false, true, true],
            ['production', 'https://example.com/', true, false, true],
            ['production', 'https://example.com/', true, true, false],
            ['testing', 'http://example.com/', false, false, false],
            ['development', 'http://example.com/', false, false, false],
        ];
    }

    public function testGuardiaSeEjecutaAntesDeHttpsYPlantillaPublicaNoContieneSecretos(): void
    {
        $this->assertSame('productionsecurity', (new Filters())->required['before'][0]);
        $this->assertContains('.env', file(ROOTPATH . '.gitignore', FILE_IGNORE_NEW_LINES));
        // El .env operativo es privado y puede contener credenciales: se verifica
        // la plantilla que se distribuye y, abajo, el artefacto real y las exclusiones.
        $contenido = file_get_contents(ROOTPATH . 'env');
        $this->assertFalse((bool) preg_match('/^\s*seed\.adminPassword\s*=/m', $contenido));
        $this->assertTrue((bool) preg_match('/^# seed\.adminPassword =\s*$/m', $contenido));
        foreach (['database.default.password', 'database.default.username', 'database.default.database', 'encryption.key', 'seed.adminUser', 'seed.adminDoc'] as $clave) {
            $this->assertSame(1, preg_match('/^# ' . preg_quote($clave, '/') . ' =\s*$/m', $contenido));
        }
        $this->assertStringContainsString('app.forceGlobalSecureRequests = true', $contenido);
        $this->assertStringContainsString('cookie.secure = true', $contenido);
    }

    public function testPaqueteExcluyeEntornoPrivadoDatosDependenciasVouchersYArchivosAnidados(): void
    {
        $origen = $this->directorioTemporal();
        $secreto = bin2hex(random_bytes(24));
        $this->escribir($origen, 'env', file_get_contents(ROOTPATH . 'env'));
        $this->escribir($origen, '.env', 'seed.adminPassword = ' . $secreto);
        $hash = hash_file('sha256', $origen . '/.env');
        foreach ([
            'vendor/autoload.php', 'writable/logs/private.php', 'build/private.php',
            'app/vendor/private.php', 'app/writable/private.php', 'app/build/private.php',
            'public/uploads/vouchers/private.jpg', 'public/vouchers/private.jpg',
            'public/Vouchers/private.jpg', 'public/voucher/private.pdf', 'public/img/voucher-ticket.jpg',
            'app/nested/backup.zip', 'app/nested/backup.ZIP', 'app/nested/.env.production',
            'app/nested/.env.php', 'app/nested/.env-backup.json',
        ] as $archivo) $this->escribir($origen, $archivo, $secreto);
        foreach (['composer.json', 'app/Service.php', 'public/js/app.js', 'tests/example.php'] as $archivo) {
            $this->escribir($origen, $archivo, 'contenido público');
        }
        symlink($origen . '/.env', $origen . '/app/alias.php');
        link($origen . '/.env', $origen . '/app/hardlink.php');
        $destino = $origen . '/fuentes.zip';
        [$estado] = $this->empaquetar($origen, $destino);
        $this->assertSame(0, $estado);
        $paquete = new PharData($destino);
        $nombres = $this->comprobarContenidoSeguro($paquete, $destino, $secreto);
        $this->assertSame(['app/Service.php', 'composer.json', 'env', 'public/js/app.js', 'tests/example.php'], $nombres);
        $this->assertSame(file_get_contents(ROOTPATH . 'env'), $paquete['env']->getContent());
        $this->assertSame($hash, hash_file('sha256', $origen . '/.env'));
    }

    public function testPaqueteRealNoIncluyeElEnvLocalYNoLoModifica(): void
    {
        $directorio = $this->directorioTemporal();
        $hash = is_file(ROOTPATH . '.env') ? hash_file('sha256', ROOTPATH . '.env') : null;
        $destino = $directorio . '/delafiber-source.zip';
        [$estado] = $this->empaquetar(ROOTPATH, $destino);
        $this->assertSame(0, $estado);
        $paquete = new PharData($destino);
        $this->comprobarContenidoSeguro($paquete, $destino);
        $this->assertTrue(isset($paquete['composer.json']));
        $this->assertTrue(isset($paquete['app/Config/Routes.php']));
        $this->assertTrue(isset($paquete['scripts/package.py']));
        $this->assertSame(file_get_contents(ROOTPATH . 'env'), $paquete['env']->getContent());
        if ($hash === null) $this->assertFileDoesNotExist(ROOTPATH . '.env');
        else $this->assertSame($hash, hash_file('sha256', ROOTPATH . '.env'));
    }

    public function testSePuedeEmpaquetarUnClonSinEnvPrivado(): void
    {
        $origen = $this->directorioTemporal();
        $this->escribir($origen, 'env', file_get_contents(ROOTPATH . 'env'));
        $destino = $origen . '/publico.zip';
        [$estado] = $this->empaquetar($origen, $destino);
        $this->assertSame(0, $estado);
        $this->assertFileDoesNotExist($origen . '/.env');
        $paquete = new PharData($destino);
        $this->assertSame(['env'], $this->comprobarContenidoSeguro($paquete, $destino));
    }

    public function testPlantillaConCredencialesSeRechazaInclusoSiEstanComentadas(): void
    {
        $origen = $this->directorioTemporal();
        $secreto = bin2hex(random_bytes(24));
        foreach (['database.default.password', 'seed.adminPassword', 'encryption.key'] as $clave) {
            foreach (['', '# '] as $prefijo) {
                $this->escribir($origen, 'env', $prefijo . $clave . ' = ' . $secreto);
                $destino = $origen . '/rechazado.zip';
                [$estado, $salida, $error] = $this->empaquetar($origen, $destino);
                $this->assertSame(1, $estado);
                $this->assertFileDoesNotExist($destino);
                $this->assertFalse(str_contains($salida . $error, $secreto));
            }
        }
        // La excepción pública para SQLite en memoria nunca admite una contraseña.
        $this->escribir($origen, 'env', '# seed.adminPassword = :memory:');
        [$estado] = $this->empaquetar($origen, $origen . '/rechazado.zip');
        $this->assertSame(1, $estado);
        $this->assertFileDoesNotExist($origen . '/rechazado.zip');
    }

    public function testEmpaquetadoNoSobrescribeArchivosExistentes(): void
    {
        $origen = $this->directorioTemporal();
        $this->escribir($origen, 'env', file_get_contents(ROOTPATH . 'env'));
        $destino = $origen . '/existente.zip';
        file_put_contents($destino, 'paquete anterior');
        [$estado] = $this->empaquetar($origen, $destino);
        $this->assertSame(1, $estado);
        $this->assertSame('paquete anterior', file_get_contents($destino));
    }

    private function directorioTemporal(): string
    {
        $base = is_dir('/tmp/opencode') ? '/tmp/opencode' : sys_get_temp_dir();
        $directorio = $base . '/package-security-' . bin2hex(random_bytes(8));
        mkdir($directorio, 0700);
        $this->temporales[] = $directorio;
        return $directorio;
    }

    private function escribir(string $raiz, string $archivo, string $contenido): void
    {
        $ruta = $raiz . '/' . $archivo;
        if (!is_dir(dirname($ruta))) mkdir(dirname($ruta), 0700, true);
        file_put_contents($ruta, $contenido);
    }

    private function empaquetar(string $origen, string $destino): array
    {
        $proceso = proc_open(
            ['python3', ROOTPATH . 'scripts/package.py', '--source', $origen, '--output', $destino],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, ROOTPATH
        );
        $this->assertIsResource($proceso);
        fclose($pipes[0]);
        $salida = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        return [proc_close($proceso), $salida, $error];
    }

    private function comprobarContenidoSeguro(PharData $paquete, string $ruta, ?string $secreto = null): array
    {
        $nombres = [];
        foreach (new RecursiveIteratorIterator($paquete) as $archivo) {
            $nombre = substr($archivo->getPathname(), strlen('phar://' . $ruta . '/'));
            $nombres[] = $nombre;
            $partes = explode('/', strtolower($nombre));
            $this->assertFalse(str_starts_with($nombre, '/'));
            $this->assertNotContains('..', $partes);
            foreach ($partes as $parte) {
                $this->assertFalse(str_starts_with($parte, '.env'));
                $this->assertNotContains($parte, ['writable', 'vendor', 'build', 'builds', 'voucher', 'vouchers', 'uploads']);
            }
            $this->assertFalse(str_ends_with(strtolower($nombre), '.zip'));
            $this->assertFalse($archivo->isLink());
            if ($secreto !== null) $this->assertFalse(str_contains($archivo->getContent(), $secreto));
        }
        sort($nombres);
        return $nombres;
    }
}
