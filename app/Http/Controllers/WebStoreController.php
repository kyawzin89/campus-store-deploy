<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Services\PromptPayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class WebStoreController extends Controller
{
    public function showLogin(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('pos.index');
        }

        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (Auth::attempt($credentials)) {
            $request->session()->regenerate();

            return redirect()->intended(route('pos.index'));
        }

        return back()
            ->withErrors(['email' => 'Invalid staff email or password.'])
            ->onlyInput('email');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function pos(Request $request): View
    {
        $query = Product::with('category')->orderBy('name');

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where('name', 'like', "%{$search}%");
        }

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->integer('category_id'));
        }

        $products = $query->get();
        $categories = Category::orderBy('name')->get();
        $recentOrders = Order::with(['user', 'items.product' => fn ($q) => $q->withTrashed()])
            ->when(! $request->user()->isAdmin(), fn ($q) => $q->where('user_id', $request->user()->id))
            ->latest()
            ->limit(5)
            ->get();

        $promptPayId = config('services.promptpay.id', '0812345678');
        $merchantName = config('services.promptpay.merchant_name', 'CAMPUS STORE POS');

        $allTodayOrders = Order::whereDate('created_at', today())->get();
        $todayOrders = $allTodayOrders->where('status', '!=', 'voided');
        $topItemRow = OrderItem::selectRaw('product_id, SUM(quantity) as total_qty')
            ->whereHas('order', fn ($q) => $q->whereDate('created_at', today())->where('status', '!=', 'voided'))
            ->groupBy('product_id')
            ->orderByDesc('total_qty')
            ->with(['product' => fn ($q) => $q->withTrashed()])
            ->first();

        $todayStats = [
            'revenue' => (float) $todayOrders->sum('total_amount'),
            'orders_count' => $todayOrders->count(),
            'voided_count' => $allTodayOrders->where('status', 'voided')->count(),
            'cash_total' => (float) $todayOrders->where('payment_method', 'cash')->sum('total_amount'),
            'promptpay_total' => (float) $todayOrders->where('payment_method', 'promptpay')->sum('total_amount'),
            'top_item' => $topItemRow && $topItemRow->product
                ? $topItemRow->product->name . " ({$topItemRow->total_qty} sold)"
                : 'No sales yet today',
        ];

        return view('pos.index', compact('products', 'categories', 'recentOrders', 'promptPayId', 'merchantName', 'todayStats'));
    }

    public function generatePromptPayQr(Request $request, PromptPayService $promptPay): JsonResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
        ]);

        $amount = round((float) $validated['amount'], 2);

        return response()->json([
            'payload' => $promptPay->generatePayload($amount),
            'amount' => number_format($amount, 2),
            'promptpay_id' => config('services.promptpay.id', '0812345678'),
            'merchant_name' => config('services.promptpay.merchant_name', 'CAMPUS STORE POS'),
        ]);
    }

    public function checkout(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'cart_json' => ['required', 'string'],
            'payment_method' => ['nullable', 'in:cash,promptpay'],
            'cash_received' => ['nullable', 'numeric', 'min:0'],
        ]);

        $paymentMethod = $validated['payment_method'] ?? 'cash';
        $rawItems = json_decode($validated['cart_json'], true);

        if (! is_array($rawItems) || count($rawItems) === 0) {
            return back()->with('error', 'Your cart is empty. Add at least one item before checking out.');
        }

        try {
            $order = DB::transaction(function () use ($request, $rawItems, $paymentMethod) {
                $totalAmount = 0;
                $linePayloads = [];

                foreach ($rawItems as $item) {
                    $productId = (int) ($item['product_id'] ?? 0);
                    $qty = (int) ($item['quantity'] ?? 0);

                    if ($qty < 1) {
                        continue;
                    }

                    $product = Product::where('id', $productId)->lockForUpdate()->first();

                    if (! $product || $product->stock_quantity < $qty) {
                        $available = $product ? $product->stock_quantity : 0;
                        $name = $product ? $product->name : 'Unknown item';
                        throw new \RuntimeException("Insufficient stock for {$name} (Available: {$available}, Requested: {$qty}).");
                    }

                    $unitPrice = (float) $product->price;
                    $totalAmount += $unitPrice * $qty;

                    $product->decrement('stock_quantity', $qty);

                    $linePayloads[] = [
                        'product_id' => $product->id,
                        'quantity' => $qty,
                        'unit_price' => $unitPrice,
                    ];
                }

                if (empty($linePayloads)) {
                    throw new \RuntimeException('No valid items in cart.');
                }

                $finalTotal = round($totalAmount, 2);

                if ($paymentMethod === 'cash' && isset($validated['cash_received']) && $validated['cash_received'] !== null) {
                    $cashPaid = round((float) $validated['cash_received'], 2);
                    if ($cashPaid < $finalTotal) {
                        throw new \RuntimeException("Insufficient cash received (฿" . number_format($cashPaid, 2) . " paid for ฿" . number_format($finalTotal, 2) . " total).");
                    }
                }

                $order = Order::create([
                    'user_id' => $request->user()->id,
                    'total_amount' => $finalTotal,
                    'payment_method' => $paymentMethod,
                    'status' => 'completed',
                ]);

                foreach ($linePayloads as $payload) {
                    $order->items()->create($payload);
                }

                return $order;
            });

            $methodLabel = $order->payment_method === 'promptpay' ? 'Thai PromptPay QR' : 'Cash';
            $changeSummary = '';
            if ($order->payment_method === 'cash' && isset($validated['cash_received']) && $validated['cash_received'] !== null) {
                $cashPaid = round((float) $validated['cash_received'], 2);
                $changeDue = max(0, round($cashPaid - (float) $order->total_amount, 2));
                $changeSummary = " | Paid: ฿" . number_format($cashPaid, 2) . " | Change: ฿" . number_format($changeDue, 2);
            }

            return redirect()
                ->route('pos.index')
                ->with('success', "Order #{$order->id} paid via {$methodLabel}! Total: ฿" . number_format($order->total_amount, 2) . $changeSummary);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function voidOrder(Order $order): RedirectResponse
    {
        $this->authorize('void', $order);

        if ($order->status === 'voided') {
            return back()->with('error', "Order #{$order->id} is already voided.");
        }

        DB::transaction(function () use ($order) {
            $order->load('items');

            foreach ($order->items as $item) {
                $product = Product::withTrashed()->where('id', $item->product_id)->lockForUpdate()->first();
                if ($product) {
                    $product->increment('stock_quantity', $item->quantity);
                }
            }

            $order->update(['status' => 'voided']);
        });

        return redirect()
            ->route('pos.index')
            ->with('success', "Order #{$order->id} has been voided and all item stock quantities were restored.");
    }

    public function removeOrderItem(Order $order, OrderItem $item): RedirectResponse
    {
        $this->authorize('void', $order);

        if ($item->order_id !== $order->id) {
            abort(404);
        }

        $removedLabel = '';
        $orderVoided = false;

        DB::transaction(function () use ($order, $item, &$removedLabel, &$orderVoided) {
            $product = Product::withTrashed()->where('id', $item->product_id)->lockForUpdate()->first();
            $itemName = $product ? $product->name : 'Item';
            $removedLabel = "{$itemName} x{$item->quantity}";

            if ($product) {
                $product->increment('stock_quantity', $item->quantity);
            }

            $refundAmount = round((float) $item->unit_price * $item->quantity, 2);
            $item->delete();

            $remainingCount = $order->items()->count();
            if ($remainingCount === 0) {
                $order->update([
                    'total_amount' => 0,
                    'status' => 'voided',
                ]);
                $orderVoided = true;
            } else {
                $newTotal = max(0, round((float) $order->total_amount - $refundAmount, 2));
                $order->update(['total_amount' => $newTotal]);
            }
        });

        $msg = $orderVoided
            ? "Removed {$removedLabel} (last item) — Order #{$order->id} is now voided and stock was restored."
            : "Removed {$removedLabel} from Order #{$order->id}, updated total, and restored stock.";

        return redirect()->route('pos.index')->with('success', $msg);
    }

    public function inventory(Request $request): View
    {
        $query = Product::with('category')->orderBy('stock_quantity');

        if ($request->boolean('low_stock')) {
            $query->where('stock_quantity', '<=', 5);
        }

        $products = $query->get();
        $categories = Category::orderBy('name')->get();
        $lowStockCount = Product::where('stock_quantity', '<=', 5)->count();

        $todayRevenue = (float) Order::whereDate('created_at', today())
            ->where('status', 'completed')
            ->sum('total_amount');

        $todayOrdersCount = Order::whereDate('created_at', today())
            ->where('status', 'completed')
            ->count();

        $topProducts = OrderItem::select('product_id', DB::raw('SUM(quantity) as total_sold'), DB::raw('SUM(quantity * unit_price) as revenue'))
            ->whereHas('order', fn ($q) => $q->whereDate('created_at', today())->where('status', 'completed'))
            ->groupBy('product_id')
            ->orderByDesc('total_sold')
            ->with(['product' => fn ($q) => $q->withTrashed()])
            ->limit(5)
            ->get();

        return view('admin.inventory', compact(
            'products',
            'categories',
            'lowStockCount',
            'todayRevenue',
            'todayOrdersCount',
            'topProducts'
        ));
    }

    public function storeProduct(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'category_id' => ['required', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:255'],
            'price' => ['required', 'numeric', 'min:0'],
            'stock_quantity' => ['required', 'integer', 'min:0'],
        ]);

        $cleanName = trim($validated['name']);
        $existing = Product::whereRaw('LOWER(name) = ?', [mb_strtolower($cleanName)])->first();

        if ($existing) {
            return back()
                ->withInput()
                ->with('error', "Product '{$existing->name}' already exists (฿" . number_format((float) $existing->price, 2) . "). Update its price or stock in the inventory list below instead of adding a duplicate.");
        }

        $validated['name'] = $cleanName;
        Product::create($validated);

        return back()->with('success', "Added '{$cleanName}' to inventory.");
    }

    public function updateProduct(Request $request, Product $product): RedirectResponse
    {
        $validated = $request->validate([
            'price' => ['required', 'numeric', 'min:0'],
            'stock_quantity' => ['required', 'integer', 'min:0'],
        ]);

        $product->update($validated);

        return back()->with('success', "Updated {$product->name}.");
    }

    public function destroyProduct(Product $product): RedirectResponse
    {
        $product->delete();

        return back()->with('success', "Archived {$product->name} (past receipts preserved).");
    }
}
