# CanteenHub

**IT312 — Integrative Programming and Technologies | Track B**
Davao del Norte State College (DNSC) · Institute of Computing · 2026

![Backend](https://img.shields.io/badge/Backend-Laravel%2012-red)
![API](https://img.shields.io/badge/API-REST%20%2B%20JSON-blue)
![Auth](https://img.shields.io/badge/Auth-Laravel%20Sanctum-orange)
![Database](https://img.shields.io/badge/Database-MySQL%20(XAMPP)-informational)
![Holidays](https://img.shields.io/badge/External%20API-Nager.Date-green)

A canteen pre-order and claim system. Students order meals ahead, pay from a wallet or at the cashier, and claim their food with a signed, single-use QR code. Staff prepare orders, verify claims, restock food and top up wallets. Administrators manage accounts, review a hash-chained audit log and export reports.

> The system runs on a local development server. The GCash payment is a **mock gateway**, not a real payment channel. Passwords and secret keys are not published in this repository.

## Contents

- [Overview and features](#overview-and-features)
- [Technology stack](#technology-stack)
- [Architecture and data flow](#architecture-and-data-flow)
- [Role-based access](#role-based-access)
- [Repository structure](#repository-structure)
- [Setup](#setup)
- [Environment variables](#environment-variables)
- [Running the system](#running-the-system)
- [Imports and automation](#imports-and-automation)
- [API specification](#api-specification)
- [Data mapping](#data-mapping)
- [Security](#security)
- [Testing](#testing)
- [Requirements coverage](#requirements-coverage)

## Overview and features

**Students**
- Browse the menu (only available, in-stock food is shown) and filter by category
- Order as **Walk-in** or **Pre-order** (pickup 7:00 AM to before 5:00 PM, within 60 days, not on a Philippine holiday)
- Pay with **wallet (Pay with QR)** or **Pay on cashier**
- Track each order: Placed → Paid → Preparing → Ready → Claimed
- Show a signed, one-use QR claim code at the counter
- Cancel a pending order (stock is returned) and delete cancelled orders

**Staff**
- **Kitchen** board: confirm cash payments and move orders to preparing and ready
- **Claim** page: scan the QR code with the camera or type the claim code
- **Stock** page: add new food with a photo or emoji, edit, restock, hide or delete food
- **Wallet** page: search a student and top up their wallet with a confirmation step
- Order history

**Administrators**
- Overview dashboard: order counts, sales by day, month or year, top sellers and payment methods
- Orders list by status, with card and table views
- User management: create, edit, deactivate, reset passwords, assign roles
- Hash-chained audit log with chain verification
- Report export as **CSV, JSON or XML** with masked student numbers

## Technology stack

| Layer | Implementation |
|---|---|
| Backend | PHP, Laravel 12, Laravel Sanctum |
| Database | MySQL through XAMPP |
| Frontend | HTML, CSS and vanilla JavaScript |
| QR | qrcodejs for display; jsQR and the browser barcode detector for scanning |
| External API | Nager.Date public holidays |
| Payment | Mock GCash gateway with a signed webhook (`mock-gateway/`) |
| Version control | Git and GitHub |

## Architecture and data flow

```
Student / Staff / Admin pages (HTML, CSS, JavaScript)
        |  REST + JSON, bearer token
        v
Laravel API: authentication, roles, validation, rate limits
   |              |                    |                 |
Database    Import commands       Nager.Date API      Mock GCash
            (CSV, XML,            (PH holidays)       + signed webhook
             signed manifest)
```

1. **Sign in.** The user logs in and receives a token. The API checks the role on every protected request.
2. **Order.** The student picks items, order type and payment method. The server checks stock, takes prices from the database and saves the order in one transaction.
3. **Payment.** A wallet order is paid immediately. A cash order stays pending until staff confirm the cash.
4. **Preparation.** Staff move the order from paid to preparing to ready.
5. **Claim.** Staff scan the signed QR code and the order is marked claimed exactly once.
6. **Imports.** Files are listed in a signed manifest, verified, validated row by row, then archived.
7. **Reporting.** Reports export as CSV, JSON or XML, and a daily summary is written to a log.

## Role-based access

| Role | Can access |
|---|---|
| Student | Menu, own orders, own wallet balance, own account |
| Staff | Kitchen, Claim, Stock, Wallet top-ups, order history |
| Admin | Everything staff can do, plus users, audit log and reports |

Staff and admin accounts are created by an administrator. Students register themselves.

## Repository structure

```
CanteenHub/
├── app/
│   ├── Console/Commands/   # Import, signing and holiday sync commands
│   ├── Http/               # Controllers and middleware
│   ├── Models/
│   ├── Notifications/
│   ├── Providers/
│   ├── Services/
│   └── Support/
├── bootstrap/
├── config/
├── database/               # Migrations and seeders
├── mock-gateway/           # Mock GCash payment service
├── public/                 # Student, staff and admin pages, CSS, images
├── resources/
├── routes/                 # api.php, web.php, console.php
├── sample-data/            # Sample vendor sales CSV and top-up XML
├── storage/
├── tests/
├── .env.example
└── composer.json
```

## Setup

Requirements: PHP 8.2+, Composer, XAMPP (MySQL), Git.

```bash
git clone https://github.com/ethelgabutero514/CanteenHub.git
cd CanteenHub
composer install
cp .env.example .env        # on Windows PowerShell: Copy-Item .env.example .env
php artisan key:generate
```

1. Start **MySQL** in the XAMPP Control Panel and create an empty database (for example `canteenhub`).
2. Fill in `.env` (see below).
3. Create the tables and sample data:

```bash
php artisan migrate --seed
php artisan storage:link
```

## Environment variables

Real values go in `.env`, which is never committed. `.env.example` lists the names with placeholder values.

| Variable | Purpose |
|---|---|
| `APP_KEY` | Laravel application key (generated by `key:generate`) |
| `APP_URL` | Base URL of the app |
| `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | MySQL connection |
| `BCRYPT_ROUNDS` | Password hashing cost |
| `SEED_PASSWORD` | Password given to seeded demo accounts |
| `APP_TIMEZONE` | Set to `Asia/Manila` |
| `QR_SECRET` | Secret for signing QR claim codes |
| `MOCK_GCASH_URL` | Address of the mock GCash gateway (default `http://127.0.0.1:9000`) |
| `MOCK_GCASH_WEBHOOK_URL` | Hub webhook the gateway calls (default `http://127.0.0.1:8000/api/webhooks/mock-gcash`) |
| `MOCK_GCASH_API_KEY` | Key the Hub uses to call the mock gateway |
| `MOCK_GCASH_WEBHOOK_SECRET` | HMAC secret for signed payment webhooks |
| `[FILL: manifest HMAC key name]` | Secret for signing and verifying import manifests |

## Running the system

```bash
php artisan serve
```

Then open:

| Page | Address |
|---|---|
| Student login | `http://127.0.0.1:8000/[FILL: student page]` |
| Staff and admin login | `http://127.0.0.1:8000/[FILL: staff page]` |
| Mock GCash gateway | `http://127.0.0.1:9000` |
| API base | `http://127.0.0.1:8000/api` |

To use the mock GCash payment gateway, open a second terminal in the project folder and run:

```bash
php -S 127.0.0.1:9000 -t mock-gateway
```

Keep both terminals open while using the system.

## Imports and automation

Vendor sales (CSV) and cashier top-ups (XML) arrive in the drop folder with a signed `manifest.json`.

| Command | What it does |
|---|---|
| `php artisan import:sign` | Demo tool for the office side: lists the import files in `manifest.json` and signs it |
| `php artisan import:run` | Imports every new vendor CSV and cashier XML, archives the files, then writes the daily summary |
| `php artisan import:vendor-sales` | Imports one vendor sales CSV, validates every row and logs every reject |
| `php artisan import:topups` | Imports one cashier top-up XML, validates every entry and credits student wallets |
| `php artisan holidays:sync` | Fetches Philippine public holidays from Nager.Date and saves them |
| `php artisan audit:chain` | Verifies the audit log hash chain, or chains existing rows once |

A typical demo run:

```bash
php artisan import:sign
php artisan import:run
```

**Scheduled tasks**

| Task | When |
|---|---|
| `import:run` (imports and daily summary) | Daily at 2:00 AM |
| `holidays:sync` | Monthly, and on demand when a year is missing |
| `audit:chain` (verify the hash chain) | Daily |

On Windows, add a Task Scheduler entry that runs this every minute from the project folder:

```bash
php artisan schedule:run
```

Processed files move to `archive/`, rejected files to `rejected/`, and files already imported are skipped. Results are written to `import.log`.

## API specification

All paths begin with `/api`. Protected routes can also return 401, 403 and 429.

| Method | Path | Access | Main responses |
|---|---|---|---|
| POST | `/login` | Public | 200, 401, 422, 429 |
| POST | `/register` | Public | 201, 422, 429 |
| POST | `/password/forgot` | Public | 200, 422, 429 |
| POST | `/password/reset` | Public | 200, 422, 429 |
| GET | `/menu` | Public | 200 |
| POST | `/webhooks/mock-gcash` | Signed gateway call | 200, 401, 422 |
| POST | `/logout` | Signed in | 200 |
| GET | `/me` | Signed in | 200 |
| POST | `/password/change` | Signed in | 200, 422 |
| GET | `/orders` | Signed in | 200 |
| POST | `/orders` | Signed in | 201, 422, 503 |
| GET | `/orders/{order}` | Owner or staff | 200, 404 |
| DELETE | `/orders/{order}` | Owner | 200, 404, 409 |
| GET | `/staff/orders` | Staff, admin | 200 |
| PATCH | `/staff/orders/{order}/status` | Staff, admin | 200, 409, 422 |
| POST | `/staff/claim` | Staff, admin | 200, 409, 422 |
| GET | `/claims/{code}/verify` | Staff, admin | 200, 422 |
| GET | `/staff/menu` | Staff, admin | 200 |
| POST | `/staff/menu` | Staff, admin | 201, 422 |
| PATCH | `/staff/menu/{item}` | Staff, admin | 200, 404, 422 |
| PATCH | `/staff/menu/{item}/restock` | Staff, admin | 200, 404, 422 |
| DELETE | `/staff/menu/{item}` | Staff, admin | 200, 404, 422 |
| GET | `/staff/students` | Staff, admin | 200 |
| POST | `/staff/students/{user}/topup` | Staff, admin | 200, 404, 422 |
| GET | `/reports` | Staff, admin | 200, 422 |
| GET | `/audit-log` | Admin | 200 |
| GET | `/audit-log/verify` | Signed in | 200 |
| GET | `/admin/users` | Admin | 200 |
| POST | `/admin/users` | Admin | 201, 422 |
| PATCH | `/admin/users/{user}` | Admin | 200, 404, 422 |
| POST | `/admin/users/{user}/reset-password` | Admin | 200, 404 |
| DELETE | `/admin/users/{user}` | Admin | 200, 404 |

Full request and response examples are in Appendix E of the manuscript.

## Data mapping

**Vendor sales CSV** → `vendor_sales`
Header must be `sale_date, vendor_name, item_name, quantity, amount`.

| Source | Target | Rule |
|---|---|---|
| sale_date | sale_date | Required; YYYY-MM-DD |
| vendor_name | vendor_name | Required; up to 80 characters |
| item_name | item_name | Required; up to 100 characters |
| quantity | quantity | Whole number from 1 to 1,000 |
| amount | amount | Number from 0 to 100,000 |

**Cashier top-up XML** → `wallet_topups` (root element `topups`, max 2 MB)

| Source | Target | Rule |
|---|---|---|
| ref | topup_ref | Required; up to 40 characters; not used before |
| student_no | user_id | Must match a user's student number |
| cashier | cashier_name | Required; up to 80 characters |
| amount | amount | More than 0 and at most 10,000 |
| timestamp | topup_at | YYYY-MM-DDTHH:MM:SS |

**Nager.Date holidays (JSON)** → `holidays`: `date` → `holiday_date`, `localName` or `name` → `name`.

Rejected rows are saved with their reason and written to `import.log`. The full specification is in Appendix F of the manuscript.

## Security

- Token authentication (Laravel Sanctum) and role checks for student, staff and admin
- Salted password hashes (bcrypt)
- Server-side allow-list validation; prices are never taken from the browser
- Parameterized queries through Eloquent and the query builder
- Rate limits on login, registration, password reset, ordering and claiming
- HMAC-SHA256 signed import manifests with SHA-256 file hashes; altered or repeated files are rejected
- Signed QR claim codes, claimable once through a single atomic update
- Signed payment webhook
- Masked student numbers in staff views and reports
- Hash-chained audit log of sign-ins, orders, claims, top-ups and menu changes, verified daily
- Uploaded food photos checked by content and saved under random names
- Secrets read from `.env` only

## Testing

Test cases cover login, wrong role, invalid and reused tokens, SQL injection, order limits, holiday and pickup-time rules, price tampering, cancelling, double claims, altered claim codes, repeated imports and bad webhook signatures. Results are in Appendix G of the manuscript.

```bash
php artisan test
```

## Requirements coverage

| ID | Requirement | Where |
|---|---|---|
| R1 | Automation script with log and archive | Import commands, `import.log`, `archive/` |
| R2 | Scheduled run and daily summary | Laravel scheduler at 2:00 AM |
| R3 | Solution design document | Manuscript, Chapters I–II |
| R4 | Emerging technology | Signed QR claim code; hash-chain audit log |
| R5 | Consume an API with error handling | Nager.Date client: timeouts, error codes, bad data |
| R6 | Holidays API for dates | Pre-orders blocked on PH holidays |
| R7 | Own REST API (8+ endpoints) | 32 endpoints, see above |
| R8 | Client per role using only the API | Student, staff and admin pages |
| R9 | Mapping spec, adapters, reject log | CSV and XML importers |
| R10 | CSV, JSON and XML export | Reports page |
| R11 | Allow-list validation | Request validation and import rules |
| R12 | Hashed passwords, tokens, 3 roles | Sanctum and bcrypt |
| R13 | Parameterized queries, `.env` secrets | Eloquent; `.env` not committed |
| R14 | HMAC-signed manifests | `manifest.json` check before import |
| R15 | Signed verifiable token | QR claim code and verify endpoint |
| R16 | Masked IDs and audit log | Reports, staff views, audit log |
| R17 | Test evidence | Appendix G |
| R18 | 30 outside raters | Appendices A–D |
