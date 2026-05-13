// Patient Encounter API Integration for add_edit_event.php
// This replaces the iFrame functionality with REST API calls

// Global variables
var currentEncounterId = null; // Track if encounter exists for this event
var blockAppointmentChangeEvent = true;

// Check if encounter exists for this event
async function checkExistingEncounter(eid) {
    if (!eid) return false;
    
    try {
        const response = await fetch(`/bsemr/interface/forms/patientEncounterAPI/get.php?eid=${eid}`, {
            method: 'GET',
            credentials: 'include'
        });
        
        if (response.ok) {
            const data = await response.json();
            if (data.success) {
                currentEncounterId = data.data.id;
                return true;
            }
        }
    } catch (error) {
        console.error('Error checking existing encounter:', error);
    }
    return false;
}

// Function to show encounter modal
function showEncounterModal(isUpdate = false) {
    // Remove any existing modal
    const existingModal = document.getElementById('encounterModal');
    if (existingModal) existingModal.remove();

    // Get form data
    const category = document.getElementById('form_category').value;
    const provider = document.querySelector('select[name="form_provider"]').value;
    const eventDate = document.getElementById('form_date').value;
    const patientId = document.querySelector('input[name="form_pid"]').value;
    const eid = document.querySelector('input[name="eid"]')?.value || null;

    // Create modal
    const modal = document.createElement('div');
    modal.id = 'encounterModal';
    modal.style.position = 'fixed';
    modal.style.top = '0';
    modal.style.left = '0';
    modal.style.width = '100vw';
    modal.style.height = '100vh';
    modal.style.background = 'rgba(0,0,0,0.5)';
    modal.style.display = 'flex';
    modal.style.alignItems = 'center';
    modal.style.justifyContent = 'center';
    modal.style.zIndex = '9999';

    const content = document.createElement('div');
    content.style.background = '#fff';
    content.style.padding = '24px';
    content.style.borderRadius = '8px';
    content.style.maxWidth = '600px';
    content.style.maxHeight = '80vh';
    content.style.overflow = 'auto';
    content.style.width = '100%';

    const title = isUpdate ? 'Update Patient Encounter' : 'Add Patient Encounter';
    content.innerHTML = `
        <h3>${title}</h3>
        <form id="encounterForm">
            <div class="form-group">
                <label for="encounterReason">Reason for Visit:</label>
                <textarea name="reason" id="encounterReason" class="form-control" cols="80" rows="4" required></textarea>
            </div>
            <div class="form-group mt-3">
                <button type="submit" class="btn btn-primary">${isUpdate ? 'Update' : 'Save'} Encounter</button>
                <button type="button" class="btn btn-secondary ml-2" onclick="closeEncounterModal()">Cancel</button>
            </div>
        </form>
    `;

    // Add event listener for form submission
    const form = content.querySelector('#encounterForm');
    form.addEventListener('submit', async function(e) {
        e.preventDefault();
        
        const reason = document.getElementById('encounterReason').value;
        
        try {
            const apiData = {
                pid: patientId,
                date: eventDate,
                reason: reason,
                pc_catid: category,
                provider_id: provider,
                create_patient_tracker: true,
                eid: eid
            };

            const method = isUpdate ? 'PUT' : 'POST';
            const url = '/bsemr/interface/forms/patientEncounterAPI/new.php';
            
            if (isUpdate) {
                apiData.id = currentEncounterId;
            }

            const response = await fetch(url, {
                method: method,
                headers: {
                    'Content-Type': 'application/json'
                },
                credentials: 'include',
                body: JSON.stringify(apiData)
            });

            const data = await response.json();
            
            if (response.ok && data.success) {
                alert(isUpdate ? 'Encounter updated successfully!' : 'Encounter created successfully!');
                currentEncounterId = data.id;
                closeEncounterModal();
            } else {
                alert('Error: ' + (data.error || 'Unknown error occurred'));
            }
        } catch (error) {
            console.error('Error saving encounter:', error);
            alert('Error saving encounter: ' + error.message);
        }
    });

    modal.appendChild(content);
    document.body.appendChild(modal);
}

function closeEncounterModal() {
    const modal = document.getElementById('encounterModal');
    if (modal) modal.remove();
}

// Modified appointment status change handler
function handleAppointmentStatusChange() {
    const apptStatusDropdown = document.querySelector('select[name="form_apptstatus"]');
    
    if (apptStatusDropdown) {
        // Add change event listener
        apptStatusDropdown.addEventListener('change', function () {
            if (blockAppointmentChangeEvent) {
                blockAppointmentChangeEvent = false;
                return;
            }
            
            // Check if "Arrived" is selected
            try {
                if (this.value === 'Arrived') {
                    // Check if this is a patient event (not group event)
                    const groupId = document.querySelector('input[name="form_gid"]')?.value;
                    if (!groupId || groupId === '0') {
                        // This is a patient event - show encounter modal
                        showEncounterModal(currentEncounterId !== null);
                    } else {
                        // This is a group event - use existing iframe logic
                        // (Keep existing group encounter logic here)
                    }
                } else {
                    // Hide modal if not "Arrived"
                    closeEncounterModal();
                }
            } catch (error) {
                console.error('Error handling appointment status change:', error);
            }
        });

        // Trigger the change event in case "Arrived" is already selected on page load
        apptStatusDropdown.dispatchEvent(new Event('change'));
    }
}

// Initialize the functionality
document.addEventListener('DOMContentLoaded', function () {
    // Check for existing encounter if we have an event ID
    const eid = document.querySelector('input[name="eid"]')?.value;
    if (eid) {
        checkExistingEncounter(eid);
    }
    
    // Set up appointment status change handler
    handleAppointmentStatusChange();
}); 