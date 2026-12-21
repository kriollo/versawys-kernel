<?php

declare(strict_types=1);

namespace versaWYS\kernel\Tests;

use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use versaWYS\kernel\GlobalControllers;
use versaWYS\kernel\Request;

final class GlobalControllersTest extends TestCase
{
    /** @var array<array-key, mixed> */
    private array $get = [];

    /** @var array<string, mixed> */
    private array $server = [];

    protected function setUp(): void
    {
        $this->get = $_GET;
        $this->server = $_SERVER;
    }

    protected function tearDown(): void
    {
        $_GET = $this->get;
        $_SERVER = $this->server;
    }

    /**
     * @param list<mixed> $args
     */
    private static function invoke(string $method, array $args): mixed
    {
        return (new ReflectionMethod(GlobalControllers::class, $method))->invokeArgs(null, $args);
    }

    public function testExternalFiltersSoloAceptaColumnasPermitidas(): void
    {
        $allowed = ['status' => 'u.status', 'id_menu'];

        self::assertSame(
            [
                ['u.status = ?', 'id_menu = ?'],
                [true,           5],
            ],
            self::invoke('parseExternalFilters', ['status = true AND id_menu=5', $allowed]),
        );
        self::assertSame([[], []], self::invoke('parseExternalFilters', ["password>'a'", $allowed]));
        self::assertSame(
            [['u.status = ?'], ['false OR 1=1']],
            self::invoke('parseExternalFilters', ['status=false OR 1=1', $allowed]),
        );
        self::assertSame([[], []], self::invoke('parseExternalFilters', ['1=1; DROP TABLE x', $allowed]));
    }

    public function testExternalFiltersConTipoDeclaradoDescartaValoresInvalidos(): void
    {
        $allowed = [
            'status' => ['column' => 'u.status', 'type' => 'bool'],
            'id_menu' => ['column' => 'm.id', 'type' => 'int'],
        ];

        self::assertSame(
            [
                ['u.status = ?', 'm.id > ?'],
                [false,          7],
            ],
            self::invoke('parseExternalFilters', ['status=false AND id_menu>7', $allowed]),
        );
        // Valores que el motor rechazaría (p. ej. un booleano comparado con texto) se descartan
        self::assertSame(
            [[], []],
            self::invoke('parseExternalFilters', ['status=no-boolean AND id_menu=abc', $allowed]),
        );
        self::assertSame([['u.status = ?'], [true]], self::invoke('parseExternalFilters', ['status=1', $allowed]));
    }

    public function testExternalFiltersSinTipoMantieneLaConversionAutomatica(): void
    {
        $allowed = ['status' => 'u.status'];

        self::assertSame([['u.status = ?'], [true]], self::invoke('parseExternalFilters', ['status=true', $allowed]));
        self::assertSame([['u.status = ?'], [1.5]], self::invoke('parseExternalFilters', ['status=1.5', $allowed]));
        self::assertSame([['u.status = ?'], ['abc']], self::invoke('parseExternalFilters', ['status=abc', $allowed]));
    }

    public function testOrderSoloAceptaLaListaBlanca(): void
    {
        $allowed = ['id', 'name', 'versa_users.email'];

        self::assertSame('name DESC', self::invoke('sanitizeOrder', ['name,desc', 'id,asc', $allowed]));
        self::assertSame('versa_users.email ASC', self::invoke('sanitizeOrder', [
            'versa_users.email',
            'id,asc',
            $allowed,
        ]));
        // Fuera de la lista blanca cae al default
        self::assertSame('id ASC', self::invoke('sanitizeOrder', ['expiration_pass,desc', 'id,asc', $allowed]));
        // El default no necesita estar en la lista (lo escribe el programador), pero sí se valida
        self::assertSame('created_at DESC', self::invoke('sanitizeOrder', ['nope,desc', 'created_at,desc', $allowed]));
        self::assertSame('id ASC', self::invoke('sanitizeOrder', ['nope,desc', 'versa_users.password,desc', $allowed]));
    }

    public function testOrderSinListaBlancaMantieneElComportamientoAnterior(): void
    {
        self::assertSame('name DESC', self::invoke('sanitizeOrder', ['name,desc', 'id,asc']));
        self::assertSame('id ASC', self::invoke('sanitizeOrder', ['id;DROP TABLE versa_users', 'id,asc']));
        self::assertSame('id ASC', self::invoke('sanitizeOrder', ['(select 1)', 'id,asc']));
        self::assertSame('id ASC', self::invoke('sanitizeOrder', ['versa_users.password', 'id,asc']));
    }

    public function testLikeEscapaLosComodinesDelCliente(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = ['filter' => '50%_off!'];
        $request = new Request();
        $controller = (new ReflectionClass(GlobalControllers::class))->newInstanceWithoutConstructor();

        $params = $controller->getParamsPaginate($request, ['nombre']);

        self::assertSame("(LOWER(CONCAT(nombre, '')) LIKE ? ESCAPE '!')", $params['filter']);
        self::assertSame(['%50!%!_off!!%'], $params['bindings']);
    }

    public function testGetParamsPaginateAplicaLaListaBlancaDeOrden(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = ['order' => 'name,desc'];
        $request = new Request();
        $controller = (new ReflectionClass(GlobalControllers::class))->newInstanceWithoutConstructor();

        self::assertSame(
            'name DESC',
            $controller->getParamsPaginate($request, [], true, 'id,asc', [], ['id', 'name'])['order'],
        );
        self::assertSame(
            'id ASC',
            $controller->getParamsPaginate($request, [], true, 'id,asc', [], ['id', 'email'])['order'],
        );
    }
}
