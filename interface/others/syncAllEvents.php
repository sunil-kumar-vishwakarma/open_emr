<?php

require("../globals.php");
require_once("$srcdir/FeeSheetHtml.class.php");

use OpenEMR\Billing\BillingUtilities;

error_reporting(E_ALL & ~E_DEPRECATED);
ini_set('display_errors', 0);
ob_start();

function sendJson($payload, $statusCode = 200)
{
    if (ob_get_length()) {
        ob_clean();
    }
    header('Content-Type: application/json');
    http_response_code($statusCode);
    echo json_encode($payload);
    exit;
}

function getCptCodeFromCategory($category_id)
{
    $result = sqlQuery("SELECT cpt4code FROM cpt_category_mapping WHERE category = ?", array($category_id));
    return $result ? $result['cpt4code'] : null;
}

function getEventById($eid)
{
    return sqlQuery("SELECT * FROM openemr_postcalendar_events WHERE pc_eid = ?", array($eid));
}

function getTrackerByEid($eid)
{
    return sqlQuery("SELECT * FROM encounter_tracker WHERE eid = ?", array($eid));
}

function encounterExists($pid, $encounter)
{
    $row = sqlQuery(
        "SELECT encounter FROM form_encounter WHERE pid = ? AND encounter = ? LIMIT 1",
        array($pid, $encounter)
    );
    return !empty($row);
}

function isValidDate($date)
{
    if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }
    $parts = explode('-', $date);
    return checkdate((int) $parts[1], (int) $parts[2], (int) $parts[0]);
}

function processEncounter($event, $pid, $encounter, $eid, &$paymentWarning)
{
    if (empty($pid) || empty($encounter)) {
        throw new Exception("Invalid pid/encounter for eid {$eid}");
    }
    if (!encounterExists($pid, $encounter)) {
        throw new Exception("Referenced encounter no longer exists for pid {$pid}, encounter {$encounter}");
    }

    $priceLevelRow = sqlQuery("SELECT price_level FROM patient_data WHERE pid = ?", array($pid));
    if (empty($priceLevelRow) || empty($priceLevelRow['price_level'])) {
        throw new Exception("Price level not found for pid {$pid}");
    }
    $price_level = $priceLevelRow['price_level'];

    $category_id = $event['pc_catid'];
    $code = getCptCodeFromCategory($category_id);
    if (!$code) {
        throw new Exception("No CPT mapping for category {$category_id}");
    }

    $priceData = sqlQuery(
        "SELECT p.pr_price, c.modifier, c.code FROM codes c LEFT JOIN prices p ON p.pr_id = c.id WHERE c.code = ? AND p.pr_level = ?",
        array($code, $price_level)
    );
    if (empty($priceData)) {
        $priceData = sqlQuery(
            "SELECT p.pr_price, c.modifier, c.code FROM codes c LEFT JOIN prices p ON p.pr_id = c.id WHERE c.code = ? AND p.pr_level = ?",
            array($code, 'standard')
        );
    }
    if (empty($priceData) || !isset($priceData['pr_price'])) {
        throw new Exception("Price not found for CPT {$code}");
    }
    $price = $priceData['pr_price'];

    $copayEntries = array();
    $fs = new FeeSheetHtml($pid, $encounter);
    $resMoneyGot = sqlStatement(
        "SELECT pay_amount AS PatientPay, session_id AS id, DATE(post_time) AS date
         FROM ar_activity
         WHERE deleted IS NULL AND pid = ? AND encounter = ? AND payer_type = 0 AND account_code = 'PCP'",
        array($fs->pid, $fs->encounter)
    );
    while ($rowMoneyGot = sqlFetchArray($resMoneyGot)) {
        $copayEntries[] = array(
            'code_type' => 'COPAY',
            'code' => '',
            'modifier' => '',
            'ndc_info' => $rowMoneyGot['date'],
            'auth' => 1,
            'del' => '',
            'units' => '',
            'fee' => ($rowMoneyGot['PatientPay'] * -1),
            'id' => $rowMoneyGot['id'],
        );
    }

    $billresult = BillingUtilities::getBillingByEncounter($pid, $encounter, "*");
    $merged = array_merge($billresult, $copayEntries);
    $bill = array_map(
        function ($item) {
            $item = (array) $item;
            $item['del'] = '1';
            return $item;
        },
        $merged
    );

    $fetchDiagnosis = sqlStatement("SELECT * FROM lists WHERE pid = ? AND type = 'medication' ORDER BY begdate", array($pid));
    $i = 0;
    $primaryDiagnosis = '';
    while ($diagnosisRow = sqlFetchArray($fetchDiagnosis)) {
        if (empty($diagnosisRow['diagnosis'])) {
            continue;
        }
        $parts = explode(':', $diagnosisRow['diagnosis']);
        if (count($parts) !== 2) {
            continue;
        }
        list($type, $diagnosisCode) = $parts;
        if ($i === 0) {
            $primaryDiagnosis = $type . "|" . $diagnosisCode;
        }
        $bill[] = array(
            'code_type' => $type,
            'code' => $diagnosisCode,
            'billed' => '',
            'mod' => '',
            'pricelevel' => null,
            'price' => null,
            'units' => null,
            'justify' => '',
            'provid' => '',
            'notecodes' => '',
        );
        $i++;
    }
    if ($i === 0) {
        throw new Exception("Diagnosis not found for pid {$pid}");
    }

    $bill[] = array(
        'code_type' => 'CPT4',
        'code' => $code,
        'billed' => '',
        'mod' => ($code !== '99404' && $code !== '90839') ? '95' : '',
        'pricelevel' => $price_level,
        'price' => $price,
        'units' => '1',
        'justify' => $primaryDiagnosis,
        'provid' => '',
        'notecodes' => '',
    );

    $patientSessionPayment = sqlQuery(
        "SELECT amount FROM patient_session_payments WHERE pid = ? AND session_id = ?",
        array($pid, $eid)
    );
    $shadowPayment = sqlQuery(
        "SELECT pay_amount FROM ar_activity WHERE pid = ? AND encounter = ? AND payer_type = 0 AND account_code = 'PCP' AND deleted IS NULL",
        array($pid, $encounter)
    );
    if (!$patientSessionPayment && !$shadowPayment) {
        $patientData = sqlQuery("SELECT fname, lname FROM patient_data WHERE pid = ?", array($pid));
        $name = trim(($patientData['fname'] ?? '') . ' ' . ($patientData['lname'] ?? ''));
        $paymentWarning[] = "Payment not found for {$name} (pid {$pid})";
    }
    if (!empty($patientSessionPayment) && isset($patientSessionPayment['amount'])) {
        $bill[] = array(
            'code_type' => 'COPAY',
            'code' => '10',
            'billed' => '',
            'pricelevel' => $price_level,
            'price' => $patientSessionPayment['amount'],
            'units' => '1',
            'provid' => '',
        );
    }

    $prod = $_POST['prod'] ?? '';
    $fs->save($bill, $prod);
}

function syncSingleEvent($eid)
{
    $warnings = array();
    $event = getEventById($eid);
    if (empty($event)) {
        throw new Exception("Event not found for eid {$eid}");
    }

    $tracker = getTrackerByEid($eid);
    if (empty($tracker)) {
        throw new Exception("Encounter tracker not found for eid {$eid}");
    }

    if ($event['pc_pid'] === '' && $event['pc_gid'] !== '0') {
        $groupEncounter = sqlQuery("SELECT * FROM form_groups_encounter WHERE encounter = ?", array($tracker['encounter']));
        if (empty($groupEncounter) || empty($groupEncounter['date'])) {
            throw new Exception("Group encounter date not found for eid {$eid}");
        }

        $result = sqlStatement(
            "SELECT * FROM form_encounter WHERE external_id = ? AND pc_catid = ? AND date = ?",
            array($event['pc_gid'], 15, $groupEncounter['date'])
        );
        $found = false;
        while ($patientEncounter = sqlFetchArray($result)) {
            $found = true;
            processEncounter($event, $patientEncounter['pid'], $patientEncounter['encounter'], $eid, $warnings);
        }
        if (!$found) {
            throw new Exception("No group patient encounters found for eid {$eid}");
        }
    } else {
        processEncounter($event, $event['pc_pid'], $tracker['encounter'], $eid, $warnings);
    }

    sqlQuery("UPDATE openemr_postcalendar_events SET synced = 1 WHERE pc_eid = ?", array($eid));
    return $warnings;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendJson(
        array(
            'success' => false,
            'message' => 'Method Not Allowed. Use POST.',
        ),
        405
    );
}

$rawInput = file_get_contents('php://input');
$payload = array();
if (!empty($rawInput)) {
    $payload = json_decode($rawInput, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        sendJson(
            array(
                'success' => false,
                'message' => 'Invalid JSON payload: ' . json_last_error_msg(),
            ),
            400
        );
    }
}

$onlyUnsynced = isset($payload['only_unsynced']) ? (bool) $payload['only_unsynced'] : true;
$fromDate = isset($payload['from_date']) ? trim((string) $payload['from_date']) : '';
$toDate = isset($payload['to_date']) ? trim((string) $payload['to_date']) : '';

if ($fromDate !== '' && !isValidDate($fromDate)) {
    sendJson(
        array(
            'success' => false,
            'message' => 'Invalid from_date. Use YYYY-MM-DD format.',
        ),
        400
    );
}
if ($toDate !== '' && !isValidDate($toDate)) {
    sendJson(
        array(
            'success' => false,
            'message' => 'Invalid to_date. Use YYYY-MM-DD format.',
        ),
        400
    );
}
if ($fromDate !== '' && $toDate !== '' && $fromDate > $toDate) {
    sendJson(
        array(
            'success' => false,
            'message' => 'from_date cannot be greater than to_date.',
        ),
        400
    );
}

$conditions = array();
$binds = array();
if ($onlyUnsynced) {
    $conditions[] = "synced = 0";
}
if ($fromDate !== '') {
    $conditions[] = "pc_eventDate >= ?";
    $binds[] = $fromDate;
}
if ($toDate !== '') {
    $conditions[] = "pc_eventDate <= ?";
    $binds[] = $toDate;
}

$where = empty($conditions) ? "" : (" WHERE " . implode(" AND ", $conditions));
$eventsResult = sqlStatement(
    "SELECT pc_eid FROM openemr_postcalendar_events" . $where . " ORDER BY pc_eventDate ASC, pc_startTime ASC",
    $binds
);

$processed = 0;
$successCount = 0;
$failedCount = 0;
$warnings = array();
$errors = array();

while ($eventRow = sqlFetchArray($eventsResult)) {
    $processed++;
    $eid = $eventRow['pc_eid'];
    try {
        $eventWarnings = syncSingleEvent($eid);
        $successCount++;
        if (!empty($eventWarnings)) {
            $warnings[] = array(
                'eid' => $eid,
                'warnings' => $eventWarnings,
            );
        }
    } catch (Throwable $e) {
        $failedCount++;
        $errors[] = array(
            'eid' => $eid,
            'error' => $e->getMessage(),
        );
    }
}

sendJson(
    array(
        'success' => $failedCount === 0,
        'message' => 'Event sync completed',
        'stats' => array(
            'processed' => $processed,
            'synced' => $successCount,
            'failed' => $failedCount,
        ),
        'filters' => array(
            'only_unsynced' => $onlyUnsynced,
            'from_date' => $fromDate !== '' ? $fromDate : null,
            'to_date' => $toDate !== '' ? $toDate : null,
        ),
        'warnings' => $warnings,
        'errors' => $errors,
    ),
    $failedCount === 0 ? 200 : 207
);

