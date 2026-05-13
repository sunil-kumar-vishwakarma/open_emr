<?php
require_once("../../globals.php");
require_once("$srcdir/sql.inc");

global $pid;
$patient = sqlQuery("SELECT fname, lname, referral_source, referral_source_name, referral_agency, abs_program, referral_source_address, intake_referral_source FROM patient_data WHERE pid = ?", [$pid]);

$fname = htmlspecialchars($patient['fname'] ?? '');
$lname = htmlspecialchars($patient['lname'] ?? '');
$referral_source = htmlspecialchars($patient['referral_source'] ?? '');
$referral_source_name = htmlspecialchars($patient['referral_agency'] ?? '');
// Handle multiple programs separated by pipe (e.g., "AM|SBP")
$abs_program_raw = $patient['abs_program'] ?? '';
$abs_programs = array_filter(array_map('trim', explode('|', $abs_program_raw)));
$abs_program = !empty($abs_programs) ? htmlspecialchars($abs_programs[0]) : ''; // Use first program as default
$referral_source_address = htmlspecialchars($patient['referral_source_address'] ?? '');
$intake_referral_source = htmlspecialchars($patient['intake_referral_source'] ?? '');

// Get earliest diagnosis date as default admission date
$earliest_diagnosis_query = sqlQuery(
    "SELECT DATE(MIN(begdate)) as earliest_date FROM lists WHERE pid = ? AND type = 'medication' AND begdate IS NOT NULL",
    [$pid]
);
$default_admission_date = $earliest_diagnosis_query['earliest_date'] ?? '';
// Ensure date is in YYYY-MM-DD format for HTML date input
if (!empty($default_admission_date)) {
    $default_admission_date = date('Y-m-d', strtotime($default_admission_date));
}

// Function to calculate individual attendance
function calculate_individual_attendance_since_admission($pid, $start_date, $end_date) {
    $events_query = "
        SELECT 
            e.pc_eid,
            e.pc_eventDate,
            e.pc_apptstatus,
            et.encounter as linked_encounter
        FROM openemr_postcalendar_events e
        LEFT JOIN encounter_tracker et ON e.pc_eid = et.eid
        WHERE e.pc_pid = ?
        AND e.pc_eventDate >= ?
        AND e.pc_eventDate <= ?
    ";
    
    $unlinked_encounters_query = "
        SELECT 
            fe.encounter,
            DATE(fe.date) as encounter_date
        FROM form_encounter fe
        LEFT JOIN encounter_tracker et ON fe.encounter = et.encounter
        WHERE fe.pid = ?
        AND DATE(fe.date) >= ?
        AND DATE(fe.date) <= ?
        AND fe.external_id = ''
        AND et.eid IS NULL
    ";
    
    $attended_count = 0;
    
    $events_result = sqlStatement($events_query, [$pid, $start_date, $end_date]);
    while ($row = sqlFetchArray($events_result)) {
        if ($row['linked_encounter'] !== null) {
            $attended_count++;
        } else if (in_array($row['pc_apptstatus'], ['Arrived', 'excused'])) {
            $attended_count++;
        }
    }
    
    $encounters_result = sqlStatement($unlinked_encounters_query, [$pid, $start_date, $end_date]);
    while ($row = sqlFetchArray($encounters_result)) {
        $attended_count++;
    }
    
    return $attended_count;
}

// Function to calculate group attendance
function calculate_group_attendance_since_admission($pid, $start_date, $end_date) {
    $attended_query = "SELECT COUNT(*) as attended
                       FROM forms f
                       JOIN therapy_groups_participant_attendance tgpa ON f.form_id = tgpa.form_id
                       WHERE f.formdir = 'group_attendance'
                       AND DATE(f.date) >= ? 
                       AND DATE(f.date) <= ?
                       AND tgpa.pid = ?
                       AND tgpa.meeting_patient_status IN ('@', '~')";
    
    $attended_result = sqlQuery($attended_query, [$start_date, $end_date, $pid]);
    return $attended_result['attended'] ?? 0;
}

// Function to calculate total sessions since admission
function calculate_total_sessions_since_admission($pid, $admission_date) {
    $today = date('Y-m-d');
    $individual = calculate_individual_attendance_since_admission($pid, $admission_date, $today);
    $group = calculate_group_attendance_since_admission($pid, $admission_date, $today);
    return $individual + $group;
}

// Function to get recommended phase based on total sessions
function get_recommended_phase($program_code, $total_sessions) {
    $query = "SELECT phase, session_threshold 
              FROM program_templates 
              WHERE program_code = ? AND phase IS NOT NULL
              ORDER BY session_threshold DESC";
    $result = sqlStatement($query, [$program_code]);
    
    $recommended_phase = 0;
    while ($row = sqlFetchArray($result)) {
        if ($total_sessions >= $row['session_threshold']) {
            $recommended_phase = $row['phase'];
            break;
        }
    }
    return $recommended_phase;
}

// Calculate recommended phase based on attendance
$recommended_phase = null;
$total_sessions_count = 0;
if (!empty($default_admission_date) && !empty($abs_program)) {
    $total_sessions_count = calculate_total_sessions_since_admission($pid, $default_admission_date);
    $recommended_phase = get_recommended_phase($abs_program, $total_sessions_count);
}

// Fetch ABS Programs from the database
$program_options = [];
$prog_res = sqlStatement("SELECT option_id, title FROM list_options WHERE list_id = 'ABS_Programs' AND activity = 1 ORDER BY seq");
while ($row = sqlFetchArray($prog_res)) {
    $program_options[] = $row;
}

// Fetch Referral Sources from the database
$referral_source_options = [];
$referral_res = sqlStatement("SELECT option_id, title FROM list_options WHERE list_id = 'Intake_referral' AND activity = 1 ORDER BY seq");
while ($row = sqlFetchArray($referral_res)) {
    $referral_source_options[] = $row;
}

// Fetch phase data from database for all programs
$program_phases_data = [];
$phases_query = sqlStatement("SELECT program_code, phase FROM program_templates WHERE phase IS NOT NULL ORDER BY program_code, phase");
while ($row = sqlFetchArray($phases_query)) {
    $program_code = $row['program_code'];
    if (!isset($program_phases_data[$program_code])) {
        $program_phases_data[$program_code] = [];
    }
    
    $program_phases_data[$program_code][] = [
        'phase' => $row['phase'],
        'label' => 'Phase ' . $row['phase']
    ];
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Generate Patient Report</title>
    <style>
        body { font-family: Arial, sans-serif; background: #fff; color: #222; margin: 40px; }
        .report-form-container { max-width: 70%; margin: auto; padding: 40px; background: #fff; }
        .form-title { font-size: 1.5em; font-weight: bold; margin-bottom: 30px; }
        .radio-group { margin-bottom: 30px; }
        .radio-label { display: block; margin-bottom: 12px; font-size: 1.1em; cursor: pointer; }
        .btn { background: #005fa3; color: #fff; border: none; padding: 10px 24px; border-radius: 4px; cursor: pointer; font-size: 16px; }
        .btn:hover { background: #003f6b; }
        .config-placeholder { margin-top: 30px; color: #888; font-size: 0.95em; }
        .back-btn-bar { margin-bottom: 20px; text-align: left; }
        .dynamic-fields { margin-bottom: 30px; }
        .form-group { margin-bottom: 18px; }
        .form-group label { display: block; font-weight: 500; margin-bottom: 6px; }
        .form-group input, .form-group textarea, .form-group select { width: 100%; padding: 8px; font-size: 1em; border: 1px solid #ccc; border-radius: 3px; }
        .form-group input[type="date"] { max-width: 400px; }
        .form-group textarea { resize: vertical; }
        .schedule-type-group { margin-bottom: 15px; }
        .schedule-type-group label { display: inline-block; margin-right: 20px; cursor: pointer; }
        .schedule-days-container { margin-top: 15px; padding: 15px; background: #f9f9f9; border-radius: 4px; display: none; }
        .day-schedule-item { margin-bottom: 15px; padding: 12px; background: #fff; border: 1px solid #ddd; border-radius: 4px; }
        .day-checkbox { margin-right: 8px; }
        .day-label { font-weight: 500; margin-right: 15px; }
        .day-options { margin-left: 25px; margin-top: 8px; }
        .day-option-group { margin-bottom: 8px; }
        .day-option-group label { display: inline-block; margin-right: 15px; font-weight: normal; cursor: pointer; }
        .time-range-group { margin-left: 25px; margin-top: 8px; display: none; }
        .time-range-group input[type="time"] { width: auto; max-width: 150px; display: inline-block; margin: 0 10px; }
        .time-range-group label { display: inline-block; margin-right: 5px; font-weight: normal; }
    </style>
    <script>
        // Recommended phase based on attendance (calculated server-side)
        var recommendedPhase = <?= json_encode($recommended_phase) ?>;
        var totalSessionsCount = <?= json_encode($total_sessions_count) ?>;
        
        // Program phase data from database (array of objects with phase value and label)
        var programPhasesData = <?= json_encode($program_phases_data) ?>;
        function showFields(reportType) {
            document.getElementById('progress-fields').style.display = (reportType === 'progress') ? 'block' : 'none';
            document.getElementById('admission-placeholder').style.display = (reportType === 'admission') ? 'block' : 'none';
            document.getElementById('dismissal-placeholder').style.display = (reportType === 'dismissal') ? 'block' : 'none';
        }
        function goBack() { window.history.back(); }
        function updatePhaseDropdown() {
            var progSel = document.getElementById('abs_program');
            var phaseDiv = document.getElementById('phase-group');
            var phaseSel = document.getElementById('phase');
            var selected = progSel.value;
            
            // Check if program has phase data in database
            if (programPhasesData[selected] && programPhasesData[selected].length > 0) {
                // Show phase dropdown and populate from database
                phaseDiv.style.display = 'block';
                phaseSel.innerHTML = '';
                programPhasesData[selected].forEach(function(phaseData) {
                    var opt = document.createElement('option');
                    opt.value = phaseData.phase;  // Use actual phase value from database
                    opt.text = phaseData.label;   // Display "Phase X"
                    // Auto-select recommended phase if user hasn't manually changed it
                    if (phaseData.phase === recommendedPhase && !phaseSel.dataset.userChanged) {
                        opt.selected = true;
                    }
                    phaseSel.appendChild(opt);
                });
            } else {
                // No phases for this program
                phaseDiv.style.display = 'none';
                phaseSel.innerHTML = '';
            }
        }
        window.onload = function() {
            var checked = document.querySelector('input[name=report_type]:checked').value;
            showFields(checked);
            var radios = document.querySelectorAll('input[name=report_type]');
            radios.forEach(function(radio) {
                radio.addEventListener('change', function() {
                    showFields(this.value);
                });
            });
            // Phase logic
            var progSel = document.getElementById('abs_program');
            var phaseSel = document.getElementById('phase');
            if (progSel) {
                progSel.addEventListener('change', updatePhaseDropdown);
                updatePhaseDropdown(); // Initial
            }
            // Track manual phase changes to avoid overriding user selection
            if (phaseSel) {
                phaseSel.addEventListener('change', function() {
                    this.dataset.userChanged = 'true';
                });
            }
            // Program Schedule logic
            initProgramSchedule();
            // Referral source "other" logic
            initReferralSourceOther();
        };
        
        function initReferralSourceOther() {
            var referralSourceSelect = document.getElementById('referral_source');
            var referralSourceOtherGroup = document.getElementById('referral_source_other_group');
            var referralSourceOtherInput = document.getElementById('referral_source_other');
            
            if (referralSourceSelect && referralSourceOtherGroup) {
                // Check on load
                toggleReferralSourceOther();
                
                // Check on change
                referralSourceSelect.addEventListener('change', toggleReferralSourceOther);
                
                // Handle form submission
                var form = referralSourceSelect.closest('form');
                if (form) {
                    form.addEventListener('submit', function(e) {
                        var selectedOption = referralSourceSelect.options[referralSourceSelect.selectedIndex];
                        var optionText = selectedOption.text.toLowerCase();
                        var optionValue = selectedOption.value.toLowerCase();
                        
                        // Check if "other" is selected
                        if (optionText.includes('other') || optionValue.includes('other')) {
                            var customValue = referralSourceOtherInput.value.trim();
                            if (customValue) {
                                // Remove any existing hidden referral_source inputs
                                var existingHidden = form.querySelectorAll('input[type="hidden"][name="referral_source"]');
                                existingHidden.forEach(function(input) {
                                    if (input !== referralSourceSelect) {
                                        input.remove();
                                    }
                                });
                                // Create a hidden input with the custom value
                                var hiddenInput = document.createElement('input');
                                hiddenInput.type = 'hidden';
                                hiddenInput.name = 'referral_source';
                                hiddenInput.value = customValue;
                                form.appendChild(hiddenInput);
                                // Disable the select so it doesn't submit
                                referralSourceSelect.disabled = true;
                            } else {
                                // Prevent submission if "other" is selected but no value entered
                                e.preventDefault();
                                alert('Please enter a referral source value.');
                                referralSourceOtherInput.focus();
                                return false;
                            }
                        } else {
                            // Re-enable select if not "other" and remove any hidden inputs
                            referralSourceSelect.disabled = false;
                            var existingHidden = form.querySelectorAll('input[type="hidden"][name="referral_source"]');
                            existingHidden.forEach(function(input) {
                                input.remove();
                            });
                        }
                    });
                }
            }
        }
        
        function toggleReferralSourceOther() {
            var referralSourceSelect = document.getElementById('referral_source');
            var referralSourceOtherGroup = document.getElementById('referral_source_other_group');
            var referralSourceOtherInput = document.getElementById('referral_source_other');
            
            if (referralSourceSelect && referralSourceOtherGroup) {
                var selectedOption = referralSourceSelect.options[referralSourceSelect.selectedIndex];
                var optionText = selectedOption.text.toLowerCase();
                var optionValue = selectedOption.value.toLowerCase();
                
                // Check if "other" is selected (case-insensitive)
                if (optionText.includes('other') || optionValue.includes('other')) {
                    referralSourceOtherGroup.style.display = 'block';
                    if (referralSourceOtherInput) {
                        referralSourceOtherInput.required = true;
                    }
                    // Make select not required when "other" is selected
                    referralSourceSelect.required = false;
                } else {
                    referralSourceOtherGroup.style.display = 'none';
                    if (referralSourceOtherInput) {
                        referralSourceOtherInput.required = false;
                        referralSourceOtherInput.value = '';
                    }
                    // Make select required when not "other"
                    referralSourceSelect.required = true;
                }
            }
        }
        
        function initProgramSchedule() {
            var scheduleTypeAnytime = document.getElementById('schedule_type_anytime');
            var scheduleTypeCustom = document.getElementById('schedule_type_custom');
            var scheduleDaysContainer = document.getElementById('schedule-days-container');
            
            if (scheduleTypeAnytime && scheduleTypeCustom) {
                scheduleTypeAnytime.addEventListener('change', toggleScheduleOptions);
                scheduleTypeCustom.addEventListener('change', toggleScheduleOptions);
                toggleScheduleOptions(); // Initial state
            }
            
            // Handle day checkbox changes
            var dayCheckboxes = document.querySelectorAll('.day-checkbox');
            dayCheckboxes.forEach(function(checkbox) {
                checkbox.addEventListener('change', function() {
                    toggleDayOptions(this);
                });
            });
            
            // Handle day option changes (entire day vs time range)
            var dayOptionRadios = document.querySelectorAll('input[name^="day_option_"]');
            dayOptionRadios.forEach(function(radio) {
                radio.addEventListener('change', function() {
                    toggleTimeRange(this);
                });
            });
        }
        
        function toggleScheduleOptions() {
            var scheduleTypeAnytime = document.getElementById('schedule_type_anytime');
            var scheduleDaysContainer = document.getElementById('schedule-days-container');
            
            if (scheduleTypeAnytime && scheduleDaysContainer) {
                if (scheduleTypeAnytime.checked) {
                    scheduleDaysContainer.style.display = 'none';
                } else {
                    scheduleDaysContainer.style.display = 'block';
                }
            }
        }
        
        function toggleDayOptions(checkbox) {
            var dayItem = checkbox.closest('.day-schedule-item');
            var dayOptions = dayItem.querySelector('.day-options');
            
            if (checkbox.checked) {
                dayOptions.style.display = 'block';
            } else {
                dayOptions.style.display = 'none';
                // Reset day options when unchecked
                var entireDayRadio = dayItem.querySelector('input[value="entire_day"]');
                if (entireDayRadio) entireDayRadio.checked = true;
                var timeRangeGroup = dayItem.querySelector('.time-range-group');
                if (timeRangeGroup) timeRangeGroup.style.display = 'none';
                var timeInputs = dayItem.querySelectorAll('input[type="time"]');
                timeInputs.forEach(function(input) { input.value = ''; });
            }
        }
        
        function toggleTimeRange(radio) {
            var dayItem = radio.closest('.day-schedule-item');
            var timeRangeGroup = dayItem.querySelector('.time-range-group');
            
            if (timeRangeGroup) {
                if (radio.value === 'time_range') {
                    timeRangeGroup.style.display = 'block';
                } else {
                    timeRangeGroup.style.display = 'none';
                    var timeInputs = timeRangeGroup.querySelectorAll('input[type="time"]');
                    timeInputs.forEach(function(input) { input.value = ''; });
                }
            }
        }
    </script>
</head>
<body>
<div class="back-btn-bar">
    <button class="btn" onclick="goBack()">&larr; Back</button>
</div>
<div class="report-form-container">
    <div class="form-title">Generate Patient Report</div>
    <form method="post" action="generate_report.php">
        <div class="radio-group">
            <label class="radio-label"><input type="radio" name="report_type" value="progress" checked> Progress Report</label>
            <label class="radio-label"><input type="radio" name="report_type" value="admission"> Admission Report</label>
            <label class="radio-label"><input type="radio" name="report_type" value="dismissal"> Dismissal Report</label>
        </div>
        <div id="progress-fields" class="dynamic-fields">
            <div class="form-group">
                <label for="fname">Patient First Name</label>
                <input type="text" id="fname" name="fname" value="<?= $fname ?>" required />
            </div>
            <div class="form-group">
                <label for="lname">Patient Last Name</label>
                <input type="text" id="lname" name="lname" value="<?= $lname ?>" required />
            </div>
            <div class="form-group">
                <label for="referral_source_name">Referral Source Name</label>
                <input type="text" id="referral_source_name" name="referral_source_name" value="<?= $referral_source_name ?>" required />
            </div>
            <div class="form-group">
                <label for="referral_source_address">Referral Source Address</label>
                <textarea id="referral_source_address" name="referral_source_address" required><?= $referral_source_address ?></textarea>
            </div>
            <div class="form-group">
                <label for="referral_source">Referral Source</label>
                <select id="referral_source" name="referral_source" required>
                    <?php foreach ($referral_source_options as $opt): ?>
                        <option value="<?= htmlspecialchars($opt['option_id']) ?>" <?= $intake_referral_source == $opt['option_id'] ? 'selected' : '' ?>><?= htmlspecialchars($opt['title']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" id="referral_source_other_group" style="display:none;">
                <label for="referral_source_other">Other Referral Source</label>
                <input type="text" id="referral_source_other" name="referral_source_other" placeholder="Enter referral source" />
            </div>
            <div class="form-group">
                <label for="abs_program">Program Name</label>
                <select id="abs_program" name="abs_program" required>
                    <?php foreach ($program_options as $opt): ?>
                        <option value="<?= htmlspecialchars($opt['option_id']) ?>" <?= $abs_program == $opt['option_id'] ? 'selected' : '' ?>><?= htmlspecialchars($opt['title']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" id="phase-group" style="display:none;">
                <label for="phase">Program Phase</label>
                <select id="phase" name="phase"></select>
            </div>
            <div class="form-group">
                <label for="admission_date">Admission Date</label>
                <input type="date" id="admission_date" name="admission_date" value="<?= htmlspecialchars($default_admission_date) ?>" required />
            </div>
            <div class="form-group">
                <label for="attendance_start_date">Attendance Start Date</label>
                <input type="date" id="attendance_start_date" name="attendance_start_date" value="<?= htmlspecialchars($default_admission_date) ?>" required />
            </div>
            <div class="form-group">
                <label for="attendance_end_date">Attendance End Date</label>
                <input type="date" id="attendance_end_date" name="attendance_end_date" value="<?= date('Y-m-t') ?>" required />
            </div>
            <div class="form-group">
                <label>Program Schedule</label>
                <div class="schedule-type-group">
                    <label><input type="radio" name="schedule_type" id="schedule_type_anytime" value="anytime" checked> Anytime</label>
                    <label><input type="radio" name="schedule_type" id="schedule_type_custom" value="custom"> Custom Schedule</label>
                </div>
                <div id="schedule-days-container" class="schedule-days-container">
                    <?php
                    $days_of_week = [
                        'monday' => 'Monday',
                        'tuesday' => 'Tuesday',
                        'wednesday' => 'Wednesday',
                        'thursday' => 'Thursday',
                        'friday' => 'Friday',
                        'saturday' => 'Saturday',
                        'sunday' => 'Sunday'
                    ];
                    foreach ($days_of_week as $day_key => $day_label):
                    ?>
                    <div class="day-schedule-item">
                        <label>
                            <input type="checkbox" class="day-checkbox" name="schedule_days[]" value="<?= $day_key ?>">
                            <span class="day-label"><?= $day_label ?></span>
                        </label>
                        <div class="day-options" style="display:none;">
                            <div class="day-option-group">
                                <label><input type="radio" name="day_option_<?= $day_key ?>" value="entire_day" checked> Entire Day</label>
                                <label><input type="radio" name="day_option_<?= $day_key ?>" value="time_range"> Time Range</label>
                            </div>
                            <div class="time-range-group">
                                <label>From:</label>
                                <input type="time" name="day_from_<?= $day_key ?>" value="">
                                <label>To:</label>
                                <input type="time" name="day_to_<?= $day_key ?>" value="">
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <div id="admission-placeholder" class="config-placeholder" style="display:none;">Admission Report configuration coming soon...</div>
        <div id="dismissal-placeholder" class="config-placeholder" style="display:none;">Dismissal Report configuration coming soon...</div>
        <button class="btn" type="submit">Generate Report</button>
    </form>
</div>
</body>
</html>