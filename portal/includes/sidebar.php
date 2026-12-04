<?php
/**
 * Role-Aware Sidebar Navigation
 */
declare(strict_types=1);

$navActive = $activeNav ?? '';
$roleSlug  = $currentUser['role_slug'] ?? '';
?>
<aside class="portal-sidebar" id="portalSidebar" aria-label="Primary Navigation">
  <div class="sidebar-brand">
    <img src="<?php echo e(portal_url('assets/images/mwa-mark.svg')); ?>" alt="MWA Monogram">
    <div>
      <div class="sidebar-brand-title">Mwangi Wangondu &amp; Associates</div>
      <div class="sidebar-brand-sub">Internal Operations Portal</div>
    </div>
  </div>

  <nav class="sidebar-nav">
    <div class="nav-section-label">Workspace</div>
    <a class="nav-link <?php echo $navActive === 'dashboard' ? 'active' : ''; ?>" href="<?php echo e(portal_url(default_dashboard_path($currentUser))); ?>">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="9"/><rect x="14" y="3" width="7" height="5"/><rect x="14" y="12" width="7" height="9"/><rect x="3" y="16" width="7" height="5"/></svg>
      <span>My Dashboard</span>
    </a>

    <?php if (has_permission($currentUser, 'view_executive_overview')): ?>
      <a class="nav-link <?php echo $navActive === 'executive' ? 'active' : ''; ?>" href="<?php echo e(portal_url('departments/executive.php')); ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 3v18h18"/><path d="M18 9l-5 5-4-4-3 3"/></svg>
        <span>Executive Overview</span>
      </a>
    <?php endif; ?>

    <?php if (has_permission($currentUser, 'view_audit_workspace')): ?>
      <a class="nav-link <?php echo $navActive === 'dept_audit' ? 'active' : ''; ?>" href="<?php echo e(portal_url('departments/audit.php')); ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
        <span>Audit Desk</span>
      </a>
    <?php endif; ?>

    <?php if (has_permission($currentUser, 'view_tax_workspace')): ?>
      <a class="nav-link <?php echo $navActive === 'dept_tax' ? 'active' : ''; ?>" href="<?php echo e(portal_url('departments/tax.php')); ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="4" y="2" width="16" height="20" rx="2"/><line x1="8" y1="6" x2="16" y2="6"/><line x1="8" y1="10" x2="16" y2="10"/><line x1="8" y1="14" x2="12" y2="14"/></svg>
        <span>Tax Compliance</span>
      </a>
    <?php endif; ?>

    <?php if (has_permission($currentUser, 'view_it_workspace')): ?>
      <a class="nav-link <?php echo $navActive === 'dept_it' ? 'active' : ''; ?>" href="<?php echo e(portal_url('departments/it.php')); ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="3" width="20" height="14" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/></svg>
        <span>IT Operations</span>
      </a>
    <?php endif; ?>

    <?php if (has_permission($currentUser, 'view_marketing_workspace')): ?>
      <a class="nav-link <?php echo $navActive === 'dept_marketing' ? 'active' : ''; ?>" href="<?php echo e(portal_url('departments/marketing.php')); ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 12h-4l-3 9L9 3l-3 9H2"/></svg>
        <span>Marketing Hub</span>
      </a>
    <?php endif; ?>

    <div class="nav-section-label">Operations</div>
    <a class="nav-link <?php echo $navActive === 'tasks' ? 'active' : ''; ?>" href="<?php echo e(portal_url('employee/tasks.php')); ?>">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>
      <span>Tasks &amp; Assignments</span>
    </a>

    <a class="nav-link <?php echo $navActive === 'documents' ? 'active' : ''; ?>" href="<?php echo e(portal_url('employee/documents.php')); ?>">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
      <span>Documents</span>
    </a>

    <a class="nav-link <?php echo $navActive === 'announcements' ? 'active' : ''; ?>" href="<?php echo e(portal_url('employee/announcements.php')); ?>">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 11l18-5v12L3 13v-2z"/><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6"/></svg>
      <span>Announcements</span>
    </a>

    <a class="nav-link <?php echo $navActive === 'directory' ? 'active' : ''; ?>" href="<?php echo e(portal_url('employee/directory.php')); ?>">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
      <span>Employee Directory</span>
    </a>

    <a class="nav-link <?php echo $navActive === 'notifications' ? 'active' : ''; ?>" href="<?php echo e(portal_url('employee/notifications.php')); ?>">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
      <span>Notifications</span>
    </a>

    <?php if (is_system_admin($currentUser)): ?>
      <div class="nav-section-label">System Administration</div>
      <a class="nav-link <?php echo $navActive === 'admin_employees' ? 'active' : ''; ?>" href="<?php echo e(portal_url('admin/employees.php')); ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="8.5" cy="7" r="4"/><line x1="20" y1="8" x2="20" y2="14"/><line x1="23" y1="11" x2="17" y2="11"/></svg>
        <span>Manage Employees</span>
      </a>
      <a class="nav-link <?php echo $navActive === 'admin_departments' ? 'active' : ''; ?>" href="<?php echo e(portal_url('admin/departments.php')); ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="9" y1="4" x2="9" y2="22"/></svg>
        <span>Departments</span>
      </a>
      <a class="nav-link <?php echo $navActive === 'admin_tasks' ? 'active' : ''; ?>" href="<?php echo e(portal_url('admin/tasks.php')); ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 11 12 14 22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
        <span>All Tasks &amp; Assignments</span>
      </a>
      <a class="nav-link <?php echo $navActive === 'admin_documents' ? 'active' : ''; ?>" href="<?php echo e(portal_url('admin/documents.php')); ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/></svg>
        <span>Document Vault</span>
      </a>
      <a class="nav-link <?php echo $navActive === 'admin_announcements' ? 'active' : ''; ?>" href="<?php echo e(portal_url('admin/announcements.php')); ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
        <span>Manage Notices</span>
      </a>
      <a class="nav-link <?php echo $navActive === 'admin_logs' ? 'active' : ''; ?>" href="<?php echo e(portal_url('admin/logs.php')); ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
        <span>Audit &amp; Activity Logs</span>
      </a>
      <a class="nav-link <?php echo $navActive === 'admin_settings' ? 'active' : ''; ?>" href="<?php echo e(portal_url('admin/settings.php')); ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9c.26.6.77 1.02 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
        <span>System Settings</span>
      </a>
      <a class="nav-link <?php echo $navActive === 'admin_demo' ? 'active' : ''; ?>" href="<?php echo e(portal_url('admin/demo.php')); ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>
        <span>Demo Mode (<?php echo mwa_is_demo_mode() ? 'On' : 'Off'; ?>)</span>
      </a>
    <?php endif; ?>

    <div class="nav-section-label">Account</div>
    <a class="nav-link <?php echo $navActive === 'profile' ? 'active' : ''; ?>" href="<?php echo e(portal_url('employee/profile.php')); ?>">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
      <span>My Profile &amp; Password</span>
    </a>
  </nav>

  <div class="sidebar-footer">
    <div class="sidebar-user-name"><?php echo e($currentUser['full_name']); ?></div>
    <div class="sidebar-user-meta"><?php echo e($currentUser['email']); ?></div>
  </div>
</aside>
