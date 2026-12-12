<?php

namespace App\Support\Http;

use Illuminate\Support\Facades\Route;

final class FrontendApiConfig
{
    /** @return array{apiRetry: array, quotaPaths: list<string>} */
    public static function make(): array
    {
        $routes = Route::getRoutes();
        $paths = [];
        foreach (config('access.protected_routes', []) as $name => $policy) {
            if (! ($policy['counts'] ?? false)) {
                continue;
            }

            $route = $routes->getByName($name);
            if ($route !== null) {
                // A trailing slash marks the fixed prefix of a parameterized route.
                $uri = '/'.ltrim($route->uri(), '/');
                $paths[] = explode('{', $uri, 2)[0];
            }
        }

        return [
            'apiRetry' => config('osint.frontend_api_retry', []),
            'quotaPaths' => array_values(array_unique($paths)),
        ];
    }
}
