# Tasty Bites – Restaurant Management System

A complete restaurant website built with **PHP and MySQL**. Customers can browse the menu, order food, book tables and track their orders. A built-in chat assistant answers questions straight from the database. The admin panel manages the menu, orders, reservations, customers and reviews.

**Live demo:** https://rms.infinityfree.io

---

## Features

### For customers
- **Account**: 3-step registration (personal details → delivery address → password), login, and a profile page
- **Menu**: dishes with photos, category filters, live search and quick add-to-cart
- **Cart & checkout**: quantity controls (max 5 per dish), free delivery above ₹300, and Cash / Card / UPI as the payment method
- **My Orders**: order history with status and payment details, plus reviews after an order
- **Table reservations**: themed date picker, time and guest selection, and booking validation
- **Responsive design**: works on mobile, tablet and desktop, with a styled logout confirmation dialog

### Tasty Assistant (chatbot)
A chat widget in the bottom-right corner of every customer page. It detects what the user is asking with keyword rules, then answers using **prepared SQL queries**. No external AI service is used.

| Ask something like | What it does |
|---|---|
| `butter chicken`, `panner tika` (typos are fine) | Dish card with photo, price, description, veg/non-veg tag, availability and "goes well with" suggestions |
| `show desserts`, `veg under 200`, `cheapest`, `popular` | Lists dishes by category, price or popularity (based on real order history) |
| `order 2 butter chicken and 1 mango lassi` | Adds the dishes to the cart, then shows a review card → payment choice → confirmation dialog → order summary |
| `book a table for 4 tomorrow at 8 pm` | Pre-filled booking form. It picks the smallest free table and suggests other times when that slot is full |
| `order #34`, `reservation #12`, `my orders` | Order tracking with progress steps, and reservation details |
| `opening hours`, `contact`, `delivery charges` | Restaurant information |

- Logged-in users get a personal welcome with their active orders and next reservation.
- Guests can browse everything. To see an order or reservation by ID, they must confirm the registered phone number.
- Admins can look up any order or reservation.

### For admins (`/admin`)
- Dashboard with total orders, revenue, customers, menu items, pending orders and pending reservations
- Manage categories and menu items (with image upload and availability)
- Update order status and payment status
- Confirm or cancel reservations
- View and remove customers, and moderate (delete) reviews

---

## Tech stack

- **Backend:** PHP 7.4+ (MySQLi with prepared statements, sessions)
- **Database:** MySQL 5.7+ or MariaDB 10.3+
- **Frontend:** HTML, CSS and vanilla JavaScript. Uses Font Awesome icons and the Poppins font from Google Fonts
- **Server:** Apache (the `.htaccess` file adds browser caching and compression when those modules are available)

---

## Getting started (local, with XAMPP)

1. Install [XAMPP](https://www.apachefriends.org/) and start **Apache** and **MySQL**.
2. Clone or copy this project into the web root:
   - Windows: `C:\xampp\htdocs\rms`
   - Linux: `/opt/lampp/htdocs/rms`
3. Open **phpMyAdmin** (http://localhost/phpmyadmin) → **Import** → choose `database.sql` → **Go**.
   This creates the `restaurant_db` database with the menu, categories, tables and an admin account.
4. *(Optional)* Import `seed_dummy_data.sql` into the same database to add sample customers, orders, reviews and reservations.
5. Open http://localhost/rms/

The default database settings in `includes/db_connect.php` (`root` with no password, database `restaurant_db`) match a standard XAMPP install. To use different settings, see the configuration section below.

### Demo logins

| Role | Email | Password |
|---|---|---|
| Admin | `admin@gmail.com` | `123456` |
| Customer (after importing `seed_dummy_data.sql`) | `priya.sharma@example.com` (and the other seeded customers) | `customer@123` |

> ⚠️ These credentials are public. Change the admin password on any site that is online.

---

## Database configuration

The database credentials live in **`includes/config.php`**. This file is ignored by git, so passwords never reach GitHub.

```bash
cp includes/config.sample.php includes/config.php
```

Then edit `includes/config.php`:

```php
<?php
$db_host = "localhost";
$db_user = "root";
$db_pass = "";
$db_name = "restaurant_db";
```

If `config.php` doesn't exist, the defaults in `includes/db_connect.php` are used.

---

## Deploying to shared hosting (for example InfinityFree)

1. Create a MySQL database in the hosting panel and note the host, username, password and database name.
2. In that database's phpMyAdmin, import **`database_hosting.sql`**. It is the same as `database.sql`, minus the `CREATE DATABASE` statement, which shared hosts don't allow. Then optionally import `seed_dummy_data.sql`.
3. Upload all project files into `htdocs/`, including the `api/`, `assets/` and `uploads/` folders.
4. Create `htdocs/includes/config.php` with your hosting credentials (see `includes/config.sample.php`).
5. Log in as admin and **change the admin password**.

After updating CSS or JS files, press **Ctrl + Shift + R** once. File URLs carry a `?v=` version, so browsers load the new files.

---

## Project structure

```
rms/
├── admin/                  Admin panel (dashboard, categories, menu items, orders,
│                           reservations, users, reviews)
├── api/
│   └── assistant.php       Chat assistant endpoint (intent rules + SQL queries)
├── assets/
│   ├── css/                style.css (base), theme.css (auth pages, logout modal),
│   │                       pages.css (page designs), assistant.css (chat widget)
│   ├── js/                 main.js, pages.js, logout-modal.js, assistant.js,
│   │                       favicon-animate.js
│   └── img/                favicon, hero image, placeholder
├── includes/
│   ├── db_connect.php      MySQLi connection (reads config.php if present)
│   ├── config.sample.php   Template for config.php
│   ├── session.php         Session, auth helpers, cart limit, pagination, CSRF token
│   ├── header.php          Site header and navigation
│   └── footer.php          Site footer and scripts
├── uploads/                Menu photos (see PHOTO_CREDITS.md)
├── index.php               Home page
├── menu.php                Menu with categories and search
├── cart.php, cart_update.php, checkout.php, order_success.php
├── my_orders.php, profile.php, reservation.php
├── login.php, register.php, logout.php
├── database.sql            Full schema + base data (local / XAMPP)
├── database_hosting.sql    Same, without CREATE DATABASE (shared hosting)
├── seed_dummy_data.sql     Optional sample customers, orders, reviews, reservations
└── .htaccess               Browser caching and compression
```

---

## Security

- Every database query that uses user input is a **prepared statement**
- Passwords are stored with `password_hash()` and checked with `password_verify()`
- Session-based login, with customer-only and admin-only pages protected server-side
- Users can only see their own orders and reservations
- The chat assistant uses a per-session CSRF token and a rate limit, and it limits phone-verification attempts
- Database credentials stay out of git (`includes/config.php` is in `.gitignore`)

## Notes

- **Payments are recorded, not processed.** Card and UPI are paid at delivery, and orders stay **Unpaid** until an admin marks them paid. No online payment gateway is connected.
- Menu photos come from Wikimedia Commons under their free licenses. See [PHOTO_CREDITS.md](PHOTO_CREDITS.md).
- Full project documentation: `Restaurant_Management_System_Documentation.docx`.

---

Designed & developed by **Kinjal** and **Bhoomi**.
