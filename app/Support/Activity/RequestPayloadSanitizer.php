<?php

namespace App\Support\Activity;

use Illuminate\Support\Str;

class RequestPayloadSanitizer
{
    /**
     * @var array<int, string>
     */
    private array $maskedKeys = [
        'password',
        'password_confirmation',
        'phone_code',
        'phone_number',
        'token',
        'secret',
        'api_key',
        'access_token',
        'hmac_key',
        'xor_key',
        'playfair_key',
        'column_key',
        'refresh_token',
        'authorization',
        'cookie',
        'session',
        'recovery_code',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    /**
     * @var array<int, string>
     */
    private array $maskedKeyFragments = [
        'password',
        'token',
        'secret',
        'authorization',
        'cookie',
        'session',
        'recovery_code',
        'private_key',
        'client_secret',
        'api_key',
        'access_key',
        'otp',
    ];

    /**
     * @param  array<int, string>  $additionalMaskedKeys
     */
    public function __construct(array $additionalMaskedKeys = [])
    {
        $this->maskedKeys = array_values(array_unique([
            ...$this->maskedKeys,
            ...array_map('strtolower', $additionalMaskedKeys),
        ]));
    }

    /**
     * @param  array<array-key, mixed>  $payload
     * @return array<string, mixed>
     */
    public function sanitize(array $payload, array $additionalMaskedKeys = []): array
    {
        $result = [];
        foreach ($payload as $key => $value) {
            if (! is_string($key)) {
                continue;
            }

            if ($this->shouldMaskKey($key) || in_array(strtolower($key), $additionalMaskedKeys, true)) {
                $result[$key] = '***';

                continue;
            }

            if (is_string($value) || is_numeric($value) || is_bool($value) || $value === null) {
                $result[$key] = is_string($value)
                    ? Str::limit(trim($value), 500)
                    : $value;

                continue;
            }

            if (is_array($value)) {
                $result[$key] = $this->sanitize($value, $additionalMaskedKeys);
            }
        }

        return $result;
    }

    private function shouldMaskKey(string $key): bool
    {
        $normalized = strtolower(trim($key));
        $compact = str_replace('_', '', $normalized);

        if (in_array($normalized, $this->maskedKeys, true)
            || in_array($compact, array_map(static fn (string $masked): string => str_replace('_', '', $masked), $this->maskedKeys), true)) {
            return true;
        }

        foreach ($this->maskedKeyFragments as $fragment) {
            if (str_contains($compact, str_replace('_', '', $fragment))) {
                return true;
            }
        }

        return false;
    }
}
