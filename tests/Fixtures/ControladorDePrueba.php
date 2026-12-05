<?php

declare(strict_types=1);

namespace versaWYS\kernel\Tests\Fixtures;

final class ControladorDePrueba
{
    public function ver(Servicio $servicio, int $id): string
    {
        return $servicio->repo->reloj->ahora() . '#' . $id;
    }

    public function texto(string $slug, ?string $extra = null): string
    {
        return $slug . '|' . ($extra ?? '-');
    }

    /** Como un middleware estático: el contenedor lo llama sin objeto */
    public static function estatico(string $id): string
    {
        return "estatico#{$id}";
    }

    public function sinParametros(): int
    {
        return func_num_args();
    }
}
