<?php

require_once(__DIR__ . "/../../globals.php");
require_once("$srcdir/forms.inc");
require_once("$srcdir/sql.inc");
require_once("$srcdir/encounter.inc");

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

// Check permission to read encounters - same as in forms/newpatient/new.php
if (!AclMain::aclCheckForm('newpatient', '', array('write', 'addonly'))) {
    http_response_code(403);
    echo json_encode(['error' => 'New encounters not authorized']);
    exit;
}

try {
    $id = $_GET['id'] ?? null;
    $eid = $_GET['eid'] ?? null;
    $encounter = $_GET['encounter'] ?? null;
    
    if ($id) {
        // Get encounter by form ID
        $result = sqlQuery("SELECT * FROM form_encounter WHERE id = ?", array($id));
        if (!$result) {
            http_response_code(404);
            echo json_encode(['error' => 'Encounter not found']);
            exit;
        }
        
        // Check sensitivity permissions
        if ($result['sensitivity'] && !AclMain::aclCheckCore('sensitivities', $result['sensitivity'])) {
            http_response_code(403);
            echo json_encode(['error' => 'Insufficient permissions to access this encounter']);
            exit;
        }
        
        echo json_encode(['success' => true, 'data' => $result]);
        
    } elseif ($eid) {
        // Get encounter by event ID
        $trackerResult = sqlQuery("SELECT encounter FROM encounter_tracker WHERE eid = ?", array($eid));
        if (!$trackerResult) {
            http_response_code(404);
            echo json_encode(['error' => 'No encounter found for this event']);
            exit;
        }
        
        $encounterId = $trackerResult['encounter'];
        $result = sqlQuery("SELECT * FROM form_encounter WHERE encounter = ?", array($encounterId));
        if (!$result) {
            http_response_code(404);
            echo json_encode(['error' => 'Encounter not found']);
            exit;
        }
        
        // Check sensitivity permissions
        if ($result['sensitivity'] && !AclMain::aclCheckCore('sensitivities', $result['sensitivity'])) {
            http_response_code(403);
            echo json_encode(['error' => 'Insufficient permissions to access this encounter']);
            exit;
        }
        
        echo json_encode(['success' => true, 'data' => $result]);
        
    } elseif ($encounter) {
        // Get encounter by encounter ID
        $result = sqlQuery("SELECT * FROM form_encounter WHERE encounter = ?", array($encounter));
        if (!$result) {
            http_response_code(404);
            echo json_encode(['error' => 'Encounter not found']);
            exit;
        }
        
        // Check sensitivity permissions
        if ($result['sensitivity'] && !AclMain::aclCheckCore('sensitivities', $result['sensitivity'])) {
            http_response_code(403);
            echo json_encode(['error' => 'Insufficient permissions to access this encounter']);
            exit;
        }
        
        echo json_encode(['success' => true, 'data' => $result]);
        
    } else {
        http_response_code(400);
        echo json_encode(['error' => 'Missing required parameter: id, eid, or encounter']);
        exit;
    }
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Internal server error', 'message' => $e->getMessage()]);
} 