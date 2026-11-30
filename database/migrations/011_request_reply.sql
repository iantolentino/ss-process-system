-- Staff suggestions (change requests): the admin's answer, shown to everyone on the process and emailed to the person who asked.
-- Required when rejecting, so nobody gets a "no" without a reason (week 3 walkthrough, P10).
ALTER TABLE change_requests ADD COLUMN reply VARCHAR(500) NULL AFTER details;
