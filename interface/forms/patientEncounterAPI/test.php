<?php
require_once(__DIR__ . "/../../globals.php");
use OpenEMR\Common\Acl\AclMain;

if (!$userauthorized) {
    echo "Authentication required. Please log in to OpenEMR first.";
    exit;
}
if (!AclMain::aclCheckCore("patients", "demo", false, 'write')) {
    echo "Insufficient permissions to test patient encounter API.";
    exit;
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Patient Encounter API Test</title>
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
    <h1>Patient Encounter API Test Interface</h1>
    <div class="test-section">
        <h3>1. Create Patient Encounter</h3>
        <label>Patient ID (pid):</label>
        <input type="number" id="create-pid" value="1" />
        <label>Date:</label>
        <input type="date" id="create-date" value="<?php echo date('Y-m-d'); ?>" />
        <label>Reason:</label>
        <textarea id="create-reason" rows="3">Test patient encounter</textarea>
        <button onclick="createEncounter()">Create Encounter</button>
        <div id="create-response" class="response"></div>
    </div>
    <div class="test-section">
        <h3>2. Update Patient Encounter</h3>
        <label>Encounter Form ID:</label>
        <input type="number" id="update-id" />
        <label>Patient ID (pid):</label>
        <input type="number" id="update-pid" value="1" />
        <label>Date:</label>
        <input type="date" id="update-date" value="<?php echo date('Y-m-d'); ?>" />
        <label>Reason:</label>
        <textarea id="update-reason" rows="3">Updated patient encounter</textarea>
        <button onclick="updateEncounter()">Update Encounter</button>
        <div id="update-response" class="response"></div>
    </div>
    <div class="test-section">
        <h3>3. Get Patient Encounter</h3>
        <label>Encounter Form ID:</label>
        <input type="number" id="get-id" />
        <button onclick="getEncounterById()">Get by ID</button>
        <br><br>
        <label>Event ID (eid):</label>
        <input type="number" id="get-eid" />
        <button onclick="getEncounterByEid()">Get by Event ID</button>
        <br><br>
        <label>Encounter ID:</label>
        <input type="number" id="get-encounter" />
        <button onclick="getEncounterByEncounter()">Get by Encounter ID</button>
        <div id="get-response" class="response"></div>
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
        async function createEncounter() {
            const data = {
                pid: parseInt(document.getElementById('create-pid').value),
                date: document.getElementById('create-date').value,
                reason: document.getElementById('create-reason').value
            };
            const result = await makeRequest('new.php', { method: 'POST', body: JSON.stringify(data) });
            displayResponse('create-response', result);
        }
        async function updateEncounter() {
            const id = document.getElementById('update-id').value;
            const pid = document.getElementById('update-pid').value;
            const date = document.getElementById('update-date').value;
            const reason = document.getElementById('update-reason').value;
            
            const response = await makeRequest('/bsemr/interface/forms/patientEncounterAPI/new.php', {
                method: 'PUT',
                body: JSON.stringify({ id, pid, date, reason })
            });
            
            document.getElementById('update-response').innerHTML = `<pre>${JSON.stringify(response, null, 2)}</pre>`;
        }
        async function getEncounterById() {
            const id = document.getElementById('get-id').value;
            const response = await makeRequest(`/bsemr/interface/forms/patientEncounterAPI/get.php?id=${id}`);
            document.getElementById('get-response').innerHTML = `<pre>${JSON.stringify(response, null, 2)}</pre>`;
        }
        async function getEncounterByEid() {
            const eid = document.getElementById('get-eid').value;
            const response = await makeRequest(`/bsemr/interface/forms/patientEncounterAPI/get.php?eid=${eid}`);
            document.getElementById('get-response').innerHTML = `<pre>${JSON.stringify(response, null, 2)}</pre>`;
        }
        async function getEncounterByEncounter() {
            const encounter = document.getElementById('get-encounter').value;
            const response = await makeRequest(`/bsemr/interface/forms/patientEncounterAPI/get.php?encounter=${encounter}`);
            document.getElementById('get-response').innerHTML = `<pre>${JSON.stringify(response, null, 2)}</pre>`;
        }
    </script>
</body>
</html> 