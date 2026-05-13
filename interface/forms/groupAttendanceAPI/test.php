<?php
require_once(__DIR__ . "/../../globals.php");
use OpenEMR\Common\Acl\AclMain;

if (!$userauthorized) {
    echo "Authentication required. Please log in to OpenEMR first.";
    exit;
}
if (!AclMain::aclCheckCore("groups", "gadd", false, 'write')) {
    echo "Insufficient permissions to test group attendance API.";
    exit;
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Group Attendance API Test</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; }
        .test-section { margin: 20px 0; padding: 15px; border: 1px solid #ccc; border-radius: 5px; }
        .test-section h3 { margin-top: 0; }
        button { padding: 10px 15px; margin: 5px; background: #007cba; color: white; border: none; border-radius: 3px; cursor: pointer; }
        button:hover { background: #005a87; }
        .response { margin-top: 10px; padding: 10px; background: #f5f5f5; border-radius: 3px; white-space: pre-wrap; }
        input, textarea { width: 100%; padding: 5px; margin: 5px 0; }
        label { display: block; margin-top: 10px; font-weight: bold; }
    </style>
</head>
<body>
    <h1>Group Attendance API Test Interface</h1>
    <div class="test-section">
        <h3>1. Create Group Attendance</h3>
        <label>Group ID:</label>
        <input type="number" id="create-group-id" value="1" />
        <label>Encounter ID:</label>
        <input type="number" id="create-encounter-id" value="1" />
        <label>Participant Data (JSON):</label>
        <textarea id="create-participant-data" rows="3">{"1":{"status":"present","comment":"On time"}}</textarea>
        <button onclick="createAttendance()">Create Attendance</button>
        <div id="create-response" class="response"></div>
    </div>
    <div class="test-section">
        <h3>2. Update Group Attendance</h3>
        <label>Attendance Form ID:</label>
        <input type="number" id="update-id" />
        <label>Group ID:</label>
        <input type="number" id="update-group-id" value="1" />
        <label>Encounter ID:</label>
        <input type="number" id="update-encounter-id" value="1" />
        <label>Participant Data (JSON):</label>
        <textarea id="update-participant-data" rows="3">{"1":{"status":"present","comment":"Updated"}}</textarea>
        <button onclick="updateAttendance()">Update Attendance</button>
        <div id="update-response" class="response"></div>
    </div>
    <script>
        async function makeRequest(url, options = {}) {
            try {
                const response = await fetch(url, {
                    headers: {
                        'Content-Type': 'application/json',
                        ...options.headers
                    },
                    ...options
                });
                const data = await response.json();
                return { status: response.status, data: data };
            } catch (error) {
                return { status: 0, data: { error: 'Network error: ' + error.message } };
            }
        }
        function displayResponse(elementId, result) {
            const element = document.getElementById(elementId);
            element.textContent = `Status: ${result.status}\n\n${JSON.stringify(result.data, null, 2)}`;
        }
        async function createAttendance() {
            let participantData;
            try { participantData = JSON.parse(document.getElementById('create-participant-data').value); } catch (e) { alert('Invalid JSON'); return; }
            const data = {
                group_id: parseInt(document.getElementById('create-group-id').value),
                encounter_id: parseInt(document.getElementById('create-encounter-id').value),
                participantData: participantData
            };
            const result = await makeRequest('new.php', { method: 'POST', body: JSON.stringify(data) });
            displayResponse('create-response', result);
        }
        async function updateAttendance() {
            let participantData;
            try { participantData = JSON.parse(document.getElementById('update-participant-data').value); } catch (e) { alert('Invalid JSON'); return; }
            const data = {
                id: parseInt(document.getElementById('update-id').value),
                group_id: parseInt(document.getElementById('update-group-id').value),
                encounter_id: parseInt(document.getElementById('update-encounter-id').value),
                participantData: participantData
            };
            const result = await makeRequest('new.php', { method: 'PUT', body: JSON.stringify(data) });
            displayResponse('update-response', result);
        }
    </script>
</body>
</html> 