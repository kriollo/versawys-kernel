<?php

declare(strict_types=1);

namespace versaWYS\kernel\Tests;

use Override;
use PHPUnit\Framework\TestCase;
use Redis;
use versaWYS\kernel\model\RedisModel;
use versaWYS\kernel\RedisExplorer;

/** Necesita un Redis desechable en VERSA_TEST_REDIS (`host:puerto`): se vacía. */
final class RedisExplorerTest extends TestCase
{
    #[Override]
    protected function setUp(): void
    {
        if ((string) getenv('VERSA_TEST_REDIS') === '') {
            self::markTestSkipped('Sin VERSA_TEST_REDIS (Redis desechable)');
        }
    }

    public function testMuestraElCeroYLaMemoriaDeCadaClave(): void
    {
        global $config;
        [$host, $puerto] = explode(':', (string) getenv('VERSA_TEST_REDIS'));
        $config['redis'] = ['enabled' => true, 'host' => $host, 'port' => (int) $puerto];
        $redis = RedisModel::getInstance(true);
        self::assertInstanceOf(Redis::class, $redis);
        $redis->flushDB();
        $redis->set('cero', '0');
        $redis->rPush('lista', 'a', 'b');

        $claves = array_column(RedisExplorer::escanear()['claves'], 'memoria_bytes', 'clave');
        self::assertCount(2, $claves);
        self::assertGreaterThan(0, $claves['cero']);

        $cero = RedisExplorer::valor('cero');
        self::assertSame(0, $cero['valor'] ?? null);
        self::assertGreaterThan(0, $cero['memoria_bytes'] ?? 0);
        self::assertSame(['elementos' => ['a', 'b'], 'total' => 2], RedisExplorer::valor('lista')['valor'] ?? null);
    }
}
