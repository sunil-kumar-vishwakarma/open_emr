<?php

/**
 * API endpoint to retrieve billing status from group_billing_status table
 * 
 * Accepts GET requests with query parameters:
 *   - eid: Event ID (optional, filter by event ID)
 *   - pid: Patient ID (optional, filter by patient ID)
 *   - encounter: Encounter ID (optional, filter by encounter ID)
 *   - group_encounter: Group encounter ID (optional, filter by group encounter ID)
 *   - billing_status: Billing status (optional, filter by status: pending, success, validation_error, error, already_sent)
 *   - limit: Limit number of results (optional, default: 100)
 *   - offset: Offset for pagination (optional, default: 0)
 * 
 * @package   OpenEMR
 * @author    Generated for API billing status retrieval
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

require_once(__DIR__ . "/../globals.php");

header('Content-Type: application/json');

// Only allow GET requests
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed. Only GET is supported.']);
    exit;
}

// Check authentication
if (!$userauthorized) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Authentication required']);
    exit;
}

// Get query parameters
$eid = $_GET['eid'] ?? null;
$pid = $_GET['pid'] ?? null;
$encounter = $_GET['encounter'] ?? null;
$group_encounter = $_GET['group_encounter'] ?? null;
$billing_status = $_GET['billing_status'] ?? null;
$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 100;
$offset = isset($_GET['offset']) ? (int)$_GET['offset'] : 0;

// Validate limit and offset
if ($limit < 1 || $limit > 1000) {
    $limit = 100;
}
if ($offset < 0) {
    $offset = 0;
}

// Validate billing_status if provided
$valid_statuses = ['pending', 'success', 'validation_error', 'error', 'already_sent'];
if ($billing_status && !in_array($billing_status, $valid_statuses)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => "Invalid billing_status. Must be one of: " . implode(', ', $valid_statuses)
    ]);
    exit;
}

// Build WHERE clause
$where_conditions = [];
$params = [];

if ($eid !== null) {
    $where_conditions[] = "eid = ?";
    $params[] = $eid;
}

if ($pid !== null) {
    $where_conditions[] = "pid = ?";
    $params[] = $pid;
}

if ($encounter !== null) {
    $where_conditions[] = "encounter = ?";
    $params[] = $encounter;
}

if ($group_encounter !== null) {
    $where_conditions[] = "group_encounter = ?";
    $params[] = $group_encounter;
}

if ($billing_status !== null) {
    $where_conditions[] = "billing_status = ?";
    $params[] = $billing_status;
}

$where_clause = !empty($where_conditions) ? "WHERE " . implode(" AND ", $where_conditions) : "";

// Get total count for pagination info
$count_sql = "SELECT COUNT(*) as total FROM group_billing_status $where_clause";
$count_result = sqlQuery($count_sql, $params);
$total_count = $count_result['total'] ?? 0;

// Get billing status records
$sql = "SELECT 
            id,
            eid,
            group_encounter,
            pid,
            encounter,
            billing_status,
            error_message,
            validation_errors,
            bill_info,
            already_sent,
            processed_at,
            created_at,
            updated_at
        FROM group_billing_status 
        $where_clause
        ORDER BY processed_at DESC, created_at DESC
        LIMIT ? OFFSET ?";

$params[] = $limit;
$params[] = $offset;

$result = sqlStatement($sql, $params);
$records = [];

while ($row = sqlFetchArray($result)) {
    // Parse validation_errors JSON if present
    $validation_errors = null;
    if (!empty($row['validation_errors'])) {
        $validation_errors = json_decode($row['validation_errors'], true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            // If JSON decode fails, return as string
            $validation_errors = $row['validation_errors'];
        }
    }
    
    // Get patient name if pid is available
    $patient_name = null;
    $insurance_name = '';
    if ($row['pid']) {
        $patient_data = sqlQuery("SELECT fname, lname FROM patient_data WHERE pid = ?", [$row['pid']]);
        if ($patient_data) {
            $patient_name = trim(($patient_data['fname'] ?? '') . ' ' . ($patient_data['lname'] ?? ''));
        }
        
        // Get primary insurance name
        $ins_data = sqlQuery("SELECT id.provider, ic.name FROM insurance_data AS id " .
            "LEFT JOIN insurance_companies AS ic ON ic.id = id.provider " .
            "WHERE id.pid = ? AND id.type = 'primary' AND id.provider > 0 " .
            "ORDER BY id.date DESC LIMIT 1", [$row['pid']]);
        if ($ins_data && !empty($ins_data['name'])) {
            $insurance_name = $ins_data['name'];
        }
    }
    
    // Get event title if eid is available
    $event_title = null;
    if ($row['eid']) {
        $event_data = sqlQuery("SELECT pc_title FROM openemr_postcalendar_events WHERE pc_eid = ?", [$row['eid']]);
        if ($event_data) {
            $event_title = $event_data['pc_title'];
        }
    }
    
    $records[] = [
        'id' => (int)$row['id'],
        'eid' => (int)$row['eid'],
        'group_encounter' => $row['group_encounter'] ? (int)$row['group_encounter'] : null,
        'pid' => (int)$row['pid'],
        'encounter' => (int)$row['encounter'],
        'billing_status' => $row['billing_status'],
        'error_message' => $row['error_message'],
        'validation_errors' => $validation_errors,
        'bill_info' => $row['bill_info'],
        'already_sent' => (bool)$row['already_sent'],
        'processed_at' => $row['processed_at'],
        'created_at' => $row['created_at'],
        'updated_at' => $row['updated_at'],
        'patient_name' => $patient_name,
        'insurance_name' => $insurance_name,
        'event_title' => $event_title
    ];
}

// Return response
echo json_encode([
    'success' => true,
    'data' => $records,
    'pagination' => [
        'total' => (int)$total_count,
        'limit' => $limit,
        'offset' => $offset,
        'has_more' => ($offset + $limit) < $total_count
    ]
], JSON_PRETTY_PRINT);
exit;
