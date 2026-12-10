<?php

declare(strict_types=1);

namespace versaWYS\kernel\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use versaWYS\kernel\Session;

final class SessionCookieTest extends TestCase
{
    public function testTheSessionCookieIsHardenedEvenWithAnInsecurePhpIni(): void
    {
        // Otro proceso: session_start() no puede correr dentro de la suite, que ya envió salida
        $script = tempnam(sys_get_temp_dir(), 'ses') . '.php';
        $config = require __DIR__ . '/../src/config/config.default.php';
        $config['logging']['dir'] = sys_get_temp_dir() . '/versawys-test-logs/';
        file_put_contents($script, '<?php
            require '
        . var_export(__DIR__ . '/../vendor/autoload.php', true)
        . ';
            $GLOBALS["config"] = '
        . var_export($config, true)
        . ';
            session_save_path(sys_get_temp_dir());
            new versaWYS\kernel\Session(3600);
            echo json_encode(array_map("ini_get", ["session.cookie_httponly", "session.cookie_secure", "session.cookie_samesite", "session.use_strict_mode", "session.use_only_cookies", "session.use_trans_sid"])) . PHP_EOL;
        ');

        $output = (string) shell_exec(
            escapeshellarg(PHP_BINARY)
            . ' -d session.use_only_cookies=0 -d session.use_trans_sid=1 '
            . escapeshellarg($script)
            . ' 2>&1',
        );
        unlink($script);

        // PHP 8.4 avisa que esos valores del php.ini son obsoletos: solo interesa la línea JSON
        preg_match('/^\[.*\]$/m', $output, $json);
        self::assertSame(['1', '1', 'Lax', '1', '1', '0'], json_decode($json[0] ?? 'null', true), $output);
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2: bool}>
     */
    public static function requests(): iterable
    {
        yield 'GET /up' => ['GET', '/up', false];
        yield 'HEAD /up' => ['HEAD', '/up', false];
        yield 'GET /up/ con barra final' => ['GET', '/up/', false];
        yield 'GET /up con query string' => ['GET', '/up?check=1', false];
        yield 'POST /up' => ['POST', '/up', true];
        yield 'GET /upload' => ['GET', '/upload', true];
        yield 'GET /admin/login' => ['GET', '/admin/login', true];
    }

    /** /up lo consultan los monitores cada pocos segundos: no debe crear una sesión por consulta */
    #[DataProvider('requests')]
    public function testOnlyTheHealthCheckSkipsTheSession(string $method, string $uri, bool $expected): void
    {
        $script = tempnam(sys_get_temp_dir(), 'ses') . '.php';
        $config = require __DIR__ . '/../src/config/config.default.php';
        $config['logging']['dir'] = sys_get_temp_dir() . '/versawys-test-logs/';
        file_put_contents($script, '<?php
            require '
        . var_export(__DIR__ . '/../vendor/autoload.php', true)
        . ';
            $GLOBALS["config"] = '
        . var_export($config, true)
        . ';
            $_SERVER["REQUEST_METHOD"] = '
        . var_export($method, true)
        . ';
            $_SERVER["REQUEST_URI"] = '
        . var_export($uri, true)
        . ';
            session_save_path(sys_get_temp_dir());
            new versaWYS\kernel\Session(3600);
            echo session_status() === PHP_SESSION_ACTIVE ? "con-sesion" : "sin-sesion";
        ');

        $output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' 2>&1');
        unlink($script);

        self::assertStringEndsWith($expected ? 'con-sesion' : 'sin-sesion', trim($output), $output);
    }

    /**
     * @return iterable<string, array{0: mixed, 1: string}>
     */
    public static function tokenNames(): iterable
    {
        yield 'nombre propio de la app' => ['tknHash_bot', 'tknHash_bot'];
        yield 'sin clave configurada: default histórico' => [null, 'tknHash'];
        yield 'vacío: default histórico' => ['', 'tknHash'];
        yield 'caracteres inválidos: default histórico' => ['tkn Hash; inyectada', 'tknHash'];
        yield 'no-string: default histórico' => [123, 'tknHash'];
    }

    /**
     * El nombre de la cookie JWT es configurable por app (default `tknHash`).
     * Varias apps en el mismo host —`localhost` en distintos puertos— comparten
     * cookies porque el navegador ignora el puerto: con el mismo nombre, el
     * login de una app pisa la cookie de la otra.
     */
    #[DataProvider('tokenNames')]
    public function testTokenCookieName(mixed $configured, string $expected): void
    {
        $previous = $GLOBALS['config'] ?? null;
        $GLOBALS['config'] = ['session' => ['user_cookie' => ['token_name' => $configured]]];
        try {
            self::assertSame($expected, Session::tokenCookieName());
        } finally {
            $GLOBALS['config'] = $previous;
        }
    }

    /**
     * End-to-end en subproceso: la app emite su JWT bajo su propio nombre de
     * cookie y su cookie de sesión PHP lleva su propio nombre; el mismo JWT
     * presentado bajo el nombre de otra app (`tknHash`) no autentica.
     */
    public function testEachAppUsesItsOwnCookieNames(): void
    {
        $script = tempnam(sys_get_temp_dir(), 'ses') . '.php';
        $config = require __DIR__ . '/../src/config/config.default.php';
        $config['logging']['dir'] = sys_get_temp_dir() . '/versawys-test-logs/';
        $config['session']['key'] = 'clave-de-prueba-por-app-0123456789abcdef';
        $config['session']['user_cookie']['token_name'] = 'tknHash_bot';
        $config['session']['user_cookie']['session_name'] = 'VERSABOTSESSID';
        $config['session']['user_cookie']['secure'] = false;
        file_put_contents($script, '<?php
            require '
        . var_export(__DIR__ . '/../vendor/autoload.php', true)
        . ';
            $GLOBALS["config"] = '
        . var_export($config, true)
        . ';
            session_save_path(sys_get_temp_dir());
            class CapturaCookie
            {
                public array $sets = [];
                public function set($k, $v, ...$rest): void { $this->sets[] = [$k, $v]; $_COOKIE[$k] = $v; }
                public function has($k): bool { return is_string($_COOKIE[$k] ?? null); }
                public function get($k, $d = null) { return $_COOKIE[$k] ?? $d; }
                public function delete($k): void { unset($_COOKIE[$k]); }
            }
            $GLOBALS["cookie"] = new CapturaCookie();
            $s = new versaWYS\kernel\Session(3600);
            $s->setUserSession(["id" => 7, "empresa_id" => 3], "off");
            $nombreUsado = $GLOBALS["cookie"]->sets[0][0] ?? null;
            $jwt = $GLOBALS["cookie"]->sets[0][1] ?? "";
            $aceptaPropio = $s->checkUserSession();
            versaWYS\kernel\Session::resetRequestState();
            unset($_COOKIE["tknHash_bot"]);
            $_COOKIE["tknHash"] = $jwt;
            $aceptaAjeno = $s->checkUserSession();
            echo json_encode([session_name(), $nombreUsado, $aceptaPropio, $aceptaAjeno]) . PHP_EOL;
        ');

        $output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' 2>&1');
        unlink($script);

        preg_match('/^\[.*\]$/m', $output, $json);
        self::assertSame(
            ['VERSABOTSESSID', 'tknHash_bot', true, false],
            json_decode($json[0] ?? 'null', true),
            $output,
        );
    }
}
