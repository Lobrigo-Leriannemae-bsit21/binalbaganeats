<?php

namespace Tests\Unit;

use App\Models\MenuItem;
use App\Services\CartService;
use Tests\TestCase;

class CartServiceTest extends TestCase
{
    public function test_cart_can_hold_multiple_stores_and_clear_one_without_losing_the_other(): void
    {
        session()->put('cart', [
            'vendor_id' => 11,
            'items' => [101 => 2],
        ]);

        $item = new MenuItem();
        $item->id = 202;
        $item->vendor_id = 22;

        $cart = new CartService();
        $cart->add($item, 3);

        $this->assertSame(5, $cart->count());
        $this->assertSame([
            'vendors' => [
                11 => [101 => 2],
                22 => [202 => 3],
            ],
        ], session()->get('cart'));

        $cart->clearVendor(11);

        $this->assertSame(3, $cart->count());
        $this->assertSame([
            'vendors' => [
                22 => [202 => 3],
            ],
        ], session()->get('cart'));
    }

    public function test_adding_more_of_an_item_updates_only_its_store_quantity(): void
    {
        $item = new MenuItem();
        $item->id = 202;
        $item->vendor_id = 22;

        $cart = new CartService();
        $cart->add($item, 2);
        $cart->add($item, 1);

        $this->assertSame(3, $cart->count());
        $this->assertSame([
            'vendors' => [
                22 => [202 => 3],
            ],
        ], session()->get('cart'));
    }
}
