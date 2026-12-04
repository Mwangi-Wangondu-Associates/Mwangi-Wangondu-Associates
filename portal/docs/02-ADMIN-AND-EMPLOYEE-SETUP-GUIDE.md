# First-Run Administrator & Employee Onboarding Guide

No default passwords are shipped with the MWA Employee Portal. Follow this workflow immediately after deploying files and configuring your database.

---

## 1. Run the First-Time Installer (`setup.php`)

1. Open `https://mwangiwangonduandassociates.co.ke/portal/setup.php` in your browser over HTTPS.
2. Confirm all four **Server & Database Checks** report green (`Ready` / `Connected` / `Seeded`).
   - If tables are not yet seeded, click **Run Schema & Reference Seed Now**.
3. Complete the **Administrator Setup** form:
   - **Administrator Company Email:** `admin@mwangiwangonduandassociates.co.ke`
   - **Password:** Choose a unique passphrase (minimum 10 characters with uppercase, lowercase, number, and symbol). Store it securely in a password manager.
   - Keep **Generate one-time activation links for the 5 pre-listed departmental staff accounts** checked.
4. Submit **Complete Portal Setup & Lock Installer**.

---

## 2. Save Activation Links & Remove Setup Script

1. Upon completion, the portal displays five single-use activation links (valid for 72 hours) for:
   - `ceo.cpamichael@mwangiwangonduandassociates.co.ke` — Chief Executive Officer (`Executive`)
   - `audit@mwangiwangonduandassociates.co.ke` — Audit Officer (`Audit`)
   - `tax@mwangiwangonduandassociates.co.ke` — Tax Officer (`Tax`)
   - `it@mwangiwangonduandassociates.co.ke` — IT Administrator (`Information Technology`)
   - `marketing@mwangiwangonduandassociates.co.ke` — Marketing Officer (`Marketing`)
2. Deliver each person's private link directly to them (or re-issue anytime via **Manage Employees → Reset Link** after SMTP email is configured).
3. Although `setup.php` automatically locks via `storage/.installed` and checks for an active administrator in MySQL, **delete `public_html/portal/setup.php`** (or set its permissions to `0000`) via cPanel File Manager once onboarding is complete.

---

## 3. Role Separation & Security Boundaries

| Account | Role | Scope |
| :--- | :--- | :--- |
| `admin@mwangiwangonduandassociates.co.ke` | System Administrator | Full user provisioning, department administration, system/SMTP settings, audit logs, vault & task governance. |
| `ceo.cpamichael@mwangiwangonduandassociates.co.ke` | Chief Executive Officer | Firm-wide executive dashboard, departmental metrics, employee directory, all tasks, executive reports, company announcements. Cannot edit System Settings or audit logs. |
| `it@mwangiwangonduandassociates.co.ke` | IT Administrator | IT support tickets, IT asset register, IT documentation, and password-reset assistance for non-sysadmin staff. Cannot alter System Admin credentials or global portal settings. |
| `audit@mwangiwangonduandassociates.co.ke` | Audit Officer | Audit workspace, engagement checklists, audit working papers, departmental announcements, directory & own tasks. |
| `tax@mwangiwangonduandassociates.co.ke` | Tax Officer | Tax compliance workspace, filing deadlines, tax working papers, departmental announcements, directory & own tasks. |
| `marketing@mwangiwangonduandassociates.co.ke` | Marketing Officer | Marketing Hub, campaign calendar, brand resource library, departmental announcements, directory & own tasks. |
