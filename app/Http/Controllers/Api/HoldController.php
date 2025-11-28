<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Hold;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use App\Models\Product;

class HoldController extends Controller
{
    //
    public function store(Request $request): JsonResponse
    {
        // 1) Validation
        $data = $request->validate([
            'product_id' => ['required', 'exists:products,id'],
            'qty'        => ['required', 'integer', 'min:1'],
        ]);

        $qty = (int) $data['qty'];
        $productId = (int) $data['product_id'];

        // 2) نستخدم Transaction + lockForUpdate لمنع السباق بين الطلبات المتوازية
        $hold = DB::transaction(function () use ($productId, $qty) {
            // نجيب المنتج ونقفله للكتابة لحد ما الترانزاكشن تخلص
            $product = Product::where('id', $productId)
                ->lockForUpdate()
                ->firstOrFail();

            // نتأكد إن فيه مخزون كافي
            if ($product->stock < $qty) {
                abort(422, 'Not enough stock available for this product.');
            }

            // نقلل المخزون المتاح
            $product->stock -= $qty;
            $product->save();

            // نعمل hold لمدة 2 دقيقة
            $expiresAt = Carbon::now()->addMinutes(2);

            return Hold::create([
                'product_id' => $product->id,
                'qty'        => $qty,
                'expires_at' => $expiresAt,
                'used'       => false,
            ]);
        });

        // 3) نرجّع Response للعميل
        return response()->json([
            'hold_id'    => $hold->id,
            'product_id' => $hold->product_id,
            'qty'        => $hold->qty,
            'expires_at' => $hold->expires_at->toIso8601String(),
        ], 201);
    }
}
