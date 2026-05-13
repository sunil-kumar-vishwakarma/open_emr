<?php

/**
 * Group Encounter DELETE API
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

// Set content type to JSON
header('Content-Type: application/json');

// Only allow DELETE requests
if ($_SERVER['REQUEST_METHOD'] !== 'DELETE') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed. Only DELETE is supported.']);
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
    echo json_encode(['error' => 'Insufficient permissions to delete group encounters']);
    exit;
}

try {
    // Get encounter ID from query parameters or JSON body
    $encounter_id = null;
    
    if (isset($_GET['id'])) {
        $encounter_id = $_GET['id'];
    } else {
        // Try to get from JSON body
        $input = json_decode(file_get_contents('php://input'), true);
        if (isset($input['id'])) {
            $encounter_id = $input['id'];
        }
    }

    if (!$encounter_id) {
        http_response_code(400);
        echo json_encode(['error' => 'Encounter ID is required']);
        exit;
    }

    // Validate encounter ID
    if (!is_numeric($encounter_id)) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid encounter ID']);
        exit;
    }

    // Check if encounter exists
    $result = sqlQuery("SELECT encounter, group_id, sensitivity FROM form_groups_encounter WHERE id = ?", array($encounter_id));
    
    if (!$result) {
        http_response_code(404);
        echo json_encode(['error' => 'Group encounter not found']);
        exit;
    }

    // Check sensitivity permissions
    if ($result['sensitivity'] && !AclMain::aclCheckCore('sensitivities', $result['sensitivity'])) {
        http_response_code(403);
        echo json_encode(['error' => 'You are not authorized to delete this encounter']);
        exit;
    }

    $encounter = $result['encounter'];
    $group_id = $result['group_id'];

    // Start transaction
    sqlStatement("START TRANSACTION");

    try {
        // Delete from encounter_tracker if exists
        sqlStatement("DELETE FROM encounter_tracker WHERE encounter = ?", array($encounter));

        // Delete from forms table
        sqlStatement("DELETE FROM forms WHERE encounter = ? AND formdir = 'newGroupEncounter'", array($encounter));

        // Delete from form_groups_encounter
        $delete_result = sqlStatement("DELETE FROM form_groups_encounter WHERE id = ?", array($encounter_id));

        if (sqlAffectedRows() === 0) {
            throw new Exception("Failed to delete group encounter");
        }

        // Commit transaction
        sqlStatement("COMMIT");

        http_response_code(200);
        echo json_encode([
            'success' => true,
            'message' => 'Group encounter deleted successfully',
            'data' => [
                'id' => $encounter_id,
                'encounter' => $encounter,
                'group_id' => $group_id
            ]
        ]);

    } catch (Exception $e) {
        // Rollback transaction
        sqlStatement("ROLLBACK");
        throw $e;
    }

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'error' => 'Internal server error',
        'message' => $e->getMessage()
    ]);
}
?> 