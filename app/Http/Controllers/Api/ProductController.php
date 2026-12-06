<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;

class ProductController extends Controller
{
    public function index(Request $request, ?Category $category = null): JsonResponse
    {
        Gate::authorize('viewAny', Product::class);
        $query = Product::with(['category', 'suppliers']);

        if ($category) {
            $query->where('category_id', $category->id);
        } elseif ($request->filled('category_id')) {
            $query->where('category_id', $request->integer('category_id'));
        }
        if ($request->filled('search')) {
            $query->where('name', 'like', '%' . $request->string('search')->toString() . '%');
        }
        if ($request->boolean('low_stock')) {
            $query->where('stock_quantity', '<=', 5);
        }

        $sort = in_array($request->query('sort'), ['name', 'price', 'stock_quantity', 'created_at'], true) ? $request->query('sort') : 'name';
        $dir = strtolower((string) $request->query('dir', 'asc')) === 'desc' ? 'desc' : 'asc';
        $paginated = $query->orderBy($sort, $dir)->paginate(min(max((int) $request->query('per_page', 15), 1), 100))->withQueryString();

        return response()->json([
            'products' => ProductResource::collection($paginated->items()),
            'meta' => ['current_page' => $paginated->currentPage(), 'last_page' => $paginated->lastPage(), 'per_page' => $paginated->perPage(), 'total' => $paginated->total()],
            'low_stock_count' => Product::where('stock_quantity', '<=', 5)->count(),
        ]);
    }

    public function store(StoreProductRequest $request, ?Category $category = null): JsonResponse
    {
        Gate::authorize('create', Product::class);
        $data = $request->validated();
        if ($category) { $data['category_id'] = $category->id; }
        $product = Product::create($data)->load(['category', 'suppliers']);
        Cache::forget('api.categories.index');
        return response()->json(['message' => 'Product created successfully.', 'product' => new ProductResource($product)], 201);
    }

    public function show(Product $product): JsonResponse
    {
        Gate::authorize('view', $product);
        return response()->json(['product' => new ProductResource($product->load(['category', 'suppliers']))]);
    }

    public function update(UpdateProductRequest $request, Product $product): JsonResponse
    {
        Gate::authorize('update', $product);
        $product->update($request->validated());
        Cache::forget('api.categories.index');
        return response()->json(['message' => 'Product updated successfully.', 'product' => new ProductResource($product->fresh(['category', 'suppliers']))]);
    }

    public function destroy(Product $product): JsonResponse
    {
        Gate::authorize('delete', $product);
        $product->delete();
        Cache::forget('api.categories.index');
        return response()->json(['message' => 'Product archived successfully.']);
    }
}
