    <?php
require_once("../globals.php");
header('Content-Type: application/json');

// Only allow POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method Not Allowed']);
    exit;
}

// Get filters from JSON body
$input = json_decode(file_get_contents('php://input'), true);
$status = isset($input['status']) ? $input['status'] : null;
$from = isset($input['from']) ? $input['from'] : null;
$to = isset($input['to']) ? $input['to'] : null;
$sessionId = isset($input['sessionId']) ? $input['sessionId'] : null;
$pid = isset($input['pid']) ? intval($input['pid']) : 0;

// Build SQL
$where = [];
$params = [];
if ($pid) {
    $where[] = 'pid = ?';
    $params[] = $pid;
}
if ($status) {
    $where[] = 'status = ?';
    $params[] = $status;
}
if ($from) {
    $where[] = 'paymentDate >= ?';
    $params[] = $from;
}
if ($to) {
    $where[] = 'paymentDate <= ?';
    $params[] = $to;
}
if ($sessionId) {
    $where[] = "JSON_CONTAINS(session_ids, '" . $sessionId . "')";
}

$sql = 'SELECT * FROM payment_model';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY paymentDate DESC';

$res = sqlStatement($sql, $params);
$rows = [];
while ($row = sqlFetchArray($res)) {
    $row['session_ids'] = json_decode($row['session_ids'], true);
    $rows[] = $row;
}
echo json_encode(['data' => $rows]); 