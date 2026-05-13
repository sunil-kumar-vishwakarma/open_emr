<?php

/**
 * Server-side DataTables JSON for Patient Attendance (therapy_groups_participant_attendance lineage).
 *
 * @package OpenEMR
 */

require_once(dirname(__FILE__) . "/../../globals.php");
require_once(dirname(__FILE__) . "/pat_attendance_columns.inc.php");

use OpenEMR\Common\Acl\AclMain;
use OpenEMR\Common\Csrf\CsrfUtils;

header('Content-Type: application/json; charset=utf-8');

if (
    !AclMain::aclCheckCore('patients', 'appt', '', ['view','write','wsome'])
    && !AclMain::aclCheckCore('groups', 'glog', '', ['view'])
) {
    echo json_encode(['error' => 'forbidden']);
    exit;
}

if (!CsrfUtils::verifyCsrfToken($_REQUEST['csrf_token_form'] ?? '')) {
    http_response_code(403);
    echo json_encode(['error' => 'csrf']);
    exit;
}

$iDisplayStart = isset($_REQUEST['iDisplayStart']) ? (int) $_REQUEST['iDisplayStart'] : 0;
$iDisplayLength = isset($_REQUEST['iDisplayLength']) ? (int) $_REQUEST['iDisplayLength'] : 25;

if ($iDisplayStart < 0) {
    $iDisplayStart = 0;
}

if ($iDisplayLength < 1) {
    $iDisplayLength = 25;
}

if ($iDisplayLength > 500) {
    $iDisplayLength = 500;
}

$decodedVis = [];
if (!empty($_REQUEST['colvis']) && is_string($_REQUEST['colvis'])) {
    $tmp = json_decode($_REQUEST['colvis'], true);
    if (is_array($tmp)) {
        $decodedVis = $tmp;
    }
}

$colVisible = [];
foreach (array_keys(patAttendanceListColumnTitles()) as $k) {
    $colVisible[$k] = array_key_exists($k, $decodedVis) ? ((int) !empty($decodedVis[$k])) : 1;
}

$visibleKeys = patAttendanceVisibleOrderedKeys($colVisible);

$statMap = [];
$stRes = sqlStatement("SELECT option_id, title FROM list_options WHERE list_id = 'attendstat' AND activity = 1");
while ($srow = sqlFetchArray($stRes)) {
    $statMap[$srow['option_id']] = $srow['title'];
}

// Resolve calendar event id when form_groups_encounter.appt_id is missing (tracker / same-day fallbacks).
$eidResolveSql = "
COALESCE(
  NULLIF(fge.appt_id, 0),
  (
    SELECT MAX(tr.eid) FROM encounter_tracker tr
    WHERE tr.encounter = fga.encounter_id
  ),
  (
    SELECT MAX(ev.pc_eid) FROM openemr_postcalendar_events ev
    WHERE TRIM(IFNULL(ev.pc_gid, '')) <> ''
      AND TRIM(IFNULL(ev.pc_gid, '')) = TRIM(IFNULL(CAST(fga.group_id AS CHAR), ''))
      AND ev.pc_eventDate = DATE(fga.`date`)
  ),
  (
    SELECT MAX(ev2.pc_eid) FROM openemr_postcalendar_events ev2
    WHERE ev2.pc_pid = tgpa.pid
      AND ev2.pc_eventDate = DATE(fga.`date`)
      AND (
        ev2.pc_gid IS NULL
        OR ev2.pc_gid = 0
        OR TRIM(IFNULL(CAST(ev2.pc_gid AS CHAR), '')) = ''
      )
  ),
  NULL
)";

$joinSql = "
FROM therapy_groups_participant_attendance tgpa
INNER JOIN form_group_attendance fga
  ON fga.id = tgpa.form_id AND (fga.activity = 1 OR fga.activity IS NULL)
INNER JOIN forms frm
  ON frm.form_id = tgpa.form_id
  AND frm.formdir = 'group_attendance'
  AND (frm.deleted = 0 OR frm.deleted IS NULL)
LEFT JOIN patient_data pd ON pd.pid = tgpa.pid
LEFT JOIN therapy_groups tg ON tg.group_id = fga.group_id
LEFT JOIN form_groups_encounter fge ON fge.encounter = fga.encounter_id
LEFT JOIN openemr_postcalendar_events ope ON ope.pc_eid = ({$eidResolveSql})
";

$sSearch = isset($_REQUEST['sSearch']) ? trim((string) $_REQUEST['sSearch']) : '';
$searchBindings = [];
$searchWhereSql = '';

if ($sSearch !== '') {
    $t = '%' . $sSearch . '%';
    $searchWhereSql = " AND (
    pd.fname LIKE ? OR pd.lname LIKE ? OR pd.mname LIKE ?
    OR CONCAT_WS(' ', pd.fname, pd.lname) LIKE ?
    OR CONCAT_WS(' ', pd.lname, pd.fname) LIKE ?
    OR CAST(tgpa.pid AS CHAR) LIKE ?
    OR tg.group_name LIKE ?
    OR tgpa.meeting_patient_comment LIKE ?
    OR tgpa.meeting_patient_status LIKE ?
    OR pd.abs_program LIKE ?
    OR COALESCE(ope.pc_title, '') LIKE ?
    OR COALESCE(ope.pc_hometext, '') LIKE ?
    OR COALESCE(fge.reason, '') LIKE ?
)";
    foreach (range(0, 12) as $_) {
        $searchBindings[] = $t;
    }
}

$countTotalRow = sqlQuery("SELECT COUNT(*) AS c {$joinSql} WHERE 1 = 1");
$iTotalRecords = (int) ($countTotalRow['c'] ?? 0);

if ($searchWhereSql !== '') {
    $countFilRow = sqlQuery(
        "SELECT COUNT(*) AS c {$joinSql} WHERE 1 = 1 {$searchWhereSql}",
        $searchBindings
    );
    $iTotalDisplayRecords = (int) ($countFilRow['c'] ?? 0);
} else {
    $iTotalDisplayRecords = $iTotalRecords;
}

$selectBody = '
SELECT
  tgpa.form_id,
  tgpa.pid,
  tgpa.meeting_patient_status,
  tgpa.meeting_patient_comment,
  fga.id AS attendance_form_pk,
  fga.`date` AS sess_date,
  fga.group_id,
  COALESCE('
. $eidResolveSql
. ', 0) AS pc_eid,
  COALESCE(
    NULLIF(TRIM(COALESCE(ope.pc_title, \'\')), \'\'),
    NULLIF(TRIM(COALESCE(ope.pc_hometext, \'\')), \'\'),
    NULLIF(TRIM(COALESCE(fge.reason, \'\')), \'\'),
    \'\'
  ) AS session_purpose_disp,
  tg.group_name,
  pd.fname,
  pd.lname,
  pd.abs_program,
(
  SELECT COALESCE(
    NULLIF(TRIM(COALESCE(pe2.pc_title, \'\')), \'\'),
    NULLIF(TRIM(COALESCE(pe2.pc_hometext, \'\')), \'\'),
    \'\'
  )
  FROM form_group_attendance f2
  INNER JOIN therapy_groups_participant_attendance t2 ON t2.form_id = f2.id
  LEFT JOIN form_groups_encounter g2 ON g2.encounter = f2.encounter_id
  LEFT JOIN openemr_postcalendar_events pe2 ON pe2.pc_eid = (
    COALESCE(
      NULLIF(g2.appt_id, 0),
      (
        SELECT MAX(tr.eid) FROM encounter_tracker tr
        WHERE tr.encounter = f2.encounter_id
      ),
      (
        SELECT MAX(ev.pc_eid) FROM openemr_postcalendar_events ev
        WHERE TRIM(IFNULL(ev.pc_gid, \'\')) <> \'\'
          AND TRIM(IFNULL(ev.pc_gid, \'\')) = TRIM(IFNULL(CAST(f2.group_id AS CHAR), \'\'))
          AND ev.pc_eventDate = DATE(f2.`date`)
      ),
      (
        SELECT MAX(ev2.pc_eid) FROM openemr_postcalendar_events ev2
        WHERE ev2.pc_pid = t2.pid
          AND ev2.pc_eventDate = DATE(f2.`date`)
          AND (
            ev2.pc_gid IS NULL
            OR ev2.pc_gid = 0
            OR TRIM(IFNULL(CAST(ev2.pc_gid AS CHAR), \'\')) = \'\'
          )
      ),
      NULL
    )
  )
  WHERE t2.pid = tgpa.pid
    AND (
      f2.`date` < fga.`date`
      OR (f2.`date` = fga.`date` AND f2.id < fga.id)
    )
  ORDER BY f2.`date` DESC, f2.id DESC
  LIMIT 1
) AS prev_session_purpose
';

$dataSelectSql = $selectBody . $joinSql . ' WHERE 1 = 1 ' . $searchWhereSql;

$orderClause = '';

for ($idx = 0; $idx < (int) ($_REQUEST['iSortingCols'] ?? 0); $idx++) {
    $sortColIdx = isset($_REQUEST["iSortCol_{$idx}"]) ? (int) $_REQUEST["iSortCol_{$idx}"] : 0;
    $sortable = isset($_REQUEST["bSortable_{$sortColIdx}"]) && $_REQUEST["bSortable_{$sortColIdx}"] === 'true';

    $dirReq = strtolower((string) ($_REQUEST["sSortDir_{$idx}"] ?? 'desc'));
    $sortDirEsc = strtoupper(escape_sort_order($dirReq));
    $sortDirEsc = ($sortDirEsc === 'ASC' || $sortDirEsc === 'DESC') ? $sortDirEsc : 'DESC';

    if (!$sortable || $sortColIdx >= count($visibleKeys)) {
        continue;
    }

    $sk = $visibleKeys[$sortColIdx];
    $map = [
        'patient_name' => "pd.lname {$sortDirEsc}, pd.fname {$sortDirEsc}",
        'pid' => "tgpa.pid {$sortDirEsc}",
        'row_id' => "fga.id {$sortDirEsc}, tgpa.pid ASC",
        'session_date_day' => "sess_date {$sortDirEsc}, attendance_form_pk {$sortDirEsc}, tgpa.pid ASC",
        'status_excuse' => "tgpa.meeting_patient_status {$sortDirEsc}",
        'session_purpose' => "session_purpose_disp {$sortDirEsc}",
        'last_session_purpose' => "sess_date {$sortDirEsc}, attendance_form_pk {$sortDirEsc}",
        'treatment_plan' => "pd.abs_program {$sortDirEsc}",
        'group_name' => "tg.group_name {$sortDirEsc}",
    ];

    if (isset($map[$sk])) {
        $orderClause = 'ORDER BY ' . $map[$sk];
        break;
    }
}

if ($orderClause === '') {
    $orderClause = 'ORDER BY sess_date DESC, attendance_form_pk DESC, tgpa.pid ASC';
}

$limitSql = 'LIMIT ' . escape_limit($iDisplayStart) . ', ' . escape_limit($iDisplayLength);

$query = $dataSelectSql . ' ' . $orderClause . ' ' . $limitSql;
$qBind = $searchBindings;
$res = sqlStatement($query, $qBind === [] ? false : $qBind);

$aaData = [];
while ($row = sqlFetchArray($res)) {
    $dayName = '';
    $datePart = '';
    if (!empty($row['sess_date'])) {
        $ts = strtotime($row['sess_date']);
        $datePart = $ts ? date('Y-m-d', $ts) : $row['sess_date'];
        $dayName = $ts ? date('l', $ts) : '';
    }

    $statusCode = $row['meeting_patient_status'] ?? '';
    $statusLabel = $statMap[$statusCode] ?? $statusCode;
    $statusHtml = htmlspecialchars((string) $statusLabel, ENT_QUOTES);
    if (($row['meeting_patient_comment'] ?? '') !== '') {
        $statusHtml .= '<div class="small text-muted">';
        $statusHtml .= htmlspecialchars((string) $row['meeting_patient_comment'], ENT_QUOTES);
        $statusHtml .= '</div>';
    }

    $cells = [];
    foreach ($visibleKeys as $k) {
        if ($k === 'patient_name') {
            $cells[] = htmlspecialchars(trim(($row['fname'] ?? '') . ' ' . ($row['lname'] ?? '')), ENT_QUOTES);
        } elseif ($k === 'pid') {
            $cells[] = htmlspecialchars((string) ($row['pid'] ?? ''), ENT_QUOTES);
        } elseif ($k === 'row_id') {
            $cells[] = htmlspecialchars((string) (($row['form_id'] ?? '') . '-' . ($row['pid'] ?? '')), ENT_QUOTES);
        } elseif ($k === 'session_date_day') {
            $cells[] = htmlspecialchars($datePart . ($dayName !== '' ? ' (' . $dayName . ')' : ''), ENT_QUOTES);
        } elseif ($k === 'status_excuse') {
            $cells[] = $statusHtml;
        } elseif ($k === 'session_purpose') {
            $cells[] = htmlspecialchars((string) ($row['session_purpose_disp'] ?? ''), ENT_QUOTES);
        } elseif ($k === 'last_session_purpose') {
            $cells[] = htmlspecialchars((string) ($row['prev_session_purpose'] ?? ''), ENT_QUOTES);
        } elseif ($k === 'treatment_plan') {
            $cells[] = htmlspecialchars((string) ($row['abs_program'] ?? ''), ENT_QUOTES);
        } elseif ($k === 'group_name') {
            $cells[] = htmlspecialchars((string) ($row['group_name'] ?? ''), ENT_QUOTES);
        }
    }

    $eidShow = (int) ($row['pc_eid'] ?? 0);
    if ($eidShow > 0) {
        $cells[] = '<button type="button" class="btn btn-sm btn-outline-primary btn-view-event"'
            . ' data-eid="' . attr((string) $eidShow) . '">' . htmlspecialchars(xl('View event form'), ENT_NOQUOTES)
            . '</button>';
    } else {
        $cells[] = '<span class="text-muted">' . htmlspecialchars(xl('No calendar link'), ENT_NOQUOTES) . '</span>';
    }

    $aaData[] = $cells;
}

$sEcho = isset($_REQUEST['sEcho'])
    ? (int) $_REQUEST['sEcho']
    : ((isset($_REQUEST['draw'])) ? (int) $_REQUEST['draw'] : 0);

echo json_encode(
    [
        'sEcho' => $sEcho,
        'draw' => $sEcho,
        'iTotalRecords' => $iTotalRecords,
        'iTotalDisplayRecords' => $iTotalDisplayRecords,
        'recordsTotal' => $iTotalRecords,
        'recordsFiltered' => $iTotalDisplayRecords,
        'aaData' => $aaData,
    ],
    15
);
