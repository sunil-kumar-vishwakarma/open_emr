<?php

require_once(__DIR__ . "/../../globals.php");
require_once("$srcdir/forms.inc");
require_once("$srcdir/sql.inc");
require_once("$srcdir/encounter.inc");
require_once(dirname(__FILE__) . "/../group_attendance/functions.php");
require_once(dirname(__FILE__) . "/../../therapy_groups/therapy_groups_models/group_statuses_model.php");
require_once(dirname(__FILE__) . "/../../therapy_groups/therapy_groups_models/therapy_groups_participants_model.php");

use OpenEMR\Common\Acl\AclMain;

header('Content-Type: application/json');

    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed. Only GET is supported.']);
    exit;
}

if (!$userauthorized) {
    http_response_code(401);
    echo json_encode(['error' => 'Authentication required']);
    exit;
}

if (!AclMain::aclCheckCore("groups", "glog", false, 'write')) {
    http_response_code(403);
    echo json_encode(['error' => 'Insufficient permissions to view group attendance']);
    exit;
}

$group_id = isset($_GET['group_id']) ? $_GET['group_id'] : null;
$encounter_id = isset($_GET['encounter_id']) ? $_GET['encounter_id'] : null;
$eid = isset($_GET['eid']) ? $_GET['eid'] : null;

if (!$group_id || !$encounter_id) {
    http_response_code(400);
    echo json_encode(['error' => 'Missing required parameters: group_id and encounter_id']);
    exit;
}

// Fetch participants
$participants = [];
if (class_exists('Therapy_groups_participants')) {
    $participantsModel = new Therapy_groups_participants();
    $participants = $participantsModel->getParticipants($group_id, true);
} elseif (function_exists('getParticipants')) {
    $participants = getParticipants($group_id, true);
}

// Add insurance information for each participant
foreach ($participants as &$participant) {
    $pid = $participant['pid'] ?? null;
    $insurance_name = '';
    if ($pid) {
        $ins_data = sqlQuery("SELECT id.provider, ic.name FROM insurance_data AS id " .
            "LEFT JOIN insurance_companies AS ic ON ic.id = id.provider " .
            "WHERE id.pid = ? AND id.type = 'primary' AND id.provider > 0 " .
            "ORDER BY id.date DESC LIMIT 1", array($pid));
        if ($ins_data && !empty($ins_data['name'])) {
            $insurance_name = $ins_data['name'];
        }
    }
    $participant['insurance_name'] = $insurance_name;
}
unset($participant); // Break reference

// Fetch attendance statuses
$statuses = [];
if (class_exists('Group_Statuses')) {
    $statusesModel = new Group_Statuses();
    $statuses = $statusesModel->getGroupAttendanceStatuses();
} elseif (function_exists('getGroupAttendanceStatuses')) {
    $statuses = getGroupAttendanceStatuses();
}

// Fetch current attendance (if exists)
$form_id = null;
$current_attendance = [];
$form_id_result = get_form_id_of_existing_attendance_form($encounter_id, $group_id);
if ($form_id_result && isset($form_id_result['form_id'])) {
    $form_id = $form_id_result['form_id'];
    $sql = "SELECT tgpa.*, p.fname, p.lname FROM therapy_groups_participant_attendance as tgpa JOIN patient_data as p ON tgpa.pid = p.pid WHERE tgpa.form_id = ?;";
    $result = sqlStatement($sql, array($form_id));
    while ($row = sqlFetchArray($result)) {
        $current_attendance[] = $row;
    }
}

// Fetch reason for visit from group encounter
$reason_for_visit = null;
$reason_row = sqlQuery("SELECT reason FROM form_groups_encounter WHERE encounter = ?", array($encounter_id));
if ($reason_row && isset($reason_row['reason'])) {
    $reason_for_visit = $reason_row['reason'];
}

// Fetch automated attendance data from event_attendance
$automated_attendance = [];
if ($eid) {
    $automated_sql = "SELECT pid, status FROM event_attendance WHERE eid = ?";
    $automated_result = sqlStatement($automated_sql, array($eid));
    while ($row = sqlFetchArray($automated_result)) {
        $automated_attendance[$row['pid']] = $row['status'];
    }
}

http_response_code(200);
echo json_encode([
    'success' => true,
    'participants' => $participants,
    'statuses' => $statuses,
    'attendance' => $current_attendance,
    'form_id' => $form_id,
    'reason_for_visit' => $reason_for_visit,
    'automated_attendance' => $automated_attendance
]); 