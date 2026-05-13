<?php
require_once("../../globals.php");
require_once("$srcdir/sql.inc");

global $pid;
$patient = sqlQuery("SELECT fname, lname, referral_source, referral_source_name, abs_program, referral_source_address, intake_referral_source FROM patient_data WHERE pid = ?", [$pid]);

// Use POSTed values if present, otherwise fallback to DB
$fname = htmlspecialchars($_POST['fname'] ?? $patient['fname'] ?? '');
$lname = htmlspecialchars($_POST['lname'] ?? $patient['lname'] ?? '');
$referral_source = nl2br(htmlspecialchars($_POST['referral_source'] ?? $patient['referral_source'] ?? ''));
$referral_source_name = htmlspecialchars($_POST['referral_source_name'] ?? $patient['referral_source_name'] ?? '');
$abs_program = htmlspecialchars($_POST['abs_program'] ?? $patient['abs_program'] ?? '');
$phase = $_POST['phase'] ?? null;
$referral_source_address = htmlspecialchars($_POST['referral_source_address'] ?? $patient['referral_source_address'] ?? '');
$referral_source_address_display = nl2br($referral_source_address);
$intake_referral_source = htmlspecialchars($_POST['referral_source'] ?? $patient['intake_referral_source'] ?? '');
$attendance_start_date = $_POST['attendance_start_date'] ?? date('Y-m-01'); // First day of current month
$attendance_end_date = $_POST['attendance_end_date'] ?? date('Y-m-t'); // Last day of current month

// Fetch program title from list_options
$abs_program_title = $abs_program;
if (!empty($abs_program)) {
    $program_result = sqlQuery("SELECT title FROM list_options WHERE list_id = 'ABS_Programs' AND option_id = ? AND activity = 1", [$abs_program]);
    if ($program_result && !empty($program_result['title'])) {
        $abs_program_title = htmlspecialchars($program_result['title']);
    }
}

// Fetch referral source title from list_options
$intake_referral_source_title = $intake_referral_source;
if (!empty($intake_referral_source)) {
    $referral_result = sqlQuery("SELECT title FROM list_options WHERE list_id = 'Intake_referral' AND option_id = ? AND activity = 1", [$intake_referral_source]);
    if ($referral_result && !empty($referral_result['title'])) {
        $intake_referral_source_title = nl2br(htmlspecialchars($referral_result['title']));
    }
}

// Accept report_type from POST or GET for compatibility
$report_type = $_POST['report_type'] ?? $_GET['report_type'] ?? '';

// Function to calculate individual event attendance
function calculate_individual_attendance($pid, $start_date, $end_date) {
    // Query to get all events and their linked encounters
    // This handles Cases 1, 2, and 3 (events that may or may not have encounters)
    $events_query = "
        SELECT 
            pc_eid,
            pc_eventDate,
            pc_apptstatus
        FROM openemr_postcalendar_events 
        WHERE pc_pid = ?
        AND pc_eventDate >= ?
        AND pc_eventDate <= ?
    ";
    
    // Query to get encounters without linked events (Case 4)
    // Exclude encounters with external_id (group-generated encounters)
    $unlinked_encounters_query = "
        SELECT  fe.encounter, DATE(fe.date) as encounter_date
        FROM form_encounter fe
        LEFT JOIN encounter_tracker et ON et.encounter = fe.encounter
        WHERE et.id IS NULL 
        AND fe.pid = ? 
        AND (fe.external_id = '' OR fe.external_id is null) 
        AND DATE(fe.date) >= ?
        AND DATE(fe.date) <= ?
    ";
    
    $total_count = 0;
    $attended_count = 0;
    
    // Process events (Cases 1, 2, 3)
    $events_result = sqlStatement($events_query, [$pid, $start_date, $end_date]);
    error_log("Events result: " . print_r($events_result, true));
    while ($row = sqlFetchArray($events_result)) {
        // Skip excused sessions - they are considered cancelled/rescheduled
        if ($row['pc_apptstatus'] === 'excused' || $row['pc_apptstatus'] === '-') {
            continue;
        }
        
        $total_count++;
        
        // Case: Event marked arrived/present
        if ($row['pc_apptstatus'] === 'Arrived') {
            $attended_count++;
        }
        // Otherwise: Event marked absent with no encounter -> not counted as attended
    }
    
    // Process unlinked encounters (Case 4)
    $encounters_result = sqlStatement($unlinked_encounters_query, [$pid, $start_date, $end_date]);
    while ($row = sqlFetchArray($encounters_result)) {
        $total_count++;
        $attended_count++;  // All unlinked encounters count as present
    }
    
    return [
        'total' => $total_count,
        'attended' => $attended_count
    ];
}

// Function to calculate group event attendance
function calculate_group_attendance($pid, $start_date, $end_date) {
    
    // Get attended group sessions (@ = present)
    $absent_query = "SELECT COUNT(*) as absent
                       FROM forms f
                       JOIN therapy_groups_participant_attendance tgpa ON f.form_id = tgpa.form_id
                       WHERE f.formdir = 'group_attendance'
                       AND DATE(f.date) >= ? 
                       AND DATE(f.date) <= ?
                       AND tgpa.pid = ?
                       AND tgpa.meeting_patient_status = ?";
    
    $absent_result = sqlQuery($absent_query, [$start_date, $end_date, $pid, '?']);

    $group_encounters = "SELECT count(*) as attendance FROM form_encounter
    WHERE pid = ?
    AND external_id IS NOT NULL
    AND external_id <> '' and DATE(date) >= ? and DATE(date) <= ?";

    $group_encounters_result = sqlQuery($group_encounters, [$pid, $start_date, $end_date]);
    $group_encounters_count = (int)($group_encounters_result['attendance'] ?? 0);
    
    return [
        'total' => (int)($absent_result['absent'] ?? 0) + $group_encounters_count,
        'attended' => $group_encounters_count
    ];
}

// Function to get detailed attendance records
function get_detailed_attendance($pid, $start_date, $end_date) {
    $attendance_records = [];
    
    // Get individual appointments with their linked encounters
    // This handles Cases 1, 2, and 3
    $individual_query = "SELECT 
                            pc_eventDate as event_date,
                            pc_startTime as start_time,
                            pc_apptstatus as status,
                            pc_eid,
                            'Individual' as session_type
                        FROM openemr_postcalendar_events
                        WHERE pc_pid = ? 
                        AND pc_eventDate >= ? 
                        AND pc_eventDate <= ?
                        ORDER BY pc_eventDate, pc_startTime";
    
    $individual_result = sqlStatement($individual_query, [$pid, $start_date, $end_date]);
    while ($row = sqlFetchArray($individual_result)) {
        // Skip excused sessions and cancelled sessions - they are considered cancelled/rescheduled
        if ($row['status'] === 'excused' || $row['status'] === '-') {
            continue;
        }
        
        // Case 3: If event is marked absent but has linked encounter, show as Present
        $display_status = $row['status'];
        $attendance_records[] = [
            'date' => $row['event_date'],
            'time' => $row['start_time'],
            'type' => $row['session_type'],
            'status' => $display_status
        ];
    }
    
    // Get unlinked encounters (Case 4)
    // Exclude encounters with external_id (group-generated encounters)
    $unlinked_encounters_query = "SELECT 
                                      DATE(fe.date) as event_date,
                                      TIME(fe.date) as start_time,
                                      'Individual' as session_type
                                   FROM form_encounter fe
                                   LEFT JOIN encounter_tracker et ON fe.encounter = et.encounter
                                   WHERE fe.pid = ?
                                   AND DATE(fe.date) >= ?
                                   AND DATE(fe.date) <= ?
                                   AND (fe.external_id = '' OR fe.external_id IS NULL)
                                   AND et.id IS NULL
                                   ORDER BY fe.date";
    
    $unlinked_result = sqlStatement($unlinked_encounters_query, [$pid, $start_date, $end_date]);
    while ($row = sqlFetchArray($unlinked_result)) {
        $attendance_records[] = [
            'date' => $row['event_date'],
            'time' => $row['start_time'],
            'type' => $row['session_type'],
            'status' => 'Arrived'  // All unlinked encounters count as present
        ];
    }
    
    // Get group sessions with absent status (status = '?')
    $group_query = "SELECT 
                        DATE(f.date) as event_date,
                        tgpa.meeting_patient_status as status,
                        'Group' as session_type
                    FROM forms f
                    JOIN therapy_groups_participant_attendance tgpa ON f.form_id = tgpa.form_id
                    WHERE f.formdir = 'group_attendance'
                    AND DATE(f.date) >= ? 
                    AND DATE(f.date) <= ?
                    AND tgpa.pid = ?
                    AND tgpa.meeting_patient_status = ?
                    ORDER BY f.date";
    
    $group_result = sqlStatement($group_query, [$start_date, $end_date, $pid, '?']);
    while ($row = sqlFetchArray($group_result)) {
        $attendance_records[] = [
            'date' => $row['event_date'],
            'time' => '',
            'type' => $row['session_type'],
            'status' => $row['status']
        ];
    }
    
    // Get group encounters (external_id IS NOT NULL AND external_id <> '')
    // These count as attended/present
    $group_encounters_query = "SELECT 
                                    DATE(fe.date) as event_date,
                                    TIME(fe.date) as start_time,
                                    'Group' as session_type
                                FROM form_encounter fe
                                WHERE fe.pid = ?
                                AND fe.external_id IS NOT NULL
                                AND fe.external_id <> ''
                                AND DATE(fe.date) >= ?
                                AND DATE(fe.date) <= ?
                                ORDER BY fe.date";
    
    $group_encounters_result = sqlStatement($group_encounters_query, [$pid, $start_date, $end_date]);
    while ($row = sqlFetchArray($group_encounters_result)) {
        $attendance_records[] = [
            'date' => $row['event_date'],
            'time' => $row['start_time'],
            'type' => $row['session_type'],
            'status' => '@'  // Group encounters count as present/attended
        ];
    }
    
    // Sort all records by date
    usort($attendance_records, function($a, $b) {
        $dateCompare = strcmp($a['date'], $b['date']);
        if ($dateCompare === 0) {
            return strcmp($a['time'], $b['time']);
        }
        return $dateCompare;
    });
    
    return $attendance_records;
}

// Function to format attendance status
function format_attendance_status($status, $session_type) {
    if ($session_type === 'Group') {
        // Group session statuses: '@' = present, '~' = late but present, '-' = absent, 'x' = cancelled
        switch ($status) {
            case '@':
                return 'Present';
            case '~':
                return 'Excused';
            case '-':
                return 'Not Reported';
            case '?':
                return 'Absent';
            default:
                return htmlspecialchars($status);
        }
    } else {
        // Individual appointment statuses
        switch ($status) {
            case '@':
                return 'Present';
            case '~':
                return 'Excused';
            case '-':
                return 'Not Reported';
            case '?':
                return 'Absent';
            default:
                return htmlspecialchars($status);
        }
    }
}

// Parse schedule data from POST
function parse_schedule_from_post() {
    $schedule_type = $_POST['schedule_type'] ?? 'anytime';
    
    if ($schedule_type === 'anytime') {
        return ['type' => 'anytime'];
    }
    
    // Parse custom schedule
    $schedule = ['type' => 'custom', 'days' => []];
    $schedule_days = $_POST['schedule_days'] ?? [];
    
    if (is_string($schedule_days)) {
        $schedule_days = [$schedule_days];
    }
    
    foreach ($schedule_days as $day) {
        $day_option = $_POST['day_option_' . $day] ?? 'entire_day';
        $day_config = [
            'day' => $day,
            'option' => $day_option
        ];
        
        if ($day_option === 'time_range') {
            $day_config['from_time'] = $_POST['day_from_' . $day] ?? '';
            $day_config['to_time'] = $_POST['day_to_' . $day] ?? '';
        }
        
        $schedule['days'][$day] = $day_config;
    }
    
    return $schedule;
}

// Function to check if a date/time matches the schedule
function matches_schedule($date, $time, $schedule) {
    if ($schedule['type'] === 'anytime') {
        return true; // All events match if schedule is "anytime"
    }
    
    // Get day of week (0 = Sunday, 1 = Monday, ..., 6 = Saturday)
    $day_of_week = date('w', strtotime($date));
    
    // Map PHP day of week to our day keys
    $day_map = [
        0 => 'sunday',
        1 => 'monday',
        2 => 'tuesday',
        3 => 'wednesday',
        4 => 'thursday',
        5 => 'friday',
        6 => 'saturday'
    ];
    
    $day_key = $day_map[$day_of_week];
    
    // Check if this day is in the schedule
    if (!isset($schedule['days'][$day_key])) {
        return false; // Day not scheduled
    }
    
    $day_config = $schedule['days'][$day_key];
    
    // If entire day, any time matches
    if ($day_config['option'] === 'entire_day') {
        return true;
    }
    
    // Check time range
    if ($day_config['option'] === 'time_range') {
        $from_time = $day_config['from_time'] ?? '';
        $to_time = $day_config['to_time'] ?? '';
        
        if (empty($from_time) || empty($to_time)) {
            return true; // If time range not specified, allow all times
        }
        
        // If event time is empty (e.g., group sessions without specific time), don't match time range
        if (empty($time)) {
            return false;
        }
        
        // Normalize event time to HH:MM:SS format
        $event_time = $time;
        // Remove any seconds if present and ensure HH:MM format, then add :00
        $event_time = preg_replace('/:\d{2}$/', '', $event_time); // Remove seconds if present
        if (strlen($event_time) === 5) {
            $event_time .= ':00';
        } elseif (strlen($event_time) < 5) {
            return false; // Invalid time format
        }
        
        // Normalize schedule times to HH:MM:SS format
        $from_time_normalized = $from_time;
        if (strlen($from_time) === 5) {
            $from_time_normalized .= ':00';
        }
        $to_time_normalized = $to_time;
        if (strlen($to_time) === 5) {
            $to_time_normalized .= ':00';
        }
        
        if(($event_time >= $from_time_normalized && $event_time <= $to_time_normalized)){
            return true;
        }
        return false;
    }
    
    return false;
}

// Function to filter attendance records by schedule
function filter_attendance_by_schedule($attendance_records, $schedule) {
    $following_schedule = [];
    $not_following_schedule = [];
    
    foreach ($attendance_records as $record) {
        $date = $record['date'];
        $time = $record['time'] ?? '';
        
        if (matches_schedule($date, $time, $schedule)) {
            $following_schedule[] = $record;
        } else {
            $not_following_schedule[] = $record;
        }
    }
    
    return [
        'following' => $following_schedule,
        'not_following' => $not_following_schedule
    ];
}

// Calculate attendance if date range is provided
$schedule = parse_schedule_from_post();
$individual_attendance = null;
$group_attendance = null;
$detailed_attendance = [];
$filtered_attendance = ['following' => [], 'not_following' => []];

if (!empty($attendance_start_date) && !empty($attendance_end_date)) {
    $individual_attendance = calculate_individual_attendance($pid, $attendance_start_date, $attendance_end_date);
    $group_attendance = calculate_group_attendance($pid, $attendance_start_date, $attendance_end_date);
    $detailed_attendance = get_detailed_attendance($pid, $attendance_start_date, $attendance_end_date);
    
    // Filter attendance by schedule
    $filtered_attendance = filter_attendance_by_schedule($detailed_attendance, $schedule);
}

// Function to get program templates from database
function get_program_templates_from_db() {
    $templates = [];
    try {
        $result = sqlStatement("SELECT program_code, phase, template_data, show_attendance, session_threshold FROM program_templates ORDER BY program_code, phase");
        while ($row = sqlFetchArray($result)) {
            $program_code = $row['program_code'];
            $phase = $row['phase'];
            $template_data = $row['template_data'];
            $show_attendance = $row['show_attendance'] ?? 0;
            $session_threshold = $row['session_threshold'] ?? 0;
            
            if ($phase !== null) {
                // Program with phases
                if (!isset($templates[$program_code])) {
                    $templates[$program_code] = [];
                }
                $templates[$program_code][$phase] = [
                    'template_data' => $template_data,
                    'show_attendance' => $show_attendance,
                    'session_threshold' => $session_threshold
                ];
            } else {
                // Program without phases
                $templates[$program_code] = [
                    'template_data' => $template_data,
                    'show_attendance' => $show_attendance,
                    'session_threshold' => $session_threshold
                ];
            }
        }
    } catch (Exception $e) {
        // Log error and return empty templates
        error_log("Error fetching program templates from database: " . $e->getMessage());
        throw new Exception("Error fetching program templates from database. Please contact system administrator.");
    }
    return $templates;
}

// Get program templates from database
$template_error = null;
try {
    $program_templates = get_program_templates_from_db();
} catch (Exception $e) {
    $template_error = $e->getMessage();
    $program_templates = [];
}

// Accept admission_date from POST input (required field in form)
$admission_date = $_POST['admission_date'] ?? '';
$reason = 'anger management';

// Parse schedule

// Function to replace template variables with actual values
function replace_template_variables($template, $variables) {
    foreach ($variables as $key => $value) {
        $template = str_replace('{{' . $key . '}}', $value, $template);
    }
    // Convert newlines to HTML line breaks
    $template = str_replace('\n', '<br>', $template);
    return $template;
}

function get_program_report_body($abs_program, $phase, $variables = []) {
    global $program_templates;
    $template = "";
    $show_attendance = 0;
    
    if (isset($program_templates[$abs_program])) {
        $program_data = $program_templates[$abs_program];
        
        // Check if program has phases
        if (isset($program_data[0]) || isset($program_data[1]) || isset($program_data[2])) {
            // Has phases
            if ($phase !== null && isset($program_data[$phase])) {
                $template_info = $program_data[$phase];
            } else {
                // Default to first phase if not set
                $template_info = $program_data[0] ?? [];
            }
        } else {
            // No phases
            $template_info = $program_data;
        }
        
        // Extract template data and show_attendance flag
        if (is_array($template_info)) {
            $template = $template_info['template_data'] ?? '';
            $show_attendance = $template_info['show_attendance'] ?? 0;
        }
    }
    
    // Replace template variables if template exists and variables provided
    if (!empty($template) && !empty($variables)) {
        $template = replace_template_variables($template, $variables);
    }
    
    return [
        'body' => $template,
        'show_attendance' => $show_attendance
    ];
}

function render_progress_report($fname, $lname, $referral_source, $referral_source_name, $abs_program, $abs_program_title, $phase, $admission_date, $reason, $referral_source_address, $intake_referral_source_title, $individual_attendance, $group_attendance, $detailed_attendance = [], $filtered_attendance = ['following' => [], 'not_following' => []]) {
    
    // Calculate attendance data
    $total_sessions = 0;
    $total_attended = 0;
    $missed_sessions = 0;
    
    if ($individual_attendance && $group_attendance) {
        $total_sessions = $individual_attendance['total'] + $group_attendance['total'];
        $total_attended = $individual_attendance['attended'] + $group_attendance['attended'];
        $missed_sessions = $total_sessions - $total_attended;
    } else {
        // Default values if no attendance data
        $total_sessions = 10;
        $total_attended = 10;
        $missed_sessions = 0;
    }
    
    // Prepare variables for template replacement
    $template_variables = [
        'fname' => $fname,
        'lname' => $lname,
        'program_name' => $abs_program_title,
        'program_start_date' => $admission_date,
        'present_sessions' => $total_attended,
        'total_sessions' => $total_sessions,
        'absent_sessions' => $missed_sessions
    ];
    
    // Get the program body with template variables replaced
    $program_info = get_program_report_body($abs_program, $phase, $template_variables);
    $body = $program_info['body'];
    $show_attendance = $program_info['show_attendance'];
    $date = date('F j, Y');
    
    // Prepare attendance section if show_attendance is enabled
    $attendance_section = '';
    $attendance_table = '';
    $unscheduled_attendance_table = '';
    
    if ($show_attendance) {
        // Calculate attendance stats from filtered records (following schedule)
        $following_records = $filtered_attendance['following'] ?? [];
        $following_total = count($following_records);
        $following_attended = 0;
        foreach ($following_records as $record) {
            $status = $record['status'] ?? '';
            if (in_array($status, ['Arrived', '@', '~'])) {
                $following_attended++;
            }
        }
        $following_missed = $following_total - $following_attended;
        
        $attendance_section = "<br/><br/><b>Attendance Summary (Following Schedule):</b><br/>
            Total Sessions: {$following_total}<br/>
            Sessions Attended: {$following_attended}<br/>
            Sessions Missed: {$following_missed}";
        
        // Generate detailed attendance table for scheduled events
        if (!empty($following_records)) {
            $patient_full_name = htmlspecialchars($fname . ' ' . $lname);
            $attendance_table = '<div class="attendance-page">';
            $attendance_table .= '<table class="attendance-table">';
            $attendance_table .= '<thead>';
            $attendance_table .= '<tr class="patient-name-row"><th colspan="3">Detailed Attendance Record of ' . $patient_full_name . ' (Following Schedule)</th></tr>';
            $attendance_table .= '<tr><th>Date</th><th>Session Type</th><th>Status</th></tr>';
            $attendance_table .= '</thead>';
            $attendance_table .= '<tbody>';
            
            foreach ($following_records as $record) {
                $formatted_date = date('l, F j, Y', strtotime($record['date']));
                $formatted_status = format_attendance_status($record['status'], $record['type']);
                
                // Determine status class for styling
                if (in_array($formatted_status, ['Present', 'Arrived'])) {
                    $status_class = 'status-present';
                } elseif ($formatted_status === 'Excused') {
                    $status_class = 'status-excused';
                } else {
                    $status_class = 'status-absent';
                }
                
                $attendance_table .= '<tr>';
                $attendance_table .= '<td>' . htmlspecialchars($formatted_date) . '</td>';
                $attendance_table .= '<td>' . htmlspecialchars($record['type']) . '</td>';
                $attendance_table .= '<td class="' . $status_class . '">' . $formatted_status . '</td>';
                $attendance_table .= '</tr>';
            }
            
            $attendance_table .= '</tbody></table>';
            $attendance_table .= '</div>';
        }
        
        // Generate separate table for unscheduled events
        $not_following_records = $filtered_attendance['not_following'] ?? [];
        if (!empty($not_following_records)) {
            $patient_full_name = htmlspecialchars($fname . ' ' . $lname);
            $unscheduled_attendance_table = '<div class="attendance-page">';
            $unscheduled_attendance_table .= '<table class="attendance-table">';
            $unscheduled_attendance_table .= '<thead>';
            $unscheduled_attendance_table .= '<tr class="patient-name-row"><th colspan="3">Attendance Record of ' . $patient_full_name . ' (Outside Scheduled Times)</th></tr>';
            $unscheduled_attendance_table .= '<tr><th>Date</th><th>Session Type</th><th>Status</th></tr>';
            $unscheduled_attendance_table .= '</thead>';
            $unscheduled_attendance_table .= '<tbody>';
            
            foreach ($not_following_records as $record) {
                $formatted_date = date('l, F j, Y', strtotime($record['date']));
                $formatted_status = format_attendance_status($record['status'], $record['type']);
                
                // Determine status class for styling
                if (in_array($formatted_status, ['Present', 'Arrived'])) {
                    $status_class = 'status-present';
                } elseif ($formatted_status === 'Excused') {
                    $status_class = 'status-excused';
                } else {
                    $status_class = 'status-absent';
                }
                
                $unscheduled_attendance_table .= '<tr>';
                $unscheduled_attendance_table .= '<td>' . htmlspecialchars($formatted_date) . '</td>';
                $unscheduled_attendance_table .= '<td>' . htmlspecialchars($record['type']) . '</td>';
                $unscheduled_attendance_table .= '<td class="' . $status_class . '">' . $formatted_status . '</td>';
                $unscheduled_attendance_table .= '</tr>';
            }
            
            $unscheduled_attendance_table .= '</tbody></table>';
            $unscheduled_attendance_table .= '</div>';
        }
    }
    
    return <<<HTML
    <div class="report-container">
        <div class="header">
            <img src="../../../public/images/abslogo.png" alt="ABS Logo" class="logo" />
            <div class="court-address">
                {$intake_referral_source_title},<br/>
                {$referral_source_address}
            </div>
            <div class="date">{$date}</div>
        </div>
        <div>
            <span class="section-title">Progress Report</span><br/>
            Patient Name: {$fname} {$lname}<br/><br/>
            {$body}{$attendance_section}<br/><br/>
            <b><i>Dr. Kenneth Reddan, PhD, LCSW</i></b><br/>
            Dr. Kenneth Reddan, PhD, LCSW<br/>
            Program Director
        </div>
        <div style="margin-top:40px; font-size:13px; color:#888;">
            <b>Applied Behavioral Sciences</b><br/>
            Tel: 718.871.4593 Fax: 718.228.3905<br/>
            info@absbehavioralhealth.com<br/>
            www.absbehavioralhealth.com
        </div>
    </div>
    {$attendance_table}
    {$unscheduled_attendance_table}
    HTML;
}

function render_admission_report() {
    return '<div class="report-container"><div style="text-align:center; color:#888; margin:100px 0;">Admission Report template coming soon...</div></div>';
}

function render_dismissal_report() {
    return '<div class="report-container"><div style="text-align:center; color:#888; margin:100px 0;">Dismissal Report template coming soon...</div></div>';
}

function render_error($msg) {
    return '<div class="report-container"><div style="color:red; text-align:center; margin:100px 0;">' . htmlspecialchars($msg) . '</div></div>';
}

?>
<!DOCTYPE html>
<html>
<head>
    <title>Patient Report</title>
    <style>
        body { font-family: Arial, sans-serif; background: #fff; color: #222; margin: 40px; }
        .report-container { max-width: 800px; margin: auto; border: 1px solid #ccc; padding: 40px; background: #fff; box-shadow: 0 2px 8px #eee; }
        .header { text-align: left; margin-bottom: 30px; position: relative; }
        .logo { max-width: 300px; height: auto; margin-bottom: 20px; display: block; }
        .court-address { font-weight: bold; margin-bottom: 10px; }
        .date { float: right; font-weight: bold; }
        .section-title { font-weight: bold; text-decoration: underline; margin-top: 30px; }
        .btn-bar { margin: 20px 0; text-align: right; }
        .btn { background: #005fa3; color: #fff; border: none; padding: 8px 18px; margin-left: 10px; border-radius: 4px; cursor: pointer; font-size: 15px; }
        .btn:hover { background: #003f6b; }
        .back-btn-bar { margin-bottom: 20px; text-align: left; }
        
        /* Attendance table styles */
        .attendance-page { 
            max-width: 800px; 
            margin: 40px auto; 
            padding: 40px; 
            background: #fff; 
            border: 1px solid #ccc; 
            box-shadow: 0 2px 8px #eee;
        }
        .attendance-table { 
            width: 100%; 
            border-collapse: collapse; 
            margin-top: 20px; 
        }
        .attendance-table thead { 
            background-color: #005fa3; 
            color: white; 
        }
        .attendance-table .patient-name-row th {
            font-size: 1.3em;
            padding: 15px;
            text-align: center;
        }
        .attendance-table th, .attendance-table td { 
            padding: 12px; 
            text-align: left; 
            border: 1px solid #ddd; 
        }
        .attendance-table tbody tr:nth-child(even) { 
            background-color: #f9f9f9; 
        }
        .attendance-table tbody tr:hover { 
            background-color: #f0f0f0; 
        }
        .status-present { 
            color: #28a745; 
            font-weight: bold; 
        }
        .status-excused { 
            color: #ffc107; 
            font-weight: bold; 
        }
        .status-absent { 
            color: #dc3545; 
            font-weight: bold; 
        }
        
        @media print {
            .btn-bar, .back-btn-bar { display: none; }
            body { margin: 0; }
            .attendance-page { 
                page-break-before: always; 
                border: none; 
                box-shadow: none; 
                margin: 0;
                padding: 40px;
            }
            .report-container { 
                border: none; 
                box-shadow: none; 
            }
            .attendance-table thead {
                display: table-header-group;
            }
            .attendance-table tbody {
                display: table-row-group;
            }
        }
    </style>
    <script>
        function printReport() { window.print(); }
        function downloadPDF() { alert('PDF download coming soon!'); }
        function goBack() { window.location.href = 'progress_report.php'; }
    </script>
</head>
<body>
<div class="back-btn-bar">
    <button class="btn" onclick="goBack()">&larr; Back</button>
</div>
<div class="btn-bar">
    <button class="btn" onclick="printReport()">Print</button>
    <button class="btn" onclick="downloadPDF()">Download as PDF</button>
</div>
<?php
if ($template_error) {
    echo render_error($template_error);
} elseif ($report_type === 'progress') {
    echo render_progress_report($fname, $lname, $referral_source, $referral_source_name, $abs_program, $abs_program_title, $phase, $admission_date, $reason, $referral_source_address_display, $intake_referral_source_title, $individual_attendance, $group_attendance, $detailed_attendance, $filtered_attendance);
} elseif ($report_type === 'admission') {
    echo render_admission_report();
} elseif ($report_type === 'dismissal') {
    echo render_dismissal_report();
} else {
    echo render_error('Invalid or missing report type.');
}
?>
</body>
</html> 