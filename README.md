# Shoes4You

A basic online shoe shop written in plain PHP and MySQL (no frameworks), made for a college assignment.
It runs locally on Apache using XAMPP or WAMP.

## What it does

**Customers** can:
- browse all shoes and search by name, brand or description
- register an account and log in / log out
- add shoes to a cart, change quantities and remove items
- check out and pay through a dummy payment gateway
- see their own order history

**Admins** can do everything a customer can, plus use the **Admin panel** to:
- add, edit and delete products
- view all user accounts (with number of paid orders and total spent)
- view the full transaction history (every order, its items, and every payment attempt)

## Setup (XAMPP)

1. Install XAMPP and start **Apache** and **MySQL** from the XAMPP Control Panel.
2. Copy the whole `shoes4you` folder into `C:\xampp\htdocs\` (on Mac: `/Applications/XAMPP/htdocs/`).
3. Open <http://localhost/phpmyadmin>, click the **Import** tab, choose `schema.sql` and click **Go**.
   This creates the `shoes4you` database, its tables and the sample data.
   (Or from a terminal: `mysql -u root -p < schema.sql`.)
4. Open <http://localhost/shoes4you/> in your browser.

For WAMP, use the `www` folder instead of `htdocs`. Everything else is the same.

If your MySQL `root` user has a password, or you use a different user, change the
`DB_USER` / `DB_PASS` values at the top of `config.php`.

## Test accounts

| Role     | Email                  | Password      |
|----------|------------------------|---------------|
| Admin    | admin@shoes4you.com    | admin123      |
| Customer | customer@example.com   | customer123   |

New accounts made on the Register page are always customers. To make another admin,
change that user's `role` to `admin` in phpMyAdmin.

## Dummy payment gateway

The gateway lives in `gateway/pay.php` and pretends to be an external payment provider.
It follows the diagram: the order page sends a **Payment Request** to the gateway, and the
gateway sends a **Payment Confirmation** back to the shop.

1. `checkout.php` saves the order as `pending` and redirects to the gateway (Payment Request).
2. The gateway checks the card details, records the attempt in the `payments` table with a
   transaction reference like `TXN-1A2B3C4D5E6F`, and if approved redirects back to the shop.
3. `order_complete.php` receives the confirmation, checks that transaction really exists and
   was approved, marks the order `paid`, reduces stock and empties the cart.

Test cards (any name, any future expiry such as `12/29`, any 3-digit CVV):

| Card number           | Result   |
|-----------------------|----------|
| 4242 4242 4242 4242   | Approved |
| 4000 0000 0000 0000   | Declined (any number ending in 0000) |

No real money moves and only the last 4 digits of the card are stored.
If a payment is declined the order stays `pending` and the customer can try again from **My orders**.

## How it maps to the diagram

| Diagram box        | Files |
|--------------------|-------|
| Browse Products    | `index.php` (list + search) |
| Product Table      | `products` table |
| Customer           | `register.php`, `cart.php`, `my_orders.php` |
| Login System       | `login.php`, `logout.php`, `register.php` |
| User Table         | `users` table |
| Order              | `checkout.php`, `order_complete.php`, `orders` + `order_items` tables |
| Payment Gateway    | `gateway/pay.php`, `payments` table |
| Admin              | `admin/index.php`, `admin/users.php`, `admin/orders.php` |
| Add / Edit Product | `admin/product_form.php`, `admin/products.php` (delete) |

## Files

```
shoes4you/
├── config.php            database connection + helper functions (included by every page)
├── index.php             product list and search
├── register.php          create a customer account
├── login.php / logout.php
├── cart.php              view and change the cart
├── checkout.php          review cart and place the order
├── order_complete.php    payment confirmation page
├── my_orders.php         a customer's own orders
├── gateway/pay.php       the dummy payment gateway
├── admin/
│   ├── index.php         admin dashboard
│   ├── products.php      product list + delete
│   ├── product_form.php  add / edit a product
│   ├── users.php         all users
│   └── orders.php        transaction history
├── includes/             shared header and footer
├── style.css
└── schema.sql            database tables + sample data
```

## Security basics included

- Passwords are hashed with `password_hash()` and checked with `password_verify()`.
- Every query that uses user input is a PDO prepared statement (no SQL injection).
- Everything printed to the page goes through `htmlspecialchars()` via the `e()` helper (no XSS).
- Every page in `admin/` calls `require_admin()`, so customers and guests are sent away.
- The session ID is regenerated on login, and deletes are done with POST forms, not links.

## Assumptions I made (change these if your brief says otherwise)

- **Currency is GBP (£)** and sizes are UK sizes. Change the `money()` function in `config.php` for another currency.
- **Each product row is one size.** To sell the same shoe in several sizes, add it once per size.
- **Guests can fill a cart**, but must log in to check out. The cart is kept in the session.
- **Product images are optional.** Admins can enter an image URL or a path such as
  `images/my-shoe.jpg` (create an `images` folder inside `shoes4you`). Without one a grey "No image" box shows.
- **Stock is reduced when payment succeeds**, not when the order is placed.
- **Deleting a product keeps old orders intact.** Order items store the product name and price at the time of purchase.
- No CSRF tokens, email verification or password reset, to keep the project simple.
