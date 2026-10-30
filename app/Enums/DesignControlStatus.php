<?php

namespace App\Enums;

enum DesignControlStatus: string
{
    case Unchanged = 'unchanged';
    case Substituted = 'substituted';
    case NewFileNeeded = 'new_file_needed';

    public function label(): string
    {
        return match ($this) {
            self::Unchanged => 'بدون تغییر',
            self::Substituted => 'جایگزین شده',
            self::NewFileNeeded => 'نیاز به فایل جدید',
        };
    }
}
