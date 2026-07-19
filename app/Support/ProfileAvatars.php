<?php

namespace App\Support;

final class ProfileAvatars
{
    /** @var array<string, array{label: string, path: string}> */
    private const OPTIONS = [
        'male-tech' => [
            'label' => 'Technical',
            'path' => 'images/profile-avatars/male-tech.png',
        ],
        'male-operator' => [
            'label' => 'Operator',
            'path' => 'images/profile-avatars/male-operator.png',
        ],
        'male-analyst' => [
            'label' => 'Analyst',
            'path' => 'images/profile-avatars/male-analyst.png',
        ],
        'male-senior' => [
            'label' => 'Senior',
            'path' => 'images/profile-avatars/male-senior.png',
        ],
        'male-field' => [
            'label' => 'Field',
            'path' => 'images/profile-avatars/male-field.png',
        ],
    ];

    /** @return array<string, array{label: string, path: string}> */
    public static function all(): array
    {
        return self::OPTIONS;
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::OPTIONS);
    }

    public static function path(?string $key): ?string
    {
        return $key && isset(self::OPTIONS[$key]) ? self::OPTIONS[$key]['path'] : null;
    }

    public static function url(?string $key): ?string
    {
        $path = self::path($key);

        return $path ? asset($path) : null;
    }
}
