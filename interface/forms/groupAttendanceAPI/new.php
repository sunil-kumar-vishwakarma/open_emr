<?php

require_once(__DIR__ . "/../../globals.php");
require_once("$srcdir/forms.inc");
require_once("$srcdir/sql.inc");
require_once("$srcdir/encounter.inc");
require_once(dirname(__FILE__) . "/../group_attendance/functions.php");

use OpenEMR\Common\Acl\AclMain;

header('Content-Type: application/json');

$allowed_methods = ['POST', 'PUT'];
if (!in_array($_SERVER['REQUEST_METHOD'], $allowed_methods)) {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed. Only POST and PUT are supported.']);
    exit;
}

if (!$userauthorized) {
    http_response_code(401);
    echo json_encode(['error' => 'Authentication required']);
    exit;
}

if (!AclMain::aclCheckCore("groups", "glog", false, 'write')) {
    http_response_code(403);
    echo json_encode(['error' => 'Insufficient permissions to manage group attendance']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
if (json_last_error() !== JSON_ERROR_NONE) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid JSON input']);
    exit;
}

$required_fields = ['group_id', 'encounter_id', 'attendance'];
foreach ($required_fields as $field) {
    if (!isset($input[$field]) || empty($input[$field])) {
        http_response_code(400);
        echo json_encode(['error' => "Missing required field: $field"]);
        exit;
    }
}

$group_id = $input['group_id'];
$encounter_id = $input['encounter_id'];
$attendance = $input['attendance'];

function fetch_attendance_list($form_id) {
    $sql = "SELECT tgpa.*, p.fname, p.lname FROM therapy_groups_participant_attendance as tgpa JOIN patient_data as p ON tgpa.pid = p.pid WHERE tgpa.form_id = ?;";
    $result = sqlStatement($sql, array($form_id));
    $participants = [];
    while ($p = sqlFetchArray($result)) {
        $participants[] = $p;
    }
    return $participants;
}

/**
 * Inserts participant attendance data into DB for REST API
 * @param int $form_id The form ID
 * @param int $group_id The group ID
 * @param array $attendance The attendance data array
 */
function participant_insertions_api($form_id, $group_id, $attendance) {
    global $encounter_id;
    // Get group encounter date
    $group_encounter_sql = "SELECT date FROM form_groups_encounter WHERE encounter = ?";
    $group_encounter_date = sqlQuery($group_encounter_sql, array($encounter_id))['date'];
    foreach ($attendance as $pid => $patient) {
        // Insert into therapy_groups_participant_attendance table
        $sql = "INSERT INTO therapy_groups_participant_attendance (form_id, pid, meeting_patient_comment, meeting_patient_status) VALUES (?, ?, ?, ?);";
        sqlStatement($sql, array($form_id, $pid, $patient['comment'], $patient['status']));

        // Check if we need to create an encounter for this patient
        $create_for_patient = if_to_create_for_patient($patient['status']);
        if ($create_for_patient) {
            // Create encounter for the patient
            insert_patient_encounter($pid, $group_id, $group_encounter_date, $patient, $_SESSION['authUserID']);
        } else {
            // If encounter exists for this patient/group/date, delete it
            $enc_row = sqlQuery(
                "SELECT id, encounter FROM form_encounter WHERE pid = ? AND external_id = ? AND pc_catid = ? AND date = ?;",
                array($pid, $group_id, get_groups_cat_id(), $group_encounter_date)
            );
            if ($enc_row && !empty($enc_row['encounter'])) {
                // Delete from forms table
                sqlStatement("DELETE FROM forms WHERE encounter = ? AND formdir = 'newpatient'", array($enc_row['encounter']));
                // Delete from form_encounter table
                sqlStatement("DELETE FROM form_encounter WHERE id = ?", array($enc_row['id']));
            }
        }
    }
}

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $newid = largest_id_plus_one('form_group_attendance');
        addForm($encounter_id, "Group Attendance Form", $newid, "group_attendance", null, $userauthorized, "NOW()", "", "", $group_id);
        $sql = "INSERT INTO form_group_attendance (id, date, group_id, user, groupname, authorized, encounter_id, activity) VALUES (?,NOW(),?,?,?,?,?,1);";
        $sqlBindArray = [$newid, $group_id, $_SESSION["authUser"], $_SESSION["authProvider"], $userauthorized, $encounter_id];
        sqlStatement($sql, $sqlBindArray);
        participant_insertions_api($newid, $group_id, $attendance);
        $updated_attendance = fetch_attendance_list($newid);
        
        // Reset sync status for the event since attendance has been created
        $tracker = sqlQuery("SELECT eid FROM encounter_tracker WHERE encounter = ?", [$encounter_id]);
        if (isset($tracker['eid']) && !empty($tracker['eid'])) {
            sqlStatement("UPDATE openemr_postcalendar_events SET synced = 0 WHERE pc_eid = ?", [$tracker['eid']]);
        }
        
        http_response_code(201);
        echo json_encode(['success'=>true,'message'=>'Group attendance created','id'=>$newid,'attendance'=>$updated_attendance]);
    } elseif ($_SERVER['REQUEST_METHOD'] === 'PUT') {
        if (!isset($input['id'])) {
            http_response_code(400);
            echo json_encode(['error'=>'Attendance form ID required for update']);
            exit;
        }
        $id = $input['id'];
        $sql = "UPDATE form_group_attendance SET date = NOW(), user = ?, groupname = ?, authorized = ? WHERE id = ?;";
        $sqlBindArray = [$_SESSION["authUser"], $_SESSION["authProvider"], $userauthorized, $id];
        sqlStatement($sql, $sqlBindArray);
        sqlStatement("DELETE FROM therapy_groups_participant_attendance WHERE form_id = ?;", [$id]);
        participant_insertions_api($id, $group_id, $attendance);
        $updated_attendance = fetch_attendance_list($id);
        
        // Reset sync status for the event since attendance has been updated
        $tracker = sqlQuery("SELECT eid FROM encounter_tracker WHERE encounter = ?", [$encounter_id]);
        if (isset($tracker['eid']) && !empty($tracker['eid'])) {
            sqlStatement("UPDATE openemr_postcalendar_events SET synced = 0 WHERE pc_eid = ?", [$tracker['eid']]);
        }
        
        http_response_code(200);
        echo json_encode(['success'=>true,'message'=>'Group attendance updated','id'=>$id,'attendance'=>$updated_attendance]);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error'=>'Internal server error','message'=>$e->getMessage()]);
} 