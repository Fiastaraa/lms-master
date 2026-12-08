<?php

namespace App\Filament\Routing;

use Illuminate\Support\Facades\Route;
use ReflectionProperty;

/**
 * Filament menaruh path panel di depan slug: /admin/{tenant}.
 * Produk memakai /{tenant}/admin supaya semua URL tenant tetap di bawah slug.
 * Panel tetap didaftarkan dengan ->tenant(Tenant::class, slugAttribute: 'slug').
 */
class RewriteAppPanelPaths
{
    public static function apply(): void
    {
        foreach (Route::getRoutes() as $route) {
            $name = $route->getName();

            if (! is_string($name) || ! str_starts_with($name, 'filament.app.')) {
                continue;
            }

            $uri = $route->uri();

            if (preg_match('#^admin/(\{tenant(?::[^}/]+)?\})(/.*)?$#', $uri, $matches) !== 1) {
                continue;
            }

            $route->setUri($matches[1].'/admin'.($matches[2] ?? ''));

            $compiled = new ReflectionProperty($route, 'compiled');
            $compiled->setValue($route, null);
        }
    }
}
