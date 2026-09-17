<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Casts\Attribute;

class AppSetting extends Model
{
    use HasFactory;

    protected $table = 'app_settings';

    protected $fillable = ['key', 'value'];

    protected $casts = [
        'value' => 'json',
    ];

    public static function getValue(string $key, mixed $default = null): mixed
    {
        $setting = static::where('key', $key)->first();

        return $setting?->value ?? $default;
    }

    public static function setValue(string $key, mixed $value): self
    {
        return static::updateOrCreate(
            ['key' => $key],
            ['value' => $value]
        );
    }

    public static function getColors(): array
    {
        return static::getValue('colors', []);
    }

    public static function addColor(string $name, string $hex): void
    {
        $colors = static::getColors();
        $colors[] = [
            'id' => uniqid('color_', true),
            'name' => $name,
            'hex' => $hex,
        ];
        static::setValue('colors', $colors);
    }

    public static function updateColor(string $id, string $name, string $hex): bool
    {
        $colors = static::getColors();
        $index = array_search($id, array_column($colors, 'id'));

        if ($index === false) {
            return false;
        }

        $colors[$index] = ['id' => $id, 'name' => $name, 'hex' => $hex];
        static::setValue('colors', $colors);

        return true;
    }

    public static function deleteColor(string $id): bool
    {
        $colors = static::getColors();
        $filtered = array_filter($colors, fn ($c) => $c['id'] !== $id);

        if (count($filtered) === count($colors)) {
            return false;
        }

        static::setValue('colors', array_values($filtered));

        return true;
    }
}