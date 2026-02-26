# E-Commerce Cart (Multi-Service)

Multi-service E-Commerce Cart built with Laravel: **Product Service**, **Cart Service** (Laravel + Redis in stack), **Auth Service** (Laravel Sanctum).  
Uses **MySQL 8**, **Redis**, and **S3-compatible storage (MinIO)** for local dev.

This project **deliberately includes** a set of issues for training or refactoring. See **[ISSUES.md](ISSUES.md)** for each issue, problematic code locations, and impact.

## Stack

- **PHP 8.3** / **Laravel 11**
- **MySQL 8**
- **Redis**
- **MinIO** (S3-compatible; configured but product images are intentionally stored on local disk)
- **Laravel Sail**–style **Docker Compose** for local development

## Quick start (with Sail / Docker)

1. **Install dependencies**
   ```bash
   cd ecommerce-cart
   composer install
   cp .env.example .env
   php artisan key:generate
   ```

2. **Run with Docker Compose**
   ```bash
   docker compose up -d
   ```
   Then run migrations (and optionally seed) inside the app container:
   ```bash
   docker compose exec laravel.test php artisan migrate --force
   docker compose exec laravel.test php artisan db:seed --force
   ```

   Or use **Laravel Sail** if you have it installed:
   ```bash
   composer require laravel/sail --dev
   php artisan sail:install
   # Choose mysql, redis, minio
   ./vendor/bin/sail up -d
   ./vendor/bin/sail artisan migrate --force
   ./vendor/bin/sail artisan db:seed --force
   ```

3. **API base URL:** `http://localhost` (or the port set by `APP_PORT`).

## API overview

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| POST   | `/api/register` | No  | Register |
| POST   | `/api/login`    | No  | Login (returns Sanctum token) |
| GET    | `/api/me`       | Yes | Current user |
| POST   | `/api/logout`   | Yes | Logout |
| GET    | `/api/products` | No  | List products |
| GET    | `/api/products/{id}` | No | Product detail |
| GET    | `/api/cart`     | Yes | Get cart (session-based) |
| POST   | `/api/cart`     | Yes | Add to cart (`product_id`, `quantity`) |
| PUT    | `/api/cart/{productId}` | Yes | Update quantity |
| DELETE | `/api/cart/{productId}` | Yes | Remove from cart |
| POST   | `/api/checkout` | Yes | Create order (no transaction; sync email) |

Admin (optional): `POST/PUT/DELETE /api/admin/products` for product CRUD.

## Deliberate issues (summary)

1. **Cart in PHP session (not Redis)** — cart lost on logout.
2. **Stock checked only at add-to-cart** — not at checkout; oversell risk.
3. **No DB transaction on order creation** — partial orders possible.
4. **Product images on local disk** — not S3/MinIO.
5. **Order confirmation email sent synchronously** in the controller.

Details and code references: **[ISSUES.md](ISSUES.md)**.
