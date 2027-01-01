-- Phase 1: Sold out per outlet
-- Run once on the production database (after a backup). Safe to re-run.

-- 1) Current sold-out state per outlet and dish (history is kept in tbl_audit_logs)
CREATE TABLE IF NOT EXISTS tbl_menu_availability (
  id INT NOT NULL AUTO_INCREMENT,
  company_id INT NOT NULL DEFAULT 1,
  outlet_id INT NOT NULL,
  food_menu_id INT NOT NULL,
  is_sold_out TINYINT(1) NOT NULL DEFAULT 0,
  changed_by INT NULL,
  changed_at DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_outlet_item (outlet_id, food_menu_id),
  KEY idx_outlet_sold_out (outlet_id, is_sold_out)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2) Permission "sold_out > update" in the Panel group (main module 4), like other modules
INSERT INTO tbl_access (id, module_name, function_name, label_name, parent_id, main_module_id, del_status)
SELECT 372, NULL, '', 'sold_out', 0, 4, 'Live' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_access WHERE id = 372);
INSERT INTO tbl_access (id, module_name, function_name, label_name, parent_id, main_module_id, del_status)
SELECT 373, NULL, 'update', 'update', 372, NULL, 'Live' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_access WHERE id = 373);

-- 3) Give it to Manager (1), Kitchen (4) and Supervisor (5). Admin always has access.
INSERT INTO tbl_role_access (role_id, access_parent_id, access_child_id, del_status)
SELECT r.id, 372, 373, 'Live' FROM tbl_roles r
WHERE r.id IN (1, 4, 5)
  AND NOT EXISTS (SELECT 1 FROM tbl_role_access ra WHERE ra.role_id = r.id AND ra.access_child_id = 373);
