<?php

namespace App\Enums;

enum MaterialType: string
{
    case Youtube = 'youtube';
    case Pdf = 'pdf';
    case Text = 'text';

    public function label(): string
    {
        return match ($this) {
            self::Youtube => 'YouTube',
            self::Pdf => 'PDF',
            self::Text => 'Teks',
        };
    }
}
