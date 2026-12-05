<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Support\StorefrontProduct;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class FavoriteController extends Controller
{
    public function index(Request $request)
    {
        if (! $request->user()) {
            if ($request->wantsJson()) {
                return response()->json(['ok' => false, 'error' => 'Please sign in.'], 401);
            }

            // "reason" lets the sign-in page say why the guest was sent there (see account.blade.php).
            return redirect()->route('account', ['redirect' => '/favorites', 'reason' => 'favorites']);
        }

        // visible(): favorites of a switched-off brand stay saved but are hidden until the brand is ON again.
        $products = $request->user()->favoriteProducts()
            ->visible()
            ->with('brand')
            ->orderByDesc('favorites.created_at')
            ->get()
            ->map(fn (Product $p) => StorefrontProduct::from($p));

        if ($request->wantsJson()) {
            return response()->json($products);
        }

        return view('favorites', ['products' => $products]);
    }

    public function toggle(Request $request)
    {
        if (! $request->user()) {
            return response()->json(['ok' => false, 'error' => 'Please sign in to save favorites.'], 401);
        }

        $validator = Validator::make($request->all(), [
            'product_id' => ['required', 'integer', 'exists:products,id'],
        ]);

        if ($validator->fails()) {
            return response()->json(['ok' => false, 'error' => $validator->errors()->first()], 422);
        }

        $productId = $validator->validated()['product_id'];

        if (! Product::visible()->whereKey($productId)->exists()) {
            return response()->json(['ok' => false, 'error' => 'This product is no longer available.'], 422);
        }

        $favorites = $request->user()->favoriteProducts();

        if ($favorites->where('product_id', $productId)->exists()) {
            $favorites->detach($productId);

            return response()->json(['ok' => true, 'favorited' => false]);
        }

        $favorites->attach($productId);

        return response()->json(['ok' => true, 'favorited' => true]);
    }
}
