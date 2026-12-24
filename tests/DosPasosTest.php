<?php

declare(strict_types=1);

namespace versaWYS\kernel\Tests;

use PHPUnit\Framework\TestCase;
use VersaORM\VersaORM;
use versaWYS\kernel\cli\commands\KernelPublishCommand;
use versaWYS\kernel\DosPasos;

final class DosPasosTest extends TestCase
{
    private string $db;

    private mixed $originalConfig = null;

    private mixed $originalOrm = null;

    protected function setUp(): void
    {
        global $config, $versaOrm;

        $this->originalConfig = $config ?? null;
        $this->originalOrm = $versaOrm ?? null;
        $config = ['session' => ['key' => str_repeat('k', 64)], 'build' => ['debug' => false]];
        $this->db = sys_get_temp_dir() . '/dos_pasos_' . bin2hex(random_bytes(6)) . '.sqlite';
        $versaOrm = new VersaORM(['engine' => 'pdo', 'driver' => 'sqlite', 'database' => $this->db]);
        DosPasos::createTable($versaOrm);
    }

    protected function tearDown(): void
    {
        global $config, $versaOrm;

        $config = $this->originalConfig;
        $versaOrm = $this->originalOrm;
        if (is_file($this->db)) {
            unlink($this->db);
        }
    }

    public function testCalculaLosCodigosDelEstandar(): void
    {
        // RFC 6238, apéndice B: «12345678901234567890» en base32
        $secreto = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
        foreach ([
            59 => '287082',
            1_111_111_109 => '081804',
            1_234_567_890 => '005924',
            20_000_000_000 => '353130',
        ] as $t => $codigo) {
            self::assertSame($codigo, DosPasos::codigo($secreto, intdiv($t, 30)));
        }
    }

    public function testSoloSeActivaConUnCodigoCorrectoYCadaCodigoSirveUnaVez(): void
    {
        $secreto = DosPasos::nuevoSecreto();
        $ahora = intdiv(time(), 30);
        self::assertNull(DosPasos::activar(7, $secreto, 'abcdef'));
        self::assertFalse(DosPasos::activa(7));

        $recuperacion = DosPasos::activar(7, $secreto, DosPasos::codigo($secreto, $ahora - 1));
        self::assertCount(8, (array) $recuperacion);
        self::assertTrue(DosPasos::activa(7));

        self::assertFalse(DosPasos::verificar(7, DosPasos::codigo($secreto, $ahora - 1)), 'ya se usó al activar');
        self::assertTrue(DosPasos::verificar(7, DosPasos::codigo($secreto, $ahora)));
        self::assertFalse(DosPasos::verificar(7, DosPasos::codigo($secreto, $ahora)));
        self::assertFalse(DosPasos::verificar(8, DosPasos::codigo($secreto, $ahora + 1)), 'de otro usuario');

        self::assertTrue(DosPasos::verificar(7, strtolower($recuperacion[0])));
        self::assertFalse(DosPasos::verificar(7, $recuperacion[0]));
        self::assertFalse(DosPasos::verificar(7, ''));
        self::assertSame(7, DosPasos::restantes(7));

        self::assertTrue(DosPasos::quitar(7));
        self::assertFalse(DosPasos::activa(7));
        self::assertFalse(DosPasos::quitar(7));
    }

    public function testLaBaseNoGuardaNadaLegible(): void
    {
        global $versaOrm;

        $secreto = DosPasos::nuevoSecreto();
        $codigos = (array) DosPasos::activar(7, $secreto, DosPasos::codigo($secreto, intdiv(time(), 30)));
        $fila = json_encode($versaOrm->table(DosPasos::TABLE)->getAll());

        self::assertStringNotContainsString($secreto, (string) $fila);
        self::assertStringNotContainsString(str_replace('-', '', (string) $codigos[0]), (string) $fila);
    }

    public function testElProyectoLaOfreceConSuConfiguracion(): void
    {
        global $config;

        self::assertFalse(DosPasos::ofrecida());
        $config['auth']['dos_pasos'] = true;
        self::assertTrue(DosPasos::ofrecida());
    }

    public function testSusPantallasSePublicanAparteDeLosArchivosBase(): void
    {
        foreach (KernelPublishCommand::dosPasos() as $destino => $origen) {
            self::assertFileExists($origen);
            self::assertArrayNotHasKey($destino, KernelPublishCommand::stubs());
        }
    }

    public function testLasPantallasUsanLaDireccionRealDelPanel(): void
    {
        foreach (['dosPasos.vue', 'quitarDosPasos.vue', 'pedirCodigo.ts'] as $archivo) {
            $codigo = (string) file_get_contents(dirname(__DIR__) . '/resources/vue/' . $archivo);
            self::assertStringNotContainsString('/admin/', $codigo, $archivo);
        }
    }
}
