--
-- Per-user JSON prefs for Patient Attendance list column visibility (Interface → Patient submenu).
--

CREATE TABLE IF NOT EXISTS `patient_attendance_list_prefs` (
  `user_id` bigint(20) NOT NULL,
  `prefs_json` mediumtext NOT NULL,
  PRIMARY KEY (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
