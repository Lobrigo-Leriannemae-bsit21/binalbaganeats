<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\AddToCartRequest;
use App\Http\Requests\Customer\UpdateCartRequest;
use App\Models\MenuItem;
use App\Services\CartService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

class CartController extends Controller
{
    public function __construct(private readonly CartService $cart)
    {
    }

    public function index(): View
    {
        $groups = $this->cart->groups();

        return view('customer.cart.index', [
            'groups' => $groups,
            'subtotal' => $groups->sum('subtotal'),
            'itemCount' => $groups->sum('itemCount'),
            'maxQuantity' => (int) config('binalbagan.max_item_quantity', 20),
        ]);
    }

    public function store(AddToCartRequest $request): RedirectResponse|JsonResponse
    {
        $data = $request->validated();

        $item = MenuItem::query()
            ->fromVisibleVendors()
            ->with('vendor.vendorProfile')
            ->findOrFail($data['menu_item_id']);

        if (! $item->isOrderable()) {
            $message = $item->is_available
                ? 'This store is currently closed.'
                : 'This item is currently unavailable.';

            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 422);
            }

            return back()->with('error', $message);
        }

        $this->cart->add($item, (int) $data['quantity']);
        $message = $item->item_name.' was added to your cart.';

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'cartCount' => $this->cart->count(),
            ]);
        }

        return back()->with('success', $message);
    }

    public function update(UpdateCartRequest $request, int $item): RedirectResponse
    {
        $this->cart->setQuantity($item, (int) $request->validated('quantity'));

        return redirect()->route('cart.index');
    }

    public function destroy(int $item): RedirectResponse
    {
        $this->cart->remove($item);

        return redirect()->route('cart.index')->with('success', 'Item removed from your cart.');
    }

    public function clear(): RedirectResponse
    {
        $this->cart->clear();

        return redirect()->route('cart.index')->with('success', 'Your cart is now empty.');
    }
}