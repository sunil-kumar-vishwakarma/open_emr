-- Add merged preferences column (single row per user via sentinel column_id '__spl_prefs__').
-- Safe to run once on existing installs.

ALTER TABLE `set_patient_list_column`
  ADD COLUMN `prefs_json` mediumtext DEFAULT NULL
  COMMENT 'Merged column toggles; app uses sentinel row __spl_prefs__';
