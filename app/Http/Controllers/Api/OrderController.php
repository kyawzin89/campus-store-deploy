<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreOrderRequest;
use App\Http\Requests\UpdateOrderRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Services\CheckoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class OrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Order::class);
        $query = Order::with(['user:id,name,role', 'items.product' => fn ($q) => $q->withTrashed()]);

        if (! $request->user()->isAdmin()) {
            $query->where('user_id', $request->user()->id);
        }
        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }
        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where(fn ($q) => $q->where('id', 'like', "%{$search}%")->orWhereHas('user', fn ($uq) => $uq->where('name', 'like', "%{$search}%")));
        }

        $sort = in_array($request->query('sort'), ['created_at', 'total_amount', 'status', 'id'], true) ? $request->query('sort') : 'created_at';
        $dir = strtolower((string) $request->query('dir', 'desc')) === 'asc' ? 'asc' : 'desc';
        $paginated = $query->orderBy($sort, $dir)->paginate(min(max((int) $request->query('per_page', 15), 1), 100))->withQueryString();

        return response()->json([
            'orders' => OrderResource::collection($paginated->items()),
            'meta' => ['current_page' => $paginated->currentPage(), 'last_page' => $paginated->lastPage(), 'per_page' => $paginated->perPage(), 'total' => $paginated->total()],
        ]);
    }

    public function store(StoreOrderRequest $request, CheckoutService $checkoutService): JsonResponse
    {
        Gate::authorize('create', Order::class);
        $order = $checkoutService->processCheckout($request->user(), $request->validated()['items']);
        return response()->json(['message' => 'Order completed successfully.', 'order' => new OrderResource($order)], 201);
    }

    public function show(Order $order): JsonResponse
    {
        Gate::authorize('view', $order);
        return response()->json(['order' => new OrderResource($order->load(['user:id,name,role', 'items.product' => fn ($q) => $q->withTrashed()]))]);
    }

    public function update(UpdateOrderRequest $request, Order $order): JsonResponse
    {
        Gate::authorize('update', $order);
        $order->update($request->validated());
        Cache::forget('api.sales.summary');
        return response()->json(['message' => 'Order updated successfully.', 'order' => new OrderResource($order->fresh(['user:id,name,role', 'items.product']))]);
    }

    public function destroy(Order $order): JsonResponse
    {
        Gate::authorize('delete', $order);
        $order->delete();
        Cache::forget('api.sales.summary');
        return response()->json(['message' => 'Order deleted successfully.']);
    }

    public function summary(): JsonResponse
    {
        $payload = Cache::remember('api.sales.summary', 30, function () {
            $todayOrders = Order::whereDate('created_at', today())->where('status', 'completed');
            $topProducts = OrderItem::select('product_id', DB::raw('SUM(quantity) as total_sold'), DB::raw('SUM(quantity * unit_price) as revenue'))
                ->whereHas('order', fn ($q) => $q->whereDate('created_at', today())->where('status', 'completed'))
                ->groupBy('product_id')->orderByDesc('total_sold')->with(['product' => fn ($q) => $q->withTrashed()])->limit(5)->get();

            return [
                'date' => today()->toDateString(),
                'total_revenue' => round((float) $todayOrders->sum('total_amount'), 2),
                'total_orders' => $todayOrders->count(),
                'low_stock_count' => Product::where('stock_quantity', '<=', 5)->count(),
                'top_products' => $topProducts,
            ];
        });

        return response()->json($payload);
    }
}
