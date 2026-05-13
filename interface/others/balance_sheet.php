<?php
require("../globals.php");

// Enable error reporting for debugging
error_reporting(E_ALL & ~E_DEPRECATED);
ini_set('display_errors', 1);

// Fetch existing entries
if ($pid == 0) {
    // Show all patients' transactions when no specific patient is selected
    $sql = sqlStatement(
        "SELECT pbs.*, pd.fname, pd.lname 
         FROM patient_balance_sheet pbs 
         LEFT JOIN patient_data pd ON pbs.pid = pd.pid 
         ORDER BY pbs.id DESC",
        []
    );
    $showAllPatients = true;
} else {
    // Show only selected patient's transactions
    $sql = sqlStatement(
        "SELECT pbs.*, pd.fname, pd.lname 
         FROM patient_balance_sheet pbs 
         LEFT JOIN patient_data pd ON pbs.pid = pd.pid 
         WHERE pbs.pid = ? 
         ORDER BY pbs.id DESC",
        [$pid]
    );
    $showAllPatients = false;
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>Patient Balance Sheet</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            max-width: <?php echo $showAllPatients ? '1200px' : '800px'; ?>;
            margin: 0 auto;
            padding: 20px;
        }

        h1 {
            margin-bottom: 10px;
        }

        .form-group {
            margin-bottom: 15px;
        }

        label {
            font-weight: bold;
            display: block;
            margin-bottom: 5px;
        }

        input[type="text"],
        select,
        textarea {
            width: 100%;
            padding: 8px;
            box-sizing: border-box;
        }

        input[type="submit"] {
            background-color: #007bff;
            color: white;
            padding: 10px 20px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 30px;
        }

        table,
        th,
        td {
            border: 1px solid #ccc;
        }

        th,
        td {
            padding: 10px;
            text-align: left;
        }

        .flex {
            display: flex;
            justify-content: space-between;
            margin: 20px 0;
        }

        .btn {
            background-color: #007bff;
            color: white;
            padding: 10px 15px;
            text-decoration: none;
            border-radius: 5px;
        }

        .balance {
            font-weight: bold;
        }
    </style>
</head>

<body>
    <h1>Balance Sheet</h1>

    <p>Manage patient balance sheet entries here.</p>
    <?php if (!$showAllPatients): ?>
    <div class="flex justify-between m">
        <div>
            Current Balance: <strong>
                <?php
                $query = sqlStatement(
                    "SELECT balance from patient_balance_sheet where pid = ? order by id desc limit 1",
                    [$pid]
                );
                $result = sqlFetchArray($query);
                echo isset($result['balance']) ? $result['balance'] : '0.00';
                ?>
            </strong>
        </div>
    </div>
    <?php else: ?>
    <div class="flex justify-between m">
        <div>
            <em>Showing balance sheet transactions for all patients</em>
        </div>
    </div>
    <?php endif; ?>

    <!-- Add/Edit Form (only shown for specific patient) -->
    <?php if (!$showAllPatients): ?>
    <form id="entryForm">
        <div class="form-group">
            <label for="type">Type:</label>
            <select id="type" name="type" required>
                <option value="CREDIT">CREDIT</option>
                <option value="DEBIT">DEBIT</option>
            </select>
        </div>

        <div class="form-group">
            <label for="amount">Amount:</label>
            <input type="text" id="amount" name="amount" required />
        </div>

        <div class="form-group">
            <label for="description">Description:</label>
            <textarea id="description" name="description" required></textarea>
        </div>

        <input type="submit" value="Add Entry" />
    </form>
    <?php endif; ?>

    <!-- Existing Entries List -->
    <table>
        <thead>
            <tr>
                <th>ID</th>
                <?php if ($showAllPatients): ?>
                <th>Patient Name</th>
                <?php endif; ?>
                <th>Description</th>
                <th>Type</th>
                <th>Amount</th>
                <th>Balance</th>
                <th>Date of Entry</th>
                <th>User Name</th>
            </tr>
        </thead>
        <tbody>
            <?php while ($row = sqlFetchArray($sql)): ?>
                <tr>
                    <td><?= $row['id'] ?></td>
                    <?php if ($showAllPatients): ?>
                    <td><?= htmlspecialchars(($row['fname'] ?? '') . ' ' . ($row['lname'] ?? '')) ?></td>
                    <?php endif; ?>
                    <td><?= htmlspecialchars($row['description']) ?></td>
                    <td><?= $row['type'] ?></td>
                    <td><?= $row['amount'] ?></td>
                    <td><?= $row['balance'] ?></td>
                    <td><?= $row['date_of_entry'] ?></td>
                    <td><?= htmlspecialchars($row['user_name']) ?></td>
                </tr>
            <?php endwhile; ?>
        </tbody>
    </table>
    <script>
        var currentUserName = "<?= htmlspecialchars($_SESSION['authUser'] ?? 'unknown') ?>";
    </script>
    <script>document.getElementById('entryForm').addEventListener('submit', function (e) {
            e.preventDefault();

            const data = {
                type: document.getElementById('type').value,
                amount: document.getElementById('amount').value,
                description: document.getElementById('description').value,
                user_name: currentUserName // Add this line
            };

            fetch('services/balancesheet.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(data)
            })
                .then(res => res.json())
                .then(res => {
                    alert(res.message);
                    if (res.status === 'success') {
                        location.reload();
                    }
                })
                .catch(err => {
                    console.error('Error:', err);
                });
        });
    </script>
</body>

</html>