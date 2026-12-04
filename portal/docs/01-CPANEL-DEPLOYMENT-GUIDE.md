# MWA Employee Portal — Isolated Subdomain Deployment Guide (Truehost cPanel)

- **Target Portal URL:** `https://portal.mwangiwangonduandassociates.co.ke`
- **Main Public Website (Untouched):** `https://mwangiwangonduandassociates.co.ke` (GitHub Pages)
- **Hosting Environment:** Truehost Shared cPanel Hosting (Server DAS127, Webhosting Lite FREE)

> Hosting the Employee Portal on `portal.mwangiwangonduandassociates.co.ke` isolates PHP 8.x + MySQL on Truehost while your public website stays online on GitHub Pages with zero downtime or overwrite risk.

---

## Step 1 — Create the `portal` Subdomain in Truehost cPanel

1. Log in to **Truehost cPanel**.
2. Open **Domains → Domains** (in older themes, **Subdomains**).
3. Click **Create A New Domain**.
4. Enter: `portal.mwangiwangonduandassociates.co.ke`
5. **Uncheck** *"Share document root (/home/<user>/public_html) with domain"*.
6. Set **Document Root** to `public_html/portal` (or `/home/<cpanel_user>/portal.mwangiwangonduandassociates.co.ke` — both are automatically detected). Click **Submit**.

---

## Step 2 — Add the `portal` DNS `A` Record

Because your main website (`mwangiwangonduandassociates.co.ke`) uses GitHub Pages, **do not alter** the apex `@` or `www` DNS records.

1. In cPanel's right sidebar under **General Information**, copy your actual **Shared IP Address** (also listed in your Truehost account details email). Never guess or copy an unverified IP.
2. Open the DNS panel holding your domain's authoritative nameservers (cPanel **Zone Editor**, your domain registrar, or Cloudflare).
3. Add one new **A Record**:
   - **Type:** `A`
   - **Host / Name:** `portal`
   - **Points to / IPv4:** Your actual Truehost **Shared IP Address** from General Information
   - **TTL:** `300` (5 minutes) or Automatic
   - *(If using Cloudflare proxy, set DNS-only/Grey Cloud first until AutoSSL completes.)*

---

## Step 3 — Enable HTTPS via AutoSSL

1. Wait 5–30 minutes for DNS propagation (`portal.mwangiwangonduandassociates.co.ke` resolves to your Truehost Shared IP).
2. In cPanel, open **Security → SSL/TLS Status**.
3. Check `portal.mwangiwangonduandassociates.co.ke` and click **Run AutoSSL**.
   - `portal/.htaccess` explicitly permits `.well-known/` so AutoSSL validation succeeds cleanly.
4. Once SSL is green, open **Domains → Domains** and toggle **Force HTTPS Redirect** ON for `portal.mwangiwangonduandassociates.co.ke`.

---

## Step 4 — Confirm PHP 8.x & Extensions

1. Open **cPanel → Software → Select PHP Version** (or **MultiPHP Manager**).
2. Ensure `portal.mwangiwangonduandassociates.co.ke` uses **PHP 8.1, 8.2, or 8.3**.
3. Verify required extensions are enabled:
   - `pdo`, `pdo_mysql`, `fileinfo`, `openssl`, `mbstring`, `session`
4. In **Options** (or **MultiPHP INI Editor**), set:
   - `upload_max_filesize = 16M`
   - `post_max_size = 16M`

---

## Step 5 — Create MySQL Database & User

1. Open **cPanel → Databases → MySQL® Databases**.
2. **Create New Database:** e.g. `<cpanel_user>_mwa_portal` → **Create Database**.
3. **Add New User:** e.g. `<cpanel_user>_portal_usr` with a strong generated password → **Create User**.
4. **Add User to Database:** Select both user and database → click **Add** → select **ALL PRIVILEGES** → **Make Changes**.

---

## Step 6 — Upload & Extract `mwa-employee-portal.zip`

1. Open **cPanel → Files → File Manager** and open your subdomain Document Root (`public_html/portal`).
2. Click **Settings** (top-right) and enable **Show Hidden Files (dotfiles)**.
3. Upload `mwa-employee-portal.zip`.
4. Select `mwa-employee-portal.zip` → click **Extract** → confirm the target folder is `public_html/portal`.
5. Verify `setup.php`, `login.php`, `.htaccess`, `config/`, `includes/`, and `database/` sit directly inside `public_html/portal/` (not nested inside `public_html/portal/portal/`).
6. Delete `mwa-employee-portal.zip` from `public_html/portal/` after extraction.

---

## Step 7 — Run First-Time Setup (`setup.php`)

1. Visit **`https://portal.mwangiwangonduandassociates.co.ke/setup.php`**.
2. Confirm all **Server & Database Pre-Flight Checks** are green.
3. Under **Configure MySQL Database Connection**, enter `localhost`, port `3306`, database name, username, and password from Step 5, then click **Test Connection & Save Config**.
4. Click **Import Schema & Seed Roles/Employees Now**.
5. Register the primary System Administrator (`admin@mwangiwangonduandassociates.co.ke`) with a strong personal password (`10+` chars, upper/lower/number/symbol). Keep both options checked to generate the 5 one-time employee activation links and starter sample tasks, then click **Complete Portal Setup & Lock Installer**.
6. Copy the 5 one-time activation links displayed once on screen.
7. For maximum hygiene, **delete `setup.php`** in cPanel File Manager once verified (`storage/.installed` already enforces HTTP 403).

---

## Step 8 — Optional Extra Filesystem Hardening

Once setup works smoothly, you can optionally isolate configuration and uploaded files above `public_html`:

1. Create `/home/<cpanel_user>/mwa_portal_config/` (`0750`) and move `public_html/portal/config/database.php` inside it (`0600`). The portal checks `../mwa_portal_config/database.php` and `../../mwa_portal_config/database.php` automatically.
2. Optionally create `/home/<cpanel_user>/mwa_portal_storage/uploads/` (`0750`) and `logs/` (`0750`), copy `config/app.example.php` to `/home/<cpanel_user>/mwa_portal_config/app.php`, and point `'storage_path'` to `/home/<cpanel_user>/mwa_portal_storage`.

---

## Step 9 — Email / SMTP & Truehost Mailbox Limits

- Portal employee accounts live in the **MySQL `users` table** and work **independently of cPanel email mailbox creation** (important on Webhosting Lite FREE if mailbox quotas are limited).
- You only need **one** cPanel mailbox (such as `admin@mwangiwangonduandassociates.co.ke`) if you want automated SMTP emails via **System Settings → Outgoing Email**:
  - Host: `das127.truehost.cloud`
  - Port: `587` (`TLS / STARTTLS`) or `465` (`SSL`)
  - Username: full email address (e.g. `admin@mwangiwangonduandassociates.co.ke`)
- Even without SMTP enabled, administrators can generate and copy one-time activation and password-reset links directly inside **Manage Employees**.

---

## Step 10 — Verification & Role Testing Checklist

1. Activate the 5 departmental accounts via their one-time `/activate-account.php?token=...` links:
   - `admin@mwangiwangonduandassociates.co.ke` → System Admin Dashboard
   - `ceo.cpamichael@mwangiwangonduandassociates.co.ke` → Executive Overview
   - `audit@mwangiwangonduandassociates.co.ke` → Audit Workspace
   - `tax@mwangiwangonduandassociates.co.ke` → Tax Workspace
   - `it@mwangiwangonduandassociates.co.ke` → IT Workspace & Support Queue
   - `marketing@mwangiwangonduandassociates.co.ke` → Marketing Workspace
2. Verify RBAC isolation: logging in as `audit@` or `marketing@` and visiting `/admin/employees.php` returns `403 Access Restricted`.
3. Create a task, upload a sample PDF/DOCX in Documents, download it cleanly, submit an IT ticket, and verify `Activity Logs` under System Admin.
4. Confirm `https://mwangiwangonduandassociates.co.ke` (main public site) continues serving normally from GitHub Pages.

---

## Step 11 — Opt-In Demo / Test Mode (Staging Only)

- Demo mode is **disabled by default** (`'demo_mode' => false` in `config/app.example.php`). Never seed `.demo@` users on a live client-facing production database unless intentionally staging.
- To enable opt-in demo testing on a staging instance:
  1. Copy `config/app.example.php` to `config/app.php` (or `../mwa_portal_config/app.php`) and set `'demo_mode' => true`.
  2. Sign in as System Admin and open **Demo Mode** (`admin/demo.php`).
  3. Generate one-time activation links or runtime-generated temporary passwords for the 6 isolated `.demo@mwangiwangonduandassociates.co.ke` accounts.
  4. Demo users are strictly flagged (`is_demo = 1`) and isolated from production company documents (`can_view_document()` blocks cross-access).
- Before switching to live production:
  1. Click **Purge All Demo Accounts & Sample Data** in `admin/demo.php`.
  2. Set `'demo_mode' => false` in `config/app.php`.

---

## Troubleshooting

- **`portal.mwangiwangonduandassociates.co.ke` does not load (DNS error):** Verify the `A` record for `portal` in your authoritative DNS panel points to cPanel's **Shared IP Address** and wait 10–30 minutes for DNS TTL propagation.
- **AutoSSL fails to issue HTTPS certificate:** Ensure Cloudflare proxy is disabled (grey cloud) during issuance and confirm `.htaccess` contains `RewriteRule ^\.well-known/ - [L]`.
- **HTTP 500 Internal Server Error:** Confirm **Show Hidden Files** is enabled and check `storage/logs/portal_php_errors.log` in File Manager; verify PHP 8.1+ is active and `public_html/portal/.htaccess` was extracted cleanly.
- **`fileinfo` extension warning during uploads or setup:** Enable `fileinfo` under **cPanel → Select PHP Version → Extensions**.
- **MySQL Access Denied during setup:** Re-verify in **MySQL® Databases** that the database user was explicitly added to the database with **ALL PRIVILEGES** and that cPanel username prefixes (`<cpanel_user>_...`) match.
- **Installer returns `403 Installer Locked` unexpectedly:** Confirm `storage/.installed` does not exist prior to first-run setup; remove it only before completing initial setup for the first time.
