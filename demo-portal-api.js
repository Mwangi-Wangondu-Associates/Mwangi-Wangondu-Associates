import fs from 'fs';
import path from 'path';
import crypto from 'crypto';

const ROLE_PERMS = {
  system_admin: [
    'manage_users', 'manage_departments', 'manage_settings', 'view_audit_logs',
    'manage_all_tasks', 'create_tasks', 'manage_all_documents', 'upload_documents',
    'manage_announcements', 'view_executive_overview', 'view_all_departments',
    'view_directory', 'manage_support_tickets', 'manage_it_assets',
    'view_audit_workspace', 'view_tax_workspace', 'view_it_workspace', 'view_marketing_workspace'
  ],
  ceo: [
    'view_executive_overview', 'view_all_departments', 'view_directory',
    'view_all_tasks', 'create_tasks', 'manage_announcements', 'upload_documents',
    'view_company_documents', 'view_audit_workspace', 'view_tax_workspace',
    'view_it_workspace', 'view_marketing_workspace'
  ],
  audit_officer: [
    'view_audit_workspace', 'view_directory', 'create_tasks', 'upload_documents', 'create_department_announcements'
  ],
  tax_officer: [
    'view_tax_workspace', 'view_directory', 'create_tasks', 'upload_documents', 'create_department_announcements'
  ],
  it_admin: [
    'view_it_workspace', 'view_directory', 'manage_support_tickets', 'manage_it_assets',
    'assist_user_accounts', 'create_tasks', 'upload_documents', 'create_department_announcements'
  ],
  marketing_officer: [
    'view_marketing_workspace', 'view_directory', 'create_tasks', 'upload_documents', 'create_department_announcements'
  ]
};

function generateTempPasscode(length = 12) {
  const upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
  const lower = 'abcdefghijkmnpqrstuvwxyz';
  const digits = '23456789';
  const sym = '!@#%&*-';
  const all = upper + lower + digits + sym;
  const pick = (pool) => pool[crypto.randomInt(0, pool.length)];
  const chars = [pick(upper), pick(lower), pick(digits), pick(sym)];
  while (chars.length < length) {
    chars.push(pick(all));
  }
  for (let i = chars.length - 1; i > 0; i--) {
    const j = crypto.randomInt(0, i + 1);
    [chars[i], chars[j]] = [chars[j], chars[i]];
  }
  return chars.join('');
}

function hashPasscode(password) {
  const salt = crypto.randomBytes(16).toString('hex');
  const derived = crypto.scryptSync(String(password), salt, 32).toString('hex');
  return `${salt}:${derived}`;
}

function verifyPasscode(password, storedHash) {
  if (!storedHash || typeof storedHash !== 'string' || !storedHash.includes(':')) return false;
  const [salt, expectedHex] = storedHash.split(':');
  const actualBuf = crypto.scryptSync(String(password), salt, 32);
  const expectedBuf = Buffer.from(expectedHex, 'hex');
  if (actualBuf.length !== expectedBuf.length) return false;
  return crypto.timingSafeEqual(actualBuf, expectedBuf);
}

function buildInitialDemoState() {
  const now = new Date();
  const isoDay = (offsetDays) => {
    const d = new Date(now.getTime() + offsetDays * 86400000);
    return d.toISOString().split('T')[0];
  };

  const departments = [
    { id: 1, slug: 'administration', name: 'Administration', description: 'Firm portal governance, user provisioning, and system configuration.', isActive: true },
    { id: 2, slug: 'executive', name: 'Executive Management', description: 'Managing partner oversight, quality review, and firm strategy.', isActive: true },
    { id: 3, slug: 'audit', name: 'Audit & Assurance', description: 'Statutory audits, donor grant assurance, and ISA compliance.', isActive: true },
    { id: 4, slug: 'tax', name: 'Tax Advisory', description: 'KRA corporate tax, VAT, PAYE compliance, and dispute support.', isActive: true },
    { id: 5, slug: 'it', name: 'Information Technology', description: 'Infrastructure, SMTP/webmail operations, and internal support desk.', isActive: true },
    { id: 6, slug: 'marketing', name: 'Marketing & Client Relations', description: 'Firm communications, proposals, and client advisory briefings.', isActive: true }
  ];

  const userBlueprints = [
    { id: 1, roleSlug: 'system_admin', roleName: 'System Administrator', deptId: 1, deptName: 'Administration', fullName: 'Demo System Administrator', email: 'admin.demo@mwangiwangonduandassociates.co.ke', jobTitle: 'System Administrator', phone: '+254 700 000 101', ext: '101' },
    { id: 2, roleSlug: 'ceo', roleName: 'CEO / Executive', deptId: 2, deptName: 'Executive Management', fullName: 'CPA Michael (Demo CEO)', email: 'ceo.demo@mwangiwangonduandassociates.co.ke', jobTitle: 'Managing Partner / CEO', phone: '+254 700 000 102', ext: '102' },
    { id: 3, roleSlug: 'audit_officer', roleName: 'Audit Officer', deptId: 3, deptName: 'Audit & Assurance', fullName: 'Sarah Wanjiku (Demo Audit)', email: 'audit.demo@mwangiwangonduandassociates.co.ke', jobTitle: 'Senior Audit Associate', phone: '+254 700 000 103', ext: '201' },
    { id: 4, roleSlug: 'tax_officer', roleName: 'Tax Officer', deptId: 4, deptName: 'Tax Advisory', fullName: 'David Kamau (Demo Tax)', email: 'tax.demo@mwangiwangonduandassociates.co.ke', jobTitle: 'Senior Tax Specialist', phone: '+254 700 000 104', ext: '301' },
    { id: 5, roleSlug: 'it_admin', roleName: 'IT Officer', deptId: 5, deptName: 'Information Technology', fullName: 'Brian Kiprop (Demo IT)', email: 'it.demo@mwangiwangonduandassociates.co.ke', jobTitle: 'IT & Systems Officer', phone: '+254 700 000 105', ext: '401' },
    { id: 6, roleSlug: 'marketing_officer', roleName: 'Marketing Officer', deptId: 6, deptName: 'Marketing & Client Relations', fullName: 'Grace Njeri (Demo Marketing)', email: 'marketing.demo@mwangiwangonduandassociates.co.ke', jobTitle: 'Marketing & Comms Officer', phone: '+254 700 000 106', ext: '501' }
  ];

  const users = userBlueprints.map((u) => {
    const passcode = generateTempPasscode(12);
    return {
      ...u,
      status: 'active',
      mustChangePassword: false,
      isDemo: true,
      passwordHash: hashPasscode(passcode),
      demoPasscode: passcode,
      lastLoginAt: null,
      createdAt: now.toISOString()
    };
  });

  const tasks = [
    {
      id: 1,
      title: '[SAMPLE] Annual Statutory Audit Checklist — Manufacturing Client',
      description: 'Verify trial balance reconciliation, fixed asset register schedules, and ISA 500 working paper sign-offs.',
      departmentId: 3,
      departmentName: 'Audit & Assurance',
      createdBy: 1,
      priority: 'High',
      status: 'In Progress',
      category: 'Statutory Audit',
      dueDate: isoDay(5),
      assigneeIds: [3],
      notes: [
        { id: 1, authorName: 'Sarah Wanjiku (Demo Audit)', text: '[SAMPLE] Opening balances tied cleanly to prior year audited financial statements.', createdAt: now.toISOString() }
      ],
      createdAt: now.toISOString()
    },
    {
      id: 2,
      title: '[SAMPLE] Monthly VAT & PAYE iTax Filing Review',
      description: 'Confirm client withholding tax certificates and reconcile input VAT schedules ahead of the 20th deadline.',
      departmentId: 4,
      departmentName: 'Tax Advisory',
      createdBy: 2,
      priority: 'Urgent',
      status: 'Pending',
      category: 'VAT Compliance',
      dueDate: isoDay(2),
      assigneeIds: [4],
      notes: [],
      createdAt: now.toISOString()
    },
    {
      id: 3,
      title: '[SAMPLE] Verify Truehost DAS127 TLS 1.2+ SMTP Transport',
      description: 'Run post-deployment TLS verification against das127.truehost.cloud:587 and document DNS SPF/DKIM records.',
      departmentId: 5,
      departmentName: 'Information Technology',
      createdBy: 1,
      priority: 'Medium',
      status: 'Under Review',
      category: 'Infrastructure',
      dueDate: isoDay(4),
      assigneeIds: [5],
      notes: [],
      createdAt: now.toISOString()
    },
    {
      id: 4,
      title: '[SAMPLE] Publish Q2 IFRS & Tax Advisory Client Briefing',
      description: 'Finalize layout for the quarterly East Africa regulatory briefing and coordinate partner review.',
      departmentId: 6,
      departmentName: 'Marketing & Client Relations',
      createdBy: 2,
      priority: 'Medium',
      status: 'Pending',
      category: 'Client Newsletter',
      dueDate: isoDay(8),
      assigneeIds: [6],
      notes: [],
      createdAt: now.toISOString()
    },
    {
      id: 5,
      title: '[SAMPLE] Quarterly Donor Grant Audit Peer Review',
      description: 'Sample overdue follow-up item demonstrating overdue risk visibility across Executive & Audit KPIs.',
      departmentId: 3,
      departmentName: 'Audit & Assurance',
      createdBy: 2,
      priority: 'High',
      status: 'Overdue',
      category: 'Quality Assurance',
      dueDate: isoDay(-2),
      assigneeIds: [3],
      notes: [],
      createdAt: now.toISOString()
    }
  ];

  const documents = [
    {
      id: 1,
      title: '[SAMPLE] MWA Staff Security & Confidentiality Handbook',
      description: 'Firm-wide policy covering ICPAK confidentiality standards, password hygiene, and portal usage.',
      category: 'Policy',
      departmentId: null,
      departmentName: 'Company-Wide',
      visibility: 'company',
      originalFilename: 'MWA_Security_Handbook_SAMPLE.pdf',
      fileSize: 284160,
      uploadedBy: 1,
      uploaderName: 'Demo System Administrator',
      sampleBody: 'MWANGI WANGONDU & ASSOCIATES — DEMO SAMPLE POLICY\nStatus: NON-PRODUCTION DEMO PREVIEW\nAll MWA staff must protect client audit files and use strong personal passwords.',
      createdAt: now.toISOString()
    },
    {
      id: 2,
      title: '[SAMPLE] Audit Working Paper Template (ISA 315)',
      description: 'Standardized risk assessment working paper template restricted to Audit & Assurance.',
      category: 'Audit Working Paper',
      departmentId: 3,
      departmentName: 'Audit & Assurance',
      visibility: 'department',
      originalFilename: 'ISA_315_Working_Paper_SAMPLE.xlsx',
      fileSize: 142336,
      uploadedBy: 3,
      uploaderName: 'Sarah Wanjiku (Demo Audit)',
      sampleBody: 'MWANGI WANGONDU & ASSOCIATES — AUDIT WORKING PAPER [SAMPLE]\nDepartment: Audit & Assurance\nDemonstrates department-level visibility isolation.',
      createdAt: now.toISOString()
    },
    {
      id: 3,
      title: '[SAMPLE] Partner Board Strategy Summary Q2',
      description: 'Restricted executive briefing accessible strictly to CEO / Executive Management and System Admin.',
      category: 'Executive Report',
      departmentId: 2,
      departmentName: 'Executive Management',
      visibility: 'restricted',
      originalFilename: 'Executive_Board_Summary_SAMPLE.pdf',
      fileSize: 512000,
      uploadedBy: 2,
      uploaderName: 'CPA Michael (Demo CEO)',
      sampleBody: 'MWANGI WANGONDU & ASSOCIATES — RESTRICTED EXECUTIVE FILE [SAMPLE]\nOnly Executive Management and System Admin may download this file.',
      createdAt: now.toISOString()
    },
    {
      id: 4,
      title: '[SAMPLE] KRA Monthly Compliance Checklist 2026',
      description: 'Tax Advisory departmental schedule covering PAYE, NSSF, SHIF, Housing Levy, and VAT due dates.',
      category: 'Tax Compliance',
      departmentId: 4,
      departmentName: 'Tax Advisory',
      visibility: 'department',
      originalFilename: 'KRA_Tax_Checklist_2026_SAMPLE.docx',
      fileSize: 98304,
      uploadedBy: 4,
      uploaderName: 'David Kamau (Demo Tax)',
      sampleBody: 'MWANGI WANGONDU & ASSOCIATES — TAX COMPLIANCE CHECKLIST [SAMPLE]\nDepartment: Tax Advisory.',
      createdAt: now.toISOString()
    }
  ];

  const announcements = [
    {
      id: 1,
      title: '[SAMPLE] Welcome to the MWA Employee Portal Interactive Demo',
      body: 'Use the Role Switcher or sign in as any of the 6 .demo@ roles to verify department dashboards, RBAC permissions, task updates, IT support tickets, and protected document boundaries. No production records are affected.',
      category: 'Company-Wide',
      departmentId: null,
      departmentName: 'All Staff',
      isPinned: true,
      createdBy: 1,
      authorName: 'Demo System Administrator',
      publishedAt: now.toISOString()
    },
    {
      id: 2,
      title: '[SAMPLE] Truehost DAS127 Scheduled Maintenance Advisory',
      body: 'Sample IT notice: Automated MySQL portal backups run nightly; staff should submit access or webmail tickets directly through the IT Support Queue.',
      category: 'IT Notice',
      departmentId: 5,
      departmentName: 'Information Technology',
      isPinned: false,
      createdBy: 5,
      authorName: 'Brian Kiprop (Demo IT)',
      publishedAt: now.toISOString()
    },
    {
      id: 3,
      title: '[SAMPLE] Statutory Filing Cutoff Reminder for Engagement Teams',
      body: 'Sample Executive notice: All tax compliance working papers for April clients should be uploaded to the protected Document Library 48 hours before filing.',
      category: 'Executive',
      departmentId: null,
      departmentName: 'Executive Notice',
      isPinned: false,
      createdBy: 2,
      authorName: 'CPA Michael (Demo CEO)',
      publishedAt: now.toISOString()
    }
  ];

  const tickets = [
    {
      id: 1,
      ticketRef: 'DEMO-TKT-2041',
      requesterId: 3,
      requesterName: 'Sarah Wanjiku (Demo Audit)',
      departmentId: 3,
      departmentName: 'Audit & Assurance',
      subject: '[SAMPLE] Configure Webmail IMAP on Mobile Device',
      category: 'Email & Webmail',
      priority: 'Medium',
      status: 'Open',
      description: 'Requesting Truehost DAS127 TLS configuration parameters for corporate email access.',
      resolutionNotes: '',
      createdAt: now.toISOString()
    },
    {
      id: 2,
      ticketRef: 'DEMO-TKT-2042',
      requesterId: 4,
      requesterName: 'David Kamau (Demo Tax)',
      departmentId: 4,
      departmentName: 'Tax Advisory',
      subject: '[SAMPLE] VPN & Shared Drive Permission Sync',
      category: 'Account Access',
      priority: 'High',
      status: 'In Progress',
      description: 'Confirming access to Tax Compliance folder after quarterly password rotation.',
      resolutionNotes: 'Assigned to IT Operations for directory verification.',
      createdAt: now.toISOString()
    }
  ];

  const assets = [
    { id: 1, assetTag: 'DEMO-SRV-001', assetName: 'Truehost cPanel Portal Subdomain [SAMPLE]', assetType: 'Server / Domain', departmentName: 'Information Technology', serialNumber: 'DAS127-PORTAL', status: 'Active', notes: 'Staging PHP 8.2 / MySQL portal node' },
    { id: 2, assetTag: 'DEMO-LPT-014', assetName: 'Lenovo ThinkPad T14 Audit Workstation [SAMPLE]', assetType: 'Laptop', departmentName: 'Audit & Assurance', serialNumber: 'PF3X9-DEMO', status: 'Active', notes: 'Encrypted BitLocker volume enabled' },
    { id: 3, assetTag: 'DEMO-LIC-009', assetName: 'SAGE / ERP Audit Analytics Seat [SAMPLE]', assetType: 'Software License', departmentName: 'Tax Advisory', serialNumber: 'SAGE-DEMO-2026', status: 'Active', notes: 'Annual subscription active' }
  ];

  const notifications = users.map((u, idx) => ({
    id: idx + 1,
    userId: u.id,
    title: '[SAMPLE] Portal Demo Environment Ready',
    message: `Signed in under role: ${u.roleName}. All sample actions remain strictly inside this isolated demo.`,
    targetTab: 'dashboard',
    isRead: false,
    createdAt: now.toISOString()
  }));

  const activityLogs = [
    { id: 1, actorName: 'System Seed', actorEmail: 'system@demo.local', action: 'demo_environment_initialized', entityType: 'system', details: 'Initialized 6 .demo@ accounts and isolated [SAMPLE] workspace records.', createdAt: now.toISOString() }
  ];

  const settings = {
    companyName: 'Mwangi Wangondu & Associates',
    portalTitle: 'MWA Employee & Operations Portal (DEMO)',
    sessionTimeoutMinutes: 45,
    maxUploadMb: 10,
    smtpHost: 'das127.truehost.cloud',
    smtpPort: 587,
    smtpEncryption: 'tls',
    smtpFromEmail: 'admin@mwangiwangonduandassociates.co.ke',
    smtpUsername: 'admin@mwangiwangonduandassociates.co.ke',
    smtpConfigured: false
  };

  return {
    users,
    departments,
    tasks,
    documents,
    announcements,
    tickets,
    assets,
    notifications,
    activityLogs,
    settings,
    nextIds: { user: 7, dept: 7, task: 6, note: 2, doc: 5, ann: 4, ticket: 3, asset: 4, notif: 7, log: 2 }
  };
}

function hasPerm(user, perm) {
  if (!user) return false;
  return (ROLE_PERMS[user.roleSlug] || []).includes(perm);
}

function canViewDemoDoc(user, doc) {
  if (!user || !doc) return false;
  if (user.roleSlug === 'system_admin') return true;
  if (doc.uploadedBy === user.id) return true;
  if (doc.visibility === 'company') return true;
  if (user.roleSlug === 'ceo') return ['company', 'department', 'restricted'].includes(doc.visibility);
  return doc.visibility === 'department' && Number(doc.departmentId) === Number(user.deptId);
}

function canManageDemoTask(user, task) {
  if (!user || !task) return false;
  if (user.roleSlug === 'system_admin' || user.roleSlug === 'ceo') return true;
  if (task.createdBy === user.id) return true;
  if (Array.isArray(task.assigneeIds) && task.assigneeIds.includes(user.id)) return true;
  return Number(task.departmentId) === Number(user.deptId) && hasPerm(user, 'create_tasks');
}

function sanitizeUser(u) {
  const { passwordHash, demoPasscode, ...rest } = u;
  return rest;
}

export function mountDemoPortalRoutes(app, dataDir) {
  const demoStateFile = path.join(dataDir, 'demo-portal.json');
  const sessions = new Map();

  function readDemoState() {
    try {
      if (!fs.existsSync(demoStateFile)) {
        const fresh = buildInitialDemoState();
        fs.writeFileSync(demoStateFile, JSON.stringify(fresh, null, 2), 'utf-8');
        return fresh;
      }
      const parsed = JSON.parse(fs.readFileSync(demoStateFile, 'utf-8'));
      if (!parsed || !Array.isArray(parsed.users) || parsed.users.length === 0) {
        const fresh = buildInitialDemoState();
        fs.writeFileSync(demoStateFile, JSON.stringify(fresh, null, 2), 'utf-8');
        return fresh;
      }
      return parsed;
    } catch {
      const fresh = buildInitialDemoState();
      fs.writeFileSync(demoStateFile, JSON.stringify(fresh, null, 2), 'utf-8');
      return fresh;
    }
  }

  function writeDemoState(state) {
    fs.writeFileSync(demoStateFile, JSON.stringify(state, null, 2), 'utf-8');
  }

  function appendLog(state, user, action, entityType, details) {
    const id = state.nextIds.log++;
    state.activityLogs.unshift({
      id,
      actorName: user ? user.fullName : 'Demo System',
      actorEmail: user ? user.email : 'system@demo.local',
      action,
      entityType,
      details,
      createdAt: new Date().toISOString()
    });
    if (state.activityLogs.length > 80) {
      state.activityLogs = state.activityLogs.slice(0, 80);
    }
  }

  function getAuthSession(req) {
    const authHeader = req.headers.authorization || '';
    const token = authHeader.startsWith('Bearer ') ? authHeader.slice(7).trim() : (req.query.token || '').trim();
    if (!token || !sessions.has(token)) return null;
    const sess = sessions.get(token);
    const state = readDemoState();
    const user = state.users.find((u) => u.id === sess.userId);
    if (!user || user.status !== 'active') {
      sessions.delete(token);
      return null;
    }
    return { token, user, state };
  }

  function requireDemoAuth(req, res) {
    const ctx = getAuthSession(req);
    if (!ctx) {
      res.status(401).json({ success: false, error: 'Authentication required. Please sign in to the interactive demo portal.' });
      return null;
    }
    return ctx;
  }

  // Public Demo Portal Shell Page (strictly isolated from /portal consultation ledger)
  app.get(['/portal-demo', '/portal-demo/'], (req, res) => {
    res.sendFile(path.join(path.dirname(dataDir), 'portal-demo.html'));
  });

  // Bootstrap Demo Vault info (non-sensitive .demo@ emails + runtime temp passcodes for testing)
  app.get('/api/demo/bootstrap', (req, res) => {
    const state = readDemoState();
    const accounts = state.users
      .filter((u) => u.email.endsWith('.demo@mwangiwangonduandassociates.co.ke'))
      .map((u) => ({
        id: u.id,
        fullName: u.fullName,
        email: u.email,
        roleSlug: u.roleSlug,
        roleName: u.roleName,
        deptName: u.deptName,
        status: u.status,
        demoPasscode: u.demoPasscode
      }));
    res.json({
      success: true,
      demoBanner: 'DEMO — NOT PRODUCTION',
      productionTarget: 'https://portal.mwangiwangonduandassociates.co.ke/login.php',
      accounts
    });
  });

  // Demo Sign-In (supports passcode or explicit interactive demo role switch)
  app.post('/api/demo/login', (req, res) => {
    const state = readDemoState();
    const email = String(req.body?.email || '').trim().toLowerCase();
    const password = String(req.body?.password || '');
    const quickRoleSwitch = Boolean(req.body?.quickRoleSwitch);

    const user = state.users.find((u) => u.email.toLowerCase() === email);
    if (!user) {
      appendLog(state, null, 'login_failed', 'auth', `Failed demo login attempt for unknown email ${email}`);
      writeDemoState(state);
      return res.status(401).json({ success: false, error: 'Invalid demo email address or passcode.' });
    }

    if (user.status !== 'active') {
      appendLog(state, user, 'login_blocked_status', 'auth', `Blocked login for ${user.status} demo account ${user.email}`);
      writeDemoState(state);
      return res.status(403).json({
        success: false,
        error: user.status === 'pending_activation'
          ? 'This account is Pending Activation and cannot log in until activated.'
          : 'This account is currently Deactivated by the System Administrator.'
      });
    }

    if (!quickRoleSwitch && !verifyPasscode(password, user.passwordHash)) {
      appendLog(state, user, 'login_failed', 'auth', `Invalid passcode entered for ${user.email}`);
      writeDemoState(state);
      return res.status(401).json({ success: false, error: 'Invalid demo email address or passcode.' });
    }

    const token = crypto.randomBytes(24).toString('hex');
    sessions.set(token, { userId: user.id, createdAt: Date.now() });
    user.lastLoginAt = new Date().toISOString();
    appendLog(state, user, 'login_success', 'auth', `Signed in to interactive demo workspace (${user.roleName})`);
    writeDemoState(state);

    res.json({
      success: true,
      token,
      user: sanitizeUser(user)
    });
  });

  app.post('/api/demo/logout', (req, res) => {
    const authHeader = req.headers.authorization || '';
    const token = authHeader.startsWith('Bearer ') ? authHeader.slice(7).trim() : '';
    if (token && sessions.has(token)) {
      const ctx = getAuthSession(req);
      if (ctx) {
        appendLog(ctx.state, ctx.user, 'logout', 'auth', `Signed out of interactive demo`);
        writeDemoState(ctx.state);
      }
      sessions.delete(token);
    }
    res.json({ success: true });
  });

  // Authenticated Role-Scoped Workspace Snapshot
  app.get('/api/demo/workspace', (req, res) => {
    const ctx = requireDemoAuth(req, res);
    if (!ctx) return;
    const { user, state } = ctx;

    const canAllTasks = hasPerm(user, 'manage_all_tasks') || hasPerm(user, 'view_all_tasks');
    const visibleTasks = state.tasks.filter((t) => canAllTasks || t.departmentId === user.deptId || (t.assigneeIds || []).includes(user.id));
    const visibleDocs = state.documents.filter((d) => canViewDemoDoc(user, d));
    const visibleAnnouncements = state.announcements.filter(
      (a) => a.category !== 'Department' || user.roleSlug === 'system_admin' || user.roleSlug === 'ceo' || a.departmentId === user.deptId
    );
    const visibleTickets = (user.roleSlug === 'system_admin' || user.roleSlug === 'it_admin')
      ? state.tickets
      : state.tickets.filter((tk) => tk.requesterId === user.id);

    const directoryUsers = state.users.map((u) => sanitizeUser(u));
    const userNotifications = state.notifications.filter((n) => n.userId === user.id);

    // Build Department Overview Matrix for Executive / Admin
    const departmentSummary = state.departments.map((d) => {
      const dTasks = state.tasks.filter((t) => t.departmentId === d.id);
      return {
        ...d,
        staffCount: state.users.filter((u) => u.deptId === d.id && u.status === 'active').length,
        openTasks: dTasks.filter((t) => t.status !== 'Completed').length,
        overdueTasks: dTasks.filter((t) => t.status === 'Overdue').length,
        completedTasks: dTasks.filter((t) => t.status === 'Completed').length
      };
    });

    res.json({
      success: true,
      currentUser: sanitizeUser(user),
      permissions: ROLE_PERMS[user.roleSlug] || [],
      departments: departmentSummary,
      tasks: visibleTasks,
      documents: visibleDocs,
      announcements: visibleAnnouncements,
      tickets: visibleTickets,
      assets: (user.roleSlug === 'system_admin' || user.roleSlug === 'it_admin' || user.roleSlug === 'ceo') ? state.assets : [],
      directory: directoryUsers,
      notifications: userNotifications,
      activityLogs: user.roleSlug === 'system_admin' ? state.activityLogs : null,
      settings: user.roleSlug === 'system_admin' ? state.settings : null
    });
  });

  // Strict RBAC Probe Endpoints (proves real HTTP 403 rejection when non-admins access admin resources)
  app.get('/api/demo/admin/logs', (req, res) => {
    const ctx = requireDemoAuth(req, res);
    if (!ctx) return;
    if (!hasPerm(ctx.user, 'view_audit_logs')) {
      appendLog(ctx.state, ctx.user, 'rbac_access_denied', 'admin_logs', `403 Blocked: ${ctx.user.roleName} attempted to inspect System Activity Logs`);
      writeDemoState(ctx.state);
      return res.status(403).json({
        success: false,
        code: 403,
        error: `Access Restricted (403): Your current role (${ctx.user.roleName}) is not permitted to inspect System Activity Logs.`
      });
    }
    res.json({ success: true, logs: ctx.state.activityLogs });
  });

  // Create Employee (System Admin only)
  app.post('/api/demo/users', (req, res) => {
    const ctx = requireDemoAuth(req, res);
    if (!ctx) return;
    if (!hasPerm(ctx.user, 'manage_users')) {
      appendLog(ctx.state, ctx.user, 'rbac_access_denied', 'user', `403 Blocked: ${ctx.user.roleName} attempted to create a staff account`);
      writeDemoState(ctx.state);
      return res.status(403).json({ success: false, error: `Access Restricted (403): Only System Administrator can create accounts.` });
    }

    const { fullName, email, roleSlug, deptId, jobTitle, onboardingMode } = req.body || {};
    const cleanEmail = String(email || '').trim().toLowerCase();
    if (!fullName || !cleanEmail.includes('@') || !roleSlug || !deptId) {
      return res.status(400).json({ success: false, error: 'Full name, valid corporate email, role, and department are required.' });
    }
    if (ctx.state.users.some((u) => u.email.toLowerCase() === cleanEmail)) {
      return res.status(409).json({ success: false, error: 'An employee account with that email already exists in the demo.' });
    }

    const roleTitles = {
      system_admin: 'System Administrator',
      ceo: 'CEO / Executive',
      audit_officer: 'Audit Officer',
      tax_officer: 'Tax Officer',
      it_admin: 'IT Officer',
      marketing_officer: 'Marketing Officer'
    };
    const dept = ctx.state.departments.find((d) => d.id === Number(deptId));
    if (!roleTitles[roleSlug] || !dept) {
      return res.status(400).json({ success: false, error: 'Invalid role or department selected.' });
    }

    const passcode = generateTempPasscode(12);
    const isPending = onboardingMode === 'activation_link';
    const newUser = {
      id: ctx.state.nextIds.user++,
      roleSlug,
      roleName: roleTitles[roleSlug],
      deptId: dept.id,
      deptName: dept.name,
      fullName: String(fullName).trim(),
      email: cleanEmail,
      jobTitle: String(jobTitle || roleTitles[roleSlug]).trim(),
      phone: '+254 700 000 000',
      ext: String(100 + ctx.state.nextIds.user),
      status: isPending ? 'pending_activation' : 'active',
      mustChangePassword: true,
      isDemo: true,
      passwordHash: isPending ? null : hashPasscode(passcode),
      demoPasscode: isPending ? null : passcode,
      lastLoginAt: null,
      createdAt: new Date().toISOString()
    };

    ctx.state.users.push(newUser);
    appendLog(ctx.state, ctx.user, 'user_created', 'user', `Created demo user ${cleanEmail} (${newUser.status})`);
    writeDemoState(ctx.state);

    res.status(201).json({
      success: true,
      user: sanitizeUser(newUser),
      issuedSecret: isPending
        ? `https://portal.mwangiwangonduandassociates.co.ke/activate-account.php?token=${crypto.randomBytes(16).toString('hex')}`
        : passcode
    });
  });

  // Toggle User Status / Issue Reset Link (System Admin OR IT Officer for non-sysadmins)
  app.patch('/api/demo/users/:id', (req, res) => {
    const ctx = requireDemoAuth(req, res);
    if (!ctx) return;
    const targetId = Number(req.params.id);
    const target = ctx.state.users.find((u) => u.id === targetId);
    if (!target) {
      return res.status(404).json({ success: false, error: 'Employee record not found.' });
    }

    const { action } = req.body || {};
    const isAdmin = hasPerm(ctx.user, 'manage_users');
    const isItHelper = hasPerm(ctx.user, 'assist_user_accounts') && target.roleSlug !== 'system_admin';

    if (action === 'toggle_status') {
      if (!isAdmin) {
        return res.status(403).json({ success: false, error: 'Access Restricted (403): Only System Administrator can activate or deactivate accounts.' });
      }
      if (target.id === ctx.user.id) {
        return res.status(400).json({ success: false, error: 'You cannot deactivate your own active administrator account.' });
      }
      const nextStatus = req.body?.status === 'inactive' ? 'inactive' : 'active';
      if (nextStatus === 'active' && !target.passwordHash) {
        return res.status(400).json({ success: false, error: 'Pending activation accounts cannot be marked Active until activated with a password.' });
      }
      target.status = nextStatus;
      appendLog(ctx.state, ctx.user, 'user_status_changed', 'user', `Set ${target.email} status to ${nextStatus}`);
      writeDemoState(ctx.state);
      return res.json({ success: true, user: sanitizeUser(target) });
    }

    if (action === 'issue_temp_pass') {
      if (!isAdmin && !isItHelper) {
        return res.status(403).json({ success: false, error: 'Access Restricted (403): You cannot reset credentials for this account.' });
      }
      const newPass = generateTempPasscode(12);
      target.passwordHash = hashPasscode(newPass);
      target.demoPasscode = newPass;
      target.status = 'active';
      target.mustChangePassword = true;
      appendLog(ctx.state, ctx.user, 'password_reset_issued', 'user', `Issued runtime temporary passcode for ${target.email}`);
      writeDemoState(ctx.state);
      return res.json({ success: true, tempPasscode: newPass, email: target.email });
    }

    res.status(400).json({ success: false, error: 'Unsupported user action.' });
  });

  // Create Department (System Admin only)
  app.post('/api/demo/departments', (req, res) => {
    const ctx = requireDemoAuth(req, res);
    if (!ctx) return;
    if (!hasPerm(ctx.user, 'manage_departments')) {
      return res.status(403).json({ success: false, error: 'Access Restricted (403): Only System Administrator can manage departments.' });
    }
    const name = String(req.body?.name || '').trim();
    const description = String(req.body?.description || '').trim();
    if (!name) return res.status(400).json({ success: false, error: 'Department name is required.' });
    const slug = name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
    if (ctx.state.departments.some((d) => d.slug === slug)) {
      return res.status(409).json({ success: false, error: 'Department already exists.' });
    }
    const newDept = { id: ctx.state.nextIds.dept++, slug, name, description, isActive: true };
    ctx.state.departments.push(newDept);
    appendLog(ctx.state, ctx.user, 'department_created', 'department', `Created department ${name}`);
    writeDemoState(ctx.state);
    res.status(201).json({ success: true, department: newDept });
  });

  // Create Task
  app.post('/api/demo/tasks', (req, res) => {
    const ctx = requireDemoAuth(req, res);
    if (!ctx) return;
    if (!hasPerm(ctx.user, 'create_tasks') && !hasPerm(ctx.user, 'manage_all_tasks')) {
      return res.status(403).json({ success: false, error: 'Access Restricted (403): Task creation denied.' });
    }

    const { title, description, departmentId, priority, category, dueDate, assigneeId } = req.body || {};
    if (!title || !String(title).trim()) {
      return res.status(400).json({ success: false, error: 'Task title is required.' });
    }
    const targetDeptId = (ctx.user.roleSlug === 'system_admin' || ctx.user.roleSlug === 'ceo')
      ? Number(departmentId || ctx.user.deptId)
      : ctx.user.deptId;
    const dept = ctx.state.departments.find((d) => d.id === targetDeptId && d.isActive);
    if (!dept) return res.status(400).json({ success: false, error: 'Invalid target department.' });

    const assignedUser = assigneeId ? ctx.state.users.find((u) => u.id === Number(assigneeId) && u.status !== 'inactive') : null;
    const newTask = {
      id: ctx.state.nextIds.task++,
      title: String(title).trim(),
      description: String(description || '').trim(),
      departmentId: dept.id,
      departmentName: dept.name,
      createdBy: ctx.user.id,
      priority: ['Low', 'Medium', 'High', 'Urgent'].includes(priority) ? priority : 'Medium',
      status: 'Pending',
      category: String(category || 'General').trim(),
      dueDate: dueDate || null,
      assigneeIds: assignedUser ? [assignedUser.id] : [ctx.user.id],
      notes: [],
      createdAt: new Date().toISOString()
    };

    ctx.state.tasks.unshift(newTask);
    if (assignedUser && assignedUser.id !== ctx.user.id) {
      ctx.state.notifications.unshift({
        id: ctx.state.nextIds.notif++,
        userId: assignedUser.id,
        title: `New Task Assigned: ${newTask.title}`,
        message: `Assigned by ${ctx.user.fullName}`,
        targetTab: 'tasks',
        isRead: false,
        createdAt: new Date().toISOString()
      });
    }
    appendLog(ctx.state, ctx.user, 'task_created', 'task', `Created task "${newTask.title}" (${dept.name})`);
    writeDemoState(ctx.state);
    res.status(201).json({ success: true, task: newTask });
  });

  // Update Task Status & Notes
  app.patch('/api/demo/tasks/:id', (req, res) => {
    const ctx = requireDemoAuth(req, res);
    if (!ctx) return;
    const task = ctx.state.tasks.find((t) => t.id === Number(req.params.id));
    if (!task) return res.status(404).json({ success: false, error: 'Task not found.' });
    if (!canManageDemoTask(ctx.user, task)) {
      return res.status(403).json({ success: false, error: 'Access Restricted (403): You cannot modify this task.' });
    }
    const { status, note } = req.body || {};
    if (status && ['Pending', 'In Progress', 'Under Review', 'Completed', 'Overdue'].includes(status)) {
      task.status = status;
    }
    if (note && String(note).trim()) {
      task.notes.push({
        id: ctx.state.nextIds.note++,
        authorName: ctx.user.fullName,
        text: String(note).trim(),
        createdAt: new Date().toISOString()
      });
    }
    appendLog(ctx.state, ctx.user, 'task_updated', 'task', `Updated "${task.title}" -> ${task.status}`);
    writeDemoState(ctx.state);
    res.json({ success: true, task });
  });

  app.delete('/api/demo/tasks/:id', (req, res) => {
    const ctx = requireDemoAuth(req, res);
    if (!ctx) return;
    const idx = ctx.state.tasks.findIndex((t) => t.id === Number(req.params.id));
    if (idx === -1) return res.status(404).json({ success: false, error: 'Task not found.' });
    const task = ctx.state.tasks[idx];
    if (!hasPerm(ctx.user, 'manage_all_tasks') && task.createdBy !== ctx.user.id) {
      return res.status(403).json({ success: false, error: 'Access Restricted (403): Only System Admin or the task creator can delete tasks.' });
    }
    ctx.state.tasks.splice(idx, 1);
    appendLog(ctx.state, ctx.user, 'task_deleted', 'task', `Deleted task "${task.title}"`);
    writeDemoState(ctx.state);
    res.json({ success: true });
  });

  // Protected Document Upload & Download Simulation (enforces extension allowlist + RBAC)
  app.post('/api/demo/documents', (req, res) => {
    const ctx = requireDemoAuth(req, res);
    if (!ctx) return;
    if (!hasPerm(ctx.user, 'upload_documents') && !hasPerm(ctx.user, 'manage_all_documents')) {
      return res.status(403).json({ success: false, error: 'Access Restricted (403): Document upload denied.' });
    }
    const { title, category, visibility, departmentId, filename, fileSize, description } = req.body || {};
    const origName = path.basename(String(filename || 'sample_document.pdf').trim());
    const ext = path.extname(origName).replace('.', '').toLowerCase();
    const allowedExt = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'csv', 'txt', 'png', 'jpg', 'jpeg'];
    if (!allowedExt.includes(ext)) {
      return res.status(400).json({
        success: false,
        error: `Blocked file type (.${ext || 'unknown'}). Executable scripts (.php, .sh, .exe) are strictly rejected.`
      });
    }
    if (!title || !String(title).trim()) {
      return res.status(400).json({ success: false, error: 'Document title is required.' });
    }
    const isExecOrAdmin = ctx.user.roleSlug === 'system_admin' || ctx.user.roleSlug === 'ceo';
    const vis = isExecOrAdmin && ['company', 'department', 'restricted'].includes(visibility)
      ? visibility
      : (visibility === 'company' ? 'company' : 'department');
    const deptId = vis === 'company' ? null : (isExecOrAdmin && departmentId ? Number(departmentId) : ctx.user.deptId);
    const dept = deptId ? ctx.state.departments.find((d) => d.id === deptId) : null;

    const newDoc = {
      id: ctx.state.nextIds.doc++,
      title: String(title).trim(),
      description: String(description || '').trim(),
      category: String(category || 'General'),
      departmentId: dept ? dept.id : null,
      departmentName: vis === 'company' ? 'Company-Wide' : (dept ? dept.name : ctx.user.deptName),
      visibility: vis,
      originalFilename: origName,
      fileSize: Math.max(1024, Math.min(10485760, Number(fileSize || 48200))),
      uploadedBy: ctx.user.id,
      uploaderName: ctx.user.fullName,
      sampleBody: `MWANGI WANGONDU & ASSOCIATES — DEMO DOCUMENT (${origName})\nUploaded by: ${ctx.user.fullName}\nScope: ${vis}`,
      createdAt: new Date().toISOString()
    };
    ctx.state.documents.unshift(newDoc);
    appendLog(ctx.state, ctx.user, 'document_uploaded', 'document', `Uploaded demo file "${origName}" (${vis})`);
    writeDemoState(ctx.state);
    res.status(201).json({ success: true, document: newDoc });
  });

  app.get('/api/demo/documents/:id/download', (req, res) => {
    const ctx = requireDemoAuth(req, res);
    if (!ctx) return;
    const doc = ctx.state.documents.find((d) => d.id === Number(req.params.id));
    if (!doc) return res.status(404).send('Document not found.');
    if (!canViewDemoDoc(ctx.user, doc)) {
      appendLog(ctx.state, ctx.user, 'document_download_denied', 'document', `403 Blocked unauthorized download of "${doc.title}"`);
      writeDemoState(ctx.state);
      return res.status(403).json({ success: false, error: 'Access Restricted (403): You are not permitted to download this document.' });
    }
    appendLog(ctx.state, ctx.user, 'document_downloaded', 'document', `Downloaded "${doc.originalFilename}"`);
    writeDemoState(ctx.state);
    res.setHeader('Content-Type', 'text/plain; charset=utf-8');
    res.setHeader('Content-Disposition', `attachment; filename="${doc.originalFilename.replace(/[^A-Za-z0-9._-]/g, '_')}.txt"`);
    res.send((doc.sampleBody || doc.title) + '\n');
  });

  // Announcements
  app.post('/api/demo/announcements', (req, res) => {
    const ctx = requireDemoAuth(req, res);
    if (!ctx) return;
    const isMgr = hasPerm(ctx.user, 'manage_announcements');
    const isDeptPub = hasPerm(ctx.user, 'create_department_announcements');
    if (!isMgr && !isDeptPub) {
      return res.status(403).json({ success: false, error: 'Access Restricted (403): Publishing notices denied.' });
    }
    const { title, body, category, isPinned } = req.body || {};
    if (!title || !body) return res.status(400).json({ success: false, error: 'Title and notice message are required.' });
    const cat = isMgr && ['Company-Wide', 'Department', 'Executive', 'Compliance', 'IT Notice'].includes(category)
      ? category
      : 'Department';
    const newAnn = {
      id: ctx.state.nextIds.ann++,
      title: String(title).trim(),
      body: String(body).trim(),
      category: cat,
      departmentId: cat === 'Department' ? ctx.user.deptId : null,
      departmentName: cat === 'Department' ? ctx.user.deptName : 'All Staff',
      isPinned: Boolean(isMgr && isPinned),
      createdBy: ctx.user.id,
      authorName: ctx.user.fullName,
      publishedAt: new Date().toISOString()
    };
    ctx.state.announcements.unshift(newAnn);
    appendLog(ctx.state, ctx.user, 'announcement_published', 'announcement', `Published notice "${newAnn.title}"`);
    writeDemoState(ctx.state);
    res.status(201).json({ success: true, announcement: newAnn });
  });

  app.delete('/api/demo/announcements/:id', (req, res) => {
    const ctx = requireDemoAuth(req, res);
    if (!ctx) return;
    const idx = ctx.state.announcements.findIndex((a) => a.id === Number(req.params.id));
    if (idx === -1) return res.status(404).json({ success: false, error: 'Notice not found.' });
    const ann = ctx.state.announcements[idx];
    if (!hasPerm(ctx.user, 'manage_announcements') && ann.createdBy !== ctx.user.id) {
      return res.status(403).json({ success: false, error: 'Access Restricted (403): You cannot delete this notice.' });
    }
    ctx.state.announcements.splice(idx, 1);
    appendLog(ctx.state, ctx.user, 'announcement_deleted', 'announcement', `Deleted notice "${ann.title}"`);
    writeDemoState(ctx.state);
    res.json({ success: true });
  });

  // IT Support Tickets & IT Assets
  app.post('/api/demo/tickets', (req, res) => {
    const ctx = requireDemoAuth(req, res);
    if (!ctx) return;
    const { subject, category, priority, description } = req.body || {};
    if (!subject || !description) return res.status(400).json({ success: false, error: 'Ticket subject and description are required.' });
    const ref = `DEMO-TKT-${crypto.randomInt(3000, 9999)}`;
    const ticket = {
      id: ctx.state.nextIds.ticket++,
      ticketRef: ref,
      requesterId: ctx.user.id,
      requesterName: ctx.user.fullName,
      departmentId: ctx.user.deptId,
      departmentName: ctx.user.deptName,
      subject: String(subject).trim(),
      category: String(category || 'Portal Issue'),
      priority: ['Low', 'Medium', 'High', 'Urgent'].includes(priority) ? priority : 'Medium',
      status: 'Open',
      description: String(description).trim(),
      resolutionNotes: '',
      createdAt: new Date().toISOString()
    };
    ctx.state.tickets.unshift(ticket);
    appendLog(ctx.state, ctx.user, 'ticket_created', 'support_ticket', `Submitted IT support ticket ${ref}`);
    writeDemoState(ctx.state);
    res.status(201).json({ success: true, ticket });
  });

  app.patch('/api/demo/tickets/:id', (req, res) => {
    const ctx = requireDemoAuth(req, res);
    if (!ctx) return;
    if (!hasPerm(ctx.user, 'manage_support_tickets')) {
      return res.status(403).json({ success: false, error: 'Access Restricted (403): Only IT Officer or System Admin can update ticket status.' });
    }
    const ticket = ctx.state.tickets.find((t) => t.id === Number(req.params.id));
    if (!ticket) return res.status(404).json({ success: false, error: 'Ticket not found.' });
    const { status, resolutionNotes } = req.body || {};
    if (['Open', 'In Progress', 'Resolved', 'Closed'].includes(status)) {
      ticket.status = status;
    }
    if (typeof resolutionNotes === 'string') {
      ticket.resolutionNotes = resolutionNotes.trim();
    }
    ctx.state.notifications.unshift({
      id: ctx.state.nextIds.notif++,
      userId: ticket.requesterId,
      title: `IT Ticket ${ticket.ticketRef}: ${ticket.status}`,
      message: ticket.resolutionNotes || `Updated by ${ctx.user.fullName}`,
      targetTab: 'profile',
      isRead: false,
      createdAt: new Date().toISOString()
    });
    appendLog(ctx.state, ctx.user, 'ticket_updated', 'support_ticket', `Updated ${ticket.ticketRef} to ${ticket.status}`);
    writeDemoState(ctx.state);
    res.json({ success: true, ticket });
  });

  app.post('/api/demo/assets', (req, res) => {
    const ctx = requireDemoAuth(req, res);
    if (!ctx) return;
    if (!hasPerm(ctx.user, 'manage_it_assets')) {
      return res.status(403).json({ success: false, error: 'Access Restricted (403): Only IT Officer or System Admin can register IT assets.' });
    }
    const { assetTag, assetName, assetType, departmentName, serialNumber, status, notes } = req.body || {};
    if (!assetTag || !assetName) return res.status(400).json({ success: false, error: 'Asset tag and name are required.' });
    const asset = {
      id: ctx.state.nextIds.asset++,
      assetTag: String(assetTag).trim().toUpperCase(),
      assetName: String(assetName).trim(),
      assetType: String(assetType || 'Laptop'),
      departmentName: String(departmentName || 'Information Technology'),
      serialNumber: String(serialNumber || ''),
      status: ['Active', 'Maintenance', 'Retired'].includes(status) ? status : 'Active',
      notes: String(notes || '').trim()
    };
    ctx.state.assets.unshift(asset);
    appendLog(ctx.state, ctx.user, 'it_asset_created', 'it_asset', `Registered IT asset ${asset.assetTag}`);
    writeDemoState(ctx.state);
    res.status(201).json({ success: true, asset });
  });

  // System Settings (System Admin only)
  app.post('/api/demo/settings', (req, res) => {
    const ctx = requireDemoAuth(req, res);
    if (!ctx) return;
    if (!hasPerm(ctx.user, 'manage_settings')) {
      return res.status(403).json({ success: false, error: 'Access Restricted (403): Only System Administrator can modify system settings.' });
    }
    const { companyName, portalTitle, sessionTimeoutMinutes, maxUploadMb, smtpHost, smtpPort, smtpEncryption, smtpFromEmail, smtpUsername } = req.body || {};
    ctx.state.settings = {
      ...ctx.state.settings,
      companyName: String(companyName || ctx.state.settings.companyName).trim(),
      portalTitle: String(portalTitle || ctx.state.settings.portalTitle).trim(),
      sessionTimeoutMinutes: Math.max(10, Math.min(240, Number(sessionTimeoutMinutes || 45))),
      maxUploadMb: Math.max(1, Math.min(25, Number(maxUploadMb || 10))),
      smtpHost: String(smtpHost || 'das127.truehost.cloud').trim(),
      smtpPort: Number(smtpPort || 587),
      smtpEncryption: ['tls', 'ssl', 'none'].includes(smtpEncryption) ? smtpEncryption : 'tls',
      smtpFromEmail: String(smtpFromEmail || 'admin@mwangiwangonduandassociates.co.ke').trim(),
      smtpUsername: String(smtpUsername || 'admin@mwangiwangonduandassociates.co.ke').trim()
    };
    appendLog(ctx.state, ctx.user, 'settings_updated', 'system_settings', 'Updated demo SMTP and portal policy configuration');
    writeDemoState(ctx.state);
    res.json({ success: true, settings: ctx.state.settings });
  });

  // Notifications & Profile Password Change
  app.post('/api/demo/notifications/read', (req, res) => {
    const ctx = requireDemoAuth(req, res);
    if (!ctx) return;
    const { notificationId } = req.body || {};
    ctx.state.notifications.forEach((n) => {
      if (n.userId === ctx.user.id && (!notificationId || n.id === Number(notificationId))) {
        n.isRead = true;
      }
    });
    writeDemoState(ctx.state);
    res.json({ success: true });
  });

  app.post('/api/demo/profile/password', (req, res) => {
    const ctx = requireDemoAuth(req, res);
    if (!ctx) return;
    const { newPassword } = req.body || {};
    const pw = String(newPassword || '');
    if (pw.length < 10 || !/[A-Z]/.test(pw) || !/[a-z]/.test(pw) || !/[0-9]/.test(pw) || !/[^A-Za-z0-9]/.test(pw)) {
      return res.status(400).json({ success: false, error: 'Password must be 10+ characters including uppercase, lowercase, number, and symbol.' });
    }
    const target = ctx.state.users.find((u) => u.id === ctx.user.id);
    if (target) {
      target.passwordHash = hashPasscode(pw);
      target.demoPasscode = pw;
      target.mustChangePassword = false;
      appendLog(ctx.state, ctx.user, 'password_changed', 'user', 'Updated personal demo password');
      writeDemoState(ctx.state);
    }
    res.json({ success: true, message: 'Personal demo password updated cleanly.' });
  });

  // Reset entire isolated demo dataset with brand-new random temporary passcodes
  app.post('/api/demo/reset', (req, res) => {
    sessions.clear();
    const fresh = buildInitialDemoState();
    writeDemoState(fresh);
    res.json({ success: true, message: 'Demo workspace reset to clean [SAMPLE] defaults with new runtime passcodes.' });
  });
}
