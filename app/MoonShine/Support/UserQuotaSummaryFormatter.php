<?php

declare(strict_types=1);

namespace App\MoonShine\Support;

use App\Models\User;
use App\Services\Access\AccountAccessSummaryService;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

final readonly class UserQuotaSummaryFormatter
{
    private const LOW_QUOTA_RATIO = 0.2;

    public function __construct(
        private AccountAccessSummaryService $accessSummaryService,
    ) {}

    public function format(User $user): string
    {
        return trim(strip_tags((string) $this->forDetails($user)));
    }

    public function forIndex(User $user): HtmlString
    {
        return $this->render($user, compact: true);
    }

    public function forDetails(User $user): HtmlString
    {
        return $this->render($user, compact: false);
    }

    private function render(User $user, bool $compact): HtmlString
    {
        $resources = config('access.resources', []);
        if (! is_array($resources)) {
            return new HtmlString('-');
        }

        $features = $this->accessSummaryService->forUser($user)['features'];
        $groups = [];

        foreach ($resources as $resource => $config) {
            $resource = (string) $resource;
            $module = (string) ($config['module'] ?? Str::before($resource, '.'));
            $capability = (string) ($config['capability'] ?? Str::after($resource, '.'));
            $groups[$module] ??= [
                'label' => $this->label('quota_modules', $module),
                'items' => [],
            ];

            $groups[$module]['items'][] = $this->featureView($capability, $features[$resource] ?? []);
        }

        return new HtmlString(view('moonshine.users.quota-summary', compact('groups', 'compact'))->render());
    }

    /**
     * @param  array{limit?: int, remaining?: int, unlimited?: bool}  $feature
     * @return array{label: string, short: string, value: string, state: string}
     */
    private function featureView(string $capability, array $feature): array
    {
        $limit = max(0, (int) ($feature['limit'] ?? 0));
        $remaining = max(0, (int) ($feature['remaining'] ?? 0));
        $unlimited = $feature['unlimited'] ?? false;

        return [
            'label' => $this->label('quota_capabilities', $capability),
            'short' => $this->label('quota_capability_short', $capability, Str::upper(Str::substr($capability, 0, 1))),
            'value' => $unlimited ? __('admin_panel.quota_unlimited') : "{$remaining}/{$limit}",
            'state' => $unlimited ? 'ok' : $this->state($remaining, $limit),
        ];
    }

    private function label(string $group, string $name, ?string $fallback = null): string
    {
        $key = "admin_panel.{$group}.{$name}";
        $label = __($key);

        return $label === $key ? ($fallback ?? $name) : $label;
    }

    private function state(int $remaining, int $limit): string
    {
        return match (true) {
            $limit <= 0 => 'disabled',
            $remaining <= 0 => 'empty',
            $remaining <= max(1, (int) floor($limit * self::LOW_QUOTA_RATIO)) => 'low',
            default => 'ok',
        };
    }
}
