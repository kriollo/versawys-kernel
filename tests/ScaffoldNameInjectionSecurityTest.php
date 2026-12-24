<?php

declare(strict_types=1);

namespace versaWYS\kernel\Tests;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use VersaORM\SQL\Dialects\MySQLDialect;
use VersaORM\SQL\Dialects\PostgreSQLDialect;
use versaWYS\kernel\cli\Scaffold;

/**
 * El nombre del módulo llega de la CLI y se inyecta en clase, tabla, URL y
 * rutas de archivo de todo lo generado. Sin validación, un nombre sucio
 * (`Foo;Bar`, comillas, traversal) emitía PHP inválido o rutas inesperadas en
 * silencio. `Scaffold::vars()` ahora rechaza cualquier nombre que no sea un
 * identificador StudlyCase puro, antes de escribir el primer archivo.
 *
 * La tabla, en cambio, sí estaba protegida en runtime: VersaORM escapa los
 * identificadores (`quoteIdentifier`) — no hay SQLi por esa vía.
 */
final class ScaffoldNameInjectionSecurityTest extends TestCase
{
    private string $cwd;

    private string $dir;

    protected function setUp(): void
    {
        $this->cwd = (string) getcwd();
        $this->dir = sys_get_temp_dir() . '/versawys-scaffold-sec-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
        chdir($this->dir);
    }

    protected function tearDown(): void
    {
        chdir($this->cwd);
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    /** @return list<array{0: string}> */
    public static function nombresMaliciosos(): array
    {
        return [
            ['Foo;Bar'],
            ['Foo"bar,baz'],
            ['../../Evil'],
            ['../Evil'],
            ['Foo Bar'],
            ['123abc'],
            [''],
            ['Foo-Bar'],
            ['Foo_Bar'],
            ["Foo\nBar"],
        ];
    }

    #[DataProvider('nombresMaliciosos')]
    public function testNombreSucioEsRechazadoSinEscribirNada(string $nombre): void
    {
        $excepcion = null;
        try {
            Scaffold::module($nombre, 'vue');
        } catch (InvalidArgumentException $e) {
            $excepcion = $e;
        }

        self::assertNotNull($excepcion, "«{$nombre}» debió rechazarse");
        self::assertSame(0, self::contarArchivos($this->dir), 'no debió escribir ningún archivo');
    }

    public function testLosGeneradoresSueltosTambienRechazan(): void
    {
        foreach (['request', 'job', 'test', 'factory', 'cron'] as $generador) {
            $excepcion = null;
            try {
                Scaffold::{$generador}('Foo;Bar');
            } catch (InvalidArgumentException $e) {
                $excepcion = $e;
            }

            self::assertNotNull($excepcion, "Scaffold::{$generador} debió rechazar el nombre");
        }

        self::assertSame(0, self::contarArchivos($this->dir));
    }

    public function testNombreLimpioSigueGenerandoCodigoValido(): void
    {
        ob_start();
        $files = Scaffold::module('ReportesMensuales', 'vue');
        ob_end_clean();

        self::assertCount(7, $files);
        foreach ($files as $file) {
            self::assertPhpValid($file);
        }

        $model = (string) file_get_contents('app/models/ReportesMensuales.php');
        self::assertStringContainsString("protected string \$table = 'reportes_mensuales'", $model);
    }

    public function testVersaOrmEscapaIdentificadoresDeTabla(): void
    {
        $pg = new PostgreSQLDialect();
        self::assertSame('"foo;bar"', $pg->quoteIdentifier('foo;bar'));
        self::assertSame('"a""b"', $pg->quoteIdentifier('a"b'));

        $mysql = new MySQLDialect();
        self::assertSame('`foo;bar`', $mysql->quoteIdentifier('foo;bar'));
        self::assertSame('`a``b`', $mysql->quoteIdentifier('a`b'));
    }

    private static function contarArchivos(string $dir): int
    {
        $total = 0;
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(
            $dir,
            \FilesystemIterator::SKIP_DOTS,
        ));
        foreach ($iterator as $item) {
            if ($item->isFile()) {
                $total++;
            }
        }

        return $total;
    }

    private static function assertPhpValid(string $file): void
    {
        self::assertFileExists($file);

        $php = getenv('VERSAYS_PHP') ?: PHP_BINARY;
        $output = [];
        $code = 0;
        exec($php . ' -l ' . escapeshellarg($file) . ' 2>&1', $output, $code);

        self::assertSame(0, $code, "{$file}: PHP inválido\n" . implode("\n", $output));
    }
}
