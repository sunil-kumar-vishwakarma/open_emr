-- Run this script to create the program_templates table and populate it with initial data
-- This script should be run by an administrator with database privileges

-- Source the program_templates.sql file
SOURCE program_templates.sql;

-- Verify the table was created and populated
SELECT COUNT(*) as total_templates FROM program_templates;
SELECT program_code, phase, LENGTH(template_data) as template_length FROM program_templates ORDER BY program_code, phase; 