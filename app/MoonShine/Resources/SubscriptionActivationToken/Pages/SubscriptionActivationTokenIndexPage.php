<?php

declare(strict_types=1);

namespace App\MoonShine\Resources\SubscriptionActivationToken\Pages;

use App\Models\User;
use App\MoonShine\Resources\AppUser\AppUserResource;
use App\MoonShine\Resources\Shared\Pages\AdminIndexPage;
use App\MoonShine\Resources\SubscriptionActivationToken\SubscriptionActivationTokenResource;
use App\MoonShine\Resources\UserSubscription\Pages\UserSubscriptionIndexPage;
use App\Support\Access\Enums\AccountPlan;
use Illuminate\Database\Eloquent\Builder;
use MoonShine\Contracts\UI\FieldContract;
use MoonShine\Laravel\Fields\Relationships\BelongsTo;
use MoonShine\UI\Fields\Date;
use MoonShine\UI\Fields\Field;
use MoonShine\UI\Fields\ID;
use MoonShine\UI\Fields\Select;
use MoonShine\UI\Fields\Text;

/**
 * @extends AdminIndexPage<SubscriptionActivationTokenResource>
 */
final class SubscriptionActivationTokenIndexPage extends AdminIndexPage
{
    /**
     * @return list<FieldContract>
     */
    protected function fields(): iterable
    {
        return [
            ID::make()->sortable(),
            Text::make(__('admin_panel.fields.activation_token'), 'token')->sortable(),
            Text::make(__('admin_panel.fields.plan'), 'plan')
                ->sortable()
                ->badge(static fn (mixed $value, Field $field): string => self::planBadge((string) $value)),
            Date::make(__('admin_panel.fields.expires_at'), 'expires_at')
                ->format('d.m.Y H:i')
                ->sortable(),
            BelongsTo::make(
                __('admin_panel.fields.used_by'),
                'usedBy',
                formatted: static fn (?User $model): string => $model->email ?? __('admin_panel.values.not_available'),
                resource: AppUserResource::class,
            ),
            Date::make(__('admin_panel.fields.used_at'), 'used_at')
                ->format('d.m.Y H:i')
                ->sortable(),
            Text::make(__('admin_panel.fields.note'), 'note'),
            Date::make(__('admin_panel.fields.created_at'), 'created_at')
                ->format('d.m.Y H:i')
                ->sortable(),
        ];
    }

    protected function filters(): iterable
    {
        return [
            Select::make(__('admin_panel.fields.plan'), 'plan')->options(self::tokenPlanOptions()),
            Select::make(__('admin_panel.fields.token_status'), 'token_status')
                ->nullable()
                ->options([
                    'available' => __('admin_panel.values.available'),
                    'used' => __('admin_panel.values.used'),
                ])
                ->onApply(static fn (Builder $query, mixed $status): Builder => match ($status) {
                    'available' => self::availableTokens($query),
                    'used' => $query->whereNotNull('used_at'),
                    default => $query,
                }),
        ];
    }

    private static function availableTokens(Builder $query): Builder
    {
        return $query->whereNull('used_at')
            ->where(static fn (Builder $query): Builder => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    protected function queryTags(): array
    {
        return [
            $this->allTag(static fn (Builder $query): Builder => $query),
            $this->customTag(
                __('admin_panel.tags.available_tokens'),
                self::availableTokens(...),
                'ticket',
            ),
            $this->customTag(
                __('admin_panel.tags.used_tokens'),
                static fn (Builder $query): Builder => $query->whereNotNull('used_at'),
                'check-circle',
            ),
        ];
    }

    private static function planBadge(string $plan): string
    {
        return match ($plan) {
            AccountPlan::Pro->value => 'success',
            AccountPlan::Plus->value => 'warning',
            default => 'gray',
        };
    }

    public static function tokenPlanOptions(): array
    {
        return array_intersect_key(
            UserSubscriptionIndexPage::planOptions(),
            array_flip(AccountPlan::paidValues()),
        );
    }
}
