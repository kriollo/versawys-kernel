<?php

declare(strict_types=1);

namespace versaWYS\kernel;

use Redis;
use RedisException;
use versaWYS\kernel\model\RedisModel;

/**
 * Explorador de Redis para el panel de administración (estilo RedisInsight):
 * lista claves con SCAN (nunca KEYS, que bloquea el servidor), muestra el
 * valor de una clave tipado (string/JSON, hash, list, set, zset, stream) y
 * permite borrar claves puntuales. Solo lectura salvo eliminar().
 *
 * La conexión se reutiliza de RedisModel (misma config `redis` del kernel);
 * las claves se leen crudas, sin el prefijo de serialización del modelo,
 * para reflejar exactamente lo que hay en el servidor.
 */
class RedisExplorer
{
    /** Tope duro de claves/elementos por respuesta: la vista nunca carga el servidor entero. */
    private const int LIMITE_MAX = 500;

    /** Bytes máximos de un valor string devuelto en crudo. */
    private const int MAX_CRUDO = 65536;

    /**
     * Mapa de tipos de PhpRedis (TYPE devuelve int; las constantes de clase
     * no existen en todos los builds). Orden verificado empíricamente contra
     * este phpredis: 1=string, 2=set, 3=list, 4=zset, 5=hash, 6=stream.
     */
    private const MAPA_TIPOS = [
        1 => 'string',
        2 => 'set',
        3 => 'list',
        4 => 'zset',
        5 => 'hash',
        6 => 'stream',
    ];

    private static function cliente(): Redis
    {
        return RedisModel::getInstance();
    }

    private static function nombreTipo(mixed $tipo): string
    {
        if (is_string($tipo)) {
            return $tipo === '' ? 'none' : $tipo;
        }

        return self::MAPA_TIPOS[(int) $tipo] ?? 'none';
    }

    /**
     * Página de claves por SCAN, con filtro opcional por patrón y tipo.
     *
     * @return array{claves: array<int, array{clave: string, tipo: string, ttl: int, memoria_bytes: int|null}>, cursor: int, patron: string, total_db: int}
     */
    public static function escanear(string $patron = '', string $tipo = '', int $cursor = 0, int $limite = 100): array
    {
        $redis = self::cliente();
        $limite = max(1, min(self::LIMITE_MAX, $limite));
        $patronBuscado = $patron !== '' ? $patron : '*';

        $claves = [];
        // PhpRedis exige el iterador en null para partir un SCAN nuevo
        $iterador = $cursor > 0 ? $cursor : null;
        do {
            $batch = $redis->scan($iterador, $patronBuscado, 100);
            if ($batch === false || $batch === []) {
                if ($batch === false) {
                    break;
                }
                continue;
            }

            $pipe = $redis->pipeline();
            foreach ($batch as $clave) {
                $pipe->type($clave);
                $pipe->ttl($clave);
            }
            $metadatos = $pipe->exec();

            foreach ($batch as $i => $clave) {
                $nombre = self::nombreTipo($metadatos[$i * 2] ?? 0);
                if ($nombre === 'none') {
                    continue;
                }
                if ($tipo !== '' && $nombre !== $tipo) {
                    continue;
                }
                $claves[] = [
                    'clave' => $clave,
                    'tipo' => $nombre,
                    'ttl' => (int) ($metadatos[($i * 2) + 1] ?? -2),
                    'memoria_bytes' => null,
                ];
                if (count($claves) >= $limite) {
                    break 2;
                }
            }
        } while ($iterador > 0);

        self::completarMemoria($redis, $claves);

        return [
            'claves' => $claves,
            'cursor' => (int) ($iterador ?? 0),
            'patron' => $patronBuscado,
            'total_db' => (int) $redis->dbSize(),
        ];
    }

    /**
     * Valor completo de una clave según su tipo (con tope de elementos).
     *
     * @return array{clave: string, tipo: string, ttl: int, memoria_bytes: int|null, es_json: bool, valor: mixed}|null null si la clave no existe
     */
    public static function valor(string $clave, int $limite = 200): ?array
    {
        $redis = self::cliente();
        $limite = max(1, min(self::LIMITE_MAX, $limite));

        $tipo = self::nombreTipo($redis->type($clave));
        if ($tipo === 'none') {
            return null;
        }

        $base = [
            'clave' => $clave,
            'tipo' => $tipo,
            'ttl' => (int) $redis->ttl($clave),
            'memoria_bytes' => self::memoriaDe($redis, $clave),
            'es_json' => false,
        ];

        // array_merge (no +): el arm 'string' trae su propio es_json que debe ganar sobre el base
        $extra = match ($tipo) {
            'string' => self::valorString($redis, $clave),
            'hash' => ['valor' => self::valorHash($redis, $clave, $limite)],
            'list' => ['valor' => [
                'elementos' => array_map(static fn(string $v): mixed => self::decodificar(
                    $v,
                ), self::lista($redis->lrange($clave, 0, $limite - 1))),
                'total' => (int) $redis->lLen($clave),
            ]],
            'set' => ['valor' => self::valorSet($redis, $clave, $limite)],
            'zset' => ['valor' => self::valorZSet($redis, $clave, $limite)],
            'stream' => ['valor' => self::valorStream($redis, $clave, $limite)],
            default => ['valor' => null],
        };

        return array_merge($base, $extra);
    }

    /** Borra una clave puntual. Devuelve true si existía y se borró. */
    public static function eliminar(string $clave): bool
    {
        return self::cliente()->del($clave) > 0;
    }

    /**
     * Resumen del servidor para el encabezado de la vista.
     *
     * @return array{claves_total: int, memoria_usada: string|null, version: string|null}
     */
    public static function resumen(): array
    {
        $redis = self::cliente();
        $info = [];
        try {
            $info = self::lista($redis->info());
        } catch (RedisException) {
            // info() puede no estar disponible en algunos despliegues
        }

        $buscar = static function (string $clave) use ($info): ?string {
            foreach ($info as $seccion) {
                if (is_array($seccion) && isset($seccion[$clave])) {
                    return (string) $seccion[$clave];
                }
            }

            return isset($info[$clave]) ? (string) $info[$clave] : null;
        };

        return [
            'claves_total' => (int) $redis->dbSize(),
            'memoria_usada' => $buscar('used_memory_human'),
            'version' => $buscar('redis_version'),
        ];
    }

    /**
     * PhpRedis responde false cuando la clave no existe o falla.
     *
     * @return array<array-key, mixed>
     */
    private static function lista(mixed $respuesta): array
    {
        return is_array($respuesta) ? $respuesta : [];
    }

    /** @return array{valor: mixed, es_json: bool, truncado?: bool} */
    private static function valorString(Redis $redis, string $clave): array
    {
        $crudo = (string) $redis->get($clave); // false (la clave venció) queda en ''

        $decodificado = json_decode($crudo, true);
        if (json_last_error() === JSON_ERROR_NONE) {
            return ['valor' => $decodificado, 'es_json' => true];
        }

        if (strlen($crudo) > self::MAX_CRUDO) {
            return [
                'valor' => substr($crudo, 0, self::MAX_CRUDO),
                'es_json' => false,
                'truncado' => true,
            ];
        }

        return ['valor' => $crudo, 'es_json' => false];
    }

    /** @return array{campos: array<string, mixed>, total: int} */
    private static function valorHash(Redis $redis, string $clave, int $limite): array
    {
        $campos = [];
        $iterador = null;
        do {
            $batch = $redis->hscan($clave, $iterador, null, 100);
            if ($batch === false) {
                break;
            }
            foreach ($batch as $campo => $valor) {
                $campos[$campo] = self::decodificar((string) $valor);
                if (count($campos) >= $limite) {
                    break 2;
                }
            }
        } while ($iterador > 0);

        return ['campos' => $campos, 'total' => (int) $redis->hLen($clave)];
    }

    /** @return array{elementos: array<int, string>, total: int} */
    private static function valorSet(Redis $redis, string $clave, int $limite): array
    {
        $elementos = [];
        $iterador = null;
        do {
            $batch = $redis->sscan($clave, $iterador, null, 100);
            if ($batch === false) {
                break;
            }
            foreach ($batch as $miembro) {
                $elementos[] = $miembro;
                if (count($elementos) >= $limite) {
                    break 2;
                }
            }
        } while ($iterador > 0);

        return ['elementos' => $elementos, 'total' => (int) $redis->scard($clave)];
    }

    /** @return array{elementos: array<int, array{miembro: string, puntaje: float}>, total: int} */
    private static function valorZSet(Redis $redis, string $clave, int $limite): array
    {
        $elementos = [];
        foreach (self::lista($redis->zRange($clave, 0, $limite - 1, true)) as $miembro => $puntaje) {
            $elementos[] = ['miembro' => (string) $miembro, 'puntaje' => (float) $puntaje];
        }

        return ['elementos' => $elementos, 'total' => (int) $redis->zCard($clave)];
    }

    /** @return array{entradas: array<int, array{id: string, campos: array<string, string>}>, total: int} */
    private static function valorStream(Redis $redis, string $clave, int $limite): array
    {
        $entradas = [];
        foreach (self::lista($redis->xrange($clave, '-', '+', $limite)) as $id => $campos) {
            $entradas[] = ['id' => (string) $id, 'campos' => $campos];
        }

        return ['entradas' => $entradas, 'total' => (int) $redis->xlen($clave)];
    }

    /** Decodifica JSON a array/escalar; si no es JSON devuelve el texto tal cual. Solo arrays se expanden (ids numéricos quedan string). */
    private static function decodificar(string $valor): mixed
    {
        $decodificado = json_decode($valor, true);

        return is_array($decodificado) && json_last_error() === JSON_ERROR_NONE ? $decodificado : $valor;
    }

    private static function memoriaDe(Redis $redis, string $clave): ?int
    {
        try {
            $memoria = $redis->rawcommand('MEMORY', 'USAGE', $clave);

            return is_int($memoria) ? $memoria : null;
        } catch (RedisException) {
            return null;
        }
    }

    /** @param array<int, array{clave: string, tipo: string, ttl: int, memoria_bytes: int|null}> $claves */
    private static function completarMemoria(Redis $redis, array &$claves): void
    {
        if ($claves === []) {
            return;
        }
        try {
            $pipe = $redis->pipeline();
            foreach ($claves as $item) {
                $pipe->rawcommand('MEMORY', 'USAGE', $item['clave']);
            }
            $memorias = $pipe->exec();
            foreach ($claves as $i => $item) {
                $claves[$i]['memoria_bytes'] = isset($memorias[$i]) && $memorias[$i] !== false
                    ? (int) $memorias[$i]
                    : null;
            }
        } catch (RedisException) {
            // MEMORY USAGE es opcional: sin él la vista muestra "—"
        }
    }
}
