# Flash-Sale Checkout (Laravel 12)

Small API that sells a limited-stock product during a flash sale.  
Focus is on **correctness under concurrency**, **idempotent payments**, and **clean architecture**.

---

## 1. Assumptions & Invariants

- Only one product is needed for the exercise (seeded via `ProductSeeder`).
- `products.stock` always represents **currently available** units (after subtracting active holds).
- Creating a hold:
  - Immediately reduces `products.stock`.
  - Hold expires after ~2 minutes.
- Each `Hold` can be used **once** to create a single `Order` (`orders.hold_id` unique).
- Payment webhook:
  - Identified by `idempotency_key` in `payment_webhooks`.
  - Re-processing the same key is **idempotent** (no double updates).
  - Out-of-order safe:
    - A late `failed` webhook will not cancel an already `paid` order.
- Expired, unused holds are released by a background command and never double-processed.

---

## 2. How to Run Locally

```bash
cp .env.example .env
composer install
php artisan key:generate

php artisan migrate --seed

php artisan serve
