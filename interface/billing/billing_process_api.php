<?php

/**
 * API endpoint to process billing for a specific encounter
 * 
 * Accepts POST requests with JSON body containing:
 *   - eid: Event ID (required, will get encounter from encounter_tracker)
 *   - encounter: Encounter ID (optional, alternative to eid)
 *   - pid: Patient ID (optional, will be extracted from encounter if not provided)
 *   - payer: Insurance payer ID (optional, e.g., p19 for primary, s19 for secondary)
 *   - partner: X12 partner ID (optional, default: from insurance company)
 *   - mode: Processing mode: x12, hcfa, ub04 (default: x12)
 *   - action: Action: continue, validate, clear (default: continue)
 * 
 * @package   OpenEMR
 * @author    Generated for API billing processing
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

require_once(__DIR__ . "/../globals.php");

use OpenEMR\Billing\BillingProcessor\BillingProcessor;
use OpenEMR\Billing\Claim;

header('Content-Type: application/json');

// Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed. Only POST is supported.']);
    exit;
}

// Check authentication
if (!$userauthorized) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Authentication required']);
    exit;
}

// Parse JSON input
$input = json_decode(file_get_contents('php://input'), true);
if (json_last_error() !== JSON_ERROR_NONE) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid JSON input']);
    exit;
}

// Get parameters
$eid = $input['eid'] ?? null;
$encounter = $input['encounter'] ?? null;
$pid = $input['pid'] ?? null;
$payer = $input['payer'] ?? null;
$partner = $input['partner'] ?? null;
$mode = $input['mode'] ?? 'x12';
$action = $input['action'] ?? 'continue';
$force_resend = $input['force_resend'] ?? false; // Flag to allow resending already-sent claims

// Track if pid and encounter were explicitly provided (for individual patient processing)
$pid_explicitly_provided = isset($input['pid']) && $input['pid'] !== null;
$encounter_explicitly_provided = isset($input['encounter']) && $input['encounter'] !== null;

// Get event information if eid is provided
$event = null;
if ($eid) {
    $event = sqlQuery("SELECT * FROM openemr_postcalendar_events WHERE pc_eid = ?", [$eid]);
    if (!$event) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'error' => "Event not found for event ID $eid"
        ]);
        exit;
    }
    
    // Get encounter from tracker
    if (!$encounter) {
        $tracker_result = sqlQuery(
            "SELECT encounter FROM encounter_tracker WHERE eid = ?",
            [$eid]
        );
        if ($tracker_result && !empty($tracker_result['encounter'])) {
            $encounter = $tracker_result['encounter'];
        } else {
            http_response_code(404);
            echo json_encode([
                'success' => false,
                'error' => "No encounter found for event ID $eid"
            ]);
            exit;
        }
    }
}

// Validate that we have an encounter
if (!$encounter) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => 'Missing required parameter: eid or encounter'
    ]);
    exit;
}

// Check if this is a group event (similar to syncFeeSheet logic)
// However, if pid and encounter are explicitly provided, treat as individual event
$is_group_event = false;
if ($event && ($event['pc_pid'] === '' || $event['pc_pid'] === null) && $event['pc_gid'] !== '0' && !empty($event['pc_gid'])) {
    // Only treat as group event if pid and encounter are NOT explicitly provided in the request
    // If they are explicitly provided, it means we want to process a specific patient individually
    // This allows processing individual patients from group events
    if (!$pid_explicitly_provided || !$encounter_explicitly_provided) {
        $is_group_event = true;
    }
}

// Function to validate claim data (similar to X125010837P validation)
function validateClaimData($pid, $encounter) {
    $errors = [];
    $claim = new Claim($pid, $encounter);
    
    // Check insured information (Loop 2010BA Subscriber)
    if (!$claim->insuredLastName()) {
        $errors[] = "*** Missing insured last name.";
    }
    if (!$claim->insuredFirstName()) {
        $errors[] = "*** Missing insured first name.";
    }
    if (!$claim->policyNumber()) {
        $errors[] = "*** Missing policy number.";
    }
    
    // If insured is self, check insured address and demographics
    if ($claim->isSelfOfInsured()) {
        if (!$claim->insuredStreet()) {
            $errors[] = "*** Missing insured street.";
        }
        if (!$claim->insuredCity()) {
            $errors[] = "*** Missing insured city.";
        }
        if (!$claim->insuredState()) {
            $errors[] = "*** Missing insured state.";
        }
        if (!$claim->x12Zip($claim->insuredZip())) {
            $errors[] = "*** Missing insured zip.";
        }
        if (!$claim->insuredDOB()) {
            $errors[] = "*** Missing insured DOB.";
        }
        if (!$claim->insuredSex()) {
            $errors[] = "*** Missing insured sex.";
        }
    }
    
    // Check payer information (Loop 2010BB Payer)
    if (!$claim->payerName()) {
        $errors[] = "*** Missing payer name.";
    }
    if (!$claim->payerStreet()) {
        $errors[] = "*** Missing payer street.";
    }
    if (!$claim->payerCity()) {
        $errors[] = "*** Missing payer city.";
    }
    if (!$claim->payerState()) {
        $errors[] = "*** Missing payer state.";
    }
    if (!$claim->x12Zip($claim->payerZip())) {
        $errors[] = "*** Missing payer zip.";
    }
    
    // Check patient information (Loop 2010CA Patient) - only if patient is different from insured
    if (!$claim->isSelfOfInsured()) {
        if (!$claim->patientLastName()) {
            $errors[] = "*** Missing patient last name.";
        }
        if (!$claim->patientFirstName()) {
            $errors[] = "*** Missing patient first name.";
        }
        if (!$claim->patientStreet()) {
            $errors[] = "*** Missing patient street.";
        }
        if (!$claim->patientCity()) {
            $errors[] = "*** Missing patient city.";
        }
        if (!$claim->patientState()) {
            $errors[] = "*** Missing patient state.";
        }
        if (!$claim->x12Zip($claim->patientZip())) {
            $errors[] = "*** Missing patient zip.";
        }
        if (!$claim->patientDOB()) {
            $errors[] = "*** Missing patient DOB.";
        }
        if (!$claim->patientSex()) {
            $errors[] = "*** Missing patient sex.";
        }
    }
    
    // Check referrer information (Loop 2310A Referring Provider)
    if ($claim->referrerLastName()) {
        if (!$claim->referrerFirstName()) {
            $errors[] = "*** Missing referrer first name.";
        }
    } else {
        $errors[] = "*** Missing referrer last name.";
    }
    
    // Check provider information (Loop 2310B Rendering Provider) - only if different from billing facility
    if ($claim->providerNPIValid() && ($claim->billingFacilityNPI() !== $claim->providerNPI())) {
        if (!$claim->providerLastName()) {
            $errors[] = "*** Missing provider last name.";
        }
        if (!$claim->providerFirstName()) {
            $errors[] = "*** Missing provider first name.";
        }
    }
    
    // Check service facility information (Loop 2310C Service Facility Location) - if different from billing facility
    // Note: This check is more complex and may require additional logic based on your setup
    
    // Check if claim has charges
    if ($claim->procCount() == 0) {
        $errors[] = "*** This claim has no charges!";
    } else {
        $total_charges = 0;
        for ($i = 0; $i < $claim->procCount(); $i++) {
            $total_charges += $claim->cptCharges($i);
        }
        if (!$total_charges) {
            $errors[] = "*** This claim has no charges!";
        }
    }
    
    return $errors;
}

// Function to check if claim was already sent
function checkClaimAlreadySent($pid, $encounter) {
    // Check if billing record exists and is marked as billed
    $billing_check = sqlQuery(
        "SELECT billed FROM billing WHERE pid = ? AND encounter = ? AND activity = 1 LIMIT 1",
        [$pid, $encounter]
    );
    
    if ($billing_check && $billing_check['billed'] > 0) {
        return true;
    }
    
    // Also check claims table if it exists
    $claims_check = sqlQuery(
        "SELECT process_time FROM claims WHERE patient_id = ? AND encounter_id = ? AND process_time IS NOT NULL LIMIT 1",
        [$pid, $encounter]
    );
    
    if ($claims_check && !empty($claims_check['process_time'])) {
        return true;
    }
    
    return false;
}

// Function to save batch file to encounter mapping
function saveBatchFileMapping($batch_file_name, $encounter, $pid, $eid, $x12_partner_id) {
    // Only save if batch file name and encounter are provided
    if (!$batch_file_name || !$encounter) {
        return;
    }
    
    // Check if mapping already exists
    $existing = sqlQuery(
        "SELECT id FROM batch_file_encounter_mapping WHERE batch_file_name = ? AND encounter = ?",
        [$batch_file_name, $encounter]
    );
    
    if (!$existing) {
        // Insert new mapping
        sqlStatement(
            "INSERT INTO batch_file_encounter_mapping (
                batch_file_name, encounter, pid, eid, x12_partner_id
            ) VALUES (?, ?, ?, ?, ?)",
            [
                $batch_file_name,
                $encounter,
                $pid,
                $eid,
                $x12_partner_id
            ]
        );
    }
}

// Function to get batch file name from claims table

// Function to save billing status to group_billing_status table
function saveBillingStatus($eid, $group_encounter, $pid, $encounter, $result_data) {
    // Only save if eid is provided (required field in table)
    if (!$eid) {
        return;
    }
    
    // Determine billing status based on result
    $billing_status = 'pending';
    $error_message = null;
    $validation_errors_json = null;
    $bill_info_text = null;
    $already_sent_flag = 0;
    
    // Check if claim was already sent
    if (!empty($result_data['already_sent'])) {
        $already_sent_flag = 1;
        $billing_status = 'already_sent';
        $error_message = $result_data['error'] ?? 'This claim has already been sent.';
    }
    // Check for validation errors
    else if (!empty($result_data['validation_errors']) && is_array($result_data['validation_errors']) && count($result_data['validation_errors']) > 0) {
        $billing_status = 'validation_error';
        $validation_errors_json = json_encode($result_data['validation_errors']);
        $error_message = $result_data['error'] ?? 'Validation errors found. The batch file was NOT sent.';
    }
    // Check for general errors
    else if (!$result_data['success']) {
        $billing_status = 'error';
        $error_message = $result_data['error'] ?? 'Unknown error occurred';
    }
    // Success case
    else if ($result_data['success']) {
        $billing_status = 'success';
    }
    
    // Format bill_info as text
    if (!empty($result_data['bill_info']) && is_array($result_data['bill_info'])) {
        $bill_info_text = implode("\n", $result_data['bill_info']);
    } else if (!empty($result_data['bill_info'])) {
        $bill_info_text = is_string($result_data['bill_info']) ? $result_data['bill_info'] : json_encode($result_data['bill_info']);
    }
    
    // Check if record already exists
    $existing = sqlQuery(
        "SELECT id FROM group_billing_status WHERE eid = ? AND encounter = ?",
        [$eid, $encounter]
    );
    
    $processed_at = date('Y-m-d H:i:s');
    
    if ($existing) {
        // Update existing record
        sqlStatement(
            "UPDATE group_billing_status SET 
                group_encounter = ?,
                pid = ?,
                billing_status = ?,
                error_message = ?,
                validation_errors = ?,
                bill_info = ?,
                already_sent = ?,
                processed_at = ?,
                updated_at = NOW()
            WHERE eid = ? AND encounter = ?",
            [
                $group_encounter,
                $pid,
                $billing_status,
                $error_message,
                $validation_errors_json,
                $bill_info_text,
                $already_sent_flag,
                $processed_at,
                $eid,
                $encounter
            ]
        );
    } else {
        // Insert new record
        sqlStatement(
            "INSERT INTO group_billing_status (
                eid, group_encounter, pid, encounter, billing_status, 
                error_message, validation_errors, bill_info, already_sent, processed_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $eid,
                $group_encounter,
                $pid,
                $encounter,
                $billing_status,
                $error_message,
                $validation_errors_json,
                $bill_info_text,
                $already_sent_flag,
                $processed_at
            ]
        );
    }
}

// Function to process billing for a single patient encounter
function processPatientBilling($pid, $encounter, $payer, $partner, $mode, $action, $skip_validation = false, $force_resend = false, $eid = null) {
    // Validate encounter exists
    $encounter_check = sqlQuery(
        "SELECT encounter, date FROM form_encounter WHERE pid = ? AND encounter = ?",
        [$pid, $encounter]
    );

    if (!$encounter_check) {
        return [
            'success' => false,
            'error' => "Encounter $encounter not found for patient $pid"
        ];
    }

    $encounter_date = $encounter_check['date'];
    
    // Check if claim was already sent
    $already_sent = checkClaimAlreadySent($pid, $encounter);
    
    // If claim was already sent and we're trying to process it without force_resend flag, prevent it
    if ($already_sent && $action === 'continue' && !$force_resend) {
        return [
            'success' => false,
            'error' => 'This claim has already been sent. Please confirm you want to resend it.',
            'already_sent' => true,
            'pid' => $pid,
            'encounter' => $encounter,
            'requires_confirmation' => true
        ];
    }
    
    // Get insurance information if not provided
    $patient_payer = $payer;
    $patient_partner = $partner;
    
    if (!$patient_payer) {
        // Get the most recent active insurance for this patient
        $insurance_query = "SELECT id.provider AS id, id.type, ic.x12_default_partner_id AS ic_x12id, ic.name AS provider
                            FROM insurance_data AS id
                            LEFT JOIN insurance_companies AS ic ON ic.id = id.provider
                            WHERE id.pid = ? 
                            AND (id.date <= ? OR id.date IS NULL)
                            ORDER BY id.type ASC, id.date DESC
                            LIMIT 1";
        
        $insurance_result = sqlQuery($insurance_query, [$pid, $encounter_date]);
        
        if ($insurance_result && !empty($insurance_result['id'])) {
            $payer_type = strtoupper(substr($insurance_result['type'], 0, 1));
            $patient_payer = $payer_type . $insurance_result['id'];
            $default_partner = $insurance_result['ic_x12id'] ?? null;
            
            if (!$patient_partner && $default_partner) {
                $patient_partner = $default_partner;
            }
        } else {
            return [
                'success' => false,
                'error' => "No insurance found for patient $pid"
            ];
        }
    }

    // Default partner if not set
    if (!$patient_partner) {
        $patient_partner = -1; // Unassigned
    }

    // Build POST data structure
    $claim_id = "$pid-$encounter";
    $post_data = [
        'claims' => [
            $claim_id => [
                'payer' => $patient_payer,
                'partner' => $patient_partner,
                'bill' => 0  // 0 means process this claim
            ]
        ],
        'mode' => 'bill',
        'unbilled' => 'on',
        'code_type' => '%',
        'from_date' => substr($encounter_date, 0, 10),
        'to_date' => '',
        'authorized' => '',
        'left_margin' => 24,
        'top_margin' => 20
    ];

    // Set action button
    switch ($action) {
        case 'validate':
            $post_data['btn-validate'] = 1;
            break;
        case 'clear':
            $post_data['btn-clear'] = 1;
            break;
        case 'continue':
        default:
            $post_data['btn-continue'] = 1;
            break;
    }

    // Set processing mode
    switch ($mode) {
        case 'hcfa':
            $post_data['bn_process_hcfa'] = 1;
            break;
        case 'hcfa_form':
            $post_data['bn_process_hcfa_form'] = 1;
            break;
        case 'hcfa_txt':
            $post_data['bn_hcfa_txt_file'] = 1;
            break;
        case 'ub04':
            $post_data['bn_ub04_x12'] = 1;
            break;
        case 'ub04_form':
            $post_data['bn_process_ub04_form'] = 1;
            break;
        case 'external':
            $post_data['bn_external'] = 1;
            break;
        case 'x12':
        default:
            $post_data['bn_x12'] = 1;
            break;
    }

    // Add CSRF token (required by BillingProcessor)
    $post_data['csrf_token_form'] = 'api-bypass';

    // If action is 'continue', first validate, then continue if validation passes
    if ($action === 'continue') {
        // Step 1: Run validation first using our custom validation function
        try {
            $validate_errors = validateClaimData($pid, $encounter);
            
            // If validation errors found, return them without sending the file
            if (!empty($validate_errors)) {
                return [
                    'success' => false,
                    'error' => 'Validation errors found. The batch file was NOT sent.',
                    'validation_errors' => $validate_errors,
                    'pid' => $pid,
                    'encounter' => $encounter,
                    'encounter_date' => $encounter_date,
                    'payer' => $patient_payer,
                    'partner' => $patient_partner,
                    'bill_info' => ['Validation completed with errors'],
                    'already_sent' => $already_sent
                ];
            }
        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => 'Validation failed: ' . $e->getMessage(),
                'pid' => $pid,
                'encounter' => $encounter
            ];
        }
    } else if ($action === 'validate') {
        // For 'validate' action, run validation and return results
        try {
            $validate_errors = validateClaimData($pid, $encounter);
            
            return [
                'success' => empty($validate_errors),
                'validation_errors' => $validate_errors,
                'pid' => $pid,
                'encounter' => $encounter,
                'encounter_date' => $encounter_date,
                'payer' => $patient_payer,
                'partner' => $patient_partner,
                'bill_info' => empty($validate_errors) ? ['Validation completed successfully'] : ['Validation completed with errors'],
                'already_sent' => $already_sent
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => 'Validation failed: ' . $e->getMessage(),
                'pid' => $pid,
                'encounter' => $encounter
            ];
        }
    }
    
    // Only proceed with BillingProcessor if action is 'continue'
    // For 'validate' action, we've already returned the validation results above
    // Set $_POST for the continue action
    $_POST = $post_data;

    try {
        // Use output buffering to capture any direct output from BillingProcessor
        ob_start();
        // Initialize billing processor
        $billingProcessor = new BillingProcessor($_POST);
        
        // Execute billing process
        $logger = $billingProcessor->execute();
        // Discard any output (X12 file content, etc.) - we only want JSON response
        ob_end_clean();
        
        // Get results
        $bill_info = $logger->bill_info();
        $info_lines = [];
        
        if (!empty($bill_info)) {
            foreach ($bill_info as $infoline) {
                $info_lines[] = $infoline;
            }
        } else {
            $info_lines[] = "No billing information returned.";
        }
        
        // Complete logging for 'continue' action (send the file)
        $logger->onLogComplete();
        
        // Get batch file name from BillingProcessor's processing task for background saving
        // This is saved to batch_file_encounter_mapping table but not returned in response
        $batch_file_name = null;
        $x12_partner_id = null;
        
        $batch_file_info = $billingProcessor->getBatchFileInfo();
        if ($batch_file_info && !empty($batch_file_info['batch_file_name'])) {
            $batch_file_name = $batch_file_info['batch_file_name'];
            $x12_partner_id = $batch_file_info['x12_partner_id'] ?? null;
            
            // Normalize x12_partner_id: use NULL instead of -1 or 0
            if ($x12_partner_id <= 0) {
                $x12_partner_id = null;
            }
            
            // Save batch file mapping in the background
            if ($batch_file_name) {
                saveBatchFileMapping($batch_file_name, $encounter, $pid, $eid, $x12_partner_id);
            }
        }
        
        return [
            'success' => true,
            'pid' => $pid,
            'encounter' => $encounter,
            'encounter_date' => $encounter_date,
            'payer' => $patient_payer,
            'partner' => $patient_partner,
            'bill_info' => $info_lines,
            'already_sent' => $already_sent,
            'validation_errors' => [] // No validation errors since we validated before processing
        ];
        
    } catch (Exception $e) {
        return [
            'success' => false,
            'error' => $e->getMessage(),
            'pid' => $pid,
            'encounter' => $encounter
        ];
    }
}

// Handle group events
if ($is_group_event) {
    $gid = $event['pc_gid'];
    $groupEncounter = sqlQuery("SELECT * FROM form_groups_encounter WHERE encounter = ?", [$encounter]);
    
    if (!$groupEncounter) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'error' => "Group encounter not found for encounter $encounter"
        ]);
        exit;
    }
    
    // Find all individual patient encounters linked to the group
    // Similar to syncFeeSheet: SELECT * FROM form_encounter WHERE external_id = ? AND pc_catid = ? AND date = ?
    $select_sql = "SELECT * FROM form_encounter WHERE external_id = ? AND pc_catid = ? AND date = ?";
    $result = sqlStatement($select_sql, [$gid, 15, $groupEncounter['date']]);
    
    $all_results = [];
    $has_errors = false;
    $errors = [];
    $validation_errors = [];
    
    while ($patient_encounter = sqlFetchArray($result)) {
        $patient_pid = $patient_encounter['pid'];
        $patient_encounter_id = $patient_encounter['encounter'];
        $patient_data = sqlQuery("SELECT fname, lname FROM patient_data WHERE pid = ?", [$patient_pid]);
        $patient_name = ($patient_data ? $patient_data['fname'] . ' ' . $patient_data['lname'] : "Patient $patient_pid");
        
            // Process billing for this patient
            // Note: We continue processing all patients even if one has validation errors
            try {
            $result_data = processPatientBilling($patient_pid, $patient_encounter_id, $payer, $partner, $mode, $action, false, $force_resend, $eid);
            
            // Save billing status to database
            saveBillingStatus($eid, $encounter, $patient_pid, $patient_encounter_id, $result_data);
            
            // Check if this patient has validation errors
            if (!$result_data['success']) {
                $has_errors = true;
                
                // If it's a validation error, store it separately and continue processing
                if (!empty($result_data['validation_errors']) && is_array($result_data['validation_errors'])) {
                    // This is a validation error - store it but continue to next patient
                    $validation_errors[] = [
                        'patient_name' => $patient_name,
                        'pid' => $patient_pid,
                        'encounter' => $patient_encounter_id,
                        'errors' => $result_data['validation_errors']
                    ];
                    $errors[] = "$patient_name: Validation errors found";
                } 
                // If it's an "already sent" error requiring confirmation, store it but continue
                else if (!empty($result_data['already_sent']) && !empty($result_data['requires_confirmation'])) {
                    // This requires confirmation - store it but continue to next patient
                    $errors[] = "$patient_name: " . ($result_data['error'] ?? 'Claim already sent');
                }
                // For other errors (like missing encounter, no insurance), still continue but log the error
                else {
                    $errors[] = "$patient_name: " . ($result_data['error'] ?? 'Unknown error');
                }
            }
            
            // Always add the result to all_results, even if it failed
            // This ensures we have complete information about all patients
            $result_data['patient_name'] = $patient_name;
            $all_results[] = $result_data;
            
        } catch (Exception $e) {
            // If an exception occurs, log it but continue processing other patients
            $has_errors = true;
            $errors[] = "$patient_name: Exception - " . $e->getMessage();
            
            // Save error status to database even for exceptions
            $exception_result = [
                'success' => false,
                'error' => 'Exception: ' . $e->getMessage(),
                'pid' => $patient_pid,
                'encounter' => $patient_encounter_id
            ];
            saveBillingStatus($eid, $encounter, $patient_pid, $patient_encounter_id, $exception_result);
            
            $all_results[] = [
                'success' => false,
                'error' => 'Exception: ' . $e->getMessage(),
                'pid' => $patient_pid,
                'encounter' => $patient_encounter_id,
                'patient_name' => $patient_name
            ];
        }
    }
    
    if (empty($all_results)) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'error' => "No patient encounters found for group event"
        ]);
        exit;
    }
    
    // Return aggregated results
    // Include validation errors separately if any were found
    $response_data = [
        'is_group_event' => true,
        'group_id' => $gid,
        'group_encounter' => $encounter,
        'mode' => $mode,
        'action' => $action,
        'patients' => $all_results,
        'errors' => $has_errors ? $errors : null
    ];
    
    // Add validation errors if any were collected
    if (!empty($validation_errors)) {
        $response_data['validation_errors'] = $validation_errors;
    }
    
    echo json_encode([
        'success' => !$has_errors,
        'message' => $has_errors 
            ? 'Billing processed with some errors' 
            : 'Billing process completed successfully for all patients',
        'data' => $response_data
    ]);
    exit;
}

// Handle regular patient events
// If PID not provided, try to get it from encounter
if (!$pid) {
    $encounter_row = sqlQuery(
        "SELECT pid FROM form_encounter WHERE encounter = ? LIMIT 1",
        [$encounter]
    );
    if (!$encounter_row) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'error' => "Could not find encounter $encounter"
        ]);
        exit;
    }
    $pid = $encounter_row['pid'];
}

// Process billing for single patient
$result = processPatientBilling($pid, $encounter, $payer, $partner, $mode, $action, false, $force_resend, $eid);

// Save billing status to database (group_encounter is NULL for individual events)
saveBillingStatus($eid, null, $pid, $encounter, $result);

// Return response for single patient
if (!$result['success']) {
    // Distinguish between validation failures, resend confirmation, and unexpected errors
    $statusCode = 500;
    if (!empty($result['validation_errors'])) {
        $statusCode = 400;
    } elseif (!empty($result['already_sent']) && !empty($result['requires_confirmation'])) {
        $statusCode = 409;
    }

    http_response_code($statusCode);
    echo json_encode([
        'success' => false,
        'error' => $result['error'] ?? 'Billing process failed',
        'validation_errors' => $result['validation_errors'] ?? [],
        'data' => [
            'is_group_event' => false,
            'pid' => $result['pid'] ?? $pid,
            'encounter' => $result['encounter'] ?? $encounter,
            'already_sent' => $result['already_sent'] ?? false,
            'requires_confirmation' => $result['requires_confirmation'] ?? false,
            'bill_info' => $result['bill_info'] ?? []
        ]
    ]);
    exit;
}

echo json_encode([
    'success' => true,
    'message' => 'Billing process completed successfully',
    'data' => [
        'is_group_event' => false,
        'pid' => $result['pid'],
        'encounter' => $result['encounter'],
        'encounter_date' => $result['encounter_date'],
        'payer' => $result['payer'],
        'partner' => $result['partner'],
        'mode' => $mode,
        'action' => $action,
        'bill_info' => $result['bill_info'],
        'already_sent' => $result['already_sent'] ?? false,
        'validation_errors' => $result['validation_errors'] ?? []
    ]
]);
exit;
