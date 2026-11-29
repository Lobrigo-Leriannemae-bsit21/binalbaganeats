<?php

namespace App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Vendor\RenameCategoryRequest;
use App\Services\MenuCategoryService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    public function __construct(private readonly MenuCategoryService $categories)
    {
    }

    public function index(Request $request): View
    {
        return view('vendor.categories.index', [
            'categories' => $this->categories->summaryFor($request->user()),
        ]);
    }

    public function rename(RenameCategoryRequest $request): RedirectResponse
    {
        $vendor = $request->user();

        $from = $request->validated('category');
        $to = $this->categories->canonical($vendor, $request->validated('new_name'));

        if ($from === $to) {
            return redirect()->route('vendor.categories.index')->with('status', 'The category name is unchanged.');
        }

        $merging = $vendor->menuItems()->where('category', $to)->exists();
        $changed = $this->categories->rename($vendor, $from, $to);

        return redirect()->route('vendor.categories.index')->with(
            'success',
            $merging
                ? "“{$from}” was combined into “{$to}” ({$changed} items moved)."
                : "“{$from}” was renamed to “{$to}” ({$changed} items updated)."
        );
    }
}