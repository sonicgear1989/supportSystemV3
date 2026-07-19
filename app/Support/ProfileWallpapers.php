<?php

namespace App\Support;

final class ProfileWallpapers
{
    public const DEFAULT = 'ocean-flow';

    /** @var array<string, array{label: string, description: string, path: string}> */
    private const OPTIONS = [
        'ocean-flow' => [
            'label' => 'Ocean Flow',
            'description' => 'Clear blue and ice ribbons.',
            'path' => 'images/ops-liquid-wallpaper-v2.png',
        ],
        'aurora-current' => [
            'label' => 'Aurora Current',
            'description' => 'Indigo, cyan and violet light.',
            'path' => 'images/ops-wallpaper-aurora-current.png',
        ],
        'silver-mist' => [
            'label' => 'Silver Mist',
            'description' => 'Quiet pearl and graphite blue.',
            'path' => 'images/ops-wallpaper-silver-mist.png',
        ],
        'dusk-bloom' => [
            'label' => 'Dusk Bloom',
            'description' => 'Warm coral and soft lilac.',
            'path' => 'images/ops-wallpaper-dusk-bloom.png',
        ],
    ];

    /** @return array<string, array{label: string, description: string, path: string}> */
    public static function all(): array
    {
        return self::OPTIONS;
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::OPTIONS);
    }

    public static function path(?string $key): string
    {
        return self::OPTIONS[self::resolve($key)]['path'];
    }

    public static function url(?string $key): string
    {
        return asset(self::path($key));
    }

    private static function resolve(?string $key): string
    {
        return $key && isset(self::OPTIONS[$key]) ? $key : self::DEFAULT;
    }
}
