<?php
require_once("../globals.php");

// Get filters from GET parameters
$status = isset($_GET['status']) ? $_GET['status'] : '';
$from = isset($_GET['from']) ? $_GET['from'] : '';
$to = isset($_GET['to']) ? $_GET['to'] : '';
$sessionId = isset($_GET['sessionId']) ? $_GET['sessionId'] : '';

if (isset($_GET['pid'])) {
    $pid = intval($_GET['pid']);
} elseif (isset($pid) && $pid) {
    // Use global $pid if set (from OpenEMR context)
    $pid = intval($pid);
} else {
    $pid = 0;
}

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
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Stripe Payment Records</title>
    <style>
        body { font-family: Arial, sans-serif; max-width: 900px; margin: 0 auto; padding: 20px; }
        h1 { margin-bottom: 10px; }
        .form-group { margin-bottom: 15px; }
        label { font-weight: bold; display: block; margin-bottom: 5px; }
        input[type="text"], select, input[type="date"] { width: 100%; padding: 8px; box-sizing: border-box; }
        input[type="submit"] { background-color: #007bff; color: white; padding: 10px 20px; border: none; border-radius: 5px; cursor: pointer; }
        table { width: 100%; border-collapse: collapse; margin-top: 30px; }
        table, th, td { border: 1px solid #ccc; }
        th, td { padding: 10px; text-align: left; }
        .flex { display: flex; gap: 20px; }
        .btn { background-color: #007bff; color: white; padding: 10px 15px; text-decoration: none; border-radius: 5px; }
        .filter-bar { margin-bottom: 20px; }
    </style>
</head>
<body>
    <h1>Stripe Payment Records</h1>
    <div class="filter-bar">
        <form id="filterForm" class="flex" method="get" action="">
            <div class="form-group">
                <label for="status">Status:</label>
                <select id="status" name="status">
                    <option value=""<?= $status === '' ? ' selected' : '' ?>>All</option>
                    <option value="PENDING"<?= $status === 'PENDING' ? ' selected' : '' ?>>PENDING</option>
                    <option value="COMPLETED"<?= $status === 'COMPLETED' ? ' selected' : '' ?>>COMPLETED</option>
                    <option value="FAILED"<?= $status === 'FAILED' ? ' selected' : '' ?>>FAILED</option>
                </select>
            </div>
            <div class="form-group">
                <label for="from">From Date:</label>
                <input type="date" id="from" name="from" value="<?= htmlspecialchars($from) ?>" />
            </div>
            <div class="form-group">
                <label for="to">To Date:</label>
                <input type="date" id="to" name="to" value="<?= htmlspecialchars($to) ?>" />
            </div>
            <div class="form-group">
                <label for="sessionId">Session ID:</label>
                <input type="text" id="sessionId" name="sessionId" placeholder="Session ID" value="<?= htmlspecialchars($sessionId) ?>" />
            </div>
            <?php if ($pid): ?>
                <input type="hidden" name="pid" value="<?= htmlspecialchars($pid) ?>">
            <?php endif; ?>
            <div class="form-group" style="align-self: flex-end; display: flex; gap: 8px;">
                <input type="submit" value="Filter" />
                <a href="?" class="btn">Clear Filters</a>
            </div>
        </form>
    </div>
    <table id="resultsTable">
        <thead>
            <tr>
                <th>ID</th>
                <th>PID</th>
                <th>Total Amount</th>
                <th>Status</th>
                <th>Payment Date</th>
                <th>Session IDs</th>
            </tr>
        </thead>
        <tbody>
            <?php if (count($rows) > 0): ?>
                <?php foreach ($rows as $row): ?>
                    <tr>
                        <td><?= htmlspecialchars($row['id']) ?></td>
                        <td><?= htmlspecialchars($row['pid']) ?></td>
                        <td><?= htmlspecialchars($row['totalAmount']) ?></td>
                        <td><?= htmlspecialchars($row['status']) ?></td>
                        <td><?= htmlspecialchars($row['paymentDate']) ?></td>
                        <td><?= is_array($row['session_ids']) ? htmlspecialchars(implode(', ', $row['session_ids'])) : '' ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr><td colspan="6">No records found.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</body>
</html> 