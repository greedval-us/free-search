<?php

namespace App\Support\Dashboard;

class DashboardModuleRegistry
{
    /**
     * @var list<string>
     */
    private const MODULE_ROUTES = [
        'bluesky',
        'mastodon',
        'site-intel',
        'news-media-intel',
        'telegram',
        'shifr',
        'youtube',
    ];

    /**
     * @return array<int, string>
     */
    public function keys(): array
    {
        return self::MODULE_ROUTES;
    }

    public function isSupported(string $moduleKey): bool
    {
        return in_array($moduleKey, self::MODULE_ROUTES, true);
    }

    public function resolveFromRouteName(string $routeName): ?string
    {
        $prefix = explode('.', $routeName)[0] ?? '';

        if (! $this->isSupported($prefix)) {
            return null;
        }

        return $prefix;
    }

    public function resolveUrl(string $moduleKey): string
    {
        return route($this->isSupported($moduleKey) ? $moduleKey : 'dashboard', absolute: false);
    }
}
