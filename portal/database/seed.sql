-- Mwangi Wangondu & Associates (MWA)
-- Initial Reference Data & Pending Employee Directory Seed
-- SECURITY NOTE:
--   1. NO default passwords or secret credentials are included here.
--   2. The System Administrator account (admin@mwangiwangonduandassociates.co.ke)
--      is created during first-run setup (setup.php) with an admin-chosen strong password.
--   3. Departmental employee accounts are seeded as 'pending_activation' (password_hash = NULL)
--      so they cannot log in until activated via secure one-time activation tokens or admin action.

SET NAMES utf8mb4;

INSERT INTO `roles` (`slug`, `name`, `description`, `is_system_admin`) VALUES
  ('system_admin', 'System Administrator', 'Full portal administration, account provisioning, audit logs, and system settings.', 1),
  ('ceo', 'Chief Executive Officer', 'Executive oversight across departments, employee directory, tasks, reports, and announcements.', 0),
  ('audit_officer', 'Audit Officer', 'Audit workspace, engagement tasks, working papers, and audit reporting.', 0),
  ('tax_officer', 'Tax Officer', 'Tax compliance tasks, statutory deadline tracking, and tax working papers.', 0),
  ('it_admin', 'IT Administrator', 'IT support tickets, user access assistance, system documentation, and IT asset register.', 0),
  ('marketing_officer', 'Marketing Officer', 'Campaign task management, content schedules, and marketing resource library.', 0)
ON DUPLICATE KEY UPDATE
  `name` = VALUES(`name`),
  `description` = VALUES(`description`),
  `is_system_admin` = VALUES(`is_system_admin`);

INSERT INTO `departments` (`slug`, `name`, `description`, `is_active`) VALUES
  ('administration', 'Administration', 'System administration, operations governance, and firm-wide administration.', 1),
  ('executive', 'Executive', 'Chief Executive Office, firm leadership, and strategic oversight.', 1),
  ('audit', 'Audit', 'Statutory audits, internal assurance engagements, and working paper reviews.', 1),
  ('tax', 'Tax', 'Tax advisory, statutory compliance filings, and KRA review workflows.', 1),
  ('it', 'Information Technology', 'Systems administration, staff technical support, and infrastructure governance.', 1),
  ('marketing', 'Marketing', 'Brand communications, client outreach campaigns, and corporate collateral.', 1)
ON DUPLICATE KEY UPDATE
  `name` = VALUES(`name`),
  `description` = VALUES(`description`);

INSERT INTO `system_settings` (`setting_key`, `setting_value`, `is_sensitive`) VALUES
  ('company_name', 'Mwangi Wangondu & Associates', 0),
  ('portal_title', 'MWA Employee & Operations Portal', 0),
  ('company_domain', 'mwangiwangonduandassociates.co.ke', 0),
  ('primary_admin_email', 'admin@mwangiwangonduandassociates.co.ke', 0),
  ('session_timeout_minutes', '45', 0),
  ('max_upload_mb', '10', 0),
  ('smtp_enabled', '0', 0),
  ('smtp_host', 'das127.truehost.cloud', 0),
  ('smtp_port', '587', 0),
  ('smtp_encryption', 'tls', 0),
  ('smtp_username', '', 0),
  ('smtp_password', '', 1),
  ('smtp_from_email', 'admin@mwangiwangonduandassociates.co.ke', 0),
  ('smtp_from_name', 'Mwangi Wangondu & Associates Portal', 0),
  ('maintenance_notice', '', 0)
ON DUPLICATE KEY UPDATE
  `setting_key` = VALUES(`setting_key`);

-- Pre-populate initial 5 departmental employee records in 'pending_activation' state.
-- None of these rows have a password_hash until activated securely.
INSERT INTO `users` (`role_id`, `department_id`, `full_name`, `email`, `job_title`, `status`, `must_change_password`)
SELECT r.id, d.id, 'Chief Executive Officer (CPA Michael)', 'ceo.cpamichael@mwangiwangonduandassociates.co.ke', 'Chief Executive Officer', 'pending_activation', 1
FROM `roles` r, `departments` d WHERE r.slug = 'ceo' AND d.slug = 'executive'
ON DUPLICATE KEY UPDATE `email` = VALUES(`email`);

INSERT INTO `users` (`role_id`, `department_id`, `full_name`, `email`, `job_title`, `status`, `must_change_password`)
SELECT r.id, d.id, 'Audit Department Lead', 'audit@mwangiwangonduandassociates.co.ke', 'Audit Officer', 'pending_activation', 1
FROM `roles` r, `departments` d WHERE r.slug = 'audit_officer' AND d.slug = 'audit'
ON DUPLICATE KEY UPDATE `email` = VALUES(`email`);

INSERT INTO `users` (`role_id`, `department_id`, `full_name`, `email`, `job_title`, `status`, `must_change_password`)
SELECT r.id, d.id, 'Tax Department Lead', 'tax@mwangiwangonduandassociates.co.ke', 'Tax Officer', 'pending_activation', 1
FROM `roles` r, `departments` d WHERE r.slug = 'tax_officer' AND d.slug = 'tax'
ON DUPLICATE KEY UPDATE `email` = VALUES(`email`);

INSERT INTO `users` (`role_id`, `department_id`, `full_name`, `email`, `job_title`, `status`, `must_change_password`)
SELECT r.id, d.id, 'IT Systems Administrator', 'it@mwangiwangonduandassociates.co.ke', 'IT Administrator', 'pending_activation', 1
FROM `roles` r, `departments` d WHERE r.slug = 'it_admin' AND d.slug = 'it'
ON DUPLICATE KEY UPDATE `email` = VALUES(`email`);

INSERT INTO `users` (`role_id`, `department_id`, `full_name`, `email`, `job_title`, `status`, `must_change_password`)
SELECT r.id, d.id, 'Marketing Coordinator', 'marketing@mwangiwangonduandassociates.co.ke', 'Marketing Officer', 'pending_activation', 1
FROM `roles` r, `departments` d WHERE r.slug = 'marketing_officer' AND d.slug = 'marketing'
ON DUPLICATE KEY UPDATE `email` = VALUES(`email`);
