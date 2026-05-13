-- Repair `set_patient_list_column` when the app expects:
--   user_id (BIGINT), column_id (VARCHAR), visible (TINYINT)
--
-- Step 1: See what you have now:
--   SHOW COLUMNS FROM `set_patient_list_column`;

-- Step 2: If only the middle column name is wrong, rename it (replace OLD_COLUMN):
-- ALTER TABLE `set_patient_list_column`
--   CHANGE COLUMN `OLD_COLUMN` `column_id` varchar(191) NOT NULL;

-- Step 3: If the visibility column was named wrong (replace OLD_VIS):
-- ALTER TABLE `set_patient_list_column`
--   CHANGE COLUMN `OLD_VIS` `visible` tinyint(1) NOT NULL DEFAULT 0;

-- Nuclear option (deletes all saved column prefs for every user):
-- DROP TABLE IF EXISTS `set_patient_list_column`;
-- Then run: contrib/set_patient_list_column.sql
--
-- Patient Finder save uses INSERT ... ON DUPLICATE KEY UPDATE; the PRIMARY KEY must be
-- composite (user_id, field-key column) e.g. PRIMARY KEY (user_id, column_id).
-- If PRIMARY is only user_id you will get duplicate-key errors — fix with SHOW CREATE TABLE


