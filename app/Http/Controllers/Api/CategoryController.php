<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCategoryRequest;
use App\Http\Requests\UpdateCategoryRequest;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;

class CategoryController extends Controller
{
    public function index(): JsonResponse
    {
        Gate::authorize('viewAny', Category::class);
        $categories = Cache::remember('api.categories.index', 60, fn () => Category::withCount('products')->orderBy('name')->get());
        return response()->json(['categories' => CategoryResource::collection($categories)]);
    }

    public function store(StoreCategoryRequest $request): JsonResponse
    {
        Gate::authorize('create', Category::class);
        $category = Category::create($request->validated());
        Cache::forget('api.categories.index');
        return response()->json(['message' => 'Category created successfully.', 'category' => new CategoryResource($category)], 201);
    }

    public function show(Category $category): JsonResponse
    {
        Gate::authorize('view', $category);
        return response()->json(['category' => new CategoryResource($category->load('products'))]);
    }

    public function update(UpdateCategoryRequest $request, Category $category): JsonResponse
    {
        Gate::authorize('update', $category);
        $category->update($request->validated());
        Cache::forget('api.categories.index');
        return response()->json(['message' => 'Category updated successfully.', 'category' => new CategoryResource($category)]);
    }

    public function destroy(Category $category): JsonResponse
    {
        Gate::authorize('delete', $category);
        if ($category->products()->exists()) {
            return response()->json(['message' => 'Cannot delete a category that still has active products.'], 422);
        }
        $category->delete();
        Cache::forget('api.categories.index');
        return response()->json(['message' => 'Category deleted successfully.']);
    }
}
