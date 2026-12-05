# Sanket Tuition Classes — Multi-Tenant Tuition SaaS

Plain PHP 8.3 + MySQL. No composer, no Laravel, no Node build step.
Vanilla JS + inline CSS. Design tokens from the UI/UX guideline PDF.
Multi-tenant: every table has `tenant_id`, every query filters by it,
tenant name is always visible in the top bar.

## Folder structure

```
sanket/
  index.php          Front controller / router (?page=slug)
  config.php         DB config: config.local.php > env > defaults
  config.example.php Template for config.local.php
  schema.sql         All 52 tables (Flow PDF section 8)
  install.php        Creates DB + tables + seed data, then locks itself
  manifest.json      PWA manifest
  sw.js              Service worker (offline read-only banner)
  app/
    bootstrap.php    DB, session, auth, permissions, helpers
    layout.php       Sidebar / top bar / mobile bottom nav / More drawer
    crud.php         Generic tenant-scoped CRUD engine
  pages/
    auth.php         Login, forgot password (OTP demo), profile, logout
    dashboard.php    Per-role dashboards + CSS bar charts
    masters.php      Academic year, branch, medium, standard, stream,
                     subject, fee head, grade + batches + rooms/benches
    students.php     Inquiries, admission, student view, ID card print
    staff.php        Teachers / office / labour + salary structure
    fees.php         Fee plans + installments, collect payment, receipts
    attendance.php   Student bulk attendance, staff check in/out
    exams.php        Exams, marks entry, publish, marksheet print
    learning.php     Planner, homework + submissions, materials, notices
    activities.php   Activities, tours (consent + seats), seating chart
    ops.php          Maintenance tickets, expenses, salary/payroll
    reports.php      Fees / attendance / pending fees / students + CSV
    settings.php     Roles + permissions, custom fields, users, tenants,
                     plans, subscriptions, notifications, logs, search
  assets/
    style.css        Design tokens exactly as per guideline PDF
    app.js           Drawer, quick-add, offline banner, attendance helpers
    icon.png         PWA icon 512x512
  uploads/           File uploads (kept out of git)
```

## Setup (local)

1. Start MySQL/MariaDB. Create the database, or let the installer do it:
   `mysql -u root -e "CREATE DATABASE sanket_saas CHARACTER SET utf8mb4;"`
2. `cp config.example.php config.local.php` and fill DB_HOST / DB_NAME /
   DB_USER / DB_PASS (local default is root with no password).
3. Run the installer in a browser: `http://localhost:8000/install.php`
   (or `php -S localhost:8000` from the `sanket/` folder, then open it).
4. The installer creates tables, seeds demo data, writes `install.lock`.
5. Login at `index.php?page=login`.
6. **After install, delete `install.php` from the server.**

## Setup (cPanel, subdomain sanket.jaylakum.com)

1. In cPanel, create subdomain `sanket.jaylakum.com` pointing to
   `public_html/sanket` (or the repo folder `sanket/` inside the
   jaylakum.com document root).
2. Create a MySQL database + user in cPanel > MySQL Databases.
   Grant the user ALL PRIVILEGES on that database.
3. Upload the `sanket/` folder contents to the subdomain folder.
4. Copy `config.example.php` to `config.local.php` and fill the cPanel
   DB_HOST (usually `localhost`), DB_NAME, DB_USER, DB_PASS.
   `config.local.php` is NOT in git; never commit real credentials.
5. Open `https://sanket.jaylakum.com/install.php` in the browser.
6. Login, change all demo passwords, then delete `install.php`.
7. The app works on plain shared hosting: PHP 8.3 + MySQL only.

## Default logins (seeded by install.php — change after first login)

| Role | Class code | Login ID | Password |
| --- | --- | --- | --- |
| Super Admin | `platform` | `admin` | `admin1234` |
| Class Admin | `sanket` | `admin` | `admin1234` |
| Demo Teacher | `sanket` | `teacher.1` | `teacher123` |
| Demo Student (Aarav Patel) | `sanket` | `aarav.patel.1` | `student123` |
| Demo Parent (Ramesh Patel) | `sanket` | `parent.1` | `parent123` |

Two more demo students are seeded: Meera Shah (`meera.shah.2` /
`student123`) and Jay Desai (`jay.desai.3` / `student123`), with parents
`parent.2` and `parent.3` / `parent123`.

## Login rules

- Class code + login ID + password. Super admin uses class code `platform`.
- 5 wrong attempts = account locked for 15 minutes.
- Forgot password: OTP flow is a stub (no SMS gateway yet). The 6-digit
  OTP is shown on screen labelled DEMO, valid 5 minutes, max 3 tries.
- Suspended class or suspended user cannot log in.

## Roles and permissions

Permission format is `module.action` (for example `fees.create`).
The matrix from Flow PDF section 3 is seeded in `role_permissions`.
Every page checks permissions server-side in PHP, not only in the menu.
Super Admin and Class Admin get all permissions; Teacher and Accountant
get their working set; Student and Parent get read-only views of their
own data. Edit permissions in Settings > Roles & Permissions.

## What is built (done)

- SaaS: plans, tenants, subscriptions, expiry check on login.
- Login, lockout, OTP forgot-password stub, profile / change password.
- Roles/permissions editor, custom fields engine (fields + values,
  DynamicForm rendering on the student form, key locked after save).
- Masters: academic year, branch, medium, standard, stream, subject,
  batch/class, room, bench (auto-generate R{row}C{col}).
- Students: inquiry to admission, auto admission no (SCT-YYYY-0001),
  capacity check, guardian + student/parent logins created on admission,
  fee plan assigned with installments, ID card print view.
- Staff: teacher/office/labour, staff code auto (STF-0001), subject +
  class mapping, salary structure, teacher login created.
- Fees: heads, plans, installments (total must equal plan amount),
  collect payment (pending cap, discount needs reason, non-cash needs
  reference, receipt no auto unique RCP-YYYYMMDD-0001), receipt print,
  cancel receipt with reason, fee reminder list (overdue auto list).
- Attendance: student bulk mark (default all Present, date capped at
  today), absent triggers a parent notification log entry; staff/labour
  check in/out with hours, half day halves hours, daily wage.
- Salary/payroll: monthly calc from attendance (monthly/hourly/daily/
  lecture), bonus/deduction/advance, net never negative, approve/pay,
  slip print.
- Planner, homework + submissions (per-student status), study material,
  notices.
- Exams: weekly/monthly/final, marks entry (0 to total, absent flag,
  grade auto from grade master), publish blocked until every active
  student has marks, published exams locked, marksheet print.
- Activities, tours (parent consent required, seat limit enforced),
  bench seating (auto assign by roll/random/boy-girl, one student one
  seat, print chart).
- Maintenance tickets, expenses.
- Reports: fee collection, attendance, pending fees, students; filters
  date/branch/std/stream/class; CSV export + print.
- Activity logs, WhatsApp-style parent notification log (stored text
  only, no real SMS yet), global search, quick-add menu, dashboard
  charts with plain CSS bars (no chart library).
- PWA: manifest.json + service worker, offline read-only banner.
  Mobile: top app bar + bottom nav (Home, Students, Attendance, Fees,
  More) + More drawer with grouped modules.

## Pending / not built yet

- Real SMS/WhatsApp gateway for OTP and parent notifications (log only).
- Payment gateway (Razorpay/UPI link) for online fee payment.
- File upload storage for study material (URL field works; upload
  field is a future step).
- Real PDF export for reports (print stylesheet / browser Save as PDF
  works today).
- Student/parent self-service: parents currently see the dashboard;
  a dedicated parent portal view is a future step.
- Email sending (no mailer configured).
- Automated tests: smoke-tested manually (see Test results below).
- `install.php` must be deleted from the live server after install.
- Demo passwords must be changed after first login.

## Test results

Local testing (2026-12-05, PHP 8.3.6, MariaDB 10.11.14, root, no
password, database `sanket_saas`):

- `php -l` on every PHP file: no syntax errors.
- Installer: database created, schema installed, all seed data created,
  install.lock written, second run refused.
- Login: class admin (`sanket` / `admin` / `admin1234`) OK; super admin
  (`platform` / `admin` / `admin1234`) OK; teacher/student/parent logins OK.
- Dashboard: class admin dashboard renders with demo students, fees,
  attendance chart.
- Students: admission form, ID card print, student view tabs.
- Fees: fee plan list, collect payment, receipt print, overdue list.
- Attendance: bulk mark page renders and saves.
- See the full test log in the build report delivered with this app.

NOT tested: live cPanel deploy (no cPanel access from this machine),
real SMS/WhatsApp, payment gateway, mobile device (only responsive CSS
verified in browser widths 375/390/768 in the stylesheet), concurrent
multi-tenant isolation beyond tenant_id filtering in code.
