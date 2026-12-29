-- Development seed data for the Phase 1 foundation.
-- Loaded only by: php scripts/install.php --seed (refused when APP_ENV is production).
-- {{DEMO_PASSWORD_HASH}} is replaced when the file is loaded, with a bcrypt hash of the documented demo password.
-- All statements use INSERT IGNORE, so running the seed again changes nothing that already exists.

INSERT IGNORE INTO organizations (id, name, slug, email, phone, address, currency, timezone, status, created_at)
VALUES (1, 'Demo Property Management', 'demo-property-management', 'office@demo.example.test', '+63 900 000 0000', 'Sample address, Philippines', 'PHP', 'Asia/Manila', 'active', NOW());

INSERT IGNORE INTO permissions (id, name, permission_key, module, description) VALUES
(1, 'View dashboard', 'dashboard.view', 'Overview', 'See the organization dashboard'),
(2, 'View properties', 'properties.view', 'Property', 'See properties, buildings, floors and units'),
(3, 'Manage properties', 'properties.manage', 'Property', 'Create and change properties, buildings, floors and units'),
(4, 'View tenants', 'tenants.view', 'Tenants', 'See tenant records'),
(5, 'Manage tenants', 'tenants.manage', 'Tenants', 'Create and change tenant records'),
(6, 'View leases', 'leases.view', 'Tenants', 'See lease agreements'),
(7, 'Manage leases', 'leases.manage', 'Tenants', 'Create, approve, renew and end lease agreements'),
(8, 'View billing', 'billing.view', 'Billing', 'See invoices and statements'),
(9, 'Manage billing', 'billing.manage', 'Billing', 'Generate, adjust and issue invoices'),
(10, 'View payments', 'payments.view', 'Payments', 'See payments and receipts'),
(11, 'Record payments', 'payments.record', 'Payments', 'Record cash and transfer payments'),
(12, 'Verify payments', 'payments.verify', 'Payments', 'Verify or reject payment proofs'),
(13, 'Void payments', 'payments.void', 'Payments', 'Request and approve payment reversals'),
(14, 'View expenses', 'expenses.view', 'Expenses', 'See property expenses'),
(15, 'Manage expenses', 'expenses.manage', 'Expenses', 'Record and approve expenses'),
(16, 'View maintenance', 'maintenance.view', 'Operations', 'See maintenance requests and work orders'),
(17, 'Manage maintenance', 'maintenance.manage', 'Operations', 'Assign and complete maintenance work'),
(18, 'View reports', 'reports.view', 'Reports', 'Open financial and operational reports'),
(19, 'Export reports', 'reports.export', 'Reports', 'Download reports as PDF, CSV or Excel'),
(20, 'Manage users', 'users.manage', 'Administration', 'Create and change staff accounts'),
(21, 'Manage roles', 'roles.manage', 'Administration', 'Create roles and change their permissions'),
(22, 'Manage settings', 'settings.manage', 'Administration', 'Change system and white-label settings'),
(23, 'View audit log', 'audit.view', 'Administration', 'See the activity log'),
(24, 'Manage backups', 'backup.manage', 'Administration', 'Create, download and restore backups'),
(25, 'Use tenant portal', 'portal.use', 'Tenant portal', 'Sign in to the tenant portal');

INSERT IGNORE INTO roles (id, organization_id, name, description, is_system, status, created_at) VALUES
(1, 1, 'Super Administrator', 'Full access to every module and setting', 1, 'active', NOW()),
(2, 1, 'Property Owner', 'Views the whole portfolio, approves payments and exports reports', 1, 'active', NOW()),
(3, 1, 'Property Manager', 'Runs day-to-day operations for assigned properties', 1, 'active', NOW()),
(4, 1, 'Cashier or Accountant', 'Records and verifies payments and handles expenses', 1, 'active', NOW()),
(5, 1, 'Maintenance Staff', 'Works on assigned maintenance requests', 1, 'active', NOW()),
(6, 1, 'Tenant', 'Tenant portal access only', 1, 'active', NOW());

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON 1 = 1
 WHERE r.organization_id = 1 AND r.name = 'Super Administrator';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
  ON p.permission_key IN ('dashboard.view', 'properties.view', 'tenants.view', 'leases.view', 'billing.view', 'payments.view', 'payments.verify', 'expenses.view', 'maintenance.view', 'reports.view', 'reports.export', 'audit.view')
 WHERE r.organization_id = 1 AND r.name = 'Property Owner';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
  ON p.permission_key IN ('dashboard.view', 'properties.view', 'properties.manage', 'tenants.view', 'tenants.manage', 'leases.view', 'leases.manage', 'billing.view', 'billing.manage', 'payments.view', 'expenses.view', 'expenses.manage', 'maintenance.view', 'maintenance.manage', 'reports.view', 'reports.export')
 WHERE r.organization_id = 1 AND r.name = 'Property Manager';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
  ON p.permission_key IN ('dashboard.view', 'tenants.view', 'leases.view', 'billing.view', 'payments.view', 'payments.record', 'payments.verify', 'expenses.view', 'expenses.manage', 'reports.view', 'reports.export')
 WHERE r.organization_id = 1 AND r.name = 'Cashier or Accountant';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
  ON p.permission_key IN ('dashboard.view', 'maintenance.view', 'maintenance.manage')
 WHERE r.organization_id = 1 AND r.name = 'Maintenance Staff';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
  ON p.permission_key IN ('portal.use')
 WHERE r.organization_id = 1 AND r.name = 'Tenant';

INSERT IGNORE INTO users (name, email, phone, password_hash, status, is_demo, email_verified_at, created_at) VALUES
('Demo Super Administrator', 'admin@tenantrental.test', '+63 900 000 0001', '{{DEMO_PASSWORD_HASH}}', 'active', 1, NOW(), NOW()),
('Demo Property Owner', 'owner@tenantrental.test', '+63 900 000 0002', '{{DEMO_PASSWORD_HASH}}', 'active', 1, NOW(), NOW()),
('Demo Property Manager', 'manager@tenantrental.test', '+63 900 000 0003', '{{DEMO_PASSWORD_HASH}}', 'active', 1, NOW(), NOW()),
('Demo Cashier', 'cashier@tenantrental.test', '+63 900 000 0004', '{{DEMO_PASSWORD_HASH}}', 'active', 1, NOW(), NOW()),
('Demo Maintenance Staff', 'maintenance@tenantrental.test', '+63 900 000 0005', '{{DEMO_PASSWORD_HASH}}', 'active', 1, NOW(), NOW()),
('Demo Tenant', 'tenant@tenantrental.test', '+63 900 000 0006', '{{DEMO_PASSWORD_HASH}}', 'active', 1, NOW(), NOW());

INSERT IGNORE INTO organization_users (organization_id, user_id, status, joined_at)
SELECT 1, u.id, 'active', NOW() FROM users u WHERE u.is_demo = 1;

INSERT IGNORE INTO user_roles (organization_id, user_id, role_id)
SELECT 1, u.id, r.id FROM users u JOIN roles r ON r.organization_id = 1 AND r.name = 'Super Administrator' WHERE u.email = 'admin@tenantrental.test';

INSERT IGNORE INTO user_roles (organization_id, user_id, role_id)
SELECT 1, u.id, r.id FROM users u JOIN roles r ON r.organization_id = 1 AND r.name = 'Property Owner' WHERE u.email = 'owner@tenantrental.test';

INSERT IGNORE INTO user_roles (organization_id, user_id, role_id)
SELECT 1, u.id, r.id FROM users u JOIN roles r ON r.organization_id = 1 AND r.name = 'Property Manager' WHERE u.email = 'manager@tenantrental.test';

INSERT IGNORE INTO user_roles (organization_id, user_id, role_id)
SELECT 1, u.id, r.id FROM users u JOIN roles r ON r.organization_id = 1 AND r.name = 'Cashier or Accountant' WHERE u.email = 'cashier@tenantrental.test';

INSERT IGNORE INTO user_roles (organization_id, user_id, role_id)
SELECT 1, u.id, r.id FROM users u JOIN roles r ON r.organization_id = 1 AND r.name = 'Maintenance Staff' WHERE u.email = 'maintenance@tenantrental.test';

INSERT IGNORE INTO user_roles (organization_id, user_id, role_id)
SELECT 1, u.id, r.id FROM users u JOIN roles r ON r.organization_id = 1 AND r.name = 'Tenant' WHERE u.email = 'tenant@tenantrental.test';
