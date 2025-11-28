<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Hold;
use App\Models\Order;
use App\Models\PaymentWebhook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PaymentWebhookTest extends TestCase
{
    use RefreshDatabase;

    /** @test */
    public function it_marks_order_as_paid_and_is_idempotent_for_same_webhook_key()
    {
        $product = Product::create([
            'name'  => 'Flash Sale Product',
            'stock' => 8,   // نفترض قبل الـ hold كان 10 واتحجز 2
            'price' => 50,
        ]);

        $hold = Hold::create([
            'product_id' => $product->id,
            'qty'        => 2,
            'expires_at' => Carbon::now()->addMinutes(2),
            'used'       => true,
        ]);

        $order = Order::create([
            'hold_id'     => $hold->id,
            'status'      => 'pending',
            'total_price' => 100,
        ]);

        $payload = [
            'order_id'        => $order->id,
            'status'          => 'success',
            'idempotency_key' => 'pay-123',
        ];

        // أول مرة
        $response1 = $this->postJson('/api/payments/webhook', $payload);
        $response1->assertStatus(200)
            ->assertJson([
                'order_id'       => $order->id,
                'order_status'   => 'paid',
                'idempotent_hit' => false,
            ]);

        // تاني مرة بنفس المفتاح
        $response2 = $this->postJson('/api/payments/webhook', $payload);
        $response2->assertStatus(200)
            ->assertJson([
                'order_id'       => $order->id,
                'order_status'   => 'paid',
                'idempotent_hit' => true,
            ]);

        $order->refresh();

        // اتأكدنا إنه Paid
        $this->assertEquals('paid', $order->status);

        // وواحد بس PaymentWebhook بنفس المفتاح
        $this->assertEquals(1, PaymentWebhook::where('idempotency_key', 'pay-123')->count());
    }

    /** @test */
    public function it_does_not_cancel_paid_order_when_failed_webhook_arrives_later()
    {
        $product = Product::create([
            'name'  => 'Flash Sale Product',
            'stock' => 8,
            'price' => 50,
        ]);

        $hold = Hold::create([
            'product_id' => $product->id,
            'qty'        => 2,
            'expires_at' => Carbon::now()->addMinutes(2),
            'used'       => true,
        ]);

        $order = Order::create([
            'hold_id'     => $hold->id,
            'status'      => 'pending',
            'total_price' => 100,
        ]);

        // Webhook أول: success
        $this->postJson('/api/payments/webhook', [
            'order_id'        => $order->id,
            'status'          => 'success',
            'idempotency_key' => 'pay-ok',
        ])->assertStatus(200);

        $order->refresh();
        $this->assertEquals('paid', $order->status);

        // Webhook تاني متأخر: failed
        $this->postJson('/api/payments/webhook', [
            'order_id'        => $order->id,
            'status'          => 'failed',
            'idempotency_key' => 'pay-fail-late',
        ])->assertStatus(200);

        $order->refresh();

        // لسه Paid وما اتلغاش
        $this->assertEquals('paid', $order->status);
    }
}
