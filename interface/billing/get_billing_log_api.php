<?php

/**
 * API endpoint to retrieve billing processing log
 * 
 * Returns the billing log file content as JSON
 * 
 * @package   OpenEMR
 * @author    Generated for API billing log retrieval
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

require_once(__DIR__ . "/../globals.php");

use OpenEMR\Common\Acl\AclMain;
use OpenEMR\Common\Crypto\CryptoGen;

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

// Check permissions
if (!AclMain::aclCheckCore('acct', 'eob', '', 'write') && !AclMain::aclCheckCore('acct', 'bill', '', 'write')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Insufficient permissions to view billing log']);
    exit;
}

$filename = $GLOBALS['OE_SITE_DIR'] . '/documents/edi/process_bills.log';

if (!file_exists($filename)) {
    echo json_encode([
        'success' => true,
        'log' => '',
        'message' => 'Billing log is empty'
    ]);
    exit;
}

try {
    $log_content = file_get_contents($filename);
    
    // Decrypt if encrypted
    $cryptoGen = new CryptoGen();
    if ($cryptoGen->cryptCheckStandard($log_content)) {
        $log_content = $cryptoGen->decryptStandard($log_content, null, 'database');
    }
    
    if (!empty($log_content)) {
        echo json_encode([
            'success' => true,
            'log' => $log_content,
            'message' => 'Billing log retrieved successfully'
        ]);
    } else {
        echo json_encode([
            'success' => true,
            'log' => '',
            'message' => 'Billing log is empty'
        ]);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
    exit;
}
