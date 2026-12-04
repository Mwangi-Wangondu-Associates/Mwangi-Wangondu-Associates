# MWA Company Email & Truehost SMTP Setup Guide

This guide covers creating and managing official `@mwangiwangonduandassociates.co.ke` mailboxes on Truehost cPanel (Server DAS127) and connecting them securely to the Employee Portal.

---

## 1. Create Official Company Email Accounts in cPanel

1. Log in to **cPanel** and open **Email → Email Accounts**.
2. Click **+ Create** and provision each official mailbox:
   - `admin@mwangiwangonduandassociates.co.ke`
   - `ceo.cpamichael@mwangiwangonduandassociates.co.ke`
   - `audit@mwangiwangonduandassociates.co.ke`
   - `tax@mwangiwangonduandassociates.co.ke`
   - `it@mwangiwangonduandassociates.co.ke`
   - `marketing@mwangiwangonduandassociates.co.ke`
3. Assign each mailbox a unique strong password (never reuse cPanel or portal passwords across mailboxes).
4. **Storage Quota Guidance (Webhosting Lite FREE):**
   - Free/Lite hosting plans share a modest total disk quota across website files, database, and email.
   - Start each mailbox at **250 MB – 500 MB** instead of "Unlimited" so one mailbox cannot exhaust site disk space and break portal uploads or MySQL writes.
   - Periodically archive large attachments or monitor **cPanel → Disk Usage**.

---

## 2. Accessing Webmail & Configuring Forwarders

- **Webmail:** Staff can check mail in any browser at `https://mwangiwangonduandassociates.co.ke/webmail` (or via **cPanel → Email Accounts → Check Email → Roundcube**).
- **Forwarders:** Under **cPanel → Email → Forwarders**, you may forward alerts (for example, `info@` or `admin@`) carefully without creating forwarding loops. Keep sensitive client audit/tax correspondence inside official firm mailboxes rather than forwarding to personal free email accounts.

---

## 3. Desktop & Mobile Mail Client Configuration (Outlook / Apple Mail / Phone)

Always open **cPanel → Email Accounts → Connect Devices** next to a mailbox to confirm live hostnames and ports for your account. Typical Truehost DAS127 TLS/SSL settings:

- **Username:** Full company email address (e.g., `audit@mwangiwangonduandassociates.co.ke`)
- **Password:** That specific mailbox's email password
- **Incoming Server (IMAP):** `das127.truehost.cloud` — Port `993` (SSL/TLS)
- **Outgoing Server (SMTP):** `das127.truehost.cloud` — Port `587` (STARTTLS) or Port `465` (SSL/TLS)
- **Authentication:** Required (`AUTH LOGIN` / Password) for both incoming and outgoing mail.

---

## 4. Connecting Portal Notifications & Password Resets via SMTP

Once mailboxes are created and verified in Webmail:

1. Sign in to the Portal as **System Administrator** (`admin@mwangiwangonduandassociates.co.ke`).
2. Open **System Settings** (`admin/settings.php`).
3. Enable **Use authenticated SMTP** and enter:
   - **SMTP Server / Host:** `das127.truehost.cloud` *(verify in cPanel → Connect Devices)*
   - **SMTP Port:** `587`
   - **Encryption:** `TLS / STARTTLS (Port 587)`
   - **SMTP Username:** `admin@mwangiwangonduandassociates.co.ke` (or dedicated portal notification address)
   - **SMTP Mailbox Password:** The mailbox password created in Step 1
   - **From Email Address:** Must match your authenticated domain mailbox (`admin@mwangiwangonduandassociates.co.ke`) to satisfy SPF alignment.
4. Click **Save Settings**.
5. Use the **Verify Email Delivery → Send Test Email** panel on the right to send a live test message and confirm receipt.

---

## 5. DNS Verification (MX, SPF, DKIM & DMARC)

To prevent firm emails and portal password resets from bouncing or landing in spam:

1. Open **cPanel → Email → Email Deliverability** and check the status for `mwangiwangonduandassociates.co.ke`.
2. Ensure valid **SPF** and **DKIM** records are published in your active DNS provider (Truehost Zone Editor or Cloudflare, whichever manages authoritative nameservers):
   - **MX Record:** Points to your active mail server (`mwangiwangonduandassociates.co.ke` / `das127.truehost.cloud`).
   - **SPF (`TXT`):** Authorizes your Truehost mail IP/server (`v=spf1 +a +mx include:... ~all` — copy the exact recommended record from cPanel Email Deliverability).
   - **DKIM (`TXT`):** `default._domainkey.mwangiwangonduandassociates.co.ke` copied from cPanel Email Deliverability.
   - **DMARC (`TXT`):** `_dmarc.mwangiwangonduandassociates.co.ke` starting with `v=DMARC1; p=quarantine; rua=mailto:admin@mwangiwangonduandassociates.co.ke` once SPF and DKIM both pass.
