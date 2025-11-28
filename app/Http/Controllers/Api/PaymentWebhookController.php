<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\PaymentWebhook;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use App\Models\Order;
use App\Models\Hold;
use App\Models\Product;

class PaymentWebhookController extends Controller
{
    //
    public function handle(Request $request): JsonResponse
    {
        // 1) Validation
        $data = $request->validate([
            'order_id'        => ['required', 'integer', 'exists:orders,id'],
            'status'          => ['required', 'in:success,failed'],
            'idempotency_key' => ['required', 'string'],
        ]);

        $orderId        = (int) $data['order_id'];
        $status         = $data['status'];
        $idempotencyKey = $data['idempotency_key'];

        $result = DB::transaction(function () use ($orderId, $status, $idempotencyKey, $request) {
            // 2) نجيب أو ننشئ سجل الـ webhook ونقفله بالـ lockForUpdate عشان يبقى Idempotent
            $webhook = PaymentWebhook::where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($webhook && $webhook->processed_at) {
                // اتعالج قبل كده → منرجعش نعمل حاجة
                return [
                    'webhook' => $webhook,
                    'order'   => $webhook->order,
                    'reused'  => true,
                ];
            }

            if (! $webhook) {
                $webhook = PaymentWebhook::create([
                    'order_id'        => $orderId,
                    'idempotency_key' => $idempotencyKey,
                    'status'          => $status,
                    'payload'         => $request->all(),
                ]);
            } else {
                // لو كان موجود بس لسه متعالجش
                $webhook->order_id = $orderId;
                $webhook->status   = $status;
                $webhook->payload  = $request->all();
            }

            // 3) نجيب الـ order ونقفله برضه
            $order = Order::with(['hold.product'])
                ->lockForUpdate()
                ->findOrFail($orderId);

            // لو order خلاص Paid و الـ status الجديد success برضه → خلاص
            if ($order->status === 'paid' && $status === 'success') {
                $webhook->processed_at = Carbon::now();
                $webhook->save();

                return [
                    'webhook' => $webhook,
                    'order'   => $order,
                    'reused'  => true,
                ];
            }

            // 4) نطبق الـ logic بتاع الدفع
            if ($status === 'success') {
                // ✅ دفعة ناجحة → لو مش مدفوع بالفعل نخليه paid
                if ($order->status !== 'paid') {
                    $order->status = 'paid';
                    $order->save();
                }
            } else {
                // ❌ فشل في الدفع → نلغي الطلب ونرجع الـ stock *فقط* لو كان لسه pending
                if ($order->status === 'pending') {
                    $order->status = 'canceled';
                    $order->save();

                    $hold = $order->hold; // already loaded
                    if ($hold && ! $hold->isExpired()) {
                        $product = $hold->product;
                        if ($product) {
                            $product->stock += $hold->qty;
                            $product->save();
                        }
                    }
                }
            }


            $webhook->processed_at = Carbon::now();
            $webhook->save();

            return [
                'webhook' => $webhook,
                'order'   => $order,
                'reused'  => false,
            ];
        });

        return response()->json([
            'idempotency_key' => $result['webhook']->idempotency_key,
            'order_id'        => $result['order']->id,
            'order_status'    => $result['order']->status,
            'total_price'     => $result['order']->total_price,
            'idempotent_hit'  => $result['reused'], // true لو الـ request كان مكرر
        ]);
    }
}
