<?php

namespace App\Support;

use Closure;

/**
 * Checks and tidies the Facebook profile link a customer gives. Only facebook.com and fb.com
 * profile links are accepted. The stored form is always https://www.facebook.com/<name> in lower case
 * (or .../profile.php?id=<number>), so the same profile always looks the same.
 * A link cannot prove who someone is: it is a deterrent and evidence, not proof.
 */
final class FacebookUrl
{
    public const MESSAGE = 'Enter the link to your own Facebook profile, for example facebook.com/yourname.';

    private const HOSTS = [
        'facebook.com', 'www.facebook.com', 'm.facebook.com', 'web.facebook.com', 'mbasic.facebook.com', 'fb.com', 'www.fb.com',
    ];

    /** First path parts that are Facebook pages but not a person's profile. */
    private const NOT_PROFILES = [
        'login', 'login.php', 'sharer', 'sharer.php', 'share', 'dialog', 'groups', 'events', 'marketplace', 'watch',
        'gaming', 'help', 'policies', 'privacy', 'plugins', 'l.php', 'tr', 'story.php', 'permalink.php', 'photo',
        'photo.php', 'hashtag', 'reel', 'reels', 'stories',
    ];

    /** The tidy link, or null when the input is not a Facebook profile link. */
    public static function normalize(mixed $input): ?string
    {
        if (! is_string($input)) {
            return null;
        }

        $input = trim($input);

        if ($input === '' || mb_strlen($input) > 255) {
            return null;
        }

        if (! preg_match('#^[a-z][a-z0-9+.\-]*://#i', $input)) {
            $input = 'https://'.$input;
        }

        $parts = parse_url($input);

        if ($parts === false
            || ! isset($parts['host'])
            || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])
            || ! in_array(strtolower($parts['host']), self::HOSTS, true)) {
            return null;
        }

        $path = rtrim($parts['path'] ?? '', '/');

        if ($path === '') {
            return null;
        }

        if (strtolower($path) === '/profile.php') {
            parse_str($parts['query'] ?? '', $query);
            $id = $query['id'] ?? null;

            return (is_string($id) && ctype_digit($id) && strlen($id) <= 20)
                ? 'https://www.facebook.com/profile.php?id='.$id
                : null;
        }

        if (! preg_match('#^(/[\pL\pN.\-_%]+){1,3}$#u', $path)
            || ! preg_match('/[\pL\pN]/u', $path)
            || preg_match('#/\.+(/|$)#', $path)) {
            return null;
        }

        $first = strtolower(explode('/', ltrim($path, '/'))[0]);

        if (in_array($first, self::NOT_PROFILES, true)) {
            return null;
        }

        return 'https://www.facebook.com'.mb_strtolower($path);
    }

    /** Validation rules for a form field. @return array<int, mixed> */
    public static function rules(): array
    {
        return [
            'required',
            'string',
            'max:255',
            function (string $attribute, mixed $value, Closure $fail) {
                if (self::normalize($value) === null) {
                    $fail(self::MESSAGE);
                }
            },
        ];
    }
}