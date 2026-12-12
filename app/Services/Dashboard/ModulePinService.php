<?php

namespace App\Services\Dashboard;

use App\Models\User;
use App\Models\UserModulePin;
use App\Services\Dashboard\Contracts\ModulePinServiceInterface;
use App\Support\Dashboard\DashboardModuleRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ModulePinService implements ModulePinServiceInterface
{
    public function __construct(
        private readonly DashboardModuleRegistry $moduleRegistry,
    ) {}

    public function toggle(User $user, string $moduleKey): void
    {
        if (! $this->moduleRegistry->isSupported($moduleKey) || ! Schema::hasTable('user_module_pins')) {
            return;
        }

        DB::transaction(function () use ($user, $moduleKey): void {
            // Serialize toggles even when there is no pin row to lock yet.
            $owner = User::query()->lockForUpdate()->findOrFail($user->id, ['id']);
            $pin = $owner->modulePins()->where('module_key', $moduleKey)->first();

            if ($pin !== null) {
                $pin->delete();

                return;
            }

            $owner->modulePins()->create(['module_key' => $moduleKey]);
        });
    }

    /**
     * @return array<int, string>
     */
    public function listForUser(User $user): array
    {
        if (! Schema::hasTable('user_module_pins')) {
            return [];
        }

        return UserModulePin::query()
            ->where('user_id', $user->id)
            ->orderBy('created_at')
            ->orderBy('id')
            ->pluck('module_key')
            ->filter(fn ($value): bool => is_string($value) && $value !== '')
            ->values()
            ->all();
    }
}
