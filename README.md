# RetailHub: Multi-Branch Retail Operations System

RetailHub is a full-stack web application for running a chain of retail stores. Cashiers ring up sales at a point-of-sale screen, managers keep their branch stocked, and head office sees every branch from one dashboard. A loyalty programme with member tiers and points is built into checkout. Every sensitive action, such as a price change, a stock write-off, a voided sale or a failed sign-in, goes into an append-only audit trail.

It is built with **Laravel 12** (PHP) as a REST API and an **AngularJS 1.8** single-page front end, with **MySQL** (XAMPP) or SQLite as the database.

## Live demo

**[retailhub-omega.vercel.app](https://retailhub-omega.vercel.app)**: sign in with any account below. Every password is `password`.

| Role | Email |
|---|---|
| Admin (head office) | `admin@retailhub.test` |
| Manager, Kuala Lumpur Central | `manager.klc@retailhub.test` |
| Cashier, Kuala Lumpur Central | `cashier.klc@retailhub.test` |

Other branches use the same pattern with `sha` (Shah Alam) or `iph` (Ipoh). All the data is fake and may be reset at any time. The first page load after a quiet spell can take a second or two while the server wakes up. The demo runs on Vercel and TiDB Cloud ([how it is deployed](docs/DEPLOY.md)).

![Point of sale](docs/screenshots/pos.png)

| Dashboard | Receipt |
|---|---|
| ![Dashboard](docs/screenshots/dashboard.png) | ![Receipt after checkout](docs/screenshots/receipt.png) |
| **Stock movement history** | **Audit log** |
| ![Movement history](docs/screenshots/movements.png) | ![Audit log](docs/screenshots/audit.png) |

## Features

| Area | What it does |
|---|---|
| **Point of sale** | Barcode / SKU scan or search, category filters, live stock on each product, cart with quantity steppers, cash change calculator, printable receipt |
| **Loyalty programme** | Register members by phone, Silver / Gold / Platinum tiers (1x, 1.5x, 2x points), automatic tier upgrades, redeem points at the till (100 pts = RM 1) |
| **Inventory** | Stock per branch, low-stock alerts, restocking, stock takes with a required reason, full movement history for every product |
| **Sales** | Searchable history with date and status filters, receipt detail, manager-only voiding that puts stock back and reverses points |
| **Dashboard** | Today's revenue, transactions and average basket, 7-day revenue chart, best sellers, payment mix, items to reorder |
| **Products** | Admin-only catalogue with cost, price and margin; price changes are audited |
| **Audit log** | Who did what, to which record, from which IP address, with before / after values |

### Roles

| Role | Can do |
|---|---|
| **Admin** (head office) | Everything, in every branch: products and prices, any branch's POS and stock, all audit logs |
| **Manager** | Their own branch: restock, stock takes, void sales, view the branch audit log |
| **Cashier** | Sell at their own branch's POS, register members, view stock (read-only) and only their own sales |

## Security

Security is part of the design, not an add-on:

- **Token authentication** with Laravel Sanctum. Tokens expire after one 8-hour shift and are kept in `sessionStorage`, so closing the tab on a shared counter PC signs the cashier out.
- **Brute-force protection**: 5 login attempts per minute per email and IP address. Unknown emails get the same error and the same timing as wrong passwords, so attackers can't discover which accounts exist.
- **Authorisation on the server**: Laravel policies (`StockPolicy`, `SalePolicy`, `ProductPolicy`) and branch scoping. A cashier who edits the request to send another `branch_id` still sells in their own branch.
- **Never trust the client**: checkout only accepts product IDs and quantities; prices, discounts and totals are always calculated on the server.
- **Deactivated staff are locked out at once**, even if they still hold a valid token.
- **Append-only audit trail**: the `AuditLog` model refuses updates and deletes; passwords and tokens are stripped before anything is logged.
- **Separation of duties**: cashiers cannot void sales, managers cannot change prices.
- **Personal data protection**: member phone numbers are masked for cashiers in lists, and cashiers never see cost prices.
- **Strict Content Security Policy** plus `X-Frame-Options`, `X-Content-Type-Options` and `Referrer-Policy` headers. AngularJS runs in `ng-csp` mode, so no `unsafe-eval` or inline scripts are allowed.

## Engineering decisions

- **Money is stored as whole sen in integer columns** (RM 12.50 = 1250), which avoids floating-point rounding errors in totals.
- **Checkout is one database transaction with row locks** (`SELECT ... FOR UPDATE`, in a fixed order to avoid deadlocks). Two tills selling the last unit at the same moment can't push stock below zero, and a failed checkout leaves nothing half-saved.
- **Receipts keep a snapshot** of each product's name and price, so old sales stay correct after a product is renamed or repriced.
- **Business rules live in service classes** (`CheckoutService`, `InventoryService`, `LoyaltyService`), so controllers stay thin and the rules are easy to unit test.
- **Every stock change is a `StockMovement` row**, so any stock level can be explained line by line.
- **N+1 query protection**: lazy loading is switched off outside production, so a missing eager load fails loudly during development.

## Tech stack

| Layer | Technology |
|---|---|
| Backend | PHP 8.2+, Laravel 12, Eloquent ORM, Laravel Sanctum |
| Frontend | AngularJS 1.8 (components, `ngRoute`, strict DI), Chart.js 4, hand-written CSS |
| Database | MySQL 8 / MariaDB (XAMPP) or SQLite |
| Testing | PHPUnit 11: feature tests for every API rule, unit tests for loyalty maths |
| CI | GitHub Actions on PHP 8.2-8.4 with SQLite, plus a MySQL 8 job |

## Getting started (Windows + XAMPP)

**You need:** [XAMPP](https://www.apachefriends.org/) with PHP 8.2 or newer, and [Composer](https://getcomposer.org/download/).

1. Start **MySQL** in the XAMPP Control Panel. (You don't need Apache, because Laravel has its own server.)
2. Open phpMyAdmin (http://localhost/phpmyadmin) and create an empty database called **`retailhub`** with collation `utf8mb4_unicode_ci`.
3. In a terminal inside the project folder, run:

   ```bash
   composer install
   copy .env.example .env        # on macOS/Linux: cp .env.example .env
   php artisan key:generate
   php artisan migrate --seed
   php artisan serve
   ```

4. Open **http://127.0.0.1:8000** and click one of the demo accounts.

`.env.example` is already set up for XAMPP (user `root`, no password). To skip MySQL entirely, comment out the `DB_` lines in `.env`, set `DB_CONNECTION=sqlite`, and run `php artisan migrate --seed` again; answer **yes** when Laravel offers to create the SQLite database file.

To start over with fresh demo data at any time: `php artisan migrate:fresh --seed`.

### Demo accounts

All passwords are `password`.

| Email | Role | Branch |
|---|---|---|
| admin@retailhub.test | Admin | All branches |
| manager.klc@retailhub.test | Manager | Kuala Lumpur Central |
| cashier.klc@retailhub.test | Cashier | Kuala Lumpur Central |
| manager.sha@retailhub.test / cashier.sha@retailhub.test | Manager / Cashier | Shah Alam |
| manager.iph@retailhub.test / cashier.iph@retailhub.test | Manager / Cashier | Ipoh |
| former.staff@retailhub.test | Cashier (deactivated) | Shows the locked-out message |

The seeder rings up about two weeks of sales through the real checkout code, so the dashboard, member points and stock movements all have realistic history.

### Troubleshooting

- **`php` is not recognised**: add `C:\xampp\php` to your Windows PATH, then open a new terminal.
- **Composer complains about a missing extension** (`zip`, `fileinfo`): open `C:\xampp\php\php.ini`, remove the `;` in front of `extension=zip` or `extension=fileinfo`, and save.
- **`SQLSTATE[HY000] [1049] Unknown database 'retailhub'`**: create the database in phpMyAdmin first (step 2).
- **`Access denied for user 'root'`**: your MySQL root user has a password; put it in `DB_PASSWORD` in `.env`.

## Running the tests

```bash
php artisan test
```

The suite uses an in-memory SQLite database, so it doesn't touch your MySQL data. It has also been run against MariaDB, the database that ships with XAMPP. It covers sign-in and rate limiting, role permissions and branch scoping, checkout (stock, rollback on failure, points earning and redemption, tier upgrades, client price tampering), voids, stock takes, member registration and the dashboard.

## Project structure

```
app/
  Enums/                 Role, MemberTier, PaymentMethod, SaleStatus, StockMovementType
  Exceptions/            BusinessRuleException, InsufficientStockException (rendered as 422 JSON)
  Http/Controllers/Api/  Thin REST controllers
  Http/Middleware/       EnsureUserIsActive, SecurityHeaders
  Http/Requests/         Form Request validation
  Http/Resources/        JSON output (money converted from sen to RM here)
  Models/                Eloquent models and relationships
  Policies/              Who may do what
  Services/              CheckoutService, InventoryService, LoyaltyService, AuditLogger, DashboardService
database/
  migrations/            Schema
  factories/, seeders/   Test and demo data
public/
  app/                   AngularJS app: app.js (routes), services/, components/ (one per page)
  css/app.css            Styles
routes/api.php           All API endpoints
tests/                   Feature/ and Unit/ tests
```

## API overview

All endpoints are under `/api` and need an `Authorization: Bearer <token>` header, except `POST /api/login`.

| Method | Endpoint | Description |
|---|---|---|
| POST | `/login` | Sign in, returns a token |
| POST | `/logout` | Revoke the current token |
| GET | `/me` | Current user |
| GET | `/dashboard` | KPIs, 7-day trend, best sellers, low stock |
| GET | `/products` | List / search products (with branch stock) |
| GET | `/products/lookup?code=` | Barcode or SKU lookup for the POS |
| POST / PUT | `/products`, `/products/{id}` | Create / update (admin) |
| GET | `/inventory` | Stock levels (`?low_only=1`, `?search=`) |
| POST | `/inventory/{id}/restock` | Add received stock (manager, admin) |
| POST | `/inventory/{id}/adjust` | Stock take with reason (manager, admin) |
| GET | `/inventory/{id}/movements` | Movement history |
| GET / POST | `/members` | List / register members |
| GET | `/members/lookup?q=` | Find by phone or card number |
| GET / POST | `/sales` | Sales history / checkout |
| POST | `/sales/{id}/void` | Void a sale with a reason (manager, admin) |
| GET | `/audit-logs` | Audit trail (manager, admin) |

Example checkout request:

```json
POST /api/sales
{
  "items": [{ "product_id": 3, "quantity": 2 }, { "product_id": 11, "quantity": 1 }],
  "member_id": 7,
  "redeem_points": 200,
  "payment_method": "ewallet"
}
```

## Ideas for next steps

- Supplier purchase orders that create restocks when goods arrive
- Stock transfers between branches
- Scheduled low-stock email to branch managers (Laravel queues and notifications)
- Export sales reports to Excel / PDF
