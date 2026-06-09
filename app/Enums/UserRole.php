<?php

namespace App\Enums;

enum UserRole: string
{
    case Admin = 'admin';
    case Analyst = 'analyst';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrador',
            self::Analyst => 'Analista SOC',
        };
    }

    public static function values(): array
    {
        return array_map(static fn (self $r) => $r->value, self::cases());
    }
}

