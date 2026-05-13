<?php

/**
 * Group Encounter GET API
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

// Only allow GET requests
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed. Only GET is supported.']);
    exit;
}

// Check authentication
if (!$userauthorized) {
    http_response_code(401);
    echo json_encode(['error' => 'Authentication required']);
    exit;
}

// Check group permissions
if (!AclMain::aclCheckCore("groups", "glog", false, 'read')) {
    http_response_code(403);
    echo json_encode(['error' => 'Insufficient permissions to view group encounters']);
    exit;
}

try {
    // Get query parameters
    $group_id = isset($_GET['group_id']) ? $_GET['group_id'] : null;
    $encounter_id = isset($_GET['id']) ? $_GET['id'] : null;
    $date_from = isset($_GET['date_from']) ? $_GET['date_from'] : null;
    $date_to = isset($_GET['date_to']) ? $_GET['date_to'] : null;
    $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 50;
    $offset = isset($_GET['offset']) ? (int)$_GET['offset'] : 0;
    
    // Validate limit and offset
    $limit = max(1, min(100, $limit)); // Limit between 1 and 100
    $offset = max(0, $offset);

    if ($encounter_id) {
        // Get specific encounter
        $sql = "SELECT fge.*, 
                       opc.pc_catname as category_name,
                       u.username as provider_name
                FROM form_groups_encounter fge
                LEFT JOIN openemr_postcalendar_categories opc ON fge.pc_catid = opc.pc_catid
                LEFT JOIN users u ON fge.provider_id = u.id
                WHERE fge.id = ?";
        $params = [$encounter_id];
        
        if ($group_id) {
            $sql .= " AND fge.group_id = ?";
            $params[] = $group_id;
        }
        
        $result = sqlQuery($sql, $params);
        
        if (!$result) {
            http_response_code(404);
            echo json_encode(['error' => 'Group encounter not found']);
            exit;
        }

        // Check sensitivity permissions
        if ($result['sensitivity'] && !AclMain::aclCheckCore('sensitivities', $result['sensitivity'])) {
            http_response_code(403);
            echo json_encode(['error' => 'You are not authorized to access this encounter']);
            exit;
        }

        // Process counselors
        $counselors_list = [];
        if ($result['counselors']) {
            $counselor_ids = explode(', ', $result['counselors']);
            foreach ($counselor_ids as $counselor_id) {
                $counselor_name = getUserNameById(trim($counselor_id));
                if ($counselor_name) {
                    $counselors_list[] = [
                        'id' => trim($counselor_id),
                        'name' => $counselor_name
                    ];
                }
            }
        }

        http_response_code(200);
        echo json_encode([
            'success' => true,
            'data' => [
                'id' => $result['id'],
                'encounter' => $result['encounter'],
                'group_id' => $result['group_id'],
                'date' => $result['date'],
                'onset_date' => $result['onset_date'],
                'reason' => $result['reason'],
                'facility' => $result['facility'],
                'facility_id' => $result['facility_id'],
                'billing_facility' => $result['billing_facility'],
                'sensitivity' => $result['sensitivity'],
                'referral_source' => $result['referral_source'],
                'pos_code' => $result['pos_code'],
                'provider_id' => $result['provider_id'],
                'provider_name' => $result['provider_name'],
                'counselors' => $counselors_list,
                'pc_catid' => $result['pc_catid'],
                'category_name' => $result['category_name']
            ]
        ]);

    } else {
        // Get list of encounters
        $sql = "SELECT fge.*, 
                       opc.pc_catname as category_name,
                       u.username as provider_name
                FROM form_groups_encounter fge
                LEFT JOIN openemr_postcalendar_categories opc ON fge.pc_catid = opc.pc_catid
                LEFT JOIN users u ON fge.provider_id = u.id
                WHERE 1=1";
        $params = [];

        if ($group_id) {
            $sql .= " AND fge.group_id = ?";
            $params[] = $group_id;
        }

        if ($date_from) {
            $sql .= " AND fge.date >= ?";
            $params[] = DateToYYYYMMDD($date_from);
        }

        if ($date_to) {
            $sql .= " AND fge.date <= ?";
            $params[] = DateToYYYYMMDD($date_to);
        }

        // Get total count for pagination
        $count_sql = str_replace("SELECT fge.*, opc.pc_catname as category_name, u.username as provider_name", "SELECT COUNT(*)", $sql);
        $count_result = sqlQuery($count_sql, $params);
        $total_count = $count_result['COUNT(*)'];

        // Add ordering and pagination
        $sql .= " ORDER BY fge.date DESC, fge.id DESC LIMIT ? OFFSET ?";
        $params[] = $limit;
        $params[] = $offset;

        $result = sqlStatement($sql, $params);
        $encounters = [];

        while ($row = sqlFetchArray($result)) {
            // Check sensitivity permissions
            if ($row['sensitivity'] && !AclMain::aclCheckCore('sensitivities', $row['sensitivity'])) {
                // Skip encounters user can't access
                continue;
            }

            // Process counselors
            $counselors_list = [];
            if ($row['counselors']) {
                $counselor_ids = explode(', ', $row['counselors']);
                foreach ($counselor_ids as $counselor_id) {
                    $counselor_name = getUserNameById(trim($counselor_id));
                    if ($counselor_name) {
                        $counselors_list[] = [
                            'id' => trim($counselor_id),
                            'name' => $counselor_name
                        ];
                    }
                }
            }

            $encounters[] = [
                'id' => $row['id'],
                'encounter' => $row['encounter'],
                'group_id' => $row['group_id'],
                'date' => $row['date'],
                'onset_date' => $row['onset_date'],
                'reason' => $row['reason'],
                'facility' => $row['facility'],
                'facility_id' => $row['facility_id'],
                'billing_facility' => $row['billing_facility'],
                'sensitivity' => $row['sensitivity'],
                'referral_source' => $row['referral_source'],
                'pos_code' => $row['pos_code'],
                'provider_id' => $row['provider_id'],
                'provider_name' => $row['provider_name'],
                'counselors' => $counselors_list,
                'pc_catid' => $row['pc_catid'],
                'category_name' => $row['category_name']
            ];
        }

        http_response_code(200);
        echo json_encode([
            'success' => true,
            'data' => $encounters,
            'pagination' => [
                'total' => $total_count,
                'limit' => $limit,
                'offset' => $offset,
                'has_more' => ($offset + $limit) < $total_count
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