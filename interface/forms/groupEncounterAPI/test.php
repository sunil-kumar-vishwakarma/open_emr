<?php

/**
 * Group Encounter API Test File
 *
 * This file provides a simple interface to test the Group Encounter REST API.
 * It should be used for development and testing purposes only.
 *
 * @package   OpenEMR
 * @link      http://www.open-emr.org
 * @author    AI Assistant
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

require_once(__DIR__ . "/../../globals.php");
use OpenEMR\Common\Acl\AclMain;

// Check authentication
if (!$userauthorized) {
    echo "Authentication required. Please log in to OpenEMR first.";
    exit;
}

// Check group permissions
if (!AclMain::aclCheckCore("groups", "glog", false, 'write')) {
    echo "Insufficient permissions to test group encounter API.";
    exit;
}

?>
<!DOCTYPE html>
<html>
<head>
    <title>Group Encounter API Test</title>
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
    <h1>Group Encounter API Test Interface</h1>
    
    <div class="test-section">
        <h3>1. Create Group Encounter</h3>
        <label>Group ID:</label>
        <input type="number" id="create-group-id" value="1" />
        
        <label>Date:</label>
        <input type="date" id="create-date" value="<?php echo date('Y-m-d'); ?>" />
        
        <label>Reason:</label>
        <textarea id="create-reason" rows="3">Test group therapy session</textarea>
        
        <label>Onset Date (optional):</label>
        <input type="date" id="create-onset-date" />
        
        <label>Facility ID (optional):</label>
        <input type="number" id="create-facility-id" />
        
        <label>Counselors (comma-separated IDs, optional):</label>
        <input type="text" id="create-counselors" placeholder="1,2,3" />
        
        <button onclick="createEncounter()">Create Encounter</button>
        <div id="create-response" class="response"></div>
    </div>

    <div class="test-section">
        <h3>2. Get Group Encounters</h3>
        <label>Group ID:</label>
        <input type="number" id="get-group-id" value="1" />
        
        <label>Limit:</label>
        <input type="number" id="get-limit" value="10" min="1" max="100" />
        
        <label>Offset:</label>
        <input type="number" id="get-offset" value="0" min="0" />
        
        <button onclick="getEncounters()">Get Encounters</button>
        <div id="get-response" class="response"></div>
    </div>

    <div class="test-section">
        <h3>3. Get Specific Encounter</h3>
        <label>Encounter ID:</label>
        <input type="number" id="get-specific-id" />
        
        <button onclick="getSpecificEncounter()">Get Encounter</button>
        <div id="get-specific-response" class="response"></div>
    </div>

    <div class="test-section">
        <h3>4. Update Group Encounter</h3>
        <label>Encounter ID:</label>
        <input type="number" id="update-id" />
        
        <label>Group ID:</label>
        <input type="number" id="update-group-id" value="1" />
        
        <label>Date:</label>
        <input type="date" id="update-date" value="<?php echo date('Y-m-d'); ?>" />
        
        <label>Reason:</label>
        <textarea id="update-reason" rows="3">Updated test group therapy session</textarea>
        
        <button onclick="updateEncounter()">Update Encounter</button>
        <div id="update-response" class="response"></div>
    </div>

    <div class="test-section">
        <h3>5. Delete Group Encounter</h3>
        <label>Encounter ID:</label>
        <input type="number" id="delete-id" />
        
        <button onclick="deleteEncounter()" style="background: #dc3545;">Delete Encounter</button>
        <div id="delete-response" class="response"></div>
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
                return {
                    status: response.status,
                    data: data
                };
            } catch (error) {
                return {
                    status: 0,
                    data: { error: 'Network error: ' + error.message }
                };
            }
        }

        function displayResponse(elementId, result) {
            const element = document.getElementById(elementId);
            element.textContent = `Status: ${result.status}\n\n${JSON.stringify(result.data, null, 2)}`;
        }

        async function createEncounter() {
            const data = {
                group_id: parseInt(document.getElementById('create-group-id').value),
                date: document.getElementById('create-date').value,
                reason: document.getElementById('create-reason').value
            };

            const onsetDate = document.getElementById('create-onset-date').value;
            if (onsetDate) data.onset_date = onsetDate;

            const facilityId = document.getElementById('create-facility-id').value;
            if (facilityId) data.facility_id = parseInt(facilityId);

            const counselors = document.getElementById('create-counselors').value;
            if (counselors) data.counselors = counselors.split(',').map(id => parseInt(id.trim()));

            const result = await makeRequest('new.php', {
                method: 'POST',
                body: JSON.stringify(data)
            });

            displayResponse('create-response', result);
        }

        async function getEncounters() {
            const groupId = document.getElementById('get-group-id').value;
            const limit = document.getElementById('get-limit').value;
            const offset = document.getElementById('get-offset').value;

            const url = `get.php?group_id=${groupId}&limit=${limit}&offset=${offset}`;
            const result = await makeRequest(url, { method: 'GET' });

            displayResponse('get-response', result);
        }

        async function getSpecificEncounter() {
            const id = document.getElementById('get-specific-id').value;
            if (!id) {
                alert('Please enter an encounter ID');
                return;
            }

            const url = `get.php?id=${id}`;
            const result = await makeRequest(url, { method: 'GET' });

            displayResponse('get-specific-response', result);
        }

        async function updateEncounter() {
            const id = document.getElementById('update-id').value;
            if (!id) {
                alert('Please enter an encounter ID');
                return;
            }

            const data = {
                id: parseInt(id),
                group_id: parseInt(document.getElementById('update-group-id').value),
                date: document.getElementById('update-date').value,
                reason: document.getElementById('update-reason').value
            };

            const result = await makeRequest('new.php', {
                method: 'PUT',
                body: JSON.stringify(data)
            });

            displayResponse('update-response', result);
        }

        async function deleteEncounter() {
            const id = document.getElementById('delete-id').value;
            if (!id) {
                alert('Please enter an encounter ID');
                return;
            }

            if (!confirm('Are you sure you want to delete this encounter? This action cannot be undone.')) {
                return;
            }

            const url = `delete.php?id=${id}`;
            const result = await makeRequest(url, { method: 'DELETE' });

            displayResponse('delete-response', result);
        }
    </script>
</body>
</html> 