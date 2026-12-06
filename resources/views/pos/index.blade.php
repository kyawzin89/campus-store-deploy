@extends('layouts.app')

@section('title', 'POS Checkout — Campus Store')

@section('content')
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

    <!-- Left 2 Columns: Product Catalog -->
    <div class="lg:col-span-2 space-y-4">
        <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-4">
            <form method="GET" action="{{ route('pos.index') }}" class="flex flex-col sm:flex-row gap-3">
                <input type="text" name="search" value="{{ request('search') }}"
                       placeholder="Search product name..."
                       class="flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">

                <select name="category_id"
                        class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                    <option value="">All Categories</option>
                    @foreach($categories as $category)
                        <option value="{{ $category->id }}" @selected(request('category_id') == $category->id)>
                            {{ $category->name }}
                        </option>
                    @endforeach
                </select>

                <button type="submit"
                        class="bg-slate-800 hover:bg-slate-900 text-white text-sm font-medium px-4 py-2 rounded-lg transition">
                    Filter
                </button>

                @if(request()->hasAny(['search', 'category_id']))
                    <a href="{{ route('pos.index') }}"
                       class="text-sm text-slate-500 hover:text-slate-800 px-3 py-2 text-center">
                        Reset
                    </a>
                @endif
            </form>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-4">
            @forelse($products as $product)
                @php
                    $outOfStock = $product->stock_quantity <= 0;
                    $lowStock = $product->stock_quantity > 0 && $product->stock_quantity <= 5;
                @endphp
                <div class="bg-white rounded-xl border {{ $outOfStock ? 'border-slate-200 opacity-60' : ($lowStock ? 'border-amber-300' : 'border-slate-200') }} p-4 shadow-sm flex flex-col justify-between">
                    <div>
                        <div class="flex items-center justify-between gap-2 mb-1">
                            <span class="text-xs font-medium text-slate-400">
                                {{ $product->category->name ?? 'Uncategorized' }}
                            </span>
                            @if($outOfStock)
                                <span class="text-xs font-semibold px-2 py-0.5 rounded-full bg-rose-100 text-rose-700">Out of Stock</span>
                            @elseif($lowStock)
                                <span class="text-xs font-semibold px-2 py-0.5 rounded-full bg-amber-100 text-amber-800">Low: {{ $product->stock_quantity }}</span>
                            @else
                                <span class="text-xs font-medium text-emerald-700">Stock: {{ $product->stock_quantity }}</span>
                            @endif
                        </div>

                        <h3 class="font-semibold text-slate-900 text-sm leading-snug">{{ $product->name }}</h3>
                        <p class="text-lg font-bold text-emerald-600 mt-2">฿{{ number_format($product->price, 2) }}</p>
                    </div>

                    <button type="button"
                            @disabled($outOfStock)
                            onclick="addToCart({{ $product->id }}, @js($product->name), {{ (float) $product->price }}, {{ $product->stock_quantity }})"
                            class="mt-4 w-full py-2 px-3 rounded-lg text-xs font-semibold transition {{ $outOfStock ? 'bg-slate-200 text-slate-400 cursor-not-allowed' : 'bg-emerald-600 hover:bg-emerald-700 text-white' }}">
                        {{ $outOfStock ? 'Unavailable' : '+ Add to Cart' }}
                    </button>
                </div>
            @empty
                <div class="col-span-full bg-white rounded-xl border border-slate-200 p-8 text-center text-sm text-slate-500">
                    No products matched your filter.
                </div>
            @endforelse
        </div>
    </div>

    <!-- Right Column: Current Cart & Recent Orders -->
    <div class="space-y-6">
        <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-5">
            <div class="flex items-center justify-between border-b border-slate-200 pb-3 mb-4">
                <h2 class="font-bold text-slate-900">Current Order Cart</h2>
                <button type="button" onclick="clearCart()" class="text-xs text-rose-600 hover:underline">
                    Clear
                </button>
            </div>

            <div id="cart-items" class="space-y-3 min-h-[120px]">
                <p class="text-sm text-slate-400 text-center py-8">Click "+ Add to Cart" on any item to begin.</p>
            </div>

            <div class="border-t border-slate-200 mt-4 pt-4 space-y-4">
                <div class="flex items-center justify-between text-base font-bold text-slate-900">
                    <span>Total</span>
                    <span id="cart-total">฿0.00</span>
                </div>

                <!-- Payment Method Selector -->
                <div>
                    <label class="block text-xs font-semibold text-slate-600 uppercase tracking-wide mb-2">
                        Payment Method
                    </label>
                    <div class="grid grid-cols-2 gap-2">
                        <button type="button" id="method-cash-btn" onclick="selectPaymentMethod('cash')"
                                class="py-2 px-3 rounded-lg border-2 border-emerald-600 bg-emerald-50 text-emerald-800 text-xs font-bold flex items-center justify-center gap-1.5 transition">
                            <span>💵 Cash</span>
                        </button>
                        <button type="button" id="method-promptpay-btn" onclick="selectPaymentMethod('promptpay')"
                                class="py-2 px-3 rounded-lg border-2 border-slate-200 bg-white text-slate-600 hover:border-blue-400 text-xs font-bold flex items-center justify-center gap-1.5 transition">
                            <span>📱 Thai QR Pay</span>
                        </button>
                    </div>
                </div>

                <!-- Cash Change Calculator -->
                <div id="cash-change-box" class="bg-slate-50 border border-slate-200 rounded-lg p-3 space-y-2">
                    <div class="flex items-center justify-between">
                        <label for="cash-received-input" class="text-xs font-semibold text-slate-700">Cash Received (฿)</label>
                        <div class="flex gap-1">
                            <button type="button" onclick="setExactCash()" class="px-2 py-0.5 text-[11px] font-semibold rounded bg-slate-200 hover:bg-slate-300 text-slate-700">Exact</button>
                            <button type="button" onclick="setCashAmount(100)" class="px-2 py-0.5 text-[11px] font-semibold rounded bg-slate-200 hover:bg-slate-300 text-slate-700">฿100</button>
                            <button type="button" onclick="setCashAmount(500)" class="px-2 py-0.5 text-[11px] font-semibold rounded bg-slate-200 hover:bg-slate-300 text-slate-700">฿500</button>
                            <button type="button" onclick="setCashAmount(1000)" class="px-2 py-0.5 text-[11px] font-semibold rounded bg-slate-200 hover:bg-slate-300 text-slate-700">฿1000</button>
                        </div>
                    </div>
                    <input type="number" step="0.01" min="0" id="cash-received-input" oninput="updateChangeDisplay()"
                           placeholder="Enter cash paid (e.g. 500)"
                           class="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-semibold text-slate-900 focus:border-emerald-500 focus:outline-none">
                    <div class="flex items-center justify-between pt-1 border-t border-slate-200">
                        <span class="text-xs font-semibold text-slate-600">Change Due:</span>
                        <span id="change-due-display" class="text-base font-bold text-emerald-700">฿0.00</span>
                    </div>
                </div>

                <form method="POST" action="{{ route('pos.checkout') }}" id="checkout-form" onsubmit="return handleCheckoutSubmit(event)">
                    @csrf
                    <input type="hidden" name="cart_json" id="cart-json">
                    <input type="hidden" name="payment_method" id="payment-method-input" value="cash">
                    <input type="hidden" name="cash_received" id="cash-received-hidden">
                    <button type="submit" id="checkout-btn" disabled
                            class="w-full py-2.5 px-4 rounded-lg text-sm font-semibold bg-emerald-600 hover:bg-emerald-700 disabled:bg-slate-300 disabled:cursor-not-allowed text-white transition">
                        Complete Cash Checkout
                    </button>
                </form>
            </div>
        </div>

                <!-- Today's Sales Report -->
        <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-5 mb-4">
            <div class="flex items-center justify-between mb-3">
                <h3 class="font-bold text-slate-900 text-sm">📊 Today's Sales Report</h3>
                <span class="text-[11px] font-semibold px-2 py-0.5 rounded bg-emerald-50 text-emerald-700">{{ now()->format('d M Y') }}</span>
            </div>
            <div class="grid grid-cols-2 gap-2.5 text-xs mb-3">
                <div class="bg-slate-50 border border-slate-100 rounded-lg p-2.5">
                    <p class="text-slate-500">Total Revenue</p>
                    <p class="text-base font-bold text-emerald-700 mt-0.5">฿{{ number_format($todayStats['revenue'] ?? 0, 2) }}</p>
                </div>
                <div class="bg-slate-50 border border-slate-100 rounded-lg p-2.5">
                    <p class="text-slate-500">Orders Today</p>
                    <p class="text-base font-bold text-slate-900 mt-0.5">{{ $todayStats['orders_count'] ?? 0 }}</p>
                </div>
                <div class="bg-slate-50 border border-slate-100 rounded-lg p-2.5">
                    <p class="text-slate-500">Cash Sales</p>
                    <p class="font-bold text-slate-800 mt-0.5">฿{{ number_format($todayStats['cash_total'] ?? 0, 2) }}</p>
                </div>
                <div class="bg-slate-50 border border-slate-100 rounded-lg p-2.5">
                    <p class="text-slate-500">Thai QR Sales</p>
                    <p class="font-bold text-blue-700 mt-0.5">฿{{ number_format($todayStats['promptpay_total'] ?? 0, 2) }}</p>
                </div>
            </div>
            <div class="text-xs bg-amber-50 border border-amber-100 rounded-lg px-3 py-2 text-amber-900 mb-3">
                <span class="font-semibold">Top Item Today:</span> {{ $todayStats['top_item'] ?? 'No sales yet today' }}
                @if(($todayStats['voided_count'] ?? 0) > 0)
                    <span class="ml-2 text-red-700 font-semibold">({{ $todayStats['voided_count'] }} voided)</span>
                @endif
            </div>

            <!-- End-of-Day Shift Reconciliation (Z-Report) -->
            <div class="border-t border-slate-200 pt-3 space-y-2 text-xs">
                <p class="font-bold text-slate-800">🧾 Shift Drawer Reconciliation (Z-Report)</p>
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label for="opening-drawer-input" class="block text-[11px] text-slate-500 mb-0.5">Opening Cash (฿)</label>
                        <input type="number" step="0.01" min="0" id="opening-drawer-input" oninput="updateZReport()"
                               placeholder="1000.00"
                               class="w-full rounded border border-slate-300 px-2 py-1 text-xs font-semibold text-slate-900">
                    </div>
                    <div>
                        <label for="counted-drawer-input" class="block text-[11px] text-slate-500 mb-0.5">Actual Counted (฿)</label>
                        <input type="number" step="0.01" min="0" id="counted-drawer-input" oninput="updateZReport()"
                               placeholder="Count drawer"
                               class="w-full rounded border border-slate-300 px-2 py-1 text-xs font-semibold text-slate-900">
                    </div>
                </div>
                <div class="bg-slate-50 border border-slate-200 rounded-lg p-2 space-y-1">
                    <div class="flex justify-between">
                        <span class="text-slate-600">Expected Cash in Drawer:</span>
                        <span id="expected-drawer-display" class="font-bold text-slate-900">฿{{ number_format($todayStats['cash_total'] ?? 0, 2) }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-slate-600">Drawer Variance (Over/Short):</span>
                        <span id="drawer-variance-display" class="font-bold text-slate-500">Enter actual count</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Recent Receipts -->
        <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-5">
            <h3 class="font-bold text-slate-900 text-sm mb-3">Recent Transactions</h3>
            <div class="space-y-2.5">
                @forelse($recentOrders as $order)
                    <div class="text-xs border {{ $order->status === 'voided' ? 'border-red-200 bg-red-50/60 opacity-80' : 'border-slate-100 bg-slate-50' }} rounded-lg p-2.5">
                        <div class="flex items-center justify-between font-semibold text-slate-800">
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <span class="{{ $order->status === 'voided' ? 'line-through text-slate-500' : '' }}">Order #{{ $order->id }} ({{ $order->user->name ?? 'Staff' }})</span>
                                @if($order->status === 'voided')
                                    <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-red-100 text-red-800">VOIDED</span>
                                @elseif($order->payment_method === 'promptpay')
                                    <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-blue-100 text-blue-800">Thai QR</span>
                                @else
                                    <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-800">Cash</span>
                                @endif
                            </div>
                            <span class="{{ $order->status === 'voided' ? 'line-through text-red-600' : 'text-emerald-700' }}">฿{{ number_format($order->total_amount, 2) }}</span>
                        </div>
                        <div class="mt-1.5 space-y-1">
                            @foreach($order->items as $item)
                                <div class="flex items-center justify-between text-slate-600">
                                    <span>{{ $item->product->name ?? 'Item' }} x{{ $item->quantity }} (฿{{ number_format($item->unit_price * $item->quantity, 2) }})</span>
                                    @can('void', $order)
                                        <form method="POST" action="{{ route('pos.orders.items.remove', [$order, $item]) }}"
                                              onsubmit="return confirm('Remove {{ $item->product->name ?? 'this item' }} (x{{ $item->quantity }}) from Order #{{ $order->id }} and restore stock?');">
                                            @csrf
                                            <button type="submit"
                                                    class="px-1.5 py-0.5 rounded bg-amber-100 hover:bg-amber-200 text-amber-900 font-semibold text-[10px] transition">
                                                Remove Item
                                            </button>
                                        </form>
                                    @endcan
                                </div>
                            @endforeach
                        </div>
                        @can('void', $order)
                            <div class="mt-2 pt-1.5 border-t border-slate-200/70 flex justify-end">
                                <form method="POST" action="{{ route('pos.orders.void', $order) }}"
                                      onsubmit="return confirm('Void entire Order #{{ $order->id }} and restore all stock quantities?');">
                                    @csrf
                                    <button type="submit"
                                            class="px-2 py-0.5 rounded bg-red-100 hover:bg-red-200 text-red-800 font-bold text-[10px] whitespace-nowrap transition">
                                        Void Entire Order
                                    </button>
                                </form>
                            </div>
                        @endcan
                    </div>
                @empty
                    <p class="text-xs text-slate-400">No orders recorded yet.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>

<!-- Thai QR PromptPay Payment Modal -->
<div id="promptpay-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4">
    <div class="bg-white rounded-2xl shadow-2xl max-w-sm w-full overflow-hidden border border-slate-200">
        <!-- Thai QR Payment Official Style Header -->
        <div class="bg-[#113566] text-white px-5 py-3.5 text-center">
            <p class="text-xs font-bold tracking-widest uppercase text-sky-200">THAI QR PAYMENT</p>
            <p class="text-base font-extrabold tracking-wide mt-0.5">PromptPay • พร้อมเพย์</p>
        </div>

        <div class="p-6 text-center space-y-4">
            <div>
                <p class="text-xs font-semibold text-slate-400 uppercase">Amount to Pay</p>
                <p id="modal-qr-amount" class="text-3xl font-extrabold text-slate-900 mt-0.5">฿0.00</p>
            </div>

            <!-- Scannable QR Code Container -->
            <div class="mx-auto w-56 h-56 bg-white p-3 rounded-xl border-2 border-[#113566]/20 shadow-inner flex items-center justify-center">
                <div id="promptpay-qrcode" class="flex items-center justify-center"></div>
            </div>

            <div class="bg-slate-50 rounded-lg p-2.5 text-xs text-slate-600 border border-slate-200">
                <p class="font-bold text-slate-800">{{ $merchantName }}</p>
                <p class="mt-0.5">PromptPay ID: <span class="font-mono font-semibold">{{ $promptPayId }}</span></p>
                <p class="text-[11px] text-slate-400 mt-1">Scan with K PLUS, Krungsri, SCB Easy, or any Thai bank app</p>
            </div>

            <div class="flex gap-2.5 pt-1">
                <button type="button" onclick="closePromptPayModal()"
                        class="flex-1 py-2.5 px-3 rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-100 text-xs font-semibold transition">
                    Cancel
                </button>
                <button type="button" onclick="confirmPromptPayOrder()"
                        class="flex-1 py-2.5 px-3 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold shadow-sm transition">
                    Confirm Payment Received
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Lightweight QR Code Generator Library (Zero npm/build overhead) -->
<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>

<script>
    const TODAY_CASH_SALES = {{ (float) ($todayStats['cash_total'] ?? 0) }};

    function updateZReport() {
        const openingInput = document.getElementById('opening-drawer-input');
        const countedInput = document.getElementById('counted-drawer-input');
        const expectedEl = document.getElementById('expected-drawer-display');
        const varianceEl = document.getElementById('drawer-variance-display');
        if (!openingInput || !expectedEl || !varianceEl) return;

        if (openingInput.value !== '') {
            localStorage.setItem('pos_opening_drawer', openingInput.value);
        }

        const opening = parseFloat(openingInput.value) || 0;
        const expected = opening + TODAY_CASH_SALES;
        expectedEl.textContent = `฿${expected.toFixed(2)}`;

        if (!countedInput || countedInput.value === '') {
            varianceEl.textContent = 'Enter actual count';
            varianceEl.className = 'font-bold text-slate-500';
            return;
        }

        const counted = parseFloat(countedInput.value) || 0;
        const diff = counted - expected;
        if (Math.abs(diff) < 0.005) {
            varianceEl.textContent = 'Balanced (฿0.00)';
            varianceEl.className = 'font-bold text-emerald-700';
        } else if (diff > 0) {
            varianceEl.textContent = `Over +฿${diff.toFixed(2)}`;
            varianceEl.className = 'font-bold text-blue-700';
        } else {
            varianceEl.textContent = `Short -฿${Math.abs(diff).toFixed(2)}`;
            varianceEl.className = 'font-bold text-red-600';
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        const savedOpening = localStorage.getItem('pos_opening_drawer');
        const openingInput = document.getElementById('opening-drawer-input');
        if (savedOpening && openingInput) {
            openingInput.value = savedOpening;
        }
        updateZReport();
    });

    let cart = [];
    let selectedPaymentMethod = 'cash';
    let promptPayConfirmed = false;

    function selectPaymentMethod(method) {
        selectedPaymentMethod = method;
        document.getElementById('payment-method-input').value = method;

        const cashBtn = document.getElementById('method-cash-btn');
        const qrBtn = document.getElementById('method-promptpay-btn');
        const checkoutBtn = document.getElementById('checkout-btn');

        const cashBox = document.getElementById('cash-change-box');
        if (method === 'promptpay') {
            if (cashBox) cashBox.classList.add('hidden');
            qrBtn.className = 'py-2 px-3 rounded-lg border-2 border-blue-600 bg-blue-50 text-blue-800 text-xs font-bold flex items-center justify-center gap-1.5 transition';
            cashBtn.className = 'py-2 px-3 rounded-lg border-2 border-slate-200 bg-white text-slate-600 hover:border-emerald-400 text-xs font-bold flex items-center justify-center gap-1.5 transition';
            checkoutBtn.className = 'w-full py-2.5 px-4 rounded-lg text-sm font-semibold bg-blue-600 hover:bg-blue-700 disabled:bg-slate-300 disabled:cursor-not-allowed text-white transition';
            checkoutBtn.textContent = 'Generate Thai PromptPay QR';
        } else {
            if (cashBox) cashBox.classList.remove('hidden');
            cashBtn.className = 'py-2 px-3 rounded-lg border-2 border-emerald-600 bg-emerald-50 text-emerald-800 text-xs font-bold flex items-center justify-center gap-1.5 transition';
            qrBtn.className = 'py-2 px-3 rounded-lg border-2 border-slate-200 bg-white text-slate-600 hover:border-blue-400 text-xs font-bold flex items-center justify-center gap-1.5 transition';
            checkoutBtn.className = 'w-full py-2.5 px-4 rounded-lg text-sm font-semibold bg-emerald-600 hover:bg-emerald-700 disabled:bg-slate-300 disabled:cursor-not-allowed text-white transition';
            checkoutBtn.textContent = 'Complete Cash Checkout';
        }
        updateChangeDisplay();
    }

    function addToCart(productId, name, price, maxStock) {
        const existing = cart.find(item => item.product_id === productId);
        if (existing) {
            if (existing.quantity >= maxStock) {
                alert(`Cannot add more than available stock (${maxStock}) for ${name}.`);
                return;
            }
            existing.quantity += 1;
        } else {
            cart.push({ product_id: productId, name, price, quantity: 1, maxStock });
        }
        renderCart();
    }

    function updateQty(productId, delta) {
        const idx = cart.findIndex(item => item.product_id === productId);
        if (idx === -1) return;

        const nextQty = cart[idx].quantity + delta;
        if (nextQty <= 0) {
            cart.splice(idx, 1);
        } else if (nextQty > cart[idx].maxStock) {
            alert(`Only ${cart[idx].maxStock} units available in stock.`);
            return;
        } else {
            cart[idx].quantity = nextQty;
        }
        renderCart();
    }

    function removeFromCart(productId) {
        cart = cart.filter(item => item.product_id !== productId);
        renderCart();
    }

    function clearCart() {
        cart = [];
        renderCart();
    }

    function getCartTotal() {
        return cart.reduce((sum, item) => sum + (item.price * item.quantity), 0);
    }

    function renderCart() {
        const container = document.getElementById('cart-items');
        const totalEl = document.getElementById('cart-total');
        const btn = document.getElementById('checkout-btn');

        if (cart.length === 0) {
            container.innerHTML = '<p class="text-sm text-slate-400 text-center py-8">Click "+ Add to Cart" on any item to begin.</p>';
            totalEl.textContent = '฿0.00';
            btn.disabled = true;
            return;
        }

        let total = 0;
        container.innerHTML = cart.map(item => {
            const subtotal = item.price * item.quantity;
            total += subtotal;
            return `
                <div class="flex items-center justify-between text-sm bg-slate-50 rounded-lg p-2.5 border border-slate-200">
                    <div class="pr-2">
                        <p class="font-medium text-slate-800">${item.name}</p>
                        <p class="text-xs text-slate-500">฿${item.price.toFixed(2)} each</p>
                    </div>
                    <div class="flex items-center space-x-2">
                        <button type="button" onclick="updateQty(${item.product_id}, -1)" class="w-6 h-6 rounded bg-slate-200 hover:bg-slate-300 font-bold text-xs">-</button>
                        <span class="font-semibold w-5 text-center">${item.quantity}</span>
                        <button type="button" onclick="updateQty(${item.product_id}, 1)" class="w-6 h-6 rounded bg-slate-200 hover:bg-slate-300 font-bold text-xs">+</button>
                        <span class="font-semibold text-slate-900 w-16 text-right">฿${subtotal.toFixed(2)}</span>
                        <button type="button" onclick="removeFromCart(${item.product_id})" title="Remove item" class="w-6 h-6 rounded bg-red-100 hover:bg-red-200 text-red-700 font-bold text-xs">✕</button>
                    </div>
                </div>
            `;
        }).join('');

        totalEl.textContent = `฿${total.toFixed(2)}`; updateChangeDisplay();
        btn.disabled = false;
    }

    function setCashAmount(amount) {
        const input = document.getElementById('cash-received-input');
        if (input) {
            input.value = amount.toFixed(2);
            updateChangeDisplay();
        }
    }

    function setExactCash() {
        setCashAmount(getCartTotal());
    }

    function updateChangeDisplay() {
        const total = getCartTotal();
        const input = document.getElementById('cash-received-input');
        const display = document.getElementById('change-due-display');
        if (!input || !display) return;

        const paid = parseFloat(input.value);
        if (isNaN(paid) || input.value === '') {
            display.textContent = '฿0.00';
            display.className = 'text-base font-bold text-slate-500';
            return;
        }

        const diff = paid - total;
        if (diff >= 0) {
            display.textContent = `฿${diff.toFixed(2)}`;
            display.className = 'text-base font-bold text-emerald-700';
        } else {
            display.textContent = `Short ฿${Math.abs(diff).toFixed(2)}`;
            display.className = 'text-base font-bold text-red-600';
        }
    }

    async function handleCheckoutSubmit(event) {
        if (cart.length === 0) {
            event.preventDefault();
            return false;
        }

        document.getElementById('cart-json').value = JSON.stringify(
            cart.map(({ product_id, quantity }) => ({ product_id, quantity }))
        );

        if (selectedPaymentMethod === 'cash') {
            const total = getCartTotal();
            const rawVal = document.getElementById('cash-received-input')?.value ?? '';
            const paid = rawVal === '' ? total : parseFloat(rawVal);
            if (isNaN(paid) || paid < total) {
                event.preventDefault();
                alert(`Insufficient cash! Total is ฿${total.toFixed(2)}, but customer paid ฿${(isNaN(paid) ? 0 : paid).toFixed(2)}.`);
                return false;
            }
            document.getElementById('cash-received-hidden').value = paid.toFixed(2);
        }

        if (selectedPaymentMethod === 'promptpay' && !promptPayConfirmed) {
            event.preventDefault();
            await openPromptPayModal();
            return false;
        }

        return true;
    }

    async function openPromptPayModal() {
        const total = getCartTotal();
        const qrContainer = document.getElementById('promptpay-qrcode');
        qrContainer.innerHTML = '<span class="text-xs text-slate-400">Generating QR...</span>';
        document.getElementById('modal-qr-amount').textContent = `฿${total.toFixed(2)}`;

        const modal = document.getElementById('promptpay-modal');
        modal.classList.remove('hidden');
        modal.classList.add('flex');

        try {
            const response = await fetch('/pos/promptpay-qr', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify({ amount: total })
            });

            const data = await response.json();
            qrContainer.innerHTML = '';
            new QRCode(qrContainer, {
                text: data.payload,
                width: 196,
                height: 196,
                colorDark: '#0f172a',
                colorLight: '#ffffff',
                correctLevel: QRCode.CorrectLevel.M
            });
        } catch (err) {
            qrContainer.innerHTML = '<span class="text-xs text-rose-600">Failed to generate QR. Please retry.</span>';
        }
    }

    function closePromptPayModal() {
        const modal = document.getElementById('promptpay-modal');
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }

    function confirmPromptPayOrder() {
        promptPayConfirmed = true;
        document.getElementById('checkout-form').submit();
    }
</script>
@endsection
