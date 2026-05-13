--
-- Extend wide-bitmask table `set_patient_list_column` so every column that exists on
-- `patient_data` can be persisted (contrib/set_patient_list_column_wide_bitmask.sql baseline
-- omitted many newer OpenEMR fields). Run once in phpMyAdmin / mysql CLI against your clinic DB.
--
-- If a statement errors with "duplicate column name", that toggle already exists — remove that
-- line and re-run (or skip; data is unchanged).
--

-- ─── Stock OpenEMR patient_data columns missing from baseline wide_bitmask DDL ─────────
ALTER TABLE `set_patient_list_column`
  ADD COLUMN `ss` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `occupation` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `phone_contact` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `squad` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `fitness` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `contrastart` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `vfc` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `allow_patient_portal` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `deceased_date` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `deceased_reason` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `soap_import_status` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `cmsportal_login` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `care_team_provider` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `care_team_facility` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `care_team_status` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `county` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `industry` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `imm_reg_status` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `imm_reg_stat_effdate` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `publicity_code` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `publ_code_eff_date` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `protect_indicator` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `prot_indi_effdate` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `guardianrelationship` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `guardiansex` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `guardianaddress` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `guardiancity` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `guardianstate` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `guardianpostalcode` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `guardiancountry` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `guardianphone` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `guardianworkphone` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `guardianemail` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `sexual_orientation` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `gender_identity` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `birth_fname` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `birth_lname` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `birth_mname` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `dupscore` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `name_history` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `suffix` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `street_line_2` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `patient_groups` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `prevent_portal_apps` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `provider_since_date` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `created_by` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `updated_by` tinyint(1) NOT NULL DEFAULT 0;

-- ─── Optional: BSEM fork / intake & referral extras (contrib/set_patient_list_column_seed_screenshots.sql) ─────────
-- Only run AFTER confirming each name exists on `patient_data`:
--   SELECT COLUMN_NAME FROM information_schema.columns
--     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'patient_data' AND COLUMN_NAME IN (...);
--

-- ALTER TABLE `set_patient_list_column`
--   ADD COLUMN `abs_program` tinyint(1) NOT NULL DEFAULT 0,
--   ADD COLUMN `apartment_no_intake` tinyint(1) NOT NULL DEFAULT 0,
--   ADD COLUMN `coinsurance` tinyint(1) NOT NULL DEFAULT 0,
--   ADD COLUMN `copay` tinyint(1) NOT NULL DEFAULT 0,
--   ADD COLUMN `deductable` tinyint(1) NOT NULL DEFAULT 0,
--   ADD COLUMN `homeless_intake` tinyint(1) NOT NULL DEFAULT 0,
--   ADD COLUMN `insured` tinyint(1) NOT NULL DEFAULT 0,
--   ADD COLUMN `intake_referral_source` tinyint(1) NOT NULL DEFAULT 0,
--   ADD COLUMN `name_halfway_intake` tinyint(1) NOT NULL DEFAULT 0,
--   ADD COLUMN `patient_status` tinyint(1) NOT NULL DEFAULT 0,
--   ADD COLUMN `program_added` tinyint(1) NOT NULL DEFAULT 0,
--   ADD COLUMN `referral_agency` tinyint(1) NOT NULL DEFAULT 0,
--   ADD COLUMN `referral_phone` tinyint(1) NOT NULL DEFAULT 0,
--   ADD COLUMN `referral_source_address` tinyint(1) NOT NULL DEFAULT 0,
--   ADD COLUMN `referral_source_email` tinyint(1) NOT NULL DEFAULT 0,
--   ADD COLUMN `referral_source_name` tinyint(1) NOT NULL DEFAULT 0,
--   ADD COLUMN `three_qtr_intake` tinyint(1) NOT NULL DEFAULT 0;
