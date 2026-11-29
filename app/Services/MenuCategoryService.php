<?php

namespace App\Services;

use App\Models\MenuItem;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Category helpers for ONE vendor's menu. Categories are plain text on each menu item. */
class MenuCategoryService
{
    /**
     * The suggested categories plus the vendor's own, in display order.
     *
     * @return Collection<int, string>
     */
    public function optionsFor(User $vendor): Collection
    {
        $own = $vendor->menuItems()->distinct()->pluck('category');
        $suggested = collect(config('binalbagan.category_order', []));

        return MenuItem::sortCategories($suggested->merge($own));
    }

    /**
     * Cleans a typed category and reuses the spelling of an existing or suggested one,
     * so typing "drinks" saves "Drinks" instead of creating a duplicate.
     */
    public function canonical(User $vendor, string $name): string
    {
        $name = trim((string) preg_replace('/\s+/', ' ', $name));

        $match = $this->optionsFor($vendor)
            ->first(fn (string $option) => mb_strtolower($option) === mb_strtolower($name));

        return $match ?? $name;
    }

    /**
     * One row per category with how many items it has.
     *
     * @return Collection<int, object{category: string, total: int, available: int}>
     */
    public function summaryFor(User $vendor): Collection
    {
        $rows = $vendor->menuItems()
            ->selectRaw('category, COUNT(*) as total, SUM(is_available) as available')
            ->groupBy('category')
            ->get()
            ->map(fn ($row) => (object) [
                'category' => $row->category,
                'total' => (int) $row->total,
                'available' => (int) $row->available,
            ]);

        return MenuItem::sortCategories($rows->pluck('category'))
            ->map(fn (string $name) => $rows->firstWhere('category', $name))
            ->filter()
            ->values();
    }

    /**
     * Renames a category on all of THIS vendor's items. If the new name already exists,
     * the two categories are combined.
     *
     * @return int How many items were changed.
     */
    public function rename(User $vendor, string $from, string $to): int
    {
        return DB::transaction(
            fn () => $vendor->menuItems()->where('category', $from)->update(['category' => $to])
        );
    }
}