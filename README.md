# 🛒 Xero Office - Advanced E-Commerce Platform

![Laravel](https://img.shields.io/badge/Laravel-FF2D20?style=for-the-badge&logo=laravel&logoColor=white)
![TailwindCSS](https://img.shields.io/badge/Tailwind_CSS-38B2AC?style=for-the-badge&logo=tailwind-css&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-00000F?style=for-the-badge&logo=mysql&logoColor=white)
![Chart.js](https://img.shields.io/badge/Chart.js-FF6384?style=for-the-badge&logo=chartdotjs&logoColor=white)

A modern, full-featured E-commerce platform built from scratch to provide a seamless shopping experience for customers and a powerful, data-driven management system for administrators. The project includes a highly interactive UI with comprehensive business logic handling orders, inventory, and analytics.

---

## ✨ Comprehensive Feature List

### 👨‍💼 1. Advanced Admin Dashboard (SaaS-Inspired UI)
* **Real-Time Analytics Engine:** Dynamic line charts (powered by Chart.js) visualizing sales data. Includes a custom-built time filter (Today, This Week, This Month, This Year) that dynamically recalculates all dashboard KPIs and updates the chart via the backend controller.
* **Smart Inventory Management:** 
  * Interactive Notification Bell in the header with a bouncing badge for low-stock alerts.
  * Hoverable dropdown menu showing the top 5 depleted products.
  * Dedicated "Low Stock" management page for restocking decisions.
* **Order Processing & Tracking:** Update order statuses (Pending, Processing, Shipped, Delivered) with visual color-coded badges.
* **Data Export:** One-click Excel export for all orders using `Laravel-Excel`.
* **Top Sellers & Recent Activity:** Real-time tracking of best-selling products and recent customer orders.
* **Full CRUD Operations:** Manage Products, Categories, Orders, and Customers easily.

### 🛍️ 2. Customer Storefront
* **Product Catalog:** Browse products seamlessly with a clean, responsive layout.
* **Shopping Cart & Checkout:** Smooth end-to-end checkout process recording order details and related product pivot data.
* **Interactive Reviews & Ratings:** 
  * Customers can leave 1-5 star ratings using a custom-built interactive CSS star UI.
  * Display of previous customer reviews with calculation of total reviews per product.
* **Automated Email Notifications:** Professionally designed HTML/CSS email templates sent automatically to customers upon order status changes (e.g., "Order Shipped" alerts with dynamic customer names and order totals).

### 🎨 3. UI/UX & Frontend Excellence
* **Native Dark/Light Mode:** Full system integration. The UI seamlessly transitions between themes without refreshing, including complex components like data tables, charts, and dropdowns.
* **RTL Support:** Fully optimized for Arabic language layout (Right-to-Left) ensuring perfect typography and alignment using `Tajawal` font.
* **Premium Micro-interactions:** Glassmorphism effects (backdrop-blur), smooth hover transitions, pulse animations for alerts, and custom scrollbars.

---

## 🛠️ Tech Stack & Architecture

* **Backend:** Laravel 12.x, PHP 8.2
* **Frontend:** Blade Templates, Tailwind CSS (Utility-first framework), JavaScript (ES6)
* **Database:** MySQL with Eloquent ORM & Pivot tables (see the note below — `.env.example` defaults to SQLite for a quick local demo)
* **Packages/Tools:** 
  * `maatwebsite/excel` (For spreadsheet exports)
  * `Chart.js` (For data visualization)
* **Architecture:** MVC (Model-View-Controller) with thin controllers and service classes:
  * **Services** (`app/Services/`): `PaymobService` (payment intentions), `PricingService` (subtotal / coupon discount / shipping / total in one place), `CartService` (the single owner of cart logic — DB cart for logged-in users, session cart for guests, and merging the guest cart on login), `OrderService` (order creation + finalisation).
  * **Checkout safety:** `OrderService::createFromCart()` locks the product rows with `lockForUpdate()`, re-checks stock under the lock, creates the order + items, decrements stock and clears the cart in **one** `DB::transaction`. `finalize()` is idempotent via `finalized_at`, so the Paymob callback and webhook can both call it. If an online payment cannot start or is reported failed, `releaseReservation()` gives the stock and the cart back.
  * **Form Requests** (`app/Http/Requests/`): `CheckoutRequest`, `StoreProductRequest`, `UpdateProductRequest`, `StoreCouponRequest`, `UpdateOrderStatusRequest` — validation lives here, not in controllers.
  * **Admin controllers** (`app/Http/Controllers/Admin/`): `DashboardController`, `OrderController`, `CouponController`, `CustomerController`, `InventoryController` (one responsibility each).
  * **Login:** `App\Listeners\MergeGuestCart` listens to the `Login` event and merges a guest session cart into the user's DB cart.
  * Mailables for SMTP email handling.

> **Database note:** `.env.example` ships with `DB_CONNECTION=sqlite` so the project runs locally with no MySQL server, while this README (and the original setup) describes MySQL. For production, set `DB_CONNECTION=mysql` with real `DB_HOST` / `DB_DATABASE` / `DB_USERNAME` / `DB_PASSWORD` values. Tests always use SQLite in-memory (see `phpunit.xml`).

---

Follow these steps to run the project locally on your machine:

**Clone the repository & Setup:**
```bash
git clone [https://github.com/omararafa295-cmd/xero-office-ecommerce.git](https://github.com/omararafa295-cmd/xero-office-ecommerce.git)
cd xero-office-ecommerce

composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan storage:link
php artisan serve

🌍 Visit http://localhost:8000 in your browser to see the application running
```

**Create the admin account:**
```bash
php artisan db:seed --class=AdminSeeder
```
The admin email/password come from `ADMIN_EMAIL` / `ADMIN_PASSWORD` in `.env`
(default email: `admin@xero.com`). If `ADMIN_PASSWORD` is not set, the
seeder generates a random 16-character password and prints it to the console
once — log in with it and change it immediately. Re-running the seeder
without `ADMIN_PASSWORD` set never changes the existing admin password.

**Run the tests:**
```bash
php artisan test
php artisan test --filter=CheckoutTest   # cash checkout, stock, coupons, finalize idempotency
php artisan test --filter=CartMergeTest  # guest cart merges into the DB cart on login
php artisan test --filter=ReleaseStaleReservationsTest  # hourly stale-reservation release
php artisan test --filter=OrderStatusTest  # admin can set 'delivered'; 'completed' is gone
```
