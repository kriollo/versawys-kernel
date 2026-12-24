<?php

declare(strict_types=1);

namespace versaWYS\kernel\Tests;

use PHPUnit\Framework\TestCase;
use versaWYS\kernel\cli\LogManager;
use versaWYS\kernel\Loggin;

final class LogTest extends TestCase
{
    public function testSecretsNeverReachTheLogAtAnyDepth(): void
    {
        // Datos sensibles de mentira: es lo que redact() debe ocultar
        $context = Loggin::redact([
            'email' => 'ana@ejemplo.cl',
            // @mago-expect lint:no-literal-password
            'password' => 'Clave#2026',
            // @mago-expect lint:no-literal-password
            'params' => ['_csrf_token' => 'abc', 'nombre' => 'Ana', 'headers' => ['Authorization' => 'Bearer x']],
            // @mago-expect lint:no-literal-password
            'api_key' => 'k',
        ]);

        self::assertSame('ana@ejemplo.cl', $context['email']);
        self::assertSame('[oculto]', $context['password']);
        self::assertSame('[oculto]', $context['params']['_csrf_token']);
        self::assertSame('Ana', $context['params']['nombre']);
        self::assertSame('[oculto]', $context['params']['headers']['Authorization']);
        self::assertSame('[oculto]', $context['api_key']);
    }

    public function testLosIdentificadoresPersonalesSeEnmascaranEnElContexto(): void
    {
        $context = Loggin::redact([
            'sender_id' => '56912345678',
            'telefono_cliente' => '+56 9 8765 4321',
            'rut' => '12345678-9',
            'ruta_archivo' => '/tmp/reporte.pdf',
            'anidado' => ['phone' => '987654321'],
        ]);

        self::assertSame('***5678', $context['sender_id']);
        self::assertSame('***4321', $context['telefono_cliente']);
        self::assertSame('***78-9', $context['rut']);
        // Claves que solo contienen la subcadena («ruta») no se enmascaran
        self::assertSame('/tmp/reporte.pdf', $context['ruta_archivo']);
        self::assertSame('***4321', $context['anidado']['phone']);
    }

    public function testLaUriDePeticionNoDejaTokensEnElLog(): void
    {
        $dir = sys_get_temp_dir() . '/versawys_log_' . bin2hex(random_bytes(4)) . '/';
        Loggin::initialize(['logging' => ['dir' => $dir, 'min_level' => 'DEBUG']]);
        $formateadas = [];
        Loggin::setCustomHandler(static function (
            string $level,
            string $message,
            ?string $module,
            array $context,
            string $formatted,
        ) use (&$formateadas): void {
            $formateadas[] = $formatted;
        });

        $tokenTroncal = '12345678901234567890123456789012';
        Loggin::request(
            'POST',
            '/admin/chatbot/api/wh/whatsapp/TOKENEMPRESA32CARACTERESLARGOXXX/'
            . $tokenTroncal
            . '?hub_verify_token=secreto123',
            403,
            0.1,
        );

        Loggin::setCustomHandler(static function (): void {});
        Loggin::initialize(['logging' => ['dir' => sys_get_temp_dir() . '/versawys-test-logs/']]);
        exec('rm -rf ' . escapeshellarg($dir));

        self::assertCount(1, $formateadas);
        self::assertStringNotContainsString($tokenTroncal, $formateadas[0]);
        self::assertStringNotContainsString('TOKENEMPRESA32CARACTERESLARGOXXX', $formateadas[0]);
        self::assertStringNotContainsString('secreto123', $formateadas[0]);
        self::assertStringContainsString('***9012', $formateadas[0]);
    }

    public function testTheRequestIdIsTheSameForTheWholeRequest(): void
    {
        self::assertMatchesRegularExpression('/^[a-f0-9]{16}$/', Loggin::requestId());
        self::assertSame(Loggin::requestId(), Loggin::requestId());
    }

    public function testTheRequestIdFromATrustedProxyIsKept(): void
    {
        // En otro proceso: requestId() se fija una vez por petición
        $script = tempnam(sys_get_temp_dir(), 'log') . '.php';
        file_put_contents($script, '<?php
            require ' . var_export(__DIR__ . '/../vendor/autoload.php', true) . (
            ';
            $GLOBALS["config"] = ["trusted_proxies" => ["10.0.0.0/8"]];
            $_SERVER = ["REMOTE_ADDR" => $argv[1], "HTTP_X_REQUEST_ID" => "lb-1234abcd"];
            echo ' . Loggin::class . '::requestId();
        '
        ));

        $fromProxy = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' 10.0.0.5');
        $fromClient = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' 203.0.113.8');
        unlink($script);

        self::assertSame('lb-1234abcd', $fromProxy);
        // Un cliente cualquiera no puede elegir el identificador con que quedan sus entradas
        self::assertNotSame('lb-1234abcd', $fromClient);
    }

    public function testLosHelpersDePeticionYRendimientoGuardanElNivelYElMensaje(): void
    {
        $dir = sys_get_temp_dir() . '/versawys_log_' . bin2hex(random_bytes(4)) . '/';
        Loggin::initialize(['logging' => ['dir' => $dir, 'min_level' => 'DEBUG']]);
        $entries = [];
        Loggin::setCustomHandler(static function (string $level, string $message) use (&$entries): void {
            $entries[] = [$level, $message];
        });

        Loggin::request('GET', '/admin', 503, 0.2);
        Loggin::performance('reporte', 1.5);

        Loggin::setCustomHandler(static function (): void {});
        // La carpeta temporal se borra: las pruebas siguientes vuelven a la compartida
        Loggin::initialize(['logging' => ['dir' => sys_get_temp_dir() . '/versawys-test-logs/']]);
        exec('rm -rf ' . escapeshellarg($dir));

        self::assertSame(
            [
                ['ERROR',   'HTTP Request: GET /admin'],
                ['WARNING', 'Performance: reporte took 1.5s'],
            ],
            $entries,
        );
    }

    public function testLosComandosLogsUsanLaCarpetaConfigurada(): void
    {
        global $config;

        $original = $config;
        $dir = sys_get_temp_dir() . '/versawys-logs-' . bin2hex(random_bytes(4));
        mkdir($dir);
        file_put_contents($dir . '/app_2026.log', "linea uno\nlinea dos\n");
        // VersaORM escribe en logs/orm/; .gitkeep no es un log
        mkdir($dir . '/orm');
        file_put_contents($dir . '/orm/versaorm_errors_2026-10-19.log', 'x');
        file_put_contents($dir . '/.gitkeep', '');
        $config = ['logging' => ['dir' => $dir . '/']];
        $cwd = (string) getcwd();
        // Una carpeta versaWYS/logs en el directorio actual que los comandos no deben tocar
        $otra = sys_get_temp_dir() . '/versawys-cwd-' . bin2hex(random_bytes(4));
        mkdir($otra . '/versaWYS/logs', 0o777, true);
        file_put_contents($otra . '/versaWYS/logs/ajeno.log', 'no tocar');
        chdir($otra);

        try {
            ob_start();
            LogManager::handleLogs(['tail', 'app_2026']);
            LogManager::handleLogs(['clear']);
            $salida = (string) ob_get_clean();

            self::assertSame($dir, Loggin::directory());
            self::assertStringContainsString('linea dos', $salida);
            self::assertFileDoesNotExist($dir . '/app_2026.log');
            self::assertFileDoesNotExist($dir . '/orm/versaorm_errors_2026-10-19.log');
            self::assertFileExists($dir . '/.gitkeep');
            self::assertFileExists($otra . '/versaWYS/logs/ajeno.log');
        } finally {
            chdir($cwd);
            $config = $original;
            exec('rm -rf ' . escapeshellarg($dir) . ' ' . escapeshellarg($otra));
        }
    }
}
