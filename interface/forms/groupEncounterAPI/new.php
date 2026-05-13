<?php

/**
 * Group Encounter REST API
 *
 * @package   OpenEMR
 * @link      http://www.open-emr.org
 * @author    AI Assistant
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

require_once(__DIR__ . "/../../globals.php");
require_once("$srcdir/forms.inc");
require_once("$srcdir/sql.inc");
require_once("$srcdir/encounter.inc");
require_once("$srcdir/group.inc");

use OpenEMR\Common\Acl\AclMain;
use OpenEMR\Services\FacilityService;

// Set content type to JSON
header('Content-Type: application/json');

// Only allow POST and PUT requests
$allowed_methods = ['POST', 'PUT'];
if (!in_array($_SERVER['REQUEST_METHOD'], $allowed_methods)) {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed. Only POST and PUT are supported.']);
    exit;
}

// Check authentication
if (!$userauthorized) {
    http_response_code(401);
    echo json_encode(['error' => 'Authentication required']);
    exit;
}

// Check group permissions
if (!AclMain::aclCheckCore("groups", "glog", false, 'write')) {
    http_response_code(403);
    echo json_encode(['error' => 'Insufficient permissions to manage group encounters']);
    exit;
}

$facilityService = new FacilityService();

// Get JSON input
$input = json_decode(file_get_contents('php://input'), true);
if (json_last_error() !== JSON_ERROR_NONE) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid JSON input']);
    exit;
}

// Validate required fields
$required_fields = ['group_id', 'date', 'reason'];
foreach ($required_fields as $field) {
    if (!isset($input[$field]) || empty($input[$field])) {
        http_response_code(400);
        echo json_encode(['error' => "Missing required field: $field"]);
        exit;
    }
}

// Validate group exists
$group_data = getGroup($input['group_id']);
if (!$group_data) {
    http_response_code(404);
    echo json_encode(['error' => 'Group not found']);
    exit;
}

// Process the data
$group_id = $input['group_id'];
$date = $input['date'];
$onset_date = isset($input['onset_date']) ? $input['onset_date'] : '';
// Convert to MySQL datetime format
$date = DateTimeToYYYYMMDDHHMMSS($date);
$onset_date = $onset_date ? DateTimeToYYYYMMDDHHMMSS($onset_date) : '';
// Set fixed values for facility, facility_id, and sensitivity
$facility = 'Applied Behavioral Sciences';
$facility_id = 3;
$sensitivity = 'normal';
$pc_catid = isset($input['pc_catid']) ? $input['pc_catid'] : '';
$billing_facility = isset($input['billing_facility']) ? $input['billing_facility'] : '';
$reason = $input['reason'];
$referral_source = isset($input['referral_source']) ? $input['referral_source'] : '';
$pos_code = isset($input['pos_code']) ? $input['pos_code'] : '';
$counselors = isset($input['counselors']) ? (is_array($input['counselors']) ? implode(', ', $input['counselors']) : $input['counselors']) : $_SESSION['authUserID'];
$provider_id = $userauthorized ? $_SESSION['authUserID'] : 0;

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Create new group encounter
        $encounter = generate_id();
        $encounterId = sqlInsert(
            "INSERT INTO form_groups_encounter SET
                date = ?,
                onset_date = ?,
                reason = ?,
                facility = ?,
                pc_catid = ?,
                facility_id = ?,
                billing_facility = ?,
                sensitivity = ?,
                referral_source = ?,
                group_id = ?,
                encounter = ?,
                pos_code = ?,
                provider_id = ?,
                counselors = ?",
            [
                $date,
                $onset_date,
                $reason,
                $facility,
                $pc_catid,
                $facility_id,
                $billing_facility,
                $sensitivity,
                $referral_source,
                $group_id,
                $encounter,
                $pos_code,
                $provider_id,
                $counselors
            ]
        );

        // Add form record
        addForm(
            $encounter,
            "New Therapy Group Encounter",
            $encounterId,
            "newGroupEncounter",
            null,
            $userauthorized,
            $date,
            "",
            "",
            $group_id
        );

        // Handle patient tracker if requested
        if (isset($input['create_patient_tracker']) && $input['create_patient_tracker'] && isset($input['eid'])) {
            sqlInsert(
                "INSERT INTO encounter_tracker SET
                        eid = ?,
                        encounter = ?;",
                [
                    $input['eid'],
                    $encounter,
                ]
            );
        }

        // Get the created encounter data
        $result = sqlQuery("SELECT * FROM form_groups_encounter WHERE id = ?", array($encounterId));
        
        // Reset sync status for the event since encounter has been created
        if (isset($input['eid'])) {
            sqlStatement("UPDATE openemr_postcalendar_events SET synced = 0 WHERE pc_eid = ?", [$input['eid']]);
        }
        
        http_response_code(201);
        echo json_encode([
            'success' => true,
            'message' => 'Group encounter created successfully',
            'data' => [
                'id' => $encounterId,
                'encounter' => $encounter,
                'group_id' => $group_id,
                'date' => $date,
                'reason' => $reason,
                'facility' => $facility,
                'provider_id' => $provider_id,
                'counselors' => $counselors
            ]
        ]);

    } elseif ($_SERVER['REQUEST_METHOD'] === 'PUT') {
        // Update existing group encounter
        if (!isset($input['eid'])) {
            http_response_code(400);
            echo json_encode(['error' => 'Encounter ID is required for updates']);
            exit;
        }

        $id = $input['eid'];
        
        // Check if encounter exists and user has permission
        $result = sqlQuery("SELECT encounter, sensitivity FROM form_groups_encounter WHERE id = ? AND group_id = ?", array($id, $group_id));
        if (!$result) {
            http_response_code(404);
            echo json_encode(['error' => 'Group encounter not found']);
            exit;
        }

        if ($result['sensitivity'] && !AclMain::aclCheckCore('sensitivities', $result['sensitivity'])) {
            http_response_code(403);
            echo json_encode(['error' => 'You are not authorized to access this encounter']);
            exit;
        }

        $encounter = $result['encounter'];
        
        // Build update query
        $datepart = "";
        $sqlBindArray = array();
        
        if (AclMain::aclCheckCore('encounters', 'date_a')) {
            $datepart = "date = ?, ";
            $sqlBindArray[] = $date;
        }
        
        array_push(
            $sqlBindArray,
            $onset_date,
            $reason,
            $facility,
            $pc_catid,
            $facility_id,
            $billing_facility,
            $sensitivity,
            $referral_source,
            $counselors,
            $pos_code,
            $id
        );

        sqlStatement(
            "UPDATE form_groups_encounter SET
                $datepart
                onset_date = ?,
                reason = ?,
                facility = ?,
                pc_catid = ?,
                facility_id = ?,
                billing_facility = ?,
                sensitivity = ?,
                referral_source = ?,
                counselors = ?,
                pos_code = ? WHERE id = ?",
            $sqlBindArray
        );

        // Get the updated encounter data
        $updated_result = sqlQuery("SELECT * FROM form_groups_encounter WHERE id = ?", array($id));
        
        // Reset sync status for the event since encounter has been updated
        $tracker = sqlQuery("SELECT eid FROM encounter_tracker WHERE encounter = ?", [$encounter]);
        if (isset($tracker['eid']) && !empty($tracker['eid'])) {
            sqlStatement("UPDATE openemr_postcalendar_events SET synced = 0 WHERE pc_eid = ?", [$tracker['eid']]);
        }
        
        http_response_code(200);
        echo json_encode([
            'success' => true,
            'message' => 'Group encounter updated successfully',
            'data' => [
                'id' => $id,
                'encounter' => $encounter,
                'group_id' => $group_id,
                'date' => $date,
                'reason' => $reason,
                'facility' => $facility,
                'provider_id' => $provider_id,
                'counselors' => $counselors
            ]
        ]);
    }

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'error' => 'Internal server error',
        'message' => $e->getMessage()
    ]);
}
?>
