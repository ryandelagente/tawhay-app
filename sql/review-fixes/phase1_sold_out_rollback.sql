-- Rollback for Phase 1: Sold out. Removes the table and the permission.
DELETE FROM tbl_role_access WHERE access_child_id = 373 AND access_parent_id = 372;
DELETE FROM tbl_access WHERE id IN (373, 372);
DROP TABLE IF EXISTS tbl_menu_availability;
