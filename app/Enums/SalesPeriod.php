<?php

namespace App\Enums;

enum SalesPeriod: string
{
    case Jam = 'jam';
    case Hari = 'hari';
    case Minggu = 'minggu';

    public function label(): string
    {
        return match ($this) {
            self::Jam => 'Per Jam',
            self::Hari => 'Per Hari',
            self::Minggu => 'Per Minggu',
        };
    }

    public static function salesCases(): array
    {
        return [self::Hari, self::Minggu];
    }

}
