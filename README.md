# Campus Store POS (IT-367 Final Project)

Full-stack Point-of-Sale (POS) and inventory management application built with **Laravel 12**, **Laravel Sanctum**, **React 19 + Tailwind CSS (Vite)**, and **SQLite**, deployed on **Railway** over HTTPS.

## Live URLs & Demo Logins
- **Live Production App:** https://web-production-cd971162.up.railway.app
- **React SPA Terminal:** https://web-production-cd971162.up.railway.app/spa
- **Admin Login:** admin@campusstore.local / password
- **Cashier Login:** cashier@campusstore.local / password

## Entity Relationship Diagram (ERD)
![Campus Store POS ERD](docs/erd.png)

### Models & Relationships (6 Models)
- User (1:N orders)
- Category (1:N products)
- Product (N:1 category, 1:N orderItems, M:N suppliers via product_supplier pivot with cost_price and lead_time_days)
- Supplier (M:N products via product_supplier pivot)
- Order (N:1 user, 1:N items)
- OrderItem (N:1 order, N:1 product)

## Local Setup & Testing
1. composer install
2. cp .env.example .env && php artisan key:generate
3. touch database/database.sqlite && php artisan migrate --seed
4. npm install && npm run build
5. php artisan test && php artisan serve

## REST API Endpoint Table
| Method | Endpoint | Auth / Policy | Description |
| :--- | :--- | :--- | :--- |
| POST | /api/register | Public (throttle:30,1) | Register staff account and issue Sanctum token |
| POST | /api/login | Public (throttle:30,1) | Authenticate staff and issue Sanctum Bearer token |
| GET | /api/me | auth:sanctum | Get authenticated user profile |
| POST | /api/logout | auth:sanctum | Revoke current Sanctum token |
| GET/POST/PUT/DELETE | /api/categories | CategoryPolicy | apiResource CRUD for categories (Cache::remember) |
| GET/POST/PUT/DELETE | /api/categories/{category}/products | ProductPolicy | Nested resource CRUD for products under a category |
| GET/POST/PUT/DELETE | /api/products | ProductPolicy | apiResource CRUD with ?search=&category_id=&low_stock=&sort=&dir=&per_page= |
| GET/POST/PUT/DELETE | /api/orders | OrderPolicy | apiResource CRUD + atomic checkout with ?search=&status=&sort=&dir=&per_page= |
| GET | /api/sales/summary | auth:sanctum + admin | Cached daily revenue, order count, low-stock count, and top products |
