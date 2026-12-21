<?php

declare(strict_types=1);

namespace versaWYS\kernel;

use Twig\Environment;

class GlobalControllers
{
    public array $empresaSelected = [
        'id' => 0,
        'token_empresa' => '',
    ];

    /**
     * @var array
     *            This variable stores user information
     */
    protected array $user = [
        'name' => 'Guest',
        'email' => 'guest@localhost',
        'avatar' => 'default.png',
        'role' => 'guest',
        'empresa' => 'VersaWYS',
    ];

    protected array|int|null $menu_user = [];

    /**
     * @var int
     *          This variable stores user id
     */
    protected int $id_user = 0;

    protected array $empresas = [];

    protected $expiratePass = null;

    public function __construct(
        /**
         * Obtiene el objeto del template.
         */
        protected Environment $template,
        $session,
    ) {
        global $request, $cookie, $config;

        $userData = GlobalMiddleware::getLoadedUserData();
        if ($userData !== null) {
            $this->user = $userData['user'];
            unset($this->user['password'], $this->user['restore_token']);
            $this->menu_user = $userData['menu_user'];
            $this->empresas = $userData['empresas'];
            $this->empresaSelected = $userData['empresaSelected'] ?? [];
            $this->id_user = (int) $userData['id_user'];
            $this->expiratePass = $userData['password_expired'];
        }

        // El resto de la lógica para pasar las variables a Twig permanece igual.
        $cookie->set(
            'expiratePass',
            $this->expiratePass ? 'true' : 'false',
            0,
            $config['session']['user_cookie']['domain'],
            $config['session']['user_cookie']['secure'],
            $config['session']['user_cookie']['http_only'],
        );

        $hasActiveSession = $session->get('id_user') !== null;

        $this->template->addGlobal('expiratePass', $this->expiratePass);
        $this->template->addGlobal('current_user', $this->user);
        $this->template->addGlobal('menu_user', $this->menu_user);
        $this->template->addGlobal('url_actual', $request->getUrl());
        $this->template->addGlobal('empresaSelected', $this->empresaSelected);
        $this->template->addGlobal('empresas', $this->empresas);
        $this->template->addGlobal('hasActiveSession', $hasActiveSession);
        $this->template->addGlobal('ws_url', $config['websocket_service']['ws_url'] ?? '');
        $this->template->addGlobal('config', $config);
        // Quien entró con la clave de app:down ve el sitio normal: el layout le avisa que está cerrado
        $this->template->addGlobal('maintenance', Maintenance::status() !== null);
    }

    /**
     * Parámetros de paginación, búsqueda y orden de un listado.
     *
     * Nada de lo que envía el cliente llega como SQL: `filter` devuelve un fragmento con
     * marcadores `?` y sus valores van en `bindings`, para usarse como whereRaw($filter, $bindings).
     *
     * @param list<string> $filedsToFilters columnas sobre las que busca el texto libre (`filter`)
     * @param array<int|string, string|array{column: string, type?: 'bool'|'int'|'float'|'string'}> $allowedFilters
     *        columnas que el cliente puede filtrar con `externalFilters` (`col=valor AND col2>valor2`).
     *        Acepta `'col'`, `'nombreCliente' => 'tabla.col'` o `'nombreCliente' => ['column' => 'tabla.col', 'type' => 'bool']`.
     *        Con `type`, el valor se convierte y uno inválido se descarta antes de llegar al motor.
     * @param list<string> $allowedOrder columnas por las que el cliente puede ordenar. Vacío mantiene el
     *        comportamiento anterior: cualquier identificador salvo los de nombre sensible.
     *
     * @return array{page: int, per_page: int, filtro: string, order: string, externalFilters: string, limit: string, filter: string, bindings: list<mixed>, allParams: array<array-key, mixed>, offset: int, limitNumber: int}
     */
    public function getParamsPaginate(
        Request $http,
        array $filedsToFilters,
        bool $inmediateExternalFilter = true,
        string $orderDefault = 'id,asc',
        array $allowedFilters = [],
        array $allowedOrder = [],
    ): array {
        // ponytail: tope fijo de filas por página; exportaciones mayores necesitan un endpoint por streaming
        // Solo valores escalares: page[]=1 o un filtro como arreglo (JSON) no son un número ni un texto
        $scalar = static function (string $name, string $default) use ($http): string {
            $value = $http->get($name, $default);

            return is_scalar($value) ? (string) $value : $default;
        };
        $per_page = min(max((int) $scalar('per_page', '15'), 1), 5000);
        $page = max((int) $scalar('page', '1'), 1);
        $offset = ($page - 1) * $per_page;

        $fitro = trim($scalar('filter', ''));
        $externalFilters = $scalar('externalFilters', '');

        $conditions = [];
        $bindings = [];

        if ($inmediateExternalFilter) {
            [$conditions, $bindings] = self::parseExternalFilters($externalFilters, $allowedFilters);
        }

        if ($fitro !== '' && $filedsToFilters !== []) {
            $likes = [];
            foreach ($filedsToFilters as $field) {
                // Sin distinguir mayúsculas y válido para columnas no textuales, igual en MySQL y PostgreSQL.
                // ESCAPE '!': el texto buscado va literal; sin esto, % y _ del cliente actúan de comodines
                $likes[] = 'LOWER(CONCAT(' . $field . ", '')) LIKE ? ESCAPE '!'";
                $bindings[] = '%' . self::likeContains(mb_strtolower($fitro)) . '%';
            }

            $conditions[] = '(' . implode(' OR ', $likes) . ')';
        }

        return [
            'page' => $offset,
            'per_page' => $per_page,
            'filtro' => $fitro,
            'order' => self::sanitizeOrder($scalar('order', $orderDefault), $orderDefault, $allowedOrder),
            'externalFilters' => $externalFilters,
            'limit' => sprintf('LIMIT %d , %d', $offset, $per_page),
            'filter' => implode(' AND ', $conditions),
            'bindings' => $bindings,
            'allParams' => $http->getAllParams(),
            'offset' => $offset,
            'limitNumber' => $per_page,
        ];
    }

    /**
     * Convierte `col=valor AND col2>=valor2` en condiciones con marcadores. Las condiciones con
     * formato inválido, sobre columnas no permitidas o con un valor que no calza con el tipo
     * declarado se descartan.
     *
     * @param array<int|string, string|array{column: string, type?: 'bool'|'int'|'float'|'string'}> $allowed
     *
     * @return array{0: list<string>, 1: list<mixed>}
     */
    private static function parseExternalFilters(string $raw, array $allowed): array
    {
        $columns = [];
        foreach ($allowed as $key => $spec) {
            $column = is_array($spec) ? $spec['column'] : $spec;
            $columns[is_int($key) ? $column : $key] = $spec;
        }

        $conditions = [];
        $bindings = [];

        $parts = preg_split('/\s+AND\s+/i', trim($raw));

        foreach ($parts === false ? [] : $parts as $part) {
            if (preg_match('/^([A-Za-z_][\w.]*)\s*(=|!=|<>|>=|<=|>|<)\s*(.*)$/s', trim($part), $m) !== 1) {
                continue;
            }

            if (!isset($columns[$m[1]])) {
                continue;
            }

            $spec = $columns[$m[1]];
            $column = is_array($spec) ? $spec['column'] : $spec;
            $type = is_array($spec) ? $spec['type'] ?? 'string' : null;
            $value = trim($m[3], " \t\"'");

            if ($type !== null) {
                [$valid, $value] = self::typedFilterValue($value, $type);
                if (!$valid) {
                    continue;
                }
            } else {
                $value = match (true) {
                    strtolower($value) === 'true' => true,
                    strtolower($value) === 'false' => false,
                    is_numeric($value) => $value + 0, // @mago-expect lint:no-redundant-math (convierte "5" en 5 y "1.5" en 1.5)
                    default => $value,
                };
            }

            $conditions[] = $column . ' ' . $m[2] . ' ?';
            $bindings[] = $value;
        }

        return [$conditions, $bindings];
    }

    /**
     * Convierte el valor de un filtro al tipo declarado en `allowedFilters`.
     *
     * @param 'bool'|'int'|'float'|'string' $type
     *
     * @return array{0: bool, 1: mixed} [¿es válido?, valor]
     */
    private static function typedFilterValue(string $value, string $type): array
    {
        return match ($type) {
            'bool' => match (strtolower($value)) {
                'true', '1' => [true, true],
                'false', '0' => [true, false],
                default => [false, null],
            },
            'int' => preg_match('/^-?\d+$/', $value) === 1 ? [true, (int) $value] : [false, null],
            'float' => is_numeric($value) ? [true, (float) $value] : [false, null],
            default => [true, $value],
        };
    }

    /**
     * Texto para un `LIKE '%texto%'` con `ESCAPE '!'`: sus comodines se buscan literales.
     */
    private static function likeContains(string $text): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $text);
    }

    /**
     * Solo `columna [asc|desc]`: la columna debe ser un identificador simple y, si se dio una
     * lista blanca, la del cliente debe estar en ella (el default no necesita estarlo).
     *
     * @param list<string> $allowedOrder
     */
    private static function sanitizeOrder(string $order, string $default, array $allowedOrder = []): string
    {
        $allowed = array_map(strtolower(...), $allowedOrder);

        // La lista blanca solo filtra lo que manda el cliente: el default lo escribe el programador
        foreach ([[$order, $allowed], [$default, []]] as [$candidate, $permitidas]) {
            // ponytail: lista negra mínima para no ordenar por secretos; la lista blanca por
            // listado es la que cierra el resto
            if (
                preg_match('/^([A-Za-z_][\w.]*)[,\s]*(asc|desc)?$/i', trim($candidate), $m) === 1
                && preg_match('/password|token/i', $m[1]) !== 1
                && ($permitidas === [] || in_array(strtolower($m[1]), $permitidas, true))
            ) {
                return $m[1] . ' ' . strtoupper($m[2] ?? 'ASC');
            }
        }

        return 'id ASC';
    }
}
