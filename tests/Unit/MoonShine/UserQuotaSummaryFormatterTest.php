<?php

declare(strict_types=1);

namespace Tests\Unit\MoonShine;

use App\Models\FeatureUsageDaily;
use App\Models\User;
use App\MoonShine\Support\UserQuotaSummaryFormatter;
use Illuminate\Database\Eloquent\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class UserQuotaSummaryFormatterTest extends TestCase
{
    public static function quotaStates(): iterable
    {
        yield 'disabled' => [0, 0, 'disabled'];
        yield 'exhausted' => [10, 10, 'empty'];
        yield 'last fifth' => [10, 8, 'low'];
        yield 'last credit on a small plan' => [3, 2, 'low'];
        yield 'above threshold' => [10, 7, 'ok'];
    }

    #[DataProvider('quotaStates')]
    public function test_quota_views_apply_the_same_threshold_and_escape_labels(int $limit, int $used, string $state): void
    {
        config([
            'access.resources' => ['example.lookup' => ['module' => '<Example>', 'capability' => 'lookup"']],
            'access.plans.free' => ['example.lookup' => $limit],
        ]);
        $user = new User(['account_type' => User::ACCOUNT_TYPE_USER]);
        $user->setRelation('activeSubscription', null);
        $user->setRelation('featureUsageDaily', new Collection([
            new FeatureUsageDaily(['feature' => 'example.lookup', 'used' => $used]),
        ]));

        $formatter = app(UserQuotaSummaryFormatter::class);
        $compact = $formatter->forIndex($user)->toHtml();
        $details = $formatter->forDetails($user)->toHtml();

        self::assertStringContainsString('ur-quota--compact', $compact);
        self::assertStringNotContainsString('ur-quota--compact', $details);
        foreach ([$compact, $details] as $html) {
            self::assertStringContainsString('ur-quota__item--'.$state, $html);
            self::assertStringContainsString(($limit - $used).'/'.$limit, $html);
            self::assertStringContainsString('&lt;Example&gt;', $html);
            self::assertStringContainsString('title="lookup&quot;"', $html);
            self::assertStringNotContainsString('style=', $html);
        }
    }
}
