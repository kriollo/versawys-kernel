<?php

/**
 * FILEPATH: /c:/Nextcloud/htdocs/versaWYS-PHP/app/kernel/session.php.
 *
 * This class represents a session in the application.
 * It provides methods for managing session data, generating and decoding JWT tokens,
 * and handling login attempts.
 */

declare(strict_types=1);

namespace versaWYS\kernel;

use Exception;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use InvalidArgumentException;
use RuntimeException;
use SensitiveParameter;
use versaWYS\kernel\helpers\Functions;

/**
 * Class Session.
 *
 * This class handles session management in the application.
 * It provides methods to start, regenerate, check, and destroy sessions.
 * It also provides methods to set, get, and delete session variables.
 * Additionally, it includes methods for managing login attempts and user sessions.
 */
class Session
{
    // ponytail: revocación en archivos, válida para un solo servidor; pasar a Redis si hay varios nodos
    private const string REVOKED_DIR = 'versaWYS/cache/jwt_revoked/';

    private static bool $validatedThisRequest = false;

    /**
     * Session constructor.
     *
     * @param int $lifetime The lifetime of the session cookie in seconds (default: 3600)
     */
    public function __construct(int $lifetime = 3600)
    {
        global $config, $debug;
        // Set the session cookie lifetime
        self::iniSet('session.cookie_lifetime', (string) $lifetime);

        // Set the session garbage collector lifetime
        self::iniSet('session.gc_maxlifetime', (string) $lifetime);

        // 🔒 AGREGAR flags de seguridad ANTES de session_start()
        self::iniSet('session.cookie_httponly', $config['session']['user_cookie']['http_only'] ? '1' : '0');
        self::iniSet('session.cookie_secure', $config['session']['user_cookie']['secure'] ? '1' : '0');
        self::iniSet('session.cookie_samesite', $config['session']['user_cookie']['same_site']);
        self::iniSet('session.use_strict_mode', $config['session']['user_cookie']['strict_mode'] ? '1' : '0');
        // El id de sesión solo por cookie, nunca en la URL, aunque el php.ini del servidor diga otra cosa
        self::iniSet('session.use_only_cookies', '1');
        self::iniSet('session.use_trans_sid', '0');

        // Los monitores consultan /up cada pocos segundos: sin sesión no se escribe un archivo ni se
        // envía una cookie por consulta
        if (self::isHealthCheck()) {
            return;
        }

        // Nombre propio de la cookie de sesion por app (aislamiento entre apps que
        // comparten host: sin esto todas usan PHPSESSID y comparten $_SESSION)
        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            session_name(self::sessionCookieName());
        }

        if (session_status() === PHP_SESSION_NONE) {
            if (!session_start()) {
                Loggin::error('Failed to start session', 'Session', error_get_last());

                // Handle error according to debug mode
                if ($debug) {
                    // In debug mode, use ErrorHandler to show detailed error
                    $errorHandler = new ErrorHandler();
                    $errorHandler->handleException(new RuntimeException('Failed to start session'));
                    Output::halt();
                }

                // Verifica si esta es una solicitud API utilizando nuestra detección mejorada
                $isApi = Request::isApiRequest();
                if ($isApi) {
                    Response::jsonError([
                        'message' => 'Error interno del servidor',
                        'code' => 500,
                    ], 500);
                    Output::halt();
                }

                // For non-API requests, we could continue without sessions
                // or show an error page depending on requirements
                Output::status(500);
                echo '<h1>Error del sistema</h1><p>Error de inicialización. Por favor, contacte al administrador.</p>';
                Output::halt();
            }

            if ((string) ($_SESSION['csrf_token'] ?? '') === '') {
                $this->setCSRFToken();
            }
        }
    }

    /**
     * Nombre de la cookie del JWT de sesión.
     *
     * Por defecto `tknHash` (compatibilidad), pero cada app debe declarar el
     * suyo (`session.user_cookie.token_name`) cuando varias apps comparten
     * host —en desarrollo `localhost` en distintos puertos, o subdominios del
     * mismo dominio base—: las cookies ignoran el puerto, así que un nombre
     * común hace que el login de una app pise (y al validarse con otra clave,
     * invalide) la sesión de la otra.
     */
    public static function tokenCookieName(): string
    {
        return self::validCookieName($GLOBALS['config']['session']['user_cookie']['token_name'] ?? null, 'tknHash');
    }

    /**
     * Nombre de la cookie de sesión PHP (`session_name()`).
     * Mismo motivo que tokenCookieName(): por defecto `PHPSESSID`; cada app
     * que comparte host con otras debe declarar el suyo
     * (`session.user_cookie.session_name`) para no compartir `$_SESSION`.
     */
    public static function sessionCookieName(): string
    {
        return self::validCookieName($GLOBALS['config']['session']['user_cookie']['session_name'] ?? null, 'PHPSESSID');
    }

    /** Solo nombres de cookie/sesión válidos (token RFC 6265); cualquier otra cosa cae al default. */
    private static function validCookieName(mixed $name, string $default): string
    {
        return is_string($name) && preg_match('/^[A-Za-z0-9_-]+$/', $name) === 1 ? $name : $default;
    }

    /**
     * Invalida un JWT antes de su expiración (logout). Guarda su `jti` hasta que expire por sí solo.
     */
    public function revokeToken(#[SensitiveParameter] ?string $jwt): void
    {
        try {
            $decoded = $this->decodeJWT((string) $jwt);
        } catch (RuntimeException) {
            return; // Un token inválido o ya expirado no necesita revocarse
        }

        if (
            !isset($decoded['jti'], $decoded['exp'])
            || preg_match('/^[a-f0-9]{32}$/', (string) $decoded['jti']) !== 1
        ) {
            return;
        }

        if (!is_dir(self::REVOKED_DIR)) {
            // @mago-expect lint:no-error-control-operator
            @mkdir(self::REVOKED_DIR, 0o2775, true);
        }

        // @mago-expect lint:no-error-control-operator
        if (@file_put_contents(self::REVOKED_DIR . $decoded['jti'], (string) $decoded['exp']) === false) {
            // El logout borra la cookie, pero el token seguiría valiendo hasta que expire si alguien lo copió
            Loggin::error('No se pudo revocar el JWT: ' . self::REVOKED_DIR . ' no es escribible.', 'security');
        }

        // Las revocaciones de tokens que ya expiraron dejan de ser necesarias
        $revoked = glob(self::REVOKED_DIR . '*');

        foreach ($revoked === false ? [] : $revoked as $file) {
            // @mago-expect lint:no-error-control-operator
            if ((int) @file_get_contents($file) >= time()) {
                continue;
            }

            // @mago-expect lint:no-error-control-operator
            @unlink($file);
        }
    }

    /**
     * Regenerates the session ID.
     */
    public function regenerate(): void
    {
        global $debug;
        if (session_status() === PHP_SESSION_ACTIVE) {
            self::regenerateId();
        } else {
            $error_message = 'Cannot regenerate session ID: No active session';
            Loggin::error($error_message, 'Session');

            // Handle error according to debug mode
            if ($debug) {
                // In debug mode, use ErrorHandler to show detailed error
                $errorHandler = new ErrorHandler();
                $errorHandler->handleException(new RuntimeException($error_message));
            }
        }
    }

    /**
     * Checks if a session exists.
     *
     * @return bool True if a session exists, false otherwise
     */
    public function checkExistSession(): bool
    {
        return session_status() === PHP_SESSION_ACTIVE;
    }

    /**
     * Sets a CSRF token in the session.
     */
    public function setCSRFToken(): void
    {
        $_SESSION['csrf_token'] = Functions::generateCSRFToken();
    }

    /**
     * Gets the CSRF token from the session.
     *
     * @return string The CSRF token
     */
    public function getCSRFToken(): string
    {
        return $_SESSION['csrf_token'];
    }

    /**
     * Sets a session variable.
     *
     * @param string $key The key of the session variable
     * @param mixed $value The value of the session variable
     */
    public function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    /**
     * Checks if a session variable exists.
     *
     * @param string $key The key of the session variable
     *
     * @return bool True if the session variable exists, false otherwise
     */
    public function has(string $key): bool
    {
        return isset($_SESSION[$key]);
    }

    /**
     * Gets the value of a session variable.
     *
     * @param string $key The key of the session variable
     * @param mixed|null $default The default value to return if the session variable does not exist (default: null)
     *
     * @return mixed The value of the session variable or the default value
     */
    public function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    /**
     * Obtiene todos los datos de la sesión.
     *
     * @return array los datos de la sesión
     */
    public function getAll(): array
    {
        return $_SESSION;
    }

    /**
     * Deletes a session variable.
     *
     * @param string $key The key of the session variable to delete
     */
    public function delete(string $key): void
    {
        if ($this->has($key)) {
            unset($_SESSION[$key]);
        }
    }

    /**
     * Clears all session variables.
     */
    public function clear(): void
    {
        session_unset();
    }

    /**
     * Gets the login attempts for a specific email address.
     *
     * @param string $email The email address
     *
     * @return array The login attempts for the email address
     */
    public function getAttempts(string $email): array
    {
        $attempts = $this->get('login_user_attempts');
        if ($attempts === null) {
            return [];
        }

        if (array_key_exists($email, $attempts)) {
            return $attempts[$email];
        }

        return [];
    }

    /**
     * Gets all login attempts.
     *
     * @return array All login attempts
     */
    public function getAllAttempts(): array
    {
        return $this->get('login_user_attempts');
    }

    /**
     * Sets the login attempts.
     *
     * @return array The login attempts
     */
    public function setAttempts(): array
    {
        if ($this->get('login_user_attempts') !== null) {
            return $this->get('login_user_attempts');
        }

        return [];
    }

    /**
     * Restores the login attempts for a specific email address.
     *
     * @param array $attempts The login attempts
     * @param string $email The email address
     */
    public function restoreAttempts(array $attempts, string $email): void
    {
        $attempts[$email]['attempts'] = 0;
        $attempts[$email]['time'] = null;

        $this->set('login_user_attempts', $attempts);
    }

    /**
     * Sets the login attempts for a specific email address.
     *
     * @param array $attempts The login attempts
     * @param string $email The email address
     *
     * @return array The updated login attempts
     */
    public function setAttemptsSession(array $attempts, string $email): array
    {
        if (!array_key_exists($email, $attempts)) {
            $attempts[$email] = [
                'attempts' => 1,
                'time' => null,
            ];
        } else {
            $attempts[$email]['attempts']++;
        }

        $this->set('login_user_attempts', $attempts);

        return $attempts;
    }

    /**
     * Checks if the maximum login attempts for a specific email address have been reached.
     *
     * @param array $attempts The login attempts
     * @param string $email The email address
     *
     * @return bool True if the maximum attempts have been reached, false otherwise
     */
    public function maximumAttempts(array $attempts, string $email): bool
    {
        global $config;
        if ($attempts[$email]['attempts'] >= $config['login_attempt']['max']) {
            $attempts[$email]['time'] ??= time() + $config['login_attempt']['time'];

            $this->set('login_user_attempts', $attempts);

            if (time() < $attempts[$email]['time']) {
                return false;
            }

            $this->restoreAttempts($attempts, $email);

            return true;
        }

        return true;
    }

    /**
     * Generates a JSON Web Token (JWT) for a user.
     *
     * @param array $user The user data
     * @param string $remember The remember option ('on' or 'off')
     *
     * @return string The generated JWT
     */
    public function generateJWT(array $user, string $remember): string
    {
        global $config;

        // Validación defensiva de estructura de usuario
        // Aceptamos alias comunes y normalizamos a id_user
        $userId = $user['id'] ?? $user['id_user'] ?? $user['user_id'] ?? null;
        // Intentar castear si viene string numérica
        if (!is_int($userId) && (is_string($userId) && ctype_digit($userId))) {
            $userId = (int) $userId;
        }

        if ($userId === null || $userId <= 0) {
            // Log seguro sin exponer datos sensibles completos
            $excerpt = array_intersect_key($user, array_flip(['email', 'username', 'id', 'id_user', 'user_id']));
            Loggin::error('Usuario sin identificador válido. Datos parciales', 'Session', $excerpt);

            // En lugar de generar un token inválido, lanzamos excepción controlada
            throw new InvalidArgumentException('No se puede generar JWT: ID de usuario ausente o inválido');
        }

        $empresaId = $user['empresa_id'] ?? $user['id_empresa'] ?? $user['company_id'] ?? null;
        if (!is_int($empresaId) && (is_string((string) $empresaId) && ctype_digit((string) $empresaId))) {
            $empresaId = (int) $empresaId;
        }

        if ($empresaId === null || $empresaId <= 0) {
            $excerpt = array_intersect_key($user, array_flip([
                'email',
                'username',
                'id',
                'id_user',
                'user_id',
                'empresa_id',
                'id_empresa',
            ]));
            Loggin::error('Usuario sin empresa_id válido para JWT. Datos parciales', 'Session', $excerpt);

            throw new InvalidArgumentException('No se puede generar JWT: empresa_id ausente o inválido');
        }

        $lifetime = $remember === 'off'
            ? $config['session']['user_cookie']['lifetime']
            : $config['session']['user_cookie']['lifetime_remember'];

        $payload = [
            'iat' => time(),
            'nbf' => time(),
            'exp' => time() + $lifetime,
            'jti' => bin2hex(random_bytes(16)),
            'id_user' => $userId,
            'empresa_id' => $empresaId,
        ];

        return JWT::encode($payload, $config['session']['key'], 'HS256');
    }

    /**
     * Decodes a JSON Web Token (JWT).
     *
     * @param string $jwt The JWT to decode
     *
     * @return array The decoded JWT
     */
    public function decodeJWT(string $jwt): array
    {
        global $config;

        // Un token inválido o expirado es una condición normal: quien llama decide la respuesta
        try {
            $decoded = JWT::decode($jwt, new Key($config['session']['key'], 'HS256'));
        } catch (Exception $exception) {
            throw new RuntimeException('Token inválido: ' . $exception->getMessage(), 401, $exception);
        }

        // transformar objeto a array
        $decoded = json_decode(json_encode($decoded), true);

        return (array) $decoded;
    }

    /**
     * Sets the user session.
     *
     * @param array $user The user data
     * @param string $remember The remember option ('on' or 'off')
     */
    public function setUserSession(array $user, string $remember): void
    {
        global $config, $cookie;

        try {
            $jwt = $this->generateJWT($user, $remember);
        } catch (InvalidArgumentException $invalidArgumentException) {
            Loggin::error(
                '[Session::setUserSession] Error generando JWT: ' . $invalidArgumentException->getMessage(),
                'Session',
            );
            // Respuesta limpia según contexto (API / no API)
            $isApi = Request::isApiRequest();
            if ($isApi) {
                Response::jsonError(['message' => 'Error de autenticación', 'code' => 401], 401);
            }

            return; // No establecer sesión si el JWT es inválido
        }

        $lifetime =
            time()
            + (
                $remember === 'off'
                    ? $config['session']['user_cookie']['lifetime']
                    : $config['session']['user_cookie']['lifetime_remember']
            );
        if ($config['session']['user_cookie']['enable']) {
            $cookie->set(
                self::tokenCookieName(),
                $jwt,
                $lifetime,
                $config['session']['user_cookie']['domain'],
                $config['session']['user_cookie']['secure'],
                $config['session']['user_cookie']['http_only'],
            );
        }

        // Tras autenticar: id de sesión y token CSRF nuevos, para que nada fijado antes del login sirva después
        if (session_status() === PHP_SESSION_ACTIVE) {
            self::regenerateId();
        }

        $this->setCSRFToken();
    }

    /**
     * Refreshes the user session by generating a new JWT and setting it in the cookie.
     * Versión mejorada con mejor manejo de errores y logging.
     *
     * @param array $user the user data
     *
     * @return string the new JWT
     */
    public function refreshUserSession(array $user): string
    {
        global $config, $cookie, $debug;

        try {
            $userId = $user['id_user'] ?? $user['id'] ?? null;

            if (!is_int($userId) && is_string($userId) && ctype_digit($userId)) {
                $userId = (int) $userId;
            }

            if (!is_int($userId) || $userId <= 0) {
                $sessionUserId = $this->get('id_user');
                if (
                    !is_int($sessionUserId)
                    && is_string((string) $sessionUserId)
                    && ctype_digit((string) $sessionUserId)
                ) {
                    $sessionUserId = (int) $sessionUserId;
                }

                if (is_int($sessionUserId) && $sessionUserId > 0) {
                    $userId = $sessionUserId;
                }
            }

            $empresaId = $user['empresa_id'] ?? $user['id_empresa'] ?? null;
            if (!is_int($empresaId) && is_string((string) $empresaId) && ctype_digit((string) $empresaId)) {
                $empresaId = (int) $empresaId;
            }

            if (!is_int($empresaId) || $empresaId <= 0) {
                $sessionEmpresaId = $this->get('empresa_id');
                if (
                    !is_int($sessionEmpresaId)
                    && is_string((string) $sessionEmpresaId)
                    && ctype_digit((string) $sessionEmpresaId)
                ) {
                    $sessionEmpresaId = (int) $sessionEmpresaId;
                }

                if (is_int($sessionEmpresaId) && $sessionEmpresaId > 0) {
                    $empresaId = $sessionEmpresaId;
                }
            }

            if (!is_int($userId) || $userId <= 0 || !is_int($empresaId) || $empresaId <= 0) {
                $currentToken = $cookie->get(self::tokenCookieName());
                // @mago-expect lint:no-insecure-comparison (compara contra literales, no contra un secreto)
                if (is_string($currentToken) && $currentToken !== '' && $currentToken !== 'undefined') {
                    try {
                        $decodedToken = $this->decodeJWT($currentToken);
                        $tokenUserId = $decodedToken['id_user'] ?? null;
                        $tokenEmpresaId = $decodedToken['empresa_id'] ?? null;
                        if (
                            !is_int($tokenUserId)
                            && is_string((string) $tokenUserId)
                            && ctype_digit((string) $tokenUserId)
                        ) {
                            $tokenUserId = (int) $tokenUserId;
                        }

                        if (
                            !is_int($tokenEmpresaId)
                            && is_string((string) $tokenEmpresaId)
                            && ctype_digit((string) $tokenEmpresaId)
                        ) {
                            $tokenEmpresaId = (int) $tokenEmpresaId;
                        }

                        if (is_int($tokenUserId) && $tokenUserId > 0) {
                            $userId = $tokenUserId;
                            $this->set('id_user', $tokenUserId);
                        }

                        if (is_int($tokenEmpresaId) && $tokenEmpresaId > 0) {
                            $empresaId = $tokenEmpresaId;
                            $this->set('empresa_id', $tokenEmpresaId);
                        }
                    } catch (Exception $exception) {
                        if ($debug) {
                            Loggin::error(
                                '[Session::refreshUserSession] No se pudo recuperar id_user desde JWT: '
                                    . $exception->getMessage(),
                                'Session',
                            );
                        }
                    }
                }
            }

            // Validar que tenemos datos mínimos del usuario
            if (!is_int($userId) || $userId <= 0 || !is_int($empresaId) || $empresaId <= 0) {
                Loggin::error('Datos de usuario inválidos para refresh', 'Session', [
                    'user_data' => $user,
                    'session_id_user' => $this->get('id_user'),
                    'session_empresa_id' => $this->get('empresa_id'),
                ]);

                return '';
            }

            $user = [
                'id_user' => $userId,
                'empresa_id' => $empresaId,
            ];

            // Para session refresh, mantener el tipo de sesión actual (con o sin "remember me")
            // Verificar si la sesión actual tenía "remember me" activado
            $currentToken = $cookie->get(self::tokenCookieName());
            $isRememberSession = false;

            if ($currentToken) {
                try {
                    $currentDecoded = $this->decodeJWT($currentToken);
                    $currentLifetime = $currentDecoded['exp'] - $currentDecoded['iat'];
                    $standardLifetime = $config['session']['user_cookie']['lifetime'];

                    // Si el lifetime actual es mayor al estándar, probablemente es "remember me"
                    $isRememberSession = $currentLifetime > ($standardLifetime * 1.5);
                } catch (Exception $e) {
                    Loggin::error(
                        '[Session::refreshUserSession] Error verificando sesión actual: ' . $e->getMessage(),
                        'Session',
                    );
                }
            }

            // Generar nuevo token manteniendo el tipo de sesión
            $rememberFlag = $isRememberSession ? 'on' : 'off';
            $jwt = $this->generateJWT($user, $rememberFlag);

            if ($jwt === '' || $jwt === '0') {
                Loggin::error('[Session::refreshUserSession] No se pudo generar nuevo JWT', 'Session');

                return '';
            }

            // Calcular nueva fecha de expiración
            $lifetime = $isRememberSession
                ? $config['session']['user_cookie']['lifetime_remember']
                : $config['session']['user_cookie']['lifetime'];

            $expirationTime = time() + $lifetime;

            // Establecer nueva cookie
            if ($config['session']['user_cookie']['enable']) {
                $cookie->set(
                    self::tokenCookieName(),
                    $jwt,
                    $expirationTime,
                    $config['session']['user_cookie']['domain'],
                    $config['session']['user_cookie']['secure'],
                    $config['session']['user_cookie']['http_only'],
                );

                if ($debug) {
                    $userId = $user['id'] ?? $user['id_user'] ?? 'unknown';
                    Loggin::debug('Sesión renovada para usuario', 'Session', [
                        'userId' => $userId,
                        'empresaId' => $empresaId,
                        'remember' => $isRememberSession,
                        'lifetime' => $lifetime,
                    ]);
                }
            }

            return $jwt;
        } catch (InvalidArgumentException $invalidArgumentException) {
            Loggin::error(
                '[Session::refreshUserSession] Error generando JWT: ' . $invalidArgumentException->getMessage(),
                'Session',
            );

            // Manejar respuesta según contexto
            $isApi = Request::isApiRequest();
            if ($isApi) {
                Response::jsonError(['message' => 'Error de autenticación', 'code' => 401], 401);
            }

            return '';
        } catch (Exception $e) {
            Loggin::error('[Session::refreshUserSession] Error inesperado: ' . $e->getMessage(), 'Session');

            return '';
        }
    }

    /**
     * Checks if a user session exists and is valid.
     * Versión mejorada con mejor sincronización entre sesión PHP y JWT.
     *
     * @return bool True if a user session exists and is valid, false otherwise
     */
    public function checkUserSession(): bool
    {
        global $config, $cookie, $debug;

        try {
            // 1. Verificar que las cookies están habilitadas
            if (!$config['session']['user_cookie']['enable']) {
                if ($debug) {
                    Loggin::debug('[Session::checkUserSession] Cookies de sesión deshabilitadas', 'Session');
                }

                return false;
            }

            // 2. Verificar que existe el token JWT en las cookies
            if (!$cookie->has(self::tokenCookieName())) {
                if ($debug) {
                    Loggin::debug('[Session::checkUserSession] Token JWT no encontrado en cookies', 'Session');
                }

                return false;
            }

            // 3. Obtener y validar el token JWT
            $jwt = $cookie->get(self::tokenCookieName());
            if (!is_string($jwt) || $jwt === '' || $jwt === 'undefined' || $jwt === 'null') {
                if ($debug) {
                    Loggin::debug('[Session::checkUserSession] Token JWT vacío o inválido: ' . $jwt, 'Session');
                }

                return false;
            }

            // 4. Decodificar el token JWT
            try {
                $decoded = $this->decodeJWT($jwt);
            } catch (Exception $e) {
                Loggin::error('[Session::checkUserSession] Error decodificando JWT: ' . $e->getMessage(), 'Session');

                return false;
            }

            // El token fue revocado al cerrar sesión
            if (isset($decoded['jti']) && is_file(self::REVOKED_DIR . $decoded['jti'])) {
                return false;
            }

            // 5. Validar la estructura del token
            if (!isset($decoded['id_user']) || !isset($decoded['exp']) || !isset($decoded['empresa_id'])) {
                Loggin::error('[Session::checkUserSession] Token JWT con estructura inválida', 'Session');

                return false;
            }

            // 6. Verificar que el token no ha expirado
            $currentTime = time();
            if ($decoded['exp'] <= $currentTime) {
                Loggin::error('[Session::checkUserSession] Token JWT expirado. Exp: ', 'Session', [
                    'token_data' => $decoded,
                    'current_time' => $currentTime,
                ]);

                return false;
            }

            // 7. Verificar integridad del ID de usuario
            $tokenUserId = $decoded['id_user'];
            if (!is_numeric($tokenUserId) || (int) $tokenUserId <= 0) {
                if ($debug) {
                    Loggin::debug(
                        '[Session::checkUserSession] ID de usuario inválido en token: ' . $tokenUserId,
                        'Session',
                    );
                }

                return false;
            }

            $tokenEmpresaId = $decoded['empresa_id'];
            if (!is_numeric((string) $tokenEmpresaId) || (int) $tokenEmpresaId <= 0) {
                if ($debug) {
                    Loggin::debug(
                        '[Session::checkUserSession] empresa_id inválido en token: ' . (string) $tokenEmpresaId,
                        'Session',
                    );
                }

                return false;
            }

            // 8. Sincronizar sesión PHP con datos del JWT
            // Cuando PHP GC destruye la sesión pero el JWT sigue vigente,
            // debemos restaurar la sesión PHP completamente desde el JWT.
            $sessionNeedsSync = false;

            if (!$this->checkExistSession()) {
                // No hay sesión PHP activa, crearla
                $this->regenerate();
                $sessionNeedsSync = true;
                if ($debug) {
                    Loggin::debug('[Session::checkUserSession] Sesión PHP regenerada desde JWT', 'Session');
                }
            }

            // 9. Verificar y sincronizar ID de usuario en sesión PHP
            $sessionUserId = $this->get('id_user');
            if ($sessionUserId === null || (string) $sessionUserId !== (string) $tokenUserId) {
                // Sincronizar datos de sesión PHP con JWT
                $this->set('id_user', $tokenUserId);
                $sessionNeedsSync = true;
                if ($debug) {
                    Loggin::debug(
                        '[Session::checkUserSession] ID de usuario sincronizado. Session: '
                        . $sessionUserId
                        . ' -> JWT: '
                        . $tokenUserId,
                        'Session',
                    );
                }
            }

            $sessionEmpresaId = $this->get('empresa_id');
            if ($sessionEmpresaId === null || (string) $sessionEmpresaId !== (string) $tokenEmpresaId) {
                $this->set('empresa_id', (int) $tokenEmpresaId);
                $sessionNeedsSync = true;
                if ($debug) {
                    Loggin::debug(
                        '[Session::checkUserSession] empresa_id sincronizado. Session: '
                        . (string) $sessionEmpresaId
                        . ' -> JWT: '
                        . (string) $tokenEmpresaId,
                        'Session',
                    );
                }
            }

            // 10. Si la sesión PHP fue restaurada, renovar también el token JWT
            // para extender su vida útil y mantener ambos sincronizados.
            if ($sessionNeedsSync) {
                $this->touchSessionActivity();
            }

            if ($debug) {
                Loggin::debug('[Session::checkUserSession] Sesión válida para usuario: ' . $tokenUserId, 'Session');
            }

            return true;
        } catch (Exception $exception) {
            Loggin::error('[Session::checkUserSession] Error inesperado: ' . $exception->getMessage(), 'Session');

            return false;
        }
    }

    /**
     * Versión optimizada de checkUserSession que usa caché en sesión para evitar
     * decodificar el JWT en cada petición dentro de la misma request.
     * Reduce el overhead criptográfico manteniendo la seguridad.
     *
     * @param bool $forceValidation Forzar validación completa (útil para heartbeat)
     */
    public function checkUserSessionCached(bool $forceValidation = false): bool
    {
        // Caché solo dentro de la petición actual: entre peticiones siempre se revalida el JWT
        if (!$forceValidation && self::$validatedThisRequest) {
            return true;
        }

        $result = $this->checkUserSession();
        self::$validatedThisRequest = $result;

        return $result;
    }

    /**
     * Marca actividad de sesión y actualiza el timestamp de último acceso.
     * Cuando la sesión PHP es restaurada desde JWT, mantiene la sesión viva.
     */
    public function touchSessionActivity(): void
    {
        $this->set('_last_activity', time());

        // Regenerar CSRF token si no existe (sesión fue restaurada)
        if ((string) ($_SESSION['csrf_token'] ?? '') === '') {
            $this->setCSRFToken();
        }
    }

    /**
     * Destroys the session.
     */
    public function destroy(): void
    {
        session_unset();
        session_destroy();
    }

    /** @internal Testing\TestClient lo llama entre peticiones: este estado vale para una sola petición. */
    public static function resetRequestState(): void
    {
        self::$validatedThisRequest = false;
    }

    /** GET o HEAD a /up, con la misma normalización de URL que usa Router */
    private static function isHealthCheck(): bool
    {
        return (
            in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true)
            && Router::normalize_url($_SERVER['REQUEST_URI'] ?? '/') === '/up'
        );
    }

    /** Solo si cambia: PHP rechaza tocar la configuración de sesión con salida previa, aunque sea el mismo valor. */
    private static function iniSet(string $key, string $value): void
    {
        if (ini_get($key) === $value) {
            return;
        }

        ini_set($key, $value);
    }

    /**
     * Id de sesión nuevo, borrando la sesión anterior. Con salida previa (solo en pruebas por consola) PHP no
     * permite session_regenerate_id(): se hace lo mismo a mano, con los mismos datos y un id nuevo.
     */
    private static function regenerateId(): void
    {
        if (!headers_sent()) {
            session_regenerate_id(true);

            return;
        }

        $data = $_SESSION;
        session_destroy();
        session_id((string) session_create_id());
        session_start();
        $_SESSION = $data;
    }
}
