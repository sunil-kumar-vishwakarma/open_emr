<?php

/**
 * Save per-user patient list column toggles into set_patient_list_column (visible 0 or 1).
 *
 * Supports three schemas:
 *
 * A) Wide bitmask: PRIMARY KEY (user_id) only — each Finder field maps to same-named tinyint column
 *    on set_patient_list_column (contrib/set_patient_list_column_wide_bitmask.sql). Add missing toggles via
 *    contrib/set_patient_list_column_wide_extend.sql so checkbox saves are not silently skipped.
 * B) prefs_json sentinel row (+ column_id/__spl_prefs__), JSON blob of flags.
 * C) Narrow EAV: (user_id, column_id, visible) one row per field.
 *
 * @package   OpenEMR
 * @license   https://github.com/open-emr/openemr/blob/master/LICENSE GNU General Public License 3
 */

require_once(dirname(__FILE__) . '/../../globals.php');
require_once($GLOBALS['srcdir'] . '/user.inc');
require_once __DIR__ . '/spl_column_map.inc.php';

use OpenEMR\Common\Acl\AclMain;
use OpenEMR\Common\Csrf\CsrfUtils;

if (!CsrfUtils::verifyCsrfToken($_POST['csrf_token_form'] ?? '')) {
    CsrfUtils::csrfNotVerified();
}

if (!AclMain::aclCheckCore('patients', 'demo')) {
    exit;
}

$user_id = (int) ($_SESSION['authUserID'] ?? 0);
if ($user_id < 1) {
    exit;
}

if (!sqlNumRows(sqlStatement("SHOW TABLES LIKE 'set_patient_list_column'"))) {
    die(xlt('Table set_patient_list_column is missing. Run contrib/set_patient_list_column.sql in your database.'));
}

$valid = [];
$res = sqlStatement(
    "SELECT COLUMN_NAME AS c FROM information_schema.columns " .
        "WHERE table_schema = DATABASE() AND table_name = 'patient_data' ORDER BY ORDINAL_POSITION"
);
while ($row = sqlFetchArray($res)) {
    $valid[] = $row['c'];
}

if (empty($valid)) {
    header('Location: dynamic_finder.php?spl_err=1');
    exit;
}

$checked = [];
if (isset($_POST['columns']) && is_array($_POST['columns'])) {
    foreach ($_POST['columns'] as $c) {
        if (!is_string($c) || $c === '') {
            continue;
        }
        if (!in_array($c, $valid, true)) {
            continue;
        }
        $checked[$c] = true;
    }
}

/* ─── A: wide bitmask row (PRIMARY KEY single column user_id) ─── */
if (splSetPatientListIsWideBitmaskTable()) {
    $physNames = splWideBitmaskTogglePhysicalNames();

    $rowExists = sqlQuery(
        "SELECT COUNT(*) AS c FROM `set_patient_list_column` WHERE user_id = ?",
        [$user_id]
    );
    if (!(int) ($rowExists['c'] ?? 0)) {
        sqlStatement(
            "INSERT INTO `set_patient_list_column` (`user_id`) VALUES (?)",
            [$user_id]
        );
    }

    $parts = [];
    $bind = [];
    foreach ($valid as $pdCol) {
        $phys = splWideMatchPatientFieldToPhysical($pdCol, $physNames);
        if ($phys === null) {
            continue;
        }

        $esc = splSqlIdentEsc($phys);
        if ($esc === null) {
            continue;
        }

        $parts[] = $esc . " = ?";
        $bind[] = isset($checked[$pdCol]) ? 1 : 0;
    }

    if (!empty($parts)) {
        $bind[] = $user_id;
        sqlStatement(
            "UPDATE `set_patient_list_column` SET " . implode(", ", $parts) . " WHERE `user_id` = ?",
            $bind
        );
    }

    header('Location: dynamic_finder.php?spl_saved=1');
    exit;
}

/* ─── B / C: require EAV-style map ─── */
$splMap = splColumnMapForSetPatientList();
if (!$splMap['ok']) {
    die(xlt('Table set_patient_list_column must match wide-bitmask (PK user_id only), prefs_json, or EAV column_id+visible. See contrib/ folder.'));
}

$idEsc = $splMap['id_esc'];
$visEsc = $splMap['vis_esc'];
$prefsMeta = splPrefsJsonColumnMeta();
$sentinel = splMergedPrefsSentinel();

$flags = [];
foreach ($valid as $col) {
    $flags[$col] = isset($checked[$col]) ? 1 : 0;
}
$flagsJson = json_encode($flags, JSON_UNESCAPED_UNICODE);
if ($flagsJson === false || $flagsJson === null) {
    header('Location: dynamic_finder.php?spl_err=1');
    exit;
}

if ($prefsMeta !== null) {
    sqlStatement(
        "DELETE FROM set_patient_list_column WHERE user_id = ? AND " . $idEsc . " <> ?",
        [$user_id, $sentinel]
    );
    sqlStatement(
        "INSERT INTO set_patient_list_column (user_id, " . $idEsc . ", " . $visEsc . ", " . $prefsMeta['esc'] . ") "
            . "VALUES (?, ?, 0, ?) "
            . "ON DUPLICATE KEY UPDATE " . $prefsMeta['esc'] . " = VALUES(" . $prefsMeta['esc'] . ")",
        [$user_id, $sentinel, $flagsJson]
    );
    header('Location: dynamic_finder.php?spl_saved=1');
    exit;
}

$delPlaceholders = implode(',', array_fill(0, count($valid), '?'));
$delBindings = [$user_id];
foreach ($valid as $v) {
    $delBindings[] = $v;
}
sqlStatement(
    "DELETE FROM set_patient_list_column WHERE user_id = ? AND " .
        $idEsc . " NOT IN (" . $delPlaceholders . ")",
    $delBindings
);

$sqlUpsert = "INSERT INTO set_patient_list_column (user_id, " . $idEsc . ", " . $visEsc . ") VALUES (?, ?, ?) "
    . "ON DUPLICATE KEY UPDATE " . $visEsc . " = VALUES(" . $visEsc . ")";

foreach ($valid as $col) {
    $vis = isset($checked[$col]) ? 1 : 0;
    sqlStatement($sqlUpsert, [$user_id, $col, $vis]);
}

header('Location: dynamic_finder.php?spl_saved=1');
exit;
