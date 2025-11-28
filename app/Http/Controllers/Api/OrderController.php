<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use App\Models\Hold;
use App\Models\Product;


class OrderController extends Controller
{
    //
    public function store(Request $request): JsonResponse
    {
        // 1) Validation
        $data = $request->validate([
            'hold_id' => ['required', 'exists:holds,id'],
        ]);

        $holdId = (int) $data['hold_id'];

        // 2) نستخدم Transaction + lockForUpdate على الـ hold
        $order = DB::transaction(function () use ($holdId) {
            // نجيب الـ hold و نقفله للكتابة لحد ما الترانزاكشن تخلص
            $hold = Hold::with('product')
                ->where('id', $holdId)
                ->lockForUpdate()
                ->firstOrFail();

            // لو الـ hold مستخدم قبل كده
            if ($hold->used) {
                abort(422, 'This hold has already been used to create an order.');
            }

            // لو الـ hold منتهي
            if ($hold->isExpired()) {
                abort(422, 'This hold has expired.');
            }

            // نحسب السعر الكلي = سعر المنتج × الكمية
            $totalPrice = $hold->qty * $hold->product->price;

            // نعمل الـ order بحالة pending
            $order = Order::create([
                'hold_id'     => $hold->id,
                'status'      => 'pending',
                'total_price' => $totalPrice,
            ]);

            // نعلّم الـ hold إنه اتستخدم عشان مايتعملش بيه order تاني
            $hold->used = true;
            $hold->save();

            return $order;
        });

        // 3) نرجّع Response للعميل
        return response()->json([
            'id'          => $order->id,
            'status'      => $order->status,
            'total_price' => $order->total_price,
            'hold_id'     => $order->hold_id,
            'created_at'  => $order->created_at,
        ], 201);
    }
}
