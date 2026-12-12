<?php

namespace App\Http\Requests\Bluesky;

use Illuminate\Foundation\Http\FormRequest;

final class BlueskyThreadRequest extends FormRequest
{
    private const MAX_DEPTH = 20;

    private const DEFAULT_DEPTH = 6;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'uri' => ['required', 'string', 'max:255'],
            'depth' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_DEPTH],
            'parentHeight' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_DEPTH],
        ];
    }

    public function postUri(): string
    {
        return trim((string) $this->validated('uri'));
    }

    public function depth(): int
    {
        return (int) ($this->validated('depth') ?? self::DEFAULT_DEPTH);
    }

    public function parentHeight(): int
    {
        return (int) ($this->validated('parentHeight') ?? self::DEFAULT_DEPTH);
    }
}
