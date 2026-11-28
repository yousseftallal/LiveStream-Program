-- Safe catalog seed for a newly bootstrapped environment.
-- No admin account, API credential, payment amount, provider token, or payout
-- destination is seeded here. Give real operators/permissions through the
-- authenticated admin provisioning workflow.

INSERT INTO user_roles (name, slug, description, is_system) VALUES
  ('Member', 'member', 'Standard app account role', TRUE),
  ('Host', 'host', 'Approved live host role', TRUE),
  ('Agency manager', 'agency_manager', 'Agency owner or manager role', TRUE)
ON DUPLICATE KEY UPDATE name = VALUES(name), description = VALUES(description), is_system = TRUE;

INSERT INTO admin_roles (name, slug, description, is_system) VALUES
  ('Super administrator', 'super_admin', 'Full access to the administration dashboard', TRUE),
  ('Moderator', 'moderator', 'User reports and moderation actions', TRUE),
  ('Finance operator', 'finance_operator', 'Wallet, recharge, withdrawal and reconciliation access', TRUE),
  ('Support agent', 'support_agent', 'Support ticket handling', TRUE)
ON DUPLICATE KEY UPDATE name = VALUES(name), description = VALUES(description), is_system = TRUE;

INSERT INTO admin_permissions (name, slug, description) VALUES
  ('View users', 'users.read', 'Read user accounts and profiles'),
  ('Manage users', 'users.manage', 'Change account status and profile moderation state'),
  ('Review reports', 'moderation.reports.review', 'Review user and content reports'),
  ('Apply moderation', 'moderation.actions.create', 'Apply and reverse moderation actions'),
  ('Read financial records', 'finance.read', 'Read ledger and reconciliation reports'),
  ('Review withdrawals', 'finance.withdrawals.review', 'Review and settle host withdrawal requests'),
  ('Create financial adjustments', 'finance.adjustments.create', 'Create audited wallet adjustments'),
  ('Manage settings', 'settings.manage', 'Update application and system settings'),
  ('Manage support', 'support.manage', 'Assign and respond to support tickets')
ON DUPLICATE KEY UPDATE name = VALUES(name), description = VALUES(description);

-- Super administrator receives the permission catalog. This seeds a role only;
-- it does not create a login or grant the role to an account.
INSERT IGNORE INTO admin_role_permissions (admin_role_id, admin_permission_id)
SELECT r.id, p.id FROM admin_roles r CROSS JOIN admin_permissions p
WHERE r.slug = 'super_admin';

INSERT IGNORE INTO admin_role_permissions (admin_role_id, admin_permission_id)
SELECT r.id, p.id FROM admin_roles r JOIN admin_permissions p
  ON p.slug IN ('users.read','users.manage','moderation.reports.review','moderation.actions.create')
WHERE r.slug = 'moderator';

INSERT IGNORE INTO admin_role_permissions (admin_role_id, admin_permission_id)
SELECT r.id, p.id FROM admin_roles r JOIN admin_permissions p
  ON p.slug IN ('finance.read','finance.withdrawals.review','finance.adjustments.create')
WHERE r.slug = 'finance_operator';

INSERT IGNORE INTO admin_role_permissions (admin_role_id, admin_permission_id)
SELECT r.id, p.id FROM admin_roles r JOIN admin_permissions p
  ON p.slug IN ('support.manage')
WHERE r.slug = 'support_agent';
