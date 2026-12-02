<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Site-wide options an administrator can change: the site name and three switches. They use the same
 * "settings" table as the money rules (PlatformSettings), under keys that start with "system.".
 * apply() copies the saved values into config('system.*') (and config('app.name')) at start-up.
 */
final class SystemSettings
{
    private const CACHE_KEY = 'system_settings.v1';

    private const NAME_PATTERN = '/^[\pL\pN][\pL\pN .,&\x27\x{2019}\-]*$/u';

    /** @var array<string, string|bool>|null File values, captured before any saved value is applied. */
    private static ?array $defaults = null;

    /** @return array<string, array<string, mixed>> */
    public static function definitions(): array
    {
        return [
            'system.site_name' => [
                'type' => 'text', 'icon' => 'bi-type',
                'label' => 'Site name',
                'help' => 'Shown in browser tab titles and the page footer. The logo and the wordmark beside it are not changed.',
            ],
            'system.buyforme_enabled' => [
                'type' => 'switch', 'icon' => 'bi-bag-heart',
                'label' => 'Buy-for-Me',
                'help' => 'When off, customers cannot make new Buy-for-Me requests. Requests that already exist carry on and can still be accepted, paid, delivered or cancelled.',
            ],
            'system.suki_enabled' => [
                'type' => 'switch', 'icon' => 'bi-gift',
                'label' => 'Suki Points',
                'help' => 'When off, no new points are earned and points cannot be used on new orders. No balance or history is changed, and orders already placed finish normally (points they were promised are still credited on delivery).',
            ],
            'system.notifications_enabled' => [
                'type' => 'switch', 'icon' => 'bi-bell',
                'label' => 'Notifications',
                'help' => 'When off, no new notification is created for anyone: order updates, payment alerts and announcements all stop. Existing notifications can still be read and every page still shows the latest status. Use this only briefly.',
            ],
        ];
    }

    /** The form field name for a setting ("system.site_name" becomes "system_site_name"). */
    public static function field(string $key): string
    {
        return str_replace('.', '_', $key);
    }

    public static function siteName(): string
    {
        return (string) config('system.site_name');
    }

    public static function buyForMeEnabled(): bool
    {
        return (bool) config('system.buyforme_enabled', true);
    }

    public static function sukiEnabled(): bool
    {
        return (bool) config('system.suki_enabled', true);
    }

    public static function notificationsEnabled(): bool
    {
        return (bool) config('system.notifications_enabled', true);
    }

    /** Copies the saved values (or the file defaults) into the config at start-up. */
    public static function apply(): void
    {
        $defaults = self::defaults();

        try {
            $stored = Cache::rememberForever(
                self::CACHE_KEY,
                fn () => Setting::query()->where('key', 'like', 'system.%')->pluck('value', 'key')->all()
            );
        } catch (Throwable) {
            $stored = []; // the table (or cache) is not ready yet, for example before the migration
        }

        foreach (self::definitions() as $key => $definition) {
            $value = array_key_exists($key, $stored) ? self::normalize($definition, $stored[$key]) : null;

            config([$key => $value ?? $defaults[$key]]);
        }

        config(['app.name' => (string) config('system.site_name')]);
    }

    /**
     * Saves the changed settings. A value equal to the default removes the saved row.
     *
     * @param  array<string, mixed>  $values  key => new value
     * @return array<string, array{0: mixed, 1: mixed}> key => [old, new] for what actually changed
     */
    public static function save(array $values, ?int $adminId): array
    {
        $defaults = self::defaults();
        $changes = [];

        DB::transaction(function () use ($values, $defaults, $adminId, &$changes) {
            foreach (self::definitions() as $key => $definition) {
                if (! array_key_exists($key, $values)) {
                    continue;
                }

                $new = self::normalize($definition, $values[$key]);

                if ($new === null || config($key) === $new) {
                    continue;
                }

                $changes[$key] = [config($key), $new];

                if ($defaults[$key] === $new) {
                    Setting::query()->whereKey($key)->delete();
                } else {
                    Setting::query()->updateOrCreate(
                        ['key' => $key],
                        ['value' => is_bool($new) ? ($new ? '1' : '0') : $new, 'updated_by' => $adminId]
                    );
                }
            }
        });

        if ($changes !== []) {
            Cache::forget(self::CACHE_KEY);
            self::apply();

            foreach ($changes as $key => [$old, $new]) {
                Log::info('System setting changed', ['setting' => $key, 'from' => $old, 'to' => $new, 'admin_id' => $adminId]);
            }
        }

        return $changes;
    }

    /** Everything the settings page needs. @return array<int, array<string, mixed>> */
    public static function form(): array
    {
        $defaults = self::defaults();
        $saved = Setting::query()->where('key', 'like', 'system.%')->with('updater:id,name')->get()->keyBy('key');
        $fields = [];

        foreach (self::definitions() as $key => $definition) {
            $row = $saved->get($key);

            $fields[] = $definition + [
                'key' => $key,
                'field' => self::field($key),
                'value' => config($key),
                'default' => $defaults[$key],
                'edited' => config($key) !== $defaults[$key],
                'updated_at' => $row?->updated_at,
                'updated_by' => $row?->updater?->name,
            ];
        }

        return $fields;
    }

    /** @return array<string, string|bool> */
    private static function defaults(): array
    {
        if (self::$defaults === null) {
            self::$defaults = [];

            foreach (self::definitions() as $key => $definition) {
                $value = config($key);

                self::$defaults[$key] = $definition['type'] === 'switch' ? (bool) $value : (string) $value;
            }
        }

        return self::$defaults;
    }

    /** A valid value for the setting, or null. @param array<string, mixed> $definition */
    private static function normalize(array $definition, mixed $raw): string|bool|null
    {
        if ($definition['type'] === 'switch') {
            return match (true) {
                in_array($raw, [true, 1, '1', 'on', 'true'], true) => true,
                in_array($raw, [false, 0, '0', 'off', 'false'], true) => false,
                default => null,
            };
        }

        $text = trim((string) preg_replace('/\s+/u', ' ', (string) $raw));
        $length = mb_strlen($text);

        return ($length >= 2 && $length <= 60 && preg_match(self::NAME_PATTERN, $text)) ? $text : null;
    }
}