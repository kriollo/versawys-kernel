<?php

declare(strict_types=1);

namespace versaWYS\kernel\Tests;

use PHPUnit\Framework\TestCase;
use versaWYS\kernel\RateLimitMiddleware;
use versaWYS\kernel\Request;
use versaWYS\kernel\SecurityUtils;

final class RateLimitTest extends TestCase
{
    private string $dir;

    private mixed $originalConfig;

    protected function setUp(): void
    {
        global $config;

        $this->originalConfig = $config ?? null;
        $this->dir = sys_get_temp_dir() . '/versawys-rl-' . bin2hex(random_bytes(4)) . '/';
        $config = self::config($this->dir);
    }

    protected function tearDown(): void
    {
        global $config;

        $config = $this->originalConfig;
        $files = glob($this->dir . '*');
        foreach ($files === false ? [] : $files as $file) {
            unlink($file);
        }

        @rmdir($this->dir); // @mago-expect lint:no-error-control-operator
    }

    public function testLaLimpiezaNoBorraUnContadorQueSeEstaEscribiendo(): void
    {
        mkdir($this->dir, 0o775, true);
        $file = $this->dir . 'en-uso.json';
        $handle = fopen($file, 'c+');
        self::assertNotFalse($handle);
        self::assertTrue(flock($handle, LOCK_EX));

        SecurityUtils::cleanExpiredLimits();

        self::assertFileExists($file);
        flock($handle, LOCK_UN);
        fclose($handle);
    }

    public function testLaLimpiezaConservaUnContadorRecienCreadoYBorraLoVencido(): void
    {
        mkdir($this->dir, 0o775, true);
        file_put_contents($this->dir . 'nuevo.json', '');
        file_put_contents($this->dir . 'vacio-viejo.json', '');
        touch($this->dir . 'vacio-viejo.json', time() - 7200);
        file_put_contents($this->dir . 'corrupto.json', 'no es json');
        file_put_contents(
            $this->dir . 'vencido.json',
            (string) json_encode(['count' => 9, 'window_start' => time() - 7200]),
        );
        file_put_contents($this->dir . 'vigente.json', (string) json_encode(['count' => 2, 'window_start' => time()]));

        SecurityUtils::cleanExpiredLimits();

        self::assertFileExists($this->dir . 'nuevo.json');
        self::assertFileExists($this->dir . 'vigente.json');
        self::assertFileDoesNotExist($this->dir . 'vacio-viejo.json');
        self::assertFileDoesNotExist($this->dir . 'corrupto.json');
        self::assertFileDoesNotExist($this->dir . 'vencido.json');
    }

    public function testItBlocksWithA429AfterTheLimit(): void
    {
        for ($i = 0; $i < 3; $i++) {
            self::assertTrue(SecurityUtils::checkRateLimit('198.51.100.7', 'login'));
        }

        $blocked = SecurityUtils::checkRateLimit('198.51.100.7', 'login');

        self::assertIsArray($blocked);
        self::assertSame(429, $blocked['code']);
        // Otra IP tiene su propio contador
        self::assertTrue(SecurityUtils::checkRateLimit('198.51.100.8', 'login'));
    }

    public function testTheCountRestartsWhenTheWindowExpires(): void
    {
        for ($i = 0; $i < 4; $i++) {
            SecurityUtils::checkRateLimit('198.51.100.7', 'login');
        }

        // La ventana de este contador empezó hace más de 60 s
        $files = glob($this->dir . '*.json');
        self::assertIsArray($files);
        foreach ($files as $file) {
            file_put_contents($file, json_encode(['count' => 99, 'window_start' => time() - 61]));
        }

        self::assertTrue(SecurityUtils::checkRateLimit('198.51.100.7', 'login'));
    }

    public function testOneAccountIsLimitedEvenFromManyAddresses(): void
    {
        global $request;

        // Un ataque repartido entre IPs contra el mismo correo: se cuenta también por cuenta
        $attempt = static function (string $ip, string $email): array|true {
            $_SERVER = ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/admin/login', 'REMOTE_ADDR' => $ip];
            $GLOBALS['request'] = new Request();
            $GLOBALS['request']->setParam('email', $email);

            return RateLimitMiddleware::checkLoginLimit();
        };

        self::assertTrue($attempt('198.51.100.1', 'ana@ejemplo.cl'));
        self::assertTrue($attempt('198.51.100.2', 'ANA@ejemplo.cl'));
        self::assertTrue($attempt('198.51.100.3', ' ana@ejemplo.cl '));

        $blocked = $attempt('198.51.100.4', 'Ana@Ejemplo.cl');
        self::assertIsArray($blocked);
        self::assertSame(429, $blocked['code']);
        // Otra cuenta desde una IP nueva sigue pudiendo entrar
        self::assertTrue($attempt('198.51.100.5', 'pedro@ejemplo.cl'));
        unset($request);
    }

    public function testConcurrentRequestsAreAllCounted(): void
    {
        // flock: 8 procesos a la vez sobre el mismo contador no pierden incrementos
        $script = tempnam(sys_get_temp_dir(), 'rl') . '.php';
        file_put_contents($script, '<?php
            require ' . var_export(
            __DIR__ . '/../vendor/autoload.php',
            true,
        ) . ';
            $GLOBALS["config"] = ' . var_export(self::config($this->dir, 100_000), true) . (
            ';
            for ($i = 0; $i < 25; $i++) { ' . SecurityUtils::class . '::checkRateLimit("203.0.113.9", "login"); }
        '
        ));

        $processes = [];
        for ($p = 0; $p < 8; $p++) {
            $processes[] = proc_open([PHP_BINARY, $script], [], $pipes);
        }

        foreach ($processes as $process) {
            proc_close($process);
        }

        unlink($script);

        $files = glob($this->dir . '*.json');
        self::assertIsArray($files);
        self::assertCount(1, $files);
        self::assertSame(200, json_decode((string) file_get_contents($files[0]), true)['count']);
    }

    public function testWithoutWritableStorageTheRequestContinuesAndIsLogged(): void
    {
        global $config;
        // Una ruta bajo un archivo: no se puede crear la carpeta
        $blocker = tempnam(sys_get_temp_dir(), 'rl');
        $config = self::config($blocker . '/sub/', 1);
        $log = tempnam(sys_get_temp_dir(), 'phplog');
        $previous = ini_set('error_log', $log);

        try {
            // Fallo abierto: bloquear dejaría a todos sin poder iniciar sesión (ver SECURITY.md)
            self::assertTrue(SecurityUtils::checkRateLimit('198.51.100.7', 'login'));
            self::assertTrue(SecurityUtils::checkRateLimit('198.51.100.7', 'login'));
        } finally {
            ini_set('error_log', (string) $previous);
            unlink($blocker);
        }

        $logFiles = glob(sys_get_temp_dir() . '/versawys-test-logs/*');
        self::assertIsArray($logFiles);
        $logs = (string) file_get_contents($log) . implode('', array_map(file_get_contents(...), $logFiles));
        unlink($log);
        self::assertStringContainsString('Rate limiting sin almacenamiento escribible', $logs);
    }

    public function testElLimitadorGlobalExcluyeLosWebhooksEntrantes(): void
    {
        $router = (new \ReflectionClass(\versaWYS\kernel\Router::class))->newInstanceWithoutConstructor();
        $metodo = new \ReflectionMethod($router, 'shouldApplyGlobalRateLimit');

        $peticion = static function (string $url): object {
            return new class($url) {
                public function __construct(
                    private readonly string $url,
                ) {}

                public function getUrl(): string
                {
                    return $this->url;
                }

                public function isApiCall(): bool
                {
                    return false;
                }
            };
        };

        // Los webhooks tienen su propio límite por troncal: fuera del global por IP
        self::assertFalse($metodo->invoke($router, $peticion('/versapanel/chatbot/api/wh/whatsapp/empresa/troncal')));
        // El resto de /api/ y el login siguen cubiertos
        self::assertTrue($metodo->invoke($router, $peticion('/versapanel/api/usuarios')));
        self::assertTrue($metodo->invoke($router, $peticion('/versapanel/admin/login')));
    }

    /** @return array<string, mixed> */
    private static function config(string $dir, int $requests = 3): array
    {
        return [
            'rate_limiting' => [
                'enabled' => true,
                'cache_dir' => $dir,
                'cleanup_probability' => 1_000_000,
                'rules' => ['login' => ['requests' => $requests, 'window' => 60, 'enabled' => true]],
            ],
            'logging' => ['dir' => sys_get_temp_dir() . '/versawys-test-logs/'],
        ];
    }
}
