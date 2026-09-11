<?php

declare(strict_types=1);

if (! function_exists('bxRoute')) {
    function bxRoute(string $name, array $extra = [], array $base = []): string
    {
        return route($name, array_replace($base, $extra));
    }
}
