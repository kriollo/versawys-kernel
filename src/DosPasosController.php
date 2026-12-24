<?php

declare(strict_types=1);

namespace versaWYS\kernel;

use app\models\Users;
use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;
use versaWYS\kernel\helpers\Functions;

/** El usuario en sesión activa o desactiva su verificación en dos pasos, y el administrador la quita a los suyos. */
final class DosPasosController extends versaController
{
    /** Minutos para terminar de activarla con el mismo QR */
    private const int VENCE_QR = 15;

    /** @return array<string, mixed> */
    public function estado(): array
    {
        return [
            'success' => 1,
            'data' => [
                'disponible' => DosPasos::ofrecida(),
                'activa' => DosPasos::activa($this->id_user),
                'restantes' => DosPasos::restantes($this->id_user),
            ],
        ];
    }

    /**
     * Pide la clave (una sesión ajena abierta no debe poder dejar fuera al dueño) y entrega el QR.
     *
     * @throws \Random\RandomException si el sistema no entrega azar
     *
     * @return array<string, mixed>
     */
    public function iniciar(Request $request): array
    {
        /**
         * @var Session $session
         * @var array{build?: array{name?: string}} $config
         */
        global $session, $config;
        if (!DosPasos::ofrecida()) {
            return self::error('La verificación en dos pasos no está disponible.', 403);
        }
        if (DosPasos::activa($this->id_user)) {
            return self::error('Ya la tienes activada.');
        }
        $error = $this->claveIncorrecta($request);
        if ($error !== null) {
            return $error;
        }

        $secreto = DosPasos::nuevoSecreto();
        $session->set('dos_pasos_nuevo', ['secreto' => $secreto, 'vence' => time() + (60 * self::VENCE_QR)]);
        // Las apps muestran este nombre, y algunas (Authy) buscan con él el logo: debe ser la marca tal como es pública
        $marca = trim(Functions::text($config['auth']['dos_pasos_nombre'] ?? ''));
        if ($marca === '') {
            $marca = Functions::text($config['build']['name'] ?? 'versaWYS');
        }
        $uri =
            'otpauth://totp/'
            . rawurlencode($marca . ':' . Functions::text($this->user['email'] ?? ''))
            . '?'
            . http_build_query(['secret' => $secreto, 'issuer' => $marca], '', '&', PHP_QUERY_RFC3986);
        $qr = new QRCode(['outputInterface' => QRMarkupSVG::class, 'outputBase64' => true]);

        return [
            'success' => 1,
            'data' => ['qr' => Functions::text($qr->render($uri)), 'secreto' => $secreto, 'nombre' => $marca],
        ];
    }

    /**
     * @throws \Random\RandomException si el sistema no entrega azar
     *
     * @return array<string, mixed>
     */
    public function activar(Request $request): array
    {
        /** @var Session $session */
        global $session;
        $nuevo = (array) $session->get('dos_pasos_nuevo');
        if ((int) Functions::text($nuevo['vence'] ?? 0) < time() || DosPasos::activa($this->id_user)) {
            return self::error('El código QR venció. Empieza de nuevo.');
        }
        $codigos = DosPasos::activar(
            $this->id_user,
            Functions::text($nuevo['secreto'] ?? ''),
            (string) preg_replace('/\D/', '', $request->string('codigo')),
        );
        if ($codigos === null) {
            return self::error('El código no es correcto. Revisa que la hora del teléfono esté en automático.');
        }
        $session->delete('dos_pasos_nuevo');
        Loggin::info('Verificación en dos pasos activada', 'security', ['usuario' => $this->id_user]);

        return ['success' => 1, 'data' => ['codigos' => $codigos]];
    }

    /**
     * Con la clave y un código: la sesión abierta no basta para quitarla.
     *
     * @return array<string, mixed>
     */
    public function desactivar(Request $request): array
    {
        $error = $this->claveIncorrecta($request);
        if ($error !== null) {
            return $error;
        }
        if (!DosPasos::verificar($this->id_user, $request->string('codigo'))) {
            return self::error('El código no es correcto o ya se usó. Prueba con el siguiente.');
        }
        DosPasos::quitar($this->id_user);
        Loggin::warning('Verificación en dos pasos desactivada por el usuario', 'security', [
            'usuario' => $this->id_user,
        ]);

        return ['success' => 1, 'message' => 'Verificación en dos pasos desactivada.'];
    }

    /**
     * Para quien perdió el teléfono y sus códigos de recuperación: solo a usuarios de la empresa en sesión, y a un
     * superadmin solo otro superadmin. La propia se desactiva en el perfil, con el código.
     *
     * @return array<string, mixed>
     */
    public function quitarUsuario(Request $request): array
    {
        $tokenid = $request->string('tokenid');
        $usuario = $tokenid === '' ? [] : (new Users())->findWithCompany($tokenid, 'versa_users.tokenid');
        $id = (int) Functions::text($usuario['id'] ?? 0);
        $puede =
            ($this->user['role'] ?? '') === 'superadmin'
            || ($usuario['role'] ?? 'superadmin') !== 'superadmin'
            && (int) Functions::text($usuario['id_empresa'] ?? 0) === (int) Functions::text(
                $this->empresaSelected['id'] ?? -1,
            );
        if ($id === 0 || $id === $this->id_user || !$puede) {
            return self::error('No tiene permisos para modificar este usuario', 403);
        }
        $quitada = DosPasos::quitar($id);
        if ($quitada) {
            Loggin::warning('Verificación en dos pasos quitada por un administrador', 'security', [
                'usuario' => $id,
                'por' => $this->id_user,
            ]);
        }

        return [
            'success' => 1,
            'message' => $quitada
                ? 'Verificación en dos pasos quitada. El usuario puede activarla de nuevo en su perfil.'
                : 'El usuario no tiene la verificación en dos pasos activada.',
        ];
    }

    /** @return array<string, mixed>|null */
    private function claveIncorrecta(Request $request): ?array
    {
        // El mismo contador del ingreso: aquí también se prueban claves y códigos
        if (SecurityUtils::checkRateLimit('dos-pasos:' . $this->id_user, 'login') !== true) {
            return self::error('Demasiados intentos. Espera unos minutos y vuelve a probar.', 429);
        }
        $hash = Functions::text((new Users())->findWithCompany($this->id_user)['password'] ?? '');

        return Functions::verifyHash($request->string('password'), $hash)
            ? null
            : self::error('La contraseña no es correcta.');
    }

    /** @return array<string, mixed> */
    private static function error(string $mensaje, int $codigo = 422): array
    {
        return ['success' => 0, 'message' => $mensaje, 'code' => $codigo];
    }
}
