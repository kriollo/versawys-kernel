<?php

declare(strict_types=1);

namespace versaWYS\kernel;

use RuntimeException;
use SensitiveParameter;
use VersaORM\Schema\Blueprint;
use VersaORM\VersaORM;
use versaWYS\kernel\helpers\Functions;

/**
 * Verificación en dos pasos con una app de códigos (TOTP, RFC 6238: 6 dígitos cada 30 segundos, SHA-1). El proyecto la
 * ofrece con `auth.dos_pasos: true` y cada usuario la activa, si quiere, en su perfil. Cada código sirve una vez; los de
 * recuperación, para cuando pierde el teléfono.
 *
 * En el proyecto (ver UPGRADE.md): la migración llama a `createTable`, un archivo de rutas llama a `rutas` y el login usa
 * el trait `IngresoDosPasos`.
 */
final class DosPasos
{
    private const string BASE32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    private const int CODIGOS_RECUPERACION = 8;

    public const string TABLE = 'usuarios_dos_pasos';

    /** La migración del proyecto la llama en up(). */
    public static function createTable(VersaORM $orm): void
    {
        $orm->schemaBuilder()->create(
            self::TABLE,
            static function (Blueprint $table): void {
                $table->id();
                $table->integer('id_usuario')->unique();
                $table->text('secreto'); // cifrado con Crypt
                $table->bigInteger('ultimo_paso')->default(0); // un código usado no sirve otra vez
                $table->text('codigos'); // JSON: huellas de los códigos de recuperación sin usar
                $table->dateTime('created_at');
            },
            true,
        );
    }

    /**
     * Las rutas del ingreso y del perfil. `$login` es el controlador del panel que usa IngresoDosPasos.
     *
     * @param class-string $login
     */
    public static function rutas(string $login): void
    {
        Router::post('/admin/login/codigo', [$login, 'codigoDosPasos']);
        Router::group(
            '/admin/dos-pasos/api',
            static function (): void {
                Router::get('', [DosPasosController::class, 'estado']);
                Router::post('/iniciar', [DosPasosController::class, 'iniciar']);
                Router::post('/activar', [DosPasosController::class, 'activar']);
                Router::post('/desactivar', [DosPasosController::class, 'desactivar']);
                Router::post('/quitar-usuario', [DosPasosController::class, 'quitarUsuario'])->middleware([
                    [GlobalMiddleware::class, 'onlyAdmin'],
                ]);
            },
            [[GlobalMiddleware::class, 'checkSession']],
        );
    }

    /**
     * ¿El proyecto permite activarla? Apagarla no debilita a quien ya la tiene: su ingreso sigue pidiendo el código
     * hasta que la desactive.
     */
    public static function ofrecida(): bool
    {
        global $config;

        return (bool) ($config['auth']['dos_pasos'] ?? false);
    }

    public static function activa(int $idUsuario): bool
    {
        return self::fila($idUsuario) !== null;
    }

    /**
     * 160 bits en base32, como lo piden las apps.
     *
     * @throws \Random\RandomException si el sistema no entrega azar
     */
    public static function nuevoSecreto(): string
    {
        return self::azar(32);
    }

    /** Código de 6 dígitos de un paso de 30 segundos. */
    public static function codigo(#[SensitiveParameter] string $secreto, int $paso): string
    {
        $bits = '';
        foreach (str_split($secreto) as $letra) {
            $bits .= str_pad(decbin((int) strpos(self::BASE32, $letra)), 5, '0', STR_PAD_LEFT);
        }
        $clave = '';
        foreach (array_filter(str_split($bits, 8), static fn(string $b): bool => strlen($b) === 8) as $byte) {
            $clave .= chr((int) bindec($byte));
        }
        $hash = hash_hmac('sha1', pack('J', $paso), $clave, true);
        $desde = ord($hash[19]) & 0x0F;
        $numero = (int) hexdec(bin2hex(substr($hash, $desde, 4))) & 0x7FFF_FFFF;

        return str_pad((string) ($numero % 1_000_000), 6, '0', STR_PAD_LEFT);
    }

    /**
     * Activa si el código demuestra que la app quedó bien configurada.
     *
     * @return list<string>|null los códigos de recuperación (solo se ven esta vez); null si el código no calza
     *
     * @throws \Random\RandomException si el sistema no entrega azar
     */
    public static function activar(
        int $idUsuario,
        #[SensitiveParameter]
        string $secreto,
        #[SensitiveParameter]
        string $codigo,
    ): ?array {
        $paso = self::pasoDe($secreto, $codigo);
        if ($paso === null) {
            return null;
        }
        $codigos = [];
        for ($i = 0; $i < self::CODIGOS_RECUPERACION; ++$i) {
            $codigos[] = self::azar(5) . '-' . self::azar(5);
        }
        self::orm()
            ->table(self::TABLE)
            ->insert([
                'id_usuario' => $idUsuario,
                'secreto' => Crypt::encrypt($secreto),
                'ultimo_paso' => $paso,
                'codigos' => (string) json_encode(array_map(self::huella(...), $codigos)),
                'created_at' => date('Y-m-d H:i:s'),
            ]);

        return $codigos;
    }

    /** Valida un código de la app o uno de recuperación, y lo gasta: el mismo no sirve dos veces. */
    public static function verificar(int $idUsuario, #[SensitiveParameter] string $codigo): bool
    {
        $fila = self::fila($idUsuario);
        if ($fila === null) {
            return false;
        }
        $codigo = strtoupper((string) preg_replace('/[^a-z0-9]/i', '', $codigo));
        $tabla = static fn() => self::orm()->table(self::TABLE)->where('id_usuario', '=', $idUsuario);

        if (strlen($codigo) === 6) {
            $paso = self::pasoDe(Functions::text(Crypt::decrypt(Functions::text($fila['secreto']))), $codigo);

            // La condición va en el UPDATE: dos peticiones a la vez con el mismo código no entran las dos
            return $paso !== null && $tabla()->where('ultimo_paso', '<', $paso)->update(['ultimo_paso' => $paso]) === 1;
        }

        $antes = Functions::text($fila['codigos']);
        $huellas = array_map(Functions::text(...), (array) json_decode($antes, true));
        $quedan = array_values(array_diff($huellas, [self::huella($codigo)]));

        return (
            count($quedan) < count($huellas)
            && $tabla()->where('codigos', '=', $antes)->update(['codigos' => (string) json_encode($quedan)]) === 1
        );
    }

    /** Códigos de recuperación que le quedan. */
    public static function restantes(int $idUsuario): int
    {
        return count((array) json_decode(Functions::text(self::fila($idUsuario)['codigos'] ?? '[]'), true));
    }

    public static function quitar(int $idUsuario): bool
    {
        $activa = self::activa($idUsuario);
        self::orm()->table(self::TABLE)->where('id_usuario', '=', $idUsuario)->delete();

        return $activa;
    }

    /** @return array<string, mixed>|null */
    private static function fila(int $idUsuario): ?array
    {
        $fila = self::orm()->table(self::TABLE)->where('id_usuario', '=', $idUsuario)->limit(1)->getAll()[0] ?? null;

        return is_array($fila) ? $fila : null;
    }

    private static function orm(): VersaORM
    {
        global $versaOrm;

        return $versaOrm instanceof VersaORM
            ? $versaOrm
            : throw new RuntimeException(
                'La verificación en dos pasos necesita la base de datos y VersaORM no está inicializado.',
            );
    }

    /** El paso al que corresponde el código, con uno de holgura por lado para relojes corridos. */
    private static function pasoDe(#[SensitiveParameter] string $secreto, #[SensitiveParameter] string $codigo): ?int
    {
        $ahora = (int) (time() / 30);
        foreach ([$ahora, $ahora - 1, $ahora + 1] as $paso) {
            if (hash_equals(self::codigo($secreto, $paso), $codigo)) {
                return $paso;
            }
        }

        return null;
    }

    /** Con la clave del servidor: una copia de la base no basta para adivinarlos. */
    private static function huella(#[SensitiveParameter] string $codigo): string
    {
        return hash_hmac('sha256', str_replace('-', '', $codigo), Crypt::key('dos_pasos'));
    }

    /** @throws \Random\RandomException si el sistema no entrega azar */
    private static function azar(int $largo): string
    {
        $texto = '';
        foreach (str_split(random_bytes(max(1, $largo))) as $byte) {
            $texto .= self::BASE32[ord($byte) & 31];
        }

        return $texto;
    }
}
