<?php

namespace App\Services;

use App\Models\MenuItem;
use App\Models\VendorProfile;
use Illuminate\Support\Collection;

/**
 * Session-backed cart. The session stores only vendor, item ids, and quantities.
 * Prices, names, and availability are always read fresh from the database.
 */
class CartService
{
    private const SESSION_KEY = 'cart';

    /** Total number of units across all stores. */
    public function count(): int
    {
        return (int) collect($this->read()['vendors'])
            ->sum(fn (array $items) => array_sum($items));
    }

    public function isEmpty(): bool
    {
        return $this->read()['vendors'] === [];
    }

    public function add(MenuItem $item, int $quantity): void
    {
        $cart = $this->read();
        $vendorId = (int) $item->vendor_id;
        $itemId = (int) $item->id;

        $cart['vendors'][$vendorId][$itemId] = $this->clamp(
            ($cart['vendors'][$vendorId][$itemId] ?? 0) + $quantity
        );

        $this->write($cart);
    }

    public function setQuantity(int $menuItemId, int $quantity): void
    {
        $cart = $this->read();

        foreach ($cart['vendors'] as $vendorId => $items) {
            if (isset($items[$menuItemId])) {
                $cart['vendors'][$vendorId][$menuItemId] = $this->clamp($quantity);
                $this->write($cart);

                return;
            }
        }
    }

    public function remove(int $menuItemId): void
    {
        $cart = $this->read();

        foreach ($cart['vendors'] as $vendorId => $items) {
            unset($cart['vendors'][$vendorId][$menuItemId]);

            if ($cart['vendors'][$vendorId] === []) {
                unset($cart['vendors'][$vendorId]);
            }
        }

        $this->write($cart);
    }

    public function clear(): void
    {
        session()->forget(self::SESSION_KEY);
    }

    public function clearVendor(int $vendorId): void
    {
        $cart = $this->read();
        unset($cart['vendors'][$vendorId]);
        $this->write($cart);
    }

    /**
     * @return Collection<int, array{vendor_id: int, item: MenuItem, quantity: int, orderable: bool, line_total: float}>
     */
    public function lines(?int $vendorId = null): Collection
    {
        $cart = $this->read();
        $vendors = $vendorId === null
            ? $cart['vendors']
            : array_intersect_key($cart['vendors'], [$vendorId => true]);

        $itemIds = collect($vendors)->flatMap(fn (array $items) => array_keys($items))->unique()->values();

        if ($itemIds->isEmpty()) {
            return collect();
        }

        $items = MenuItem::query()
            ->with('vendor.vendorProfile')
            ->whereIn('id', $itemIds)
            ->get()
            ->keyBy('id');

        $lines = collect();
        $changed = false;

        foreach ($vendors as $storedVendorId => $quantities) {
            foreach ($quantities as $itemId => $quantity) {
                $item = $items->get($itemId);

                if (! $item || (int) $item->vendor_id !== (int) $storedVendorId) {
                    unset($cart['vendors'][$storedVendorId][$itemId]);
                    $changed = true;

                    continue;
                }

                $lines->push([
                    'vendor_id' => (int) $storedVendorId,
                    'item' => $item,
                    'quantity' => $quantity,
                    'orderable' => $item->isOrderable(),
                    'line_total' => round((float) $item->price * $quantity, 2),
                ]);
            }

            if (isset($cart['vendors'][$storedVendorId]) && $cart['vendors'][$storedVendorId] === []) {
                unset($cart['vendors'][$storedVendorId]);
                $changed = true;
            }
        }

        if ($changed) {
            $this->write($cart);
        }

        return $lines->values();
    }

    /**
     * @return Collection<int, array{
     *     vendorProfile: ?VendorProfile,
     *     lines: Collection<int, array{vendor_id: int, item: MenuItem, quantity: int, orderable: bool, line_total: float}>,
     *     subtotal: float,
     *     itemCount: int,
     *     hasUnavailable: bool,
     *     canCheckout: bool
     * }>
     */
    public function groups(): Collection
    {
        return $this->lines()
            ->groupBy('vendor_id')
            ->map(function (Collection $lines, int|string $vendorId): array {
                $vendorProfile = $this->vendorProfileFor((int) $vendorId);
                $hasUnavailable = $lines->contains(fn (array $line) => ! $line['orderable']);
                $itemCount = (int) $lines->where('orderable', true)->sum('quantity');

                return [
                    'vendorProfile' => $vendorProfile,
                    'lines' => $lines->values(),
                    'subtotal' => $this->subtotal($lines),
                    'itemCount' => $itemCount,
                    'hasUnavailable' => $hasUnavailable,
                    'canCheckout' => $vendorProfile?->is_available && $itemCount > 0 && ! $hasUnavailable,
                ];
            })
            ->sortBy(fn (array $group) => $group['vendorProfile']?->business_name ?? '');
    }

    /** Sum of the lines that can currently be ordered. */
    public function subtotal(?Collection $lines = null): float
    {
        $lines ??= $this->lines();

        return round((float) $lines->where('orderable', true)->sum('line_total'), 2);
    }

    public function vendorProfileFor(int $vendorId): ?VendorProfile
    {
        return VendorProfile::query()->where('user_id', $vendorId)->first();
    }

    /** Reads both the current multi-store format and the legacy single-store format. */
    private function read(): array
    {
        $stored = (array) session()->get(self::SESSION_KEY, []);
        $groups = [];

        if (isset($stored['vendors']) && is_array($stored['vendors'])) {
            $source = $stored['vendors'];
        } elseif (isset($stored['vendor_id'], $stored['items']) && is_array($stored['items'])) {
            $source = [(int) $stored['vendor_id'] => $stored['items']];
        } else {
            $source = [];
        }

        foreach ($source as $vendorId => $items) {
            $vendorId = (int) $vendorId;

            if ($vendorId < 1 || ! is_array($items)) {
                continue;
            }

            foreach ($items as $itemId => $quantity) {
                $itemId = (int) $itemId;
                $quantity = (int) $quantity;

                if ($itemId > 0 && $quantity > 0) {
                    $groups[$vendorId][$itemId] = $this->clamp($quantity);
                }
            }

            if (empty($groups[$vendorId])) {
                unset($groups[$vendorId]);
            }
        }

        return ['vendors' => $groups];
    }

    private function write(array $cart): void
    {
        if ($cart['vendors'] === []) {
            session()->forget(self::SESSION_KEY);

            return;
        }

        session()->put(self::SESSION_KEY, $cart);
    }

    private function clamp(int $quantity): int
    {
        return max(1, min((int) config('binalbagan.max_item_quantity', 20), $quantity));
    }
}
