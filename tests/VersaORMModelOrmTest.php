<?php

declare(strict_types=1);

namespace versaWYS\kernel\Tests;

use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RuntimeException;
use VersaORM\VersaModel;
use VersaORM\VersaORM;
use versaWYS\kernel\model\VersaORMModel;

/** `VersaORMModel::orm()` antes de construir cualquier modelo: usa la conexión que dejó el arranque en VersaModel. */
final class VersaORMModelOrmTest extends TestCase
{
    private ?VersaORM $antesModelo = null;

    private ?VersaORM $antesGlobal = null;

    protected function setUp(): void
    {
        $this->antesModelo = self::propiedad()->getValue();
        $this->antesGlobal = VersaModel::getGlobalORM();
        self::propiedad()->setValue(null, null);
    }

    protected function tearDown(): void
    {
        self::propiedad()->setValue(null, $this->antesModelo);
        VersaModel::setORM($this->antesGlobal);
    }

    public function testUsaLaConexionDelArranqueSinHaberConstruidoUnModelo(): void
    {
        $orm = new VersaORM(['driver' => 'sqlite', 'database' => ':memory:']);
        VersaModel::setORM($orm);

        self::assertSame($orm, VersaORMModel::orm());
    }

    public function testSinConexionAlgunaAvisaQueFaltaInicializar(): void
    {
        VersaModel::setORM(null);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('VersaORM no inicializado');
        VersaORMModel::orm();
    }

    private static function propiedad(): ReflectionProperty
    {
        return new ReflectionProperty(VersaORMModel::class, 'orm');
    }
}
