<?php

require_once(__DIR__ . "/../../globals.php");
require_once("$srcdir/forms.inc");
require_once("$srcdir/sql.inc");
require_once("$srcdir/encounter.inc");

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

$input = json_decode(file_get_contents('php://input'), true);
if (json_last_error() !== JSON_ERROR_NONE) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid JSON input']);
    exit;
}

$required_fields = ['pid', 'date', 'reason'];
foreach ($required_fields as $field) {
    if (!isset($input[$field]) || empty($input[$field])) {
        http_response_code(400);
        echo json_encode(['error' => "Missing required field: $field"]);
        exit;
    }
}

$pid = $input['pid'];
$date = $input['date'];
$reason = $input['reason'];

// Debug logging
error_log("API received date: " . $date);

// Convert date to proper format for database
$date = DateTimeToYYYYMMDDHHMMSS($date);

// Debug logging
error_log("API converted date: " . $date);

// Check permission to create encounters - same as in forms/newpatient/new.php
$tmp = getPatientData($pid, "squad");
if (
    ($tmp['squad'] && ! AclMain::aclCheckCore('squads', $tmp['squad'])) ||
    !AclMain::aclCheckForm('newpatient', '', array('write', 'addonly'))
) {
    http_response_code(403);
    echo json_encode(['error' => 'New encounters not authorized']);
    exit;
}

// Optional fields
$onset_date = $input['onset_date'] ?? $date;
$onset_date = DateTimeToYYYYMMDDHHMMSS($onset_date);
$sensitivity = $input['sensitivity'] ?? '';
$pc_catid = $input['pc_catid'] ?? '';
$facility_id = $input['facility_id'] ?? '';
$billing_facility = $input['billing_facility'] ?? '';
$referral_source = $input['referral_source'] ?? '';
$pos_code = $input['pos_code'] ?? '';
$class_code = $input['class_code'] ?? '';
$external_id = $input['external_id'] ?? '';
$parent_encounter_id = $input['parent_encounter_id'] ?? null;
$provider_id = $input['provider_id'] ?? $userauthorized;
$discharge_disposition = $input['discharge_disposition'] ?? null;

// Default referring provider to "Kenneth Reddan" if not provided
$referring_provider_id = $input['referring_provider_id'] ?? null;
if (empty($referring_provider_id)) {
    // Get referring provider name from list_options table
    $referring_fname = sqlQuery(
        "SELECT title FROM list_options WHERE list_id = 'Referring_Provider' AND option_id = 'referring_provider_fname' AND activity = 1 LIMIT 1",
        []
    );
    $referring_lname = sqlQuery(
        "SELECT title FROM list_options WHERE list_id = 'Referring_Provider' AND option_id = 'referring_provider_lname' AND activity = 1 LIMIT 1",
        []
    );
    
    // If we found both first and last name, look up the user ID
    if ($referring_fname && !empty($referring_fname['title']) && $referring_lname && !empty($referring_lname['title'])) {
        $fname = $referring_fname['title'];
        $lname = $referring_lname['title'];
        
        // Find user ID by matching first and last name
        $referring_user = sqlQuery(
            "SELECT id FROM users WHERE fname = ? AND lname = ? LIMIT 1",
            [$fname, $lname]
        );
        
        if ($referring_user && !empty($referring_user['id'])) {
            $referring_provider_id = $referring_user['id'];
        }
    }
}
$encounter_type_code = $input['encounter_type_code'] ?? null;
$encounter_type_description = $input['encounter_type_description'] ?? null;
$create_patient_tracker = $input['create_patient_tracker'] ?? false;
$eid = $input['eid'] ?? null;

// Fixed facility values
$facility_id = 3; // Fixed facility ID
$facility = 'Applied Behavioral Sciences'; // Fixed facility name

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $encounter = generate_id();
        $uuid = random_bytes(16);
        
        // Build the INSERT query with all available fields
        $insertFields = [
            'uuid' => $uuid,
            'date' => $date,
            'onset_date' => $onset_date,
            'reason' => $reason,
            'facility' => $facility,
            'pc_catid' => $pc_catid,
            'facility_id' => $facility_id,
            'billing_facility' => $billing_facility,
            'sensitivity' => $sensitivity,
            'referral_source' => $referral_source,
            'pid' => $pid,
            'encounter' => $encounter,
            'pos_code' => $pos_code,
            'class_code' => $class_code,
            'external_id' => $external_id,
            'parent_encounter_id' => $parent_encounter_id,
            'provider_id' => $provider_id,
            'discharge_disposition' => $discharge_disposition,
            'referring_provider_id' => $referring_provider_id,
            'encounter_type_code' => $encounter_type_code,
            'encounter_type_description' => $encounter_type_description
        ];
        
        // Remove empty values
        $insertFields = array_filter($insertFields, function($value) {
            return $value !== '' && $value !== null;
        });
        
        $setClause = implode(' = ?, ', array_keys($insertFields)) . ' = ?';
        $values = array_values($insertFields);
        
        $encounterId = sqlInsert(
            "INSERT INTO form_encounter SET $setClause",
            $values
        );
        
        addForm($encounter, "New Patient Encounter", $encounterId, "newpatient", $pid, $userauthorized, $date);
        
        // Create encounter_tracker entry if requested
        if ($create_patient_tracker && $eid) {
            sqlInsert(
                "INSERT INTO encounter_tracker SET eid = ?, encounter = ?",
                [$eid, $encounter]
            );
        }
        
        http_response_code(201);
        echo json_encode(['success'=>true,'message'=>'Patient encounter created','id'=>$encounterId]);
    } elseif ($_SERVER['REQUEST_METHOD'] === 'PUT') {
        if (!isset($input['id'])) {
            http_response_code(400);
            echo json_encode(['error'=>'Encounter form ID required for update']);
            exit;
        }
        $id = $input['id'];
        
        // Build the UPDATE query with all available fields
        $updateFields = [
            'date' => $date,
            'onset_date' => $onset_date,
            'reason' => $reason,
            'facility' => $facility,
            'pc_catid' => $pc_catid,
            'facility_id' => $facility_id,
            'billing_facility' => $billing_facility,
            'sensitivity' => $sensitivity,
            'referral_source' => $referral_source,
            'pos_code' => $pos_code,
            'class_code' => $class_code,
            'external_id' => $external_id,
            'parent_encounter_id' => $parent_encounter_id,
            'provider_id' => $provider_id,
            'discharge_disposition' => $discharge_disposition,
            'referring_provider_id' => $referring_provider_id,
            'encounter_type_code' => $encounter_type_code,
            'encounter_type_description' => $encounter_type_description
        ];
        
        // Remove empty values
        $updateFields = array_filter($updateFields, function($value) {
            return $value !== '' && $value !== null;
        });
        
        $setClause = implode(' = ?, ', array_keys($updateFields)) . ' = ?';
        $values = array_values($updateFields);
        $values[] = $id; // Add the WHERE clause value
        
        $sql = "UPDATE form_encounter SET $setClause WHERE id = ?";
        sqlStatement($sql, $values);
        
        http_response_code(200);
        echo json_encode(['success'=>true,'message'=>'Patient encounter updated','id'=>$id]);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error'=>'Internal server error','message'=>$e->getMessage()]);
} 