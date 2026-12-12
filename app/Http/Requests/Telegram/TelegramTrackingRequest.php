<?php

namespace App\Http\Requests\Telegram;

use App\Modules\Telegram\Tracking\TrackingConfig;
use App\Rules\PublicTelegramUsername;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class TelegramTrackingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && ! $this->user()->isBlocked() && $this->user()->hasVerifiedEmail();
    }

    protected function prepareForValidation(): void
    {
        $groups = $this->input('groups');
        if (is_array($groups)) {
            $this->merge(['groups' => array_map(static function ($value) {
                if (! is_string($value)) {
                    return $value;
                }

                return strtolower(preg_replace('~^(?:https?://)?t\.me/(?:s/)?|^@~i', '', rtrim(trim($value), '/')));
            }, $groups)]);
        }
        foreach (['name', 'query'] as $key) {
            if (is_string($this->input($key))) {
                $this->merge([$key => trim($this->input($key))]);
            }
        }
    }

    public function rules(TrackingConfig $config): array
    {
        if ($this->routeIs('telegram.tracking.change')) {
            return ['action' => ['required', Rule::in(['pause', 'resume', 'stop', 'renew', 'preferences'])],
                'notify_bot' => ['required_if:action,preferences', 'boolean']];
        }
        $rules = ['groups' => ['required', 'array', 'list', 'min:1', 'max:'.$config->integer('max_sources')],
            'groups.*' => ['bail', 'required', 'string', 'not_regex:/\s/u', 'distinct', new PublicTelegramUsername]];
        if ($this->routeIs('telegram.tracking.validate')) {
            return $rules;
        }

        $limits = $config->keywordLimits();

        return [
            ...$rules,
            'name' => ['required', 'string', 'max:100'],
            'mode' => ['required', Rule::in(['keyword', 'user'])],
            'query' => $this->input('mode') === 'user'
                ? ['required', 'string', 'regex:/^[1-9][0-9]{0,18}$/']
                : ['required', 'string', 'min:'.$limits['keyword_min_length'], 'max:'.$limits['keyword_max_length']],
            'notify_bot' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return ['groups.*.not_regex' => __('telegram_tracking.validation.groups_one_per_line')];
    }
}
