# Deploying the demo to Vercel (free)

The live demo runs on **Vercel** (Hobby plan) with a **TiDB Cloud Serverless** database (MySQL-compatible). Both are free for non-commercial use.

## How it works

- `api/index.php` is the one PHP function. It runs on the community runtime [`vercel-php`](https://github.com/vercel-community/php), pinned to `0.7.4` (PHP 8.3) in `vercel.json`.
- Static files (`public/app`, `public/vendor`, `public/css`, the favicons) are served straight from `public/`. Every other request goes to Laravel.
- Vercel's filesystem is read-only, so Laravel's caches and compiled views go to `/tmp`, and logs go to `stderr` (see the Vercel logs). These settings are in `vercel.json`.
- Sessions use cookies. Cache (login throttling) and data use the TiDB database. Queues run synchronously, because the app dispatches no jobs.

## One-time setup

1. **TiDB Cloud:** create a free *Serverless* cluster in a region near you (for example Singapore). Under **Connect**, copy the host, port (`4000`), user and password. Then create the database:
   ```sql
   CREATE DATABASE retailhub;
   ```
2. **Create the tables and demo data** from your own machine. In a terminal in this folder, with MySQL credentials pointing at TiDB, run:
   ```powershell
   $env:DB_HOST="<tidb host>"; $env:DB_PORT="4000"; $env:DB_DATABASE="retailhub"
   $env:DB_USERNAME="<tidb user>"; $env:DB_PASSWORD="<tidb password>"
   $env:MYSQL_ATTR_SSL_CA="C:\xampp\apache\bin\curl-ca-bundle.crt"
   php artisan migrate --seed --force
   ```
   Close the terminal afterwards so the variables are gone.
3. **GitHub:** push this repository (without `.env`; it is git-ignored).
4. **Vercel:** choose *Add New → Project* and import the GitHub repo. Leave the framework preset as *Other*. Before deploying, add these **Environment Variables**:

   | Name | Value |
   |---|---|
   | `APP_KEY` | a new key from `php artisan key:generate --show` (not your local one) |
   | `APP_URL` | `https://<project>.vercel.app` |
   | `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | from TiDB |

5. Deploy. After that, every push to `main` deploys automatically.

## Demo logins

The seeder creates `admin@retailhub.test`, plus `manager.<branch>@retailhub.test` and `cashier.<branch>@retailhub.test` accounts. Every password is `password`. This is fine for a public demo because the data is fake. To reset the demo data, run step 2 again with `migrate:fresh --seed --force`.

## Troubleshooting

- **500 error on every page:** check `APP_KEY` and the `DB_*` variables in Vercel, then open the function logs.
- **Database SSL errors:** TiDB requires TLS. `MYSQL_ATTR_SSL_CA` in `vercel.json` points to the CA bundle on Vercel's Linux image.
- **First request is slow:** that is a cold start, about 1–2 seconds after the site has been idle. It is normal on the free plan.
