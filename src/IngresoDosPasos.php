<?php

declare(strict_types=1);

namespace versaWYS\kernel;

use app\models\Users;
use InvalidArgumentException;
use versaWYS\kernel\helpers\Functions;

/**
 * Ingreso con verificación en dos pasos, para el controlador del login. Todo lugar que abra sesión después de comprobar
 * la identidad (clave, elegir empresa, otro proveedor) llama a `continuarIngreso`, nunca a `abrirSesion`.
 */
trait IngresoDosPasos // @phpstan-ignore trait.unused (lo usa el controlador del proyecto)
{
    /** Abre la sesión del panel (Session::setUserSession y lo propio del proyecto) y responde el JSON del ingreso. */
    abstract protected function abrirSesion(array $user, string $remember): void;

    /** Con la clave ya comprobada: abre la sesión, o pide el código a quien activó la verificación. */
    protected function continuarIngreso(array $user, string $remember): void
    {
        /** @var Session $session */
        global $session;
        if (!DosPasos::activa((int) Functions::text($user['id']))) {
            $session->delete('dos_pasos'); // el ingreso a medias de otra cuenta en este navegador
            $this->abrirSesion($user, $remember);

            return;
        }

        $session->set('dos_pasos', [
            'id' => $user['id'],
            'remember' => $remember,
            'vence' => time() + 300, // cinco minutos para escribirlo
        ]);
        Response::json([
            'success' => 1,
            'data' => ['dos_pasos' => true],
            'message' => 'Escribe el código de tu app de verificación.',
        ], 200);
    }

    /** Segundo paso del ingreso: el código de la app o uno de recuperación. */
    public function codigoDosPasos(): void
    {
        /**
         * @var Session $session
         * @var Request $request
         */
        global $session, $request;
        $pendiente = (array) $session->get('dos_pasos');

        try {
            if ((int) Functions::text($pendiente['vence'] ?? 0) < time()) {
                $session->delete('dos_pasos');
                throw new InvalidArgumentException('Pasó mucho tiempo. Vuelve a escribir tu correo y contraseña.', 422);
            }
            // Se vuelve a leer: la cuenta pudo cambiar desde el primer paso
            $user = (new Users())->findWithCompany((int) Functions::text($pendiente['id'] ?? 0));
            $motivo = $user === [] ? 'cuenta_desactivada' : GlobalMiddleware::blockedReason($user);
            if ($motivo !== null) {
                throw new InvalidArgumentException(
                    $motivo === 'empresa_suspendida'
                        ? 'La empresa está suspendida. Contacta al administrador.'
                        : 'Tu cuenta está desactivada. Contacta al administrador.',
                    403,
                );
            }

            // Por usuario y no por IP ni sesión: son 6 dígitos y quien llega aquí ya sabe la clave
            $id = (int) Functions::text($user['id']);
            if (SecurityUtils::checkRateLimit('dos-pasos:' . $id, 'login') !== true) {
                throw new InvalidArgumentException('Demasiados intentos. Espera unos minutos y vuelve a probar.', 429);
            }
            if (!DosPasos::verificar($id, $request->string('codigo'))) {
                throw new InvalidArgumentException(
                    'El código no es correcto o ya se usó. Prueba con el siguiente.',
                    422,
                );
            }

            $session->delete('dos_pasos');
            $this->abrirSesion($user, Functions::text($pendiente['remember'] ?? 'off'));
        } catch (InvalidArgumentException $e) {
            Response::json([
                'success' => 0,
                'message' => $e->getMessage(),
                'data' => ['reiniciar' => !$session->has('dos_pasos')],
                'errors' => [],
            ], $e->getCode());
        }
    }
}
