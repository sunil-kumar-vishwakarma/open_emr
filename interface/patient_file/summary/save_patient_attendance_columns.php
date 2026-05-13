<?php

/**
 * Saves which Patient Attendance list columns are visible for the logged-in user.
 *
 * @package   OpenEMR
 * @license   https://github.com/open-emr/open-emr/blob/master/LICENSE GNU GPL 3
 */

require_once(dirname(__FILE__) . "/../../globals.php");
require_once(dirname(__FILE__) . "/pat_attendance_columns.inc.php");

use OpenEMR\Common\Acl\AclMain;
use OpenEMR\Common\Csrf\CsrfUtils;

if (!CsrfUtils::verifyCsrfToken($_POST['csrf_token_form'] ?? '')) {
    CsrfUtils::csrfNotVerified();
}

if (
    !AclMain::aclCheckCore('patients', 'appt', '', ['view','write','wsome'])
    && !AclMain::aclCheckCore('groups', 'glog', '', ['view'])
) {
    exit;
}

$user_id = (int) ($_SESSION['authUserID'] ?? 0);
if ($user_id < 1) {
    exit;
}

$allowedKeys = patAttendanceListAllowedKeys();
$flags = [];
foreach ($allowedKeys as $key) {
    $flags[$key] = 0;
}

if (isset($_POST['columns']) && is_array($_POST['columns'])) {
    foreach ($_POST['columns'] as $c) {
        if (!is_string($c) || !in_array($c, $allowedKeys, true)) {
            continue;
        }

        $flags[$c] = 1;
    }
}

$json = json_encode($flags);
if ($json === false) {
    header('Location: patient_attendance.php?pat_att_err=1');
    exit;
}

if (!sqlNumRows(sqlStatement("SHOW TABLES LIKE 'patient_attendance_list_prefs'"))) {
    sqlStatement(
        "CREATE TABLE `patient_attendance_list_prefs` (
          `user_id` bigint(20) NOT NULL,
          `prefs_json` mediumtext NOT NULL,
          PRIMARY KEY (`user_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
}

sqlStatement(
    "REPLACE INTO patient_attendance_list_prefs (user_id, prefs_json) VALUES (?, ?)",
    [$user_id, $json]
);

header('Location: patient_attendance.php?pat_att_saved=1');
exit;
