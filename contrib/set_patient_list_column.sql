--
-- Patient finder / list column visibility per OpenEMR user (0 = off, 1 = on).
-- Run once in your OpenEMR database (e.g. phpMyAdmin → SQL).
--
CREATE TABLE IF NOT EXISTS `set_patient_list_column` (
  `user_id` bigint(20) NOT NULL,
  `column_id` varchar(191) NOT NULL,
  `visible` tinyint(1) NOT NULL DEFAULT 0,
  `prefs_json` mediumtext DEFAULT NULL COMMENT 'Merged column toggles; single row sentinel __spl_prefs__',
  PRIMARY KEY (`user_id`, `column_id`),
  KEY `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
