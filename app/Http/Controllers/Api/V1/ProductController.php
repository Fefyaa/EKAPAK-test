<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use Illuminate\Cache\TaggableStore;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Cache;

class ProductController extends Controller
{
    private const CACHE_TTL = 300;
    private const CACHE_TAG = 'products';
    private const PER_PAGE  = 15;

    public function index(Request $request): AnonymousResourceCollection
    {
        $category = $request->string('category')->toString() ?: null;
        $search   = $request->string('search')->toString() ?: null;
        $page     = $request->integer('page', 1);

        $cacheKey = "products:list:{$category}:{$search}:{$page}";

        $products = $this->cache()->remember(
            $cacheKey,
            self::CACHE_TTL,
            fn () => Product::query()
                ->when($category, fn ($q) => $q->byCategory($category))
                ->when($search, fn ($q) => $q->search($search))
                ->orderBy('name')
                ->paginate(self::PER_PAGE),
        );

        return ProductResource::collection($products);
    }

    /**
     * Returns tagged cache repository when the store supports tagging (Redis),
     * falls back to the default store (e.g. array in tests).
     */
    private function cache(): \Illuminate\Contracts\Cache\Repository
    {
        return Cache::getStore() instanceof TaggableStore
            ? Cache::tags([self::CACHE_TAG])
            : Cache::store();
    }
}
