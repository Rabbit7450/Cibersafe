<?php

namespace App\Support;

use InvalidArgumentException;

final class CompanyApiPayloadCanonicalizer
{
    public static function canonicalize(mixed $payload): string
    {
        return self::encode(self::normalize($payload));
    }

    private static function normalize(mixed $value): mixed
    {
        if (is_array($value)) {
            if (array_is_list($value)) {
                return array_map([self::class, 'normalize'], $value);
            }

            $normalized = [];
            $keys = array_keys($value);
            sort($keys, SORT_STRING);

            foreach ($keys as $key) {
                $normalized[(string) $key] = self::normalize($value[$key]);
            }

            return $normalized;
        }

        if (is_object($value)) {
            return self::normalize(get_object_vars($value));
        }

        if (is_null($value) || is_bool($value) || is_int($value) || is_float($value) || is_string($value)) {
            return $value;
        }

        throw new InvalidArgumentException('Payload contains an unsupported value type.');
    }

    private static function encode(mixed $value): string
    {
        $encoded = json_encode(
            $value,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );

        return is_string($encoded) ? $encoded : '{}';
    }
}