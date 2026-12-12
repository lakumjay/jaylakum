# Gujarati Water Business Management System

Water jar and filter water business system for `water.jaylakum.com`. The
whole interface is Gujarati. Plain PHP 8.3, PDO MySQL and vanilla JS, no
Composer and no Node build, because the site runs on shared cPanel. Live
updates use change polling about every 5 seconds with a targeted content
re-fetch instead of WebSockets, which shared hosting cannot run.

There is no dummy data. The first run creates Partner 1 from the installer
form and then locks itself.

## Install

1. In cPanel create a MySQL database and user, and give the user all
   privileges on that database.
2. On the server only, copy `config.example.php` to `config.local.php` and
   fill in the database host, name, user and password. `config.local.php` is
   gitignored and denied by `.htaccess`. Never commit it.
3. Open `install.php`. It creates the tables from `schema.sql`, seeds the
   editable defaults below, creates Partner 1 with the password typed in the
   form, makes the uploads folders and writes `install.lock`. It refuses to
   run a second time, and it also refuses if the database already has a user.
4. Log in, set jar and capsule prices in Settings, then enter the opening
   jar and capsule counts in Stock. Add Partner 2 under Staff and Partners.

Runtime files are never tracked in git: `config.local.php`, `install.lock`
and `uploads/`. A tracked runtime file blocks the cPanel git auto pull.

## Defaults seeded by the installer

Everything here is editable in Settings. Nothing else is seeded.

- Water types: normal, cold, hot, all prices 0 until the partners set them.
- Payment modes: cash (marked cash), online, UPI, bank.
- Customer types: regular daily, shopkeeper, hotel or business, personal, bulk.
- Expense categories: petrol, vehicle maintenance, filter maintenance, light
  bill, rent, salary, jar purchase, capsule purchase, water, other.
- Roles: partner (every permission), staff, driver, accountant.
  Staff run orders, delivery, stock and collecting money, with no discount,
  no reversal, no expense approval, no settings and no delete. A driver sees
  deliveries, orders, customers and stock, nothing financial. An accountant
  keeps the books and can reverse a payment, but expense approval and
  discounts stay with the partners.
- Settings: business name from the installer form, jar litres 20, jars per
  capsule 1, capsule price 0, order prefix ORD, bill prefix BILL, low jar
  stock 10, low capsule stock 20, Sunday closed 0, allow negative stock 0,
  financial year start month 4, currency ₹, invoice footer empty, logo empty.
- Counters for order and bill numbers, starting at 1.

## Accounting decisions

- Sale recognised on delivery for orders, on the sale date for retail
  bottles. The delivered date is `DATE(orders.delivered_at)`, falling back to
  `delivery_date`.
- The bill is created with the order so an advance can be taken against it.
  Undelivered and cancelled bills are excluded from sales and receivables.
- Customer balance is delivered plus retail billed minus all payments.
  Excess is advance, and it adjusts itself against future bills because the
  balance is customer level, not bill level.
- Bill due is shown per bill from the payments allocated to that bill.
  Unallocated advance is shown on the customer.
- Discount reduces the bill total and is reported separately. It is never an
  expense.
- Profit is net sales minus approved expenses, reversals netted. Udhar counts
  in sales, not in cash received. Sales and received are always separate.
- Cash in hand is cash payments minus cash expenses, all time. Online or bank
  balance likewise. Expense and vehicle log forms require a payment mode; an old row with no mode counts as cash.
- An expense is approved on entry if its creator can `expenses.approve`,
  otherwise it waits as pending and stays out of profit until approved.
- Financial entries are never deleted. A payment or expense is corrected with
  a negative reversal entry that points at the original. A reversal of a
  pending expense keeps the pending status, so it can never subtract from
  approved profit.
- Retail money is counted exactly once. A retail sale that already has a
  payment row against its bill is counted through payments, otherwise through
  `retail_sales.received`.
- Balances are always derived from movements and ledgers. No total anywhere
  is hand edited.

## Stock decisions

- Every stock figure is `SUM(qty)` over `stock_movements`, per item, water
  type and customer. Items: `water_litre`, `jar_filled`, `jar_empty`,
  `jar_damaged`, `jar_customer`, `capsule`.
- Delivery stock moves exactly once, guarded by `orders.stock_applied`.
  Entering delivered deducts filled jars by water type and capsules, and adds
  jars held by the customer. Leaving delivered, including cancelling a
  delivered order, writes the exact opposite movements.
- A delivery that would take filled jars or capsules below zero is refused
  with a Gujarati message naming what is short, unless `allow_negative_stock`
  is 1 in Settings.
- Empty returns, damage, production and purchases are their own movements, so
  jars held by a customer always match the ledger.

## Regular order generation

`generate_recurring()` runs on the dashboard and delivery pages, at most once
per request, and can also be called directly.

- It generates from the plan start date to the earlier of the upto date and
  the plan end date. There is no hidden catch up window, so a plan entered
  late still produces its real history. The unique key on recurring plan plus
  delivery date makes every rerun idempotent, including two partners opening
  the dashboard at the same second.
- Daily means every day. Weekly means the csv weekdays, 0 Sunday to 6
  Saturday, falling back to the start date weekday. Custom means every
  `interval_days` counted from the start date.
- `sunday_closed = 1` closes Sunday for every frequency. A closed shop
  delivers nothing, even on an explicit weekly Sunday.
- Skip dates never generate. A paused plan generates nothing, except that
  dates after `paused_until` generate again and the plan returns to active
  once the upto date passes `paused_until`. `paused_until` is kept as a
  barrier, so paused days never backfill on a later run. A manual resume
  restarts from today.
- An order that already exists for that plan and date, even cancelled or soft
  deleted, is never recreated.
- Generated orders are status new, with the plan items, discount, slot, time,
  driver and vehicle, and their bill.

## Layout of the code

- `index.php` router, auth gate, permission gate, `?fragment=1` for live
  re-fetch, Gujarati 404 and error pages that never leak database details.
- `app/bootstrap.php` session, PDO, settings, permissions, CSRF, flash,
  pagination, uploads, audit.
- `app/services.php` stock, orders, payments, expenses, totals, recurring
  generation, notifications, backup.
- `app/layout.php` sidebar in SRS menu order, topbar, bell, mobile navigation.
- `pages/` one file per area, functions only, no output on include.
- `api.php` `?action=version` and `?action=notifications`, login required.
- `schema.sql` MariaDB 10.11 and MySQL 8, InnoDB, utf8mb4, foreign keys.

Security: `password_hash`, secure session cookie (httponly, SameSite Lax,
secure on https), session id regenerated on login, CSRF on every form,
failed attempt and lockout columns on users, prepared statements throughout,
uploads validated by real mime type and stored under random names with code
execution denied, `.htaccess` denies config, schema and the installer lock.

WhatsApp reminders are `wa.me` prefilled links only. There is no paid gateway.

## Backup

`backup_sql()` dumps every table, structure and data, with foreign key checks
off during restore. Take a backup before any schema change.
