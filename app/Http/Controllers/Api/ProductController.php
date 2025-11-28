<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
class ProductController extends Controller
{
    //
    public function show(Product $product): JsonResponse
    {
        return response()->json([
            'id'              => $product->id,
            'name'            => $product->name,
            'price'           => $product->price,
            'available_stock' => $product->stock, // حاليًا مخزون متاح فعليًا
            'created_at'      => $product->created_at,
        ]);
    }
}
