<?php

/**
 * Column keys for Patient Attendance list UI (shown/hidden prefs).
 *
 * @return array<string,string> key => english label key for xl()
 */
function patAttendanceListColumnTitles(): array
{
    static $titles = [
        'patient_name' => 'Patient name',
        'pid' => 'PID',
        'row_id' => 'Id',
        'session_date_day' => 'Last session date / day',
        'status_excuse' => 'Status / Excuse',
        'session_purpose' => 'Session purpose',
        'last_session_purpose' => 'Last session purpose',
        'treatment_plan' => 'Treatment plan',
        'group_name' => 'Group',
    ];

    return $titles;
}

/**
 * Allowed pref keys only (same as titles keys).
 *
 * @return list<string>
 */
function patAttendanceListAllowedKeys(): array
{
    return array_keys(patAttendanceListColumnTitles());
}

/**
 * Visible data columns for table/ajax in stable order (excluding Action).
 *
 * @param array<string,int|bool> $colVisible
 *
 * @return list<string>
 */
function patAttendanceVisibleOrderedKeys(array $colVisible): array
{
    $orderKeys = [
        'patient_name',
        'pid',
        'row_id',
        'session_date_day',
        'status_excuse',
        'session_purpose',
        'last_session_purpose',
        'treatment_plan',
        'group_name',
    ];
    $out = [];
    foreach ($orderKeys as $k) {
        if (!empty($colVisible[$k])) {
            $out[] = $k;
        }
    }

    return $out;
}
