<?php

declare(strict_types=1);

namespace versaWYS\kernel\Tests;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use versaWYS\kernel\ErrorHandler;
use versaWYS\kernel\Output;
use versaWYS\kernel\Request;
use versaWYS\kernel\RequestHalted;
use versaWYS\kernel\Response;

/** Una excepción sin atrapar: lo que ve el cliente en producción y en debug. */
final class ErrorHandlerTest extends TestCase
{
    private mixed $config;

    private mixed $debug;

    private mixed $request;

    /** @var array<string, mixed> */
    private array $server;

    protected function setUp(): void
    {
        $this->config = $GLOBALS['config'] ?? null;
        $this->debug = $GLOBALS['debug'] ?? null;
        $this->request = $GLOBALS['request'] ?? null;
        $this->server = $_SERVER;
        $GLOBALS['config'] = [
            'build' => ['debug' => false],
            'logging' => ['dir' => sys_get_temp_dir() . '/versawys-test-logs/'],
        ];
        $GLOBALS['twig'] = null;
        ErrorHandler::resetRequestState();
        Response::resetRequestState();
    }

    protected function tearDown(): void
    {
        $GLOBALS['config'] = $this->config;
        $GLOBALS['debug'] = $this->debug;
        $GLOBALS['request'] = $this->request;
        $_SERVER = $this->server;
        ErrorHandler::resetRequestState();
    }

    public function testEnProduccionNadieVeElDetalleNiHayManejadoresInline(): void
    {
        foreach ([
            'página' => [],
            'API' => ['HTTP_ACCEPT' => 'application/json'],
            'navegación SPA' => ['HTTP_X_SPA' => '1'],
        ] as $caso => $server) {
            ErrorHandler::resetRequestState();
            [$status, $body] = $this->explota(false, $server);

            self::assertSame(500, $status, $caso);
            self::assertStringNotContainsString('SQLSTATE', $body, $caso);
            self::assertStringNotContainsString('password', $body, $caso);
            // La CSP con nonce bloquea onclick=: un botón así no haría nada
            self::assertDoesNotMatchRegularExpression('/\son[a-z]+=/', $body, $caso);
        }
    }

    public function testEnDebugUnaPaginaMuestraElDetalleEscapadoYLaApiLoRecibeEnJson(): void
    {
        [$status, $body] = $this->explota(true);
        self::assertSame(500, $status);
        self::assertStringContainsString('SQLSTATE: SELECT password', $body);
        self::assertStringContainsString('&lt;script&gt;', $body);
        self::assertStringNotContainsString('<script>x</script>', $body);

        ErrorHandler::resetRequestState();
        [$status, $body] = $this->explota(true, ['HTTP_ACCEPT' => 'application/json']);
        self::assertSame(500, $status);
        self::assertStringContainsString('SQLSTATE', $body);
    }

    public function testSeManejaUnaSolaVezPorPeticion(): void
    {
        $this->explota(false);

        [$status, $body] = $this->explota(false);

        self::assertSame(200, $status, 'el segundo error de la misma petición no responde otra vez');
        self::assertSame('', $body);
    }

    public function testUnAvisoSuprimidoNoSeProcesaYUnoVisibleSi(): void
    {
        $previo = error_reporting(0); // lo que hace @ mientras dura la expresión

        try {
            self::assertFalse(ErrorHandler::handleError(E_WARNING, 'suprimido', __FILE__, __LINE__));
            error_reporting(E_ALL);
            self::assertTrue(ErrorHandler::handleError(E_USER_NOTICE, 'visible', __FILE__, __LINE__));
        } finally {
            error_reporting($previo);
        }
    }

    /**
     * @param array<string, string> $server
     *
     * @return array{0: int, 1: string}
     */
    public function testElErrorLlegaAAppErrorsPhpYSiEseFallaLaRespuestaNoCambia(): void
    {
        $proyecto = sys_get_temp_dir() . '/versawys-errores-' . bin2hex(random_bytes(4));
        mkdir($proyecto . '/app', 0o777, true);
        $registro = $proyecto . '/reportado.txt';
        $antes = (string) getcwd();
        chdir($proyecto);

        try {
            file_put_contents(
                $proyecto . '/app/errors.php',
                '<?php return static function (Throwable $e): void { file_put_contents('
                . var_export($registro, true)
                . ', $e::class . ": " . $e->getMessage()); };',
            );
            [$status] = $this->explota(false);
            self::assertSame(500, $status);
            self::assertStringStartsWith('RuntimeException: SQLSTATE', (string) file_get_contents($registro));

            // Un reportero que falla no cambia la respuesta
            ErrorHandler::resetRequestState();
            file_put_contents(
                $proyecto . '/app/errors.php',
                '<?php return static function (Throwable $e): void { throw new LogicException("x"); };',
            );
            [$status, $body] = $this->explota(false);
            self::assertSame(500, $status);
            self::assertStringContainsString('Error del Servidor', $body);
        } finally {
            chdir($antes);
            array_map('unlink', (array) glob($proyecto . '/{,app/}*.*', GLOB_BRACE));
            rmdir($proyecto . '/app');
            rmdir($proyecto);
        }
    }

    /** Un error fatal (memoria agotada) también llega a app/errors.php, con margen de memoria para registrarlo. */
    public function testUnErrorFatalTambienLlegaAAppErrorsPhp(): void
    {
        $proyecto = sys_get_temp_dir() . '/versawys-fatal-' . bin2hex(random_bytes(4));
        mkdir($proyecto . '/app', 0o777, true);
        $registro = $proyecto . '/reportado.txt';
        file_put_contents(
            $proyecto . '/app/errors.php',
            '<?php return static function (Throwable $e): void { $relleno = str_repeat("x", 4_000_000); file_put_contents('
            . var_export($registro, true)
            . ', $e::class . ": " . $e->getMessage()); };',
        );
        file_put_contents(
            $proyecto . '/fatal.php',
            '<?php require '
            . var_export(dirname(__DIR__) . '/vendor/autoload.php', true)
            . ';'
            . ' versaWYS\\kernel\\ErrorHandler::initialize(); $x = []; while (true) { $x[] = str_repeat("x", 1_000_000); }',
        );

        try {
            exec(
                'cd '
                . escapeshellarg($proyecto)
                . ' && '
                . escapeshellarg(PHP_BINARY)
                . ' -d memory_limit=32M fatal.php 2>&1',
            );
            self::assertFileExists($registro);
            self::assertStringStartsWith('ErrorException: Allowed memory size', (string) file_get_contents($registro));
            self::assertStringContainsString('(memory_limit 32M)', (string) file_get_contents($registro));
        } finally {
            // El kernel también deja su carpeta de logs en el proyecto
            exec('rm -rf ' . escapeshellarg($proyecto));
        }
    }

    private function explota(bool $debug, array $server = []): array
    {
        $GLOBALS['debug'] = $debug;
        $GLOBALS['config']['build']['debug'] = $debug;
        $_SERVER = ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/admin/x', 'REMOTE_ADDR' => '127.0.0.1'] + $server;
        $GLOBALS['request'] = new Request();

        Output::capture();
        ob_start();

        try {
            ErrorHandler::handleException(
                new RuntimeException('SQLSTATE: SELECT password FROM versa_users <script>x</script>'),
            );
        } catch (RequestHalted) { // @mago-expect lint:no-empty-catch-clause
            // Terminó la petición, como el exit() de producción
        }

        $body = (string) ob_get_clean();

        return [Output::release()['status'], $body];
    }
}
