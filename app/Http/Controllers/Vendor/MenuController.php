<?php

namespace App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Vendor\MenuItemRequest;
use App\Models\MenuItem;
use App\Services\MenuCategoryService;
use App\Support\Search;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Every query starts from the SIGNED-IN vendor's own menu ($vendor->menuItems()), so another
 * vendor's items can never be read, changed or deleted: they simply are not found (404).
 */
class MenuController extends Controller
{
    private const IMAGE_FOLDER = 'menu-images';

    public function __construct(private readonly MenuCategoryService $categories)
    {
    }

    public function index(Request $request): View
    {
        $vendor = $request->user();

        $q = Search::clean($request->query('q'));
        $category = Search::clean($request->query('category'));
        $availability = in_array($request->query('availability'), ['available', 'unavailable'], true)
            ? $request->query('availability')
            : null;

        $items = $vendor->menuItems()
            ->withCount('orderItems')
            ->when($q, function ($query, string $term) {
                $like = Search::like($term);

                $query->where(fn ($w) => $w
                    ->where('item_name', 'like', $like)
                    ->orWhere('description', 'like', $like));
            })
            ->when($category, fn ($query, string $value) => $query->where('category', $value))
            ->when($availability, fn ($query, string $value) => $query->where('is_available', $value === 'available'))
            ->orderBy('category')
            ->orderBy('item_name')
            ->paginate(12)
            ->withQueryString();

        return view('vendor.menu.index', [
            'items' => $items,
            'categories' => $this->categories->summaryFor($vendor)->pluck('category'),
            'totals' => [
                'all' => $vendor->menuItems()->count(),
                'available' => $vendor->menuItems()->where('is_available', true)->count(),
            ],
            'q' => $q,
            'category' => $category,
            'availability' => $availability,
        ]);
    }

    public function create(Request $request): View
    {
        return view('vendor.menu.form', [
            'item' => new MenuItem(['prep_time' => 15, 'is_available' => true]),
            'categories' => $this->categories->optionsFor($request->user()),
        ]);
    }

    public function store(MenuItemRequest $request): RedirectResponse
    {
        $vendor = $request->user();

        $data = $request->menuData();
        $data['category'] = $this->categories->canonical($vendor, $request->categoryName());

        // Stored on the public disk under a random, server-chosen name.
        $path = $request->hasFile('menu_image')
            ? $request->file('menu_image')->store(self::IMAGE_FOLDER, 'public')
            : null;

        $data['menu_image'] = $path;

        try {
            // vendor_id is set by the relationship, never by the browser.
            $item = $vendor->menuItems()->create($data);
        } catch (Throwable $e) {
            $this->deleteImage($path);

            throw $e;
        }

        return redirect()->route('vendor.menu.index')
            ->with('success', '“'.$item->item_name.'” was added to your menu.');
    }

    public function edit(Request $request, int $menuItem): View
    {
        $vendor = $request->user();

        return view('vendor.menu.form', [
            'item' => $vendor->menuItems()->findOrFail($menuItem),
            'categories' => $this->categories->optionsFor($vendor),
        ]);
    }

    public function update(MenuItemRequest $request, int $menuItem): RedirectResponse
    {
        $vendor = $request->user();
        $item = $vendor->menuItems()->findOrFail($menuItem);

        $data = $request->menuData();
        $data['category'] = $this->categories->canonical($vendor, $request->categoryName());

        $old = $item->menu_image;
        $new = null;

        if ($request->hasFile('menu_image')) {
            $new = $request->file('menu_image')->store(self::IMAGE_FOLDER, 'public');
            $data['menu_image'] = $new;
        } elseif ($request->boolean('remove_image')) {
            $data['menu_image'] = null;
        }

        try {
            $item->update($data);
        } catch (Throwable $e) {
            $this->deleteImage($new);

            throw $e;
        }

        // The image was replaced or removed, so the old file is no longer needed.
        if (array_key_exists('menu_image', $data)) {
            $this->deleteImage($old);
        }

        return redirect()->route('vendor.menu.index')
            ->with('success', '“'.$item->item_name.'” was updated.');
    }

    public function availability(Request $request, int $menuItem): RedirectResponse
    {
        $validated = $request->validate(['is_available' => ['required', 'boolean']]);

        $item = $request->user()->menuItems()->findOrFail($menuItem);
        $available = (bool) $validated['is_available'];

        $item->update(['is_available' => $available]);

        return back()->with(
            'success',
            '“'.$item->item_name.'” is now '.($available ? 'available.' : 'unavailable. Customers can no longer order it.')
        );
    }

    /**
     * Never-ordered items are deleted. Items that appear in any order are switched off instead,
     * because the order history still needs them (the database blocks deleting them anyway).
     */
    public function destroy(Request $request, int $menuItem): RedirectResponse
    {
        $item = $request->user()->menuItems()->findOrFail($menuItem);

        if (! $item->orderItems()->exists()) {
            try {
                DB::transaction(fn () => $item->delete());

                $this->deleteImage($item->menu_image);

                return redirect()->route('vendor.menu.index')
                    ->with('success', '“'.$item->item_name.'” was deleted.');
            } catch (QueryException $e) {
                // A customer ordered it a moment ago (foreign key block). Fall through and switch it off.
                if ((int) ($e->errorInfo[1] ?? 0) !== 1451) {
                    throw $e;
                }
            }
        }

        $item->update(['is_available' => false]);

        return redirect()->route('vendor.menu.index')->with(
            'status',
            '“'.$item->item_name.'” has been ordered before, so it was switched off instead of deleted. Your order history stays complete.'
        );
    }

    /** Deletes a file only if it lives in our own menu image folder. */
    private function deleteImage(?string $path): void
    {
        if ($path && str_starts_with($path, self::IMAGE_FOLDER.'/')) {
            Storage::disk('public')->delete($path);
        }
    }
}