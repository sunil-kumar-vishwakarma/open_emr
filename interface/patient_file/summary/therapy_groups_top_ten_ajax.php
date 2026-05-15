<?php

/**
 * JSON: newest 10 therapy groups for patient demographics popup.
 *
 * @package OpenEMR
 */

require_once(dirname(__FILE__) . '/../../globals.php');
require_once($GLOBALS['srcdir'] . '/formatting.inc.php');

use OpenEMR\Common\Acl\AclMain;
use OpenEMR\Common\Csrf\CsrfUtils;

header('Content-Type: application/json; charset=utf-8');

if (!CsrfUtils::verifyCsrfToken($_REQUEST['csrf_token_form'] ?? '')) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'csrf']);
    exit;
}

if (!AclMain::aclCheckCore('groups', 'glog', '', ['view'])) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'forbidden']);
    exit;
}

$statusMap = [
    '10' => xl('Active'),
    '20' => xl('Finished'),
    '30' => xl('Canceled'),
];

$sql = "SELECT group_id, group_name, group_start_date, group_status
        FROM therapy_groups
        ORDER BY group_start_date DESC, group_id DESC
        LIMIT 10";
$res = sqlStatement($sql);
$groups = [];
while ($row = sqlFetchArray($res)) {
    $sid = (string) (int) ($row['group_status'] ?? 0);
    $groups[] = [
        'group_id' => (int) $row['group_id'],
        'group_name' => $row['group_name'] ?? '',
        'group_start_date' => oeFormatShortDate($row['group_start_date'] ?? ''),
        'group_status' => $statusMap[$sid] ?? $sid,
    ];
}

echo json_encode(['ok' => true, 'groups' => $groups]);
