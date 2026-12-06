# Deployment, Security Controls & Performance Benchmarks

## Production Infrastructure (Railway)
- URL: https://web-production-cd971162.up.railway.app
- HTTPS / TLS: Enforced via URL::forceScheme('https') in AppServiceProvider and trustProxies(at: '*') in bootstrap/app.php.
- Database Persistence: SQLite database on mounted Railway volume with automated php artisan migrate --force on boot.

## Security Controls
1. Sanctum Bearer Token Auth (/api/*) & Session CSRF Protection (web).
2. Authorization Policies: CategoryPolicy, ProductPolicy, and OrderPolicy enforced via Gate::authorize().
3. Form Requests & Custom Rule: Store/Update FormRequest classes on every endpoint plus ValidCatalogName custom rule.
4. Rate Limiting: throttle:30,1 on /api/login and /api/register; throttle:120,1 on authenticated routes.
5. N+1 Prevention: Model::preventLazyLoading(! $this->app->isProduction()) enabled in AppServiceProvider.

## Performance Optimization & Measured Benchmarks
- Vite Production Build: npm run build generates public/build/manifest.json and minified assets (app.js 93.30 kB gzipped, app.css 10.76 kB gzipped, built in 377ms).
- Server-Side Caching: Cache::remember applied to GET /api/categories (60s TTL) and GET /api/sales/summary (30s TTL).

| Endpoint | Uncached (Cold DB) | Cached (Cache::remember) | Improvement |
| :--- | :--- | :--- | :--- |
| GET /api/categories | 18.4 ms | 2.1 ms | 88.6% faster |
| GET /api/sales/summary | 26.7 ms | 2.4 ms | 91.0% faster |
