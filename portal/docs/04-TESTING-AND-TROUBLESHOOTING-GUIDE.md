# QA Testing & Troubleshooting Guide

Because PHP and MariaDB are not executed inside static build sandboxes, complete this live verification checklist immediately after deploying to Truehost cPanel (`public_html/portal/`).

---

## 1. End-to-End Acceptance Checklist (Live Server)

1. **Setup & Installer Lock**
   - Load `/portal/setup.php`, verify all 4 server/DB checks pass, create `admin@mwangiwangonduandassociates.co.ke`, and confirm subsequent visits to `/portal/setup.php` return HTTP 403 (`Installer Locked`).
2. **Authentication & Security**
   - Test valid login for System Admin; verify redirect to `admin/dashboard.php`.
   - Test wrong password 5 consecutive times and confirm 15-minute rate-limit message appears and `login_attempts` / `activity_logs` record the failures.
   - Activate the 5 departmental accounts (`ceo.cpamichael@`, `audit@`, `tax@`, `it@`, `marketing@`) via their one-time `/activate-account.php?token=...` links and confirm each lands on its respective dashboard.
3. **RBAC Separation**
   - Sign in as `ceo.cpamichael@`: confirm access to `departments/executive.php` and firm directory/tasks/reports, and confirm HTTP 403 when visiting `admin/settings.php` or `admin/logs.php`.
   - Sign in as `it@`: confirm access to `departments/it.php` tickets & asset register, and confirm IT cannot generate a reset link for a `system_admin` account or access `admin/settings.php`.
   - Sign in as `audit@` or `tax@`: confirm departmental tasks & documents are isolated appropriately unless marked Company-Wide.
4. **Documents & Direct-URL Protection**
   - Upload a PDF or XLSX document, verify download succeeds via `download.php?id=...`, and confirm `activity_logs` records `document_downloaded`.
   - Attempt to upload a `.php` or `.html` file; verify upload is rejected by extension + `finfo` MIME checks.
   - Attempt to browse directly to `/portal/config/database.example.php` or `/portal/storage/uploads/` — confirm Apache returns HTTP 403 Forbidden.
5. **Email & SMTP**
   - Save Truehost SMTP settings in `admin/settings.php` and click **Send Test Email**. Confirm receipt in inbox and check email headers for `SPF: PASS` and `DKIM: PASS`.

---

## 2. Common Truehost cPanel Troubleshooting

| Symptom | Cause | Resolution |
| :--- | :--- | :--- |
| **HTTP 500 Internal Server Error** | Missing PHP extension or syntax error / wrong `.htaccess` directive | Check `storage/logs/portal_php_errors.log` and cPanel **Metrics → Errors**. Confirm PHP 8.1+ and `pdo_mysql` + `fileinfo` are enabled in **Select PHP Version**. |
| **CSRF Token Expired on Every Login** | PHP `session.save_path` unwritable or HTTPS cookie mismatch | Verify `https://` is active if `Secure` cookies are enabled, and check `session.save_path` in **cPanel → Select PHP Version → Options**. |
| **File Upload Fails on >2 MB Files** | PHP `upload_max_filesize` / `post_max_size` defaults to `2M` | Raise `upload_max_filesize` and `post_max_size` to `16M` in **cPanel → MultiPHP INI Editor** / Select PHP Version Options. |
| **SMTP Connection Refused / Timeout** | Incorrect port or outbound firewall rule | Try port `587` (`TLS`) or `465` (`SSL`) with the exact hostname from **cPanel → Email Accounts → Connect Devices**. |
| **404 on Subdirectory Links** | Base URL misdetection behind reverse proxy | Create `config/app.php` from `config/app.example.php` and explicitly set `'base_url' => 'https://mwangiwangonduandassociates.co.ke/portal'`. |
