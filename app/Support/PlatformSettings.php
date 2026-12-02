<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Rules an administrator can edit. The names are the same as the config keys, so the rest of the
 * application keeps reading config('suki.earn_peso_per_point') and so on: apply() simply replaces those
 * config values with the administrator's saved values when the app starts.
 *
 * A rule with no saved value uses the number in its config file (the "default").
 */
final class PlatformSettings
{
    private const CACHE_KEY = 'platform_settings.v1';

    /** The three groups shown on the page: title, icon, note. */
    public const GROUPS = [
        'suki' => ['Suki Points', 'bi-gift', 'How customers earn and spend points. These apply to new orders only. Existing orders keep the points and discounts they already have.'],
        'buyforme' => ['Buy-for-Me', 'bi-bag-heart', 'The advance, the overspend limit and how many open requests a customer may have.'],
        'rider' => ['Riders', 'bi-bicycle', 'How much work one rider may hold at once.'],
    ];

    /** @var array<string, int|float|null>|null File values, captured before any saved value is applied. */
    private static ?array $defaults = null;

    /** @return array<string, array<string, mixed>> */
    public static function definitions(): array
    {
        return [
            'suki.earn_peso_per_point' => [
                'group' => 'suki', 'type' => 'int', 'min' => 1, 'max' => 10000,
                'prefix' => '₱', 'suffix' => null,
                'label' => 'Food spending for 1 point',
                'help' => 'A customer earns 1 Suki Point for every this many pesos of food in an order (the delivery fee does not count). Whole points only.',
            ],
            'suki.redeem_value_pesos' => [
                'group' => 'suki', 'type' => 'decimal', 'min' => 0.01, 'max' => 100,
                'prefix' => '₱', 'suffix' => null,
                'label' => 'Value of 1 point',
                'help' => 'Pesos off at checkout for each point used. BinalbaganEats pays this discount, and vendors still receive the full food price. It also changes what customers’ existing balances are worth.',
            ],
            'suki.min_redeem_points' => [
                'group' => 'suki', 'type' => 'int', 'min' => 1, 'max' => 100000,
                'prefix' => null, 'suffix' => 'points',
                'label' => 'Minimum points to use',
                'help' => 'The fewest points a customer can use on one order.',
            ],
            'suki.max_discount_percent' => [
                'group' => 'suki', 'type' => 'int', 'min' => 0, 'max' => 100,
                'prefix' => null, 'suffix' => '%',
                'label' => 'Most of the food that points can cover',
                'help' => 'Share of the food subtotal that points may pay for. The delivery fee can never be discounted. 0 turns point redemption off.',
            ],
            'buyforme.advance_percent' => [
                'group' => 'buyforme', 'type' => 'int', 'min' => 1, 'max' => 100,
                'prefix' => null, 'suffix' => '%',
                'label' => 'Advance payment',
                'help' => 'Share of the estimated total (items plus delivery fee) the customer pays by GCash before the rider buys, rounded up to a whole peso. Applies to estimates confirmed from now on.',
            ],
            'buyforme.overrun_percent' => [
                'group' => 'buyforme', 'type' => 'int', 'min' => 0, 'max' => 100,
                'prefix' => null, 'suffix' => '%',
                'label' => 'Allowed overspend',
                'help' => 'A rider can record an actual cost at most this much above their estimate. Applies to purchases recorded from now on, including requests already in progress. Above it, an administrator adjusts the amount.',
            ],
            'buyforme.max_open_requests' => [
                'group' => 'buyforme', 'type' => 'int', 'min' => 1, 'max' => 20,
                'prefix' => null, 'suffix' => 'requests',
                'label' => 'Open requests per customer',
                'help' => 'How many Buy-for-Me requests one customer can have unfinished at the same time. Applies to new requests.',
            ],
            'rider.max_active_deliveries' => [
                'group' => 'rider', 'type' => 'int', 'min' => 1, 'max' => 20,
                'prefix' => null, 'suffix' => 'jobs',
                'label' => 'Active jobs per rider',
                'help' => 'Food deliveries and Buy-for-Me requests together. Applies from now on. A rider who already has more keeps their jobs but cannot accept another until they are under the limit.',
            ],
        ];
    }

    /** The form field name for a rule ("suki.earn_peso_per_point" becomes "suki_earn_peso_per_point"). */
    public static function field(string $key): string
    {
        return str_replace('.', '_', $key);
    }

    /** Replaces the config values with the saved ones (or the file defaults when nothing is saved). */
    public static function apply(): void
    {
        $defaults = self::defaults();

        try {
            $stored = Cache::rememberForever(
                self::CACHE_KEY,
                fn () => Setting::query()->pluck('value', 'key')->all()
            );
        } catch (Throwable) {
            $stored = []; // the table (or cache) is not ready yet, for example before the migration
        }

        foreach (self::definitions() as $key => $definition) {
            $value = array_key_exists($key, $stored) ? self::normalize($definition, $stored[$key]) : null;

            config([$key => $value ?? $defaults[$key]]);
        }
    }

    /**
     * Saves the changed rules. A value equal to the default removes the saved row.
     *
     * @param  array<string, mixed>  $values  key => new value
     * @return array<string, array{0: mixed, 1: int|float}> key => [old, new] for what actually changed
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

                if ($new === null) {
                    continue;
                }

                $current = config($key);

                if ((float) $current === (float) $new) {
                    continue;
                }

                $changes[$key] = [$current, $new];

                if ((float) $defaults[$key] === (float) $new) {
                    Setting::query()->whereKey($key)->delete();
                } else {
                    Setting::query()->updateOrCreate(
                        ['key' => $key],
                        ['value' => (string) $new, 'updated_by' => $adminId]
                    );
                }
            }
        });

        if ($changes !== []) {
            Cache::forget(self::CACHE_KEY);
            self::apply();

            foreach ($changes as $key => [$old, $new]) {
                Log::info('Platform setting changed', ['setting' => $key, 'from' => $old, 'to' => $new, 'admin_id' => $adminId]);
            }
        }

        return $changes;
    }

    /** Removes every saved value, so all rules use their defaults again. Returns how many were saved. */
    public static function reset(?int $adminId): int
    {
        $keys = array_keys(self::definitions());

        $count = Setting::query()->whereIn('key', $keys)->count();

        Setting::query()->whereIn('key', $keys)->delete();

        Cache::forget(self::CACHE_KEY);
        self::apply();

        if ($count > 0) {
            Log::info('Platform settings reset to their defaults', ['count' => $count, 'admin_id' => $adminId]);
        }

        return $count;
    }

    /** Everything the rules page needs, grouped. @return array<string, array<string, mixed>> */
    public static function form(): array
    {
        $defaults = self::defaults();
        $saved = Setting::query()->with('updater:id,name')->get()->keyBy('key');

        $groups = [];

        foreach (self::GROUPS as $group => [$title, $icon, $note]) {
            $groups[$group] = ['title' => $title, 'icon' => $icon, 'note' => $note, 'fields' => []];
        }

        foreach (self::definitions() as $key => $definition) {
            $row = $saved->get($key);
            $value = config($key);

            $groups[$definition['group']]['fields'][] = $definition + [
                'key' => $key,
                'field' => self::field($key),
                'value' => $value,
                'default' => $defaults[$key],
                'edited' => (float) $value !== (float) $defaults[$key],
                'updated_at' => $row?->updated_at,
                'updated_by' => $row?->updater?->name,
            ];
        }

        return $groups;
    }

    /** @return array<string, int|float|null> */
    private static function defaults(): array
    {
        if (self::$defaults === null) {
            self::$defaults = [];

            foreach (self::definitions() as $key => $definition) {
                self::$defaults[$key] = config($key);
            }
        }

        return self::$defaults;
    }

    /** A valid number inside the allowed range, or null. @param array<string, mixed> $definition */
    private static function normalize(array $definition, mixed $raw): int|float|null
    {
        if (is_string($raw)) {
            $raw = trim($raw);
        }

        if ($definition['type'] === 'int') {
            $value = filter_var($raw, FILTER_VALIDATE_INT);

            if ($value === false) {
                return null;
            }
        } else {
            if (! is_numeric($raw)) {
                return null;
            }

            $value = round((float) $raw, 2);
        }

        return ($value < $definition['min'] || $value > $definition['max']) ? null : $value;
    }
}