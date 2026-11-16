-- Six roles agreed with Sir Bones (16 Nov 2026): superadmin, admin, manager, officer, executive, support.
-- Old -> new: admin -> admin, policy_owner and process_owner -> manager, employee -> support.
-- Step 1: allow old and new values, step 2: move everyone, step 3: drop the old values.
ALTER TABLE users MODIFY role ENUM('admin','policy_owner','process_owner','employee','superadmin','manager','officer','executive','support') NOT NULL DEFAULT 'support';

-- One audit row per person whose role changes (before/after), written before the change.
INSERT INTO audit_log (user_id, action, entity, entity_id, before_json, after_json, ip)
SELECT NULL, 'update', 'user', id, JSON_OBJECT('role', role),
       JSON_OBJECT('role', CASE role WHEN 'employee' THEN 'support' ELSE 'manager' END, 'reason', 'migration 007: six roles'), 'migration'
FROM users WHERE role IN ('policy_owner','process_owner','employee');

UPDATE users SET role = 'manager' WHERE role IN ('policy_owner','process_owner');
UPDATE users SET role = 'support' WHERE role = 'employee';

ALTER TABLE users MODIFY role ENUM('superadmin','admin','manager','officer','executive','support') NOT NULL DEFAULT 'support';
