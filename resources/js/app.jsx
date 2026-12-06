import React, { useState, useEffect } from 'react';
import { createRoot } from 'react-dom/client';
import axios from 'axios';

axios.defaults.headers.common['Accept'] = 'application/json';

function CampusStoreSpa() {
    const [token, setToken] = useState(localStorage.getItem('pos_token') || '');
    const [user, setUser] = useState(null);
    const [email, setEmail] = useState('admin@campusstore.local');
    const [password, setPassword] = useState('password');
    const [products, setProducts] = useState([]);
    const [categories, setCategories] = useState([]);
    const [search, setSearch] = useState('');
    const [categoryId, setCategoryId] = useState('');
    const [cart, setCart] = useState([]);
    const [status, setStatus] = useState('');

    useEffect(() => {
        if (!token) return;
        axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
        axios.get('/api/me').then(res => setUser(res.data.user)).catch(() => logout());
        axios.get('/api/categories').then(res => setCategories(res.data.categories || []));
    }, [token]);

    useEffect(() => {
        if (!token) return;
        axios.get('/api/products', { params: { search, category_id: categoryId, sort: 'name', dir: 'asc' } })
            .then(res => setProducts(res.data.products || []));
    }, [token, search, categoryId]);

    const login = async (e) => {
        e.preventDefault();
        try {
            const res = await axios.post('/api/login', { email, password });
            localStorage.setItem('pos_token', res.data.token);
            setToken(res.data.token);
            setStatus('');
        } catch (err) {
            setStatus(err.response?.data?.message || 'Login failed');
        }
    };

    const logout = async () => {
        try { await axios.post('/api/logout'); } catch (_) {}
        localStorage.removeItem('pos_token');
        delete axios.defaults.headers.common['Authorization'];
        setToken('');
        setUser(null);
    };

    const addToCart = (product) => {
        setCart(prev => {
            const existing = prev.find(i => i.product_id === product.id);
            if (existing) {
                return prev.map(i => i.product_id === product.id ? { ...i, quantity: i.quantity + 1 } : i);
            }
            return [...prev, { product_id: product.id, name: product.name, price: product.price, quantity: 1 }];
        });
    };

    const checkout = async () => {
        if (!cart.length) return;
        try {
            const res = await axios.post('/api/orders', { items: cart.map(({ product_id, quantity }) => ({ product_id, quantity })) });
            setStatus(`Order #${res.data.order.id} completed (Total: ฿${res.data.order.total_amount})`);
            setCart([]);
            const prodRes = await axios.get('/api/products', { params: { search, category_id: categoryId } });
            setProducts(prodRes.data.products || []);
        } catch (err) {
            setStatus(err.response?.data?.message || 'Checkout error');
        }
    };

    if (!token) {
        return (
            <div className="min-h-screen bg-slate-900 text-white flex items-center justify-center p-6">
                <form onSubmit={login} className="bg-slate-800 p-8 rounded-xl w-full max-w-md space-y-4 border border-slate-700">
                    <h1 className="text-2xl font-bold text-emerald-400">Campus Store POS (React SPA)</h1>
                    <p className="text-sm text-slate-300">Sanctum Token Authentication</p>
                    {status && <div className="p-2 bg-red-900/60 border border-red-500 rounded text-sm">{status}</div>}
                    <input className="w-full p-2.5 rounded bg-slate-700 border border-slate-600" value={email} onChange={e => setEmail(e.target.value)} placeholder="Email" />
                    <input className="w-full p-2.5 rounded bg-slate-700 border border-slate-600" type="password" value={password} onChange={e => setPassword(e.target.value)} placeholder="Password" />
                    <button className="w-full py-2.5 rounded bg-emerald-600 hover:bg-emerald-500 font-semibold">Sign In via Sanctum API</button>
                </form>
            </div>
        );
    }

    return (
        <div className="min-h-screen bg-slate-100 p-6">
            <div className="max-w-6xl mx-auto space-y-6">
                <header className="bg-slate-900 text-white p-4 rounded-xl flex justify-between items-center">
                    <div>
                        <h1 className="text-xl font-bold text-emerald-400">Campus Store POS — React SPA</h1>
                        <p className="text-xs text-slate-300">Logged in as {user?.name} ({user?.role})</p>
                    </div>
                    <div className="flex gap-3">
                        <a href="/" className="px-3 py-1.5 rounded bg-slate-700 text-sm">Blade POS</a>
                        <button onClick={logout} className="px-3 py-1.5 rounded bg-rose-600 text-sm">Logout</button>
                    </div>
                </header>
                {status && <div className="p-3 bg-emerald-100 border border-emerald-400 text-emerald-900 rounded-lg">{status}</div>}
                <div className="grid md:grid-cols-3 gap-6">
                    <div className="md:col-span-2 space-y-4">
                        <div className="flex gap-3">
                            <input className="flex-1 p-2 border rounded-lg bg-white" placeholder="Search products..." value={search} onChange={e => setSearch(e.target.value)} />
                            <select className="p-2 border rounded-lg bg-white" value={categoryId} onChange={e => setCategoryId(e.target.value)}>
                                <option value="">All Categories</option>
                                {categories.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}
                            </select>
                        </div>
                        <div className="grid sm:grid-cols-2 gap-3">
                            {products.map(p => (
                                <div key={p.id} className="bg-white p-4 rounded-xl border shadow-sm flex justify-between items-center">
                                    <div>
                                        <div className="font-semibold">{p.name}</div>
                                        <div className="text-sm text-slate-500">฿{p.price} • Stock: {p.stock_quantity}</div>
                                    </div>
                                    <button disabled={p.stock_quantity <= 0} onClick={() => addToCart(p)} className="px-3 py-1.5 bg-emerald-600 text-white rounded-lg text-sm disabled:opacity-40">+ Add</button>
                                </div>
                            ))}
                        </div>
                    </div>
                    <div className="bg-white p-4 rounded-xl border shadow-sm space-y-4">
                        <h2 className="font-bold text-lg">Current Cart</h2>
                        {cart.map(item => (
                            <div key={item.product_id} className="flex justify-between text-sm">
                                <span>{item.name} x{item.quantity}</span>
                                <span>฿{(item.price * item.quantity).toFixed(2)}</span>
                            </div>
                        ))}
                        <div className="border-t pt-3 font-bold flex justify-between">
                            <span>Total</span>
                            <span>฿{cart.reduce((s, i) => s + i.price * i.quantity, 0).toFixed(2)}</span>
                        </div>
                        <button onClick={checkout} className="w-full py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg font-semibold">Complete API Checkout</button>
                    </div>
                </div>
            </div>
        </div>
    );
}

const el = document.getElementById('react-pos-root');
if (el) createRoot(el).render(<CampusStoreSpa />);
