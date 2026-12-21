<?php

namespace App\Enums;

enum SubscriptionReminderKind: string
{
    case GraceStarted = 'grace_started';
    case Days30 = 'h30';
    case Days14 = 'h14';
    case Days7 = 'h7';
    case Day1 = 'h1';

    public function label(): string
    {
        return match ($this) {
            self::GraceStarted => 'awal masa tenggang',
            self::Days30 => 'H-30',
            self::Days14 => 'H-14',
            self::Days7 => 'H-7',
            self::Day1 => 'H-1',
        };
    }

    public function daysBeforeBlock(): ?int
    {
        return match ($this) {
            self::GraceStarted => null,
            self::Days30 => 30,
            self::Days14 => 14,
            self::Days7 => 7,
            self::Day1 => 1,
        };
    }
}
