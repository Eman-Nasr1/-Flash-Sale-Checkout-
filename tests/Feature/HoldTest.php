<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Hold;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HoldTest extends TestCase
{
    use RefreshDatabase;

    /** @test */
    public function it_does_not_oversell_when_multiple_holds_hit_stock_boundary()
    {
        // نجهز منتج عليه 10 قطع
        $product = Product::create([
            'name'  => 'Flash Sale Product',
            'stock' => 10,
            'price' => 100,
        ]);

        $successfulHolds = 0;
        $failedHolds     = 0;

        // نحاول نعمل 5 holds كل واحد عايز 3 قطع
        foreach (range(1, 5) as $i) {
            $response = $this->postJson('/api/holds', [
                'product_id' => $product->id,
                'qty'        => 3,
            ]);

            if ($response->status() === 201) {
                $successfulHolds++;
            } else {
                $failedHolds++;
            }
        }

        // عدد المحاولات الكلي = 5
        $this->assertEquals(5, $successfulHolds + $failedHolds);

        // في أحسن الأحوال: 3 holds × 3 = 9، الرابعة والخامسة لازم تفشل
        $this->assertLessThanOrEqual(3, $successfulHolds);
        $this->assertGreaterThanOrEqual(2, $failedHolds);

        // نتأكد إن الـ stock عمره ما بيبقى بالسالب
        $product->refresh();
        $this->assertGreaterThanOrEqual(0, $product->stock);

        // نتأكد إن مجموع الكميات اللي في holds + stock الحالي = 10
        $totalHeldQty = Hold::sum('qty');
        $this->assertEquals(10, $totalHeldQty + $product->stock);
    }
}
