# Tasty Bites - Restaurant Management System (PHP + MySQL)

## Setup Instructions (XAMPP)

1. Install XAMPP and start **Apache** and **MySQL** from the control panel.
2. Copy the `rms` folder into `C:\xampp\htdocs\` (Windows) or `/opt/lampp/htdocs/` (Linux).
3. Open **phpMyAdmin** (http://localhost/phpmyadmin).
4. Create a new database or just import `database.sql` directly (it creates `restaurant_db` automatically):
   - Click **Import** → choose `database.sql` → Go.
5. Open `includes/db_connect.php` and confirm DB credentials match your XAMPP setup (default: user `root`, no password).
6. Visit `http://localhost/rms/index.php` in your browser.

## Default Admin Login
- The default admin row's password hash may not match on your PHP build.
  Easiest path: Register a normal account via `register.php`, then in phpMyAdmin run:
  `UPDATE users SET role='admin' WHERE email='your@email.com';`

## Folder Structure
```
rms/
├── admin/              Admin panel pages
├── assets/css, js       Stylesheets & scripts
├── includes/            DB connection, session, header/footer
├── uploads/             Uploaded menu item images
├── database.sql         MySQL schema + sample data
├── index.php, menu.php, cart.php, checkout.php, ...
```

## Features
- Customer: Register/Login, Browse Menu by Category, Cart, Checkout, Order History, Table Reservation
- Admin: Dashboard stats, Manage Categories, Manage Menu Items (with image upload), Manage Orders,
  Manage Reservations, Manage Customers
- Fully responsive UI (mobile/tablet/desktop)
- Secure: prepared statements (mysqli), password hashing, session-based auth
