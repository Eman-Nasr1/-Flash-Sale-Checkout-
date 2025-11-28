<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Hold;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class HoldExpiryTest extends TestCase
{
    use RefreshDatabase;

    /** @test */
    public function it_releases_stock_when_expired_holds_are_processed()
    {
        // المنتج كان أصلاً 10، دلوقتي بعد حجز 4 بقى 6
        $product = Product::create([
            'name'  => 'Flash Sale Product',
            'stock' => 6,
            'price' => 100,
        ]);

        // Hold منتهية (expired) على 4 قطع، ومش مستخدمة في order
        $hold = Hold::create([
            'product_id' => $product->id,
            'qty'        => 4,
            'expires_at' => Carbon::now()->subMinutes(5),
            'used'       => false,
        ]);

        // نشغل الكوماند بتاع Expiry
        $this->artisan('holds:expire')->assertSuccessful();

        $product->refresh();

        // نتأكد إن الـ stock رجع لـ 10 (6 + 4)
        $this->assertEquals(10, $product->stock);

        // الـ hold اتشال
        $this->assertFalse(Hold::whereKey($hold->id)->exists());
    }
}
