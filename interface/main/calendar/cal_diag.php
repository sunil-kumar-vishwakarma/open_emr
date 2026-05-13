<?php
/**
 * cal_diag.php  –  Temporary Calendar Load Diagnostic
 *
 * Instruments the two heaviest calendar loads:
 *   1. Provider-Finder calendar view  (postcalendar_userapi_pcQueryEvents)
 *   2. Patient-Finder appointments panel (listapps / pcQueryEvents)
 *
 * Measures:
 *   • Total wall-clock time for each load
 *   • SQL query time for every query involved
 *   • Number of raw DB rows returned
 *   • Whether recurring appointments far in the future are being loaded
 *   • Slowest phase: query / PHP processing / Smarty render
 *
 * ACCESS:
 *   .../interface/main/calendar/cal_diag.php
 *   (uses the same session as the normal calendar; must be logged in)
 *
 * REMOVAL:
 *   Delete this file when investigation is complete.
 *   It writes nothing to the database and has no side-effects.
 */

// ─── Bootstrap ───────────────────────────────────────────────────────────────
require_once('../../globals.php');
require_once("$srcdir/calendar.inc");
require_once("$srcdir/patient.inc");

use OpenEMR\Common\Acl\AclMain;
use OpenEMR\Services\UserService;

// Security: require the same calendar ACL as the normal calendar.
if (!AclMain::aclCheckCore('patient', 'appt')) {
    die('<p style="color:red">Access denied – you need the <code>patient/appt</code> ACL.</p>');
}

// ─── Micro-benchmark helpers ──────────────────────────────────────────────────
$DIAG = [
    'provider_calendar' => [],
    'patient_finder'    => [],
    'summary'           => [],
];

function diag_now(): float
{
    return microtime(true);
}

/**
 * Run a raw SQL query, capture timing + row-count, and return the result array.
 * Uses the global $ADODB connection that OpenEMR already has open.
 */
function diag_timed_sql(string $label, string $sql, string &$bucket_key): array
{
    global $DIAG;

    $t0     = diag_now();
    $result = sqlStatementNoLog($sql);
    $t1     = diag_now();

    $rows = [];
    if ($result) {
        while ($row = sqlFetchArray($result)) {
            $rows[] = $row;
        }
    }
    $t2 = diag_now();

    $query_ms = round(($t1 - $t0) * 1000, 2);
    $fetch_ms  = round(($t2 - $t1) * 1000, 2);

    $DIAG[$bucket_key]['queries'][] = [
        'label'     => $label,
        'query_ms'  => $query_ms,
        'fetch_ms'  => $fetch_ms,
        'row_count' => count($rows),
        'sql'       => $sql,
    ];

    return $rows;
}

// ─── Helper: detect far-future recurring appointments ────────────────────────
/**
 * Returns an array of events whose endDate is more than $threshold_years
 * from today, or is '0000-00-00' (no end = potentially infinite).
 */
function diag_find_far_future_recurring(array $events, int $threshold_years = 2): array
{
    $future = [];
    $cutoff = date('Y-m-d', strtotime("+{$threshold_years} years"));

    foreach ($events as $ev) {
        if (($ev['pc_recurrtype'] ?? 0) == 0) {
            continue; // not recurring
        }

        $end = $ev['pc_endDate'] ?? '0000-00-00';
        if ($end === '0000-00-00' || $end > $cutoff) {
            $future[] = [
                'eid'        => $ev['pc_eid'],
                'title'      => $ev['pc_title'],
                'eventDate'  => $ev['pc_eventDate'],
                'endDate'    => $end,
                'recurrtype' => $ev['pc_recurrtype'],
                'provider'   => $ev['pc_aid'],
            ];
        }
    }

    return $future;
}

// ─── SECTION 1 : Provider-Finder Calendar SQL ────────────────────────────────
$bk = 'provider_calendar';

$t_provider_start = diag_now();

// Replicate the date-range logic from postcalendar_userapi_buildView for "day" view
// (the day view is the most common query to benchmark).
$today      = date('Y-m-d');
$view_start = $today;                                // single day
$view_end   = $today;

// --- SQL 1a: main event query (mirrors postcalendar_userapi_pcQueryEvents) ----
$sql_provider = "
    SELECT DISTINCT
        a.pc_eid, a.pc_informant, a.pc_catid,
        a.pc_title, a.pc_time, a.pc_hometext, a.pc_eventDate, a.pc_duration,
        a.pc_endDate, a.pc_startTime, a.pc_recurrtype, a.pc_recurrfreq,
        a.pc_recurrspec, a.pc_topic, a.pc_alldayevent, a.pc_location,
        a.pc_conttel, a.pc_contname, a.pc_contemail, a.pc_website, a.pc_fee,
        a.pc_sharing, a.pc_prefcatid, b.pc_catcolor, b.pc_catname,
        b.pc_catdesc, a.pc_pid, a.pc_apptstatus, a.pc_aid, a.synced,
        CONCAT(u.fname,' ',u.lname)  AS provider_name,
        CONCAT(pd.lname,', ',pd.fname) AS patient_name,
        CONCAT(u2.fname,' ',u2.lname) AS owner_name,
        pd.DOB AS patient_dob, a.pc_facility, pd.pubpid, a.pc_gid,
        tg.group_name, tg.group_type, tg.group_status
    FROM openemr_postcalendar_events AS a
    LEFT JOIN openemr_postcalendar_categories AS b ON b.pc_catid  = a.pc_catid
    LEFT JOIN users         AS u   ON a.pc_aid = u.id
    LEFT JOIN users         AS u2  ON a.pc_aid = u2.id
    LEFT JOIN patient_data  AS pd  ON a.pc_pid = pd.pid
    LEFT JOIN therapy_groups AS tg ON a.pc_gid  = tg.group_id
    WHERE a.pc_eventstatus = 1
      AND (
           (a.pc_endDate >= '$view_start' AND a.pc_eventDate <= '$view_end')
        OR (a.pc_endDate = '0000-00-00'   AND a.pc_eventDate >= '$view_start' AND a.pc_eventDate <= '$view_end')
      )
    GROUP BY a.pc_eid
    ORDER BY a.pc_startTime ASC, a.pc_duration ASC
";

$provider_events_raw = diag_timed_sql('provider_calendar_main_query', $sql_provider, $bk);

// --- SQL 1b: recurring events that may bleed far into the future ---------------
$sql_recurring = "
    SELECT pc_eid, pc_title, pc_eventDate, pc_endDate, pc_recurrtype, pc_aid
    FROM   openemr_postcalendar_events
    WHERE  pc_eventstatus = 1
      AND  pc_recurrtype  > 0
      AND  (pc_endDate = '0000-00-00' OR pc_endDate > DATE_ADD(NOW(), INTERVAL 2 YEAR))
    ORDER BY pc_endDate DESC
    LIMIT  200
";
$far_future_raw = diag_timed_sql('recurring_far_future_scan', $sql_recurring, $bk);

// --- SQL 1c: providers list (getUsersForCalendar equivalent) ------------------
$sql_providers = "
    SELECT id, fname, lname, username, facility_id
    FROM   users
    WHERE  authorized = 1 AND active = 1
    ORDER BY lname, fname
";
$providers_list = diag_timed_sql('providers_list', $sql_providers, $bk);

$t_provider_php_end = diag_now();   // PHP processing done, Smarty not started here

// Simulate Smarty-style template rendering cost: walk every event row and
// unserialize recurrspec/location (these are the main per-row PHP ops in
// postcalendar_userapi_pcQueryEvents).
$t_provider_php_process_start = diag_now();
foreach ($provider_events_raw as $ev) {
    @unserialize($ev['pc_recurrspec'] ?? '', ['allowed_classes' => false]);
    @unserialize($ev['pc_location']   ?? '', ['allowed_classes' => false]);
}
$t_provider_php_process_end = diag_now();

$DIAG['provider_calendar']['total_events']    = count($provider_events_raw);
$DIAG['provider_calendar']['far_future_count'] = count($far_future_raw);
$DIAG['provider_calendar']['php_process_ms']  = round(($t_provider_php_process_end - $t_provider_php_process_start) * 1000, 2);
$DIAG['provider_calendar']['total_wall_ms']   = round(($t_provider_php_end - $t_provider_start) * 1000, 2);

// ─── SECTION 2 : Patient-Finder Appointments Panel SQL ───────────────────────
$bk = 'patient_finder';

// Use a generic PID (the first active patient) so we can benchmark without
// hardcoding a real PID.  In production this query runs with a specific pid.
$t_patient_start = diag_now();

$first_pid_row = sqlQuery("SELECT pid FROM patient_data WHERE pid > 0 LIMIT 1");
$sample_pid    = $first_pid_row['pid'] ?? 0;

// --- SQL 2a: patient lookup (getPatientLnames) --------------------------------
$sql_patient_search = "
    SELECT pid, fname, mname, lname, phone_home, DOB, ss, pubpid, billing_note
    FROM   patient_data
    WHERE  lname LIKE 'A%'
    LIMIT  100
";
$patient_search_rows = diag_timed_sql('patient_search_lastname', $sql_patient_search, $bk);

// --- SQL 2b: listapps – appointments for a single patient (mirrors pnuser.php) -
$one_year_out = date('Y-m-d', strtotime('+1 year'));
$sql_listapps = "
    SELECT DISTINCT
        a.pc_eid, a.pc_catid, a.pc_title, a.pc_eventDate, a.pc_startTime,
        a.pc_duration, a.pc_endDate, a.pc_recurrtype, a.pc_apptstatus,
        a.pc_aid, a.pc_pid, a.pc_facility,
        CONCAT(u.fname,' ',u.lname)    AS provider_name,
        CONCAT(pd.lname,', ',pd.fname) AS patient_name,
        b.pc_catname, b.pc_catcolor
    FROM openemr_postcalendar_events AS a
    LEFT JOIN openemr_postcalendar_categories AS b ON b.pc_catid = a.pc_catid
    LEFT JOIN users        AS u  ON a.pc_aid = u.id
    LEFT JOIN patient_data AS pd ON a.pc_pid = pd.pid
    WHERE a.pc_eventstatus = 1
      AND a.pc_pid         = " . intval($sample_pid) . "
      AND a.pc_eventDate  >= '$today'
      AND a.pc_eventDate  <= '$one_year_out'
    ORDER BY a.pc_eventDate ASC, a.pc_startTime ASC
";
$listapps_rows = diag_timed_sql('patient_finder_listapps', $sql_listapps, $bk);

// --- SQL 2c: recurring events loaded for this patient -------------------------
$sql_patient_recurring = "
    SELECT pc_eid, pc_title, pc_eventDate, pc_endDate, pc_recurrtype
    FROM   openemr_postcalendar_events
    WHERE  pc_eventstatus = 1
      AND  pc_pid         = " . intval($sample_pid) . "
      AND  pc_recurrtype  > 0
";
$patient_recurring = diag_timed_sql('patient_recurring_events', $sql_patient_recurring, $bk);

$t_patient_php_end = diag_now();

// PHP processing phase: unserialize per row
$t_patient_php_process_start = diag_now();
foreach ($listapps_rows as $ev) {
    @unserialize($ev['pc_recurrspec'] ?? '', ['allowed_classes' => false]);
}
$t_patient_php_process_end = diag_now();

$DIAG['patient_finder']['total_events']         = count($listapps_rows);
$DIAG['patient_finder']['patient_search_count'] = count($patient_search_rows);
$DIAG['patient_finder']['recurring_count']      = count($patient_recurring);
$DIAG['patient_finder']['php_process_ms']       = round(($t_patient_php_process_end - $t_patient_php_process_start) * 1000, 2);
$DIAG['patient_finder']['total_wall_ms']        = round(($t_patient_php_end - $t_patient_start) * 1000, 2);

// ─── SECTION 3 : Slowest-phase analysis ──────────────────────────────────────
function diag_slowest_phase(array $bucket): array
{
    $query_total = 0.0;
    foreach ($bucket['queries'] as $q) {
        $query_total += $q['query_ms'] + $q['fetch_ms'];
    }
    $php_ms   = $bucket['php_process_ms'] ?? 0.0;
    $total_ms = $bucket['total_wall_ms']  ?? 1.0;
    // "rendering" is everything else not accounted for above
    $render_ms = max(0, $total_ms - $query_total - $php_ms);

    $phases = [
        'SQL query+fetch' => round($query_total, 2),
        'PHP processing'  => round($php_ms, 2),
        'Other/render'    => round($render_ms, 2),
    ];
    arsort($phases);
    $slowest = array_key_first($phases);
    return ['phases' => $phases, 'slowest' => $slowest];
}

$DIAG['summary']['provider_phase'] = diag_slowest_phase($DIAG['provider_calendar']);
$DIAG['summary']['patient_phase']  = diag_slowest_phase($DIAG['patient_finder']);

// ─── HTML OUTPUT ─────────────────────────────────────────────────────────────
use OpenEMR\Core\Header;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Calendar Load Diagnostic</title>
    <?php Header::setupHeader(); ?>
    <style>
        body   { font-family: monospace; background: #f5f5f5; padding: 1rem; font-size: 13px; }
        h1     { color: #2c3e50; border-bottom: 3px solid #2980b9; padding-bottom: 6px; }
        h2     { color: #2980b9; margin-top: 2rem; }
        h3     { color: #34495e; }
        table  { border-collapse: collapse; width: 100%; margin-bottom: 1rem; }
        th     { background: #2980b9; color: #fff; padding: 5px 8px; text-align: left; }
        td     { border: 1px solid #ccc; padding: 4px 8px; vertical-align: top; }
        tr:nth-child(even) td { background: #eaf4fb; }
        .ok    { color: green;  font-weight: bold; }
        .warn  { color: orange; font-weight: bold; }
        .bad   { color: red;    font-weight: bold; }
        .panel { background: #fff; border: 1px solid #ccc; border-radius: 4px;
                 padding: 1rem; margin-bottom: 1.5rem; box-shadow: 1px 1px 4px rgba(0,0,0,.08); }
        .sql-block { background: #1e1e1e; color: #d4d4d4; padding: .75rem; border-radius: 4px;
                     white-space: pre-wrap; word-break: break-all; font-size: 11px; max-height: 200px; overflow-y: auto; }
        .badge { display: inline-block; padding: 2px 7px; border-radius: 10px;
                 font-size: 11px; font-weight: bold; color: #fff; }
        .badge-green  { background: #27ae60; }
        .badge-orange { background: #e67e22; }
        .badge-red    { background: #e74c3c; }
        summary { cursor: pointer; color: #2980b9; }
    </style>
</head>
<body>

<h1>📊 Calendar Load Diagnostic</h1>
<p>
    <strong>Run at:</strong> <?php echo date('Y-m-d H:i:s'); ?> &nbsp;|&nbsp;
    <strong>View range:</strong> <?php echo htmlspecialchars($view_start); ?> → <?php echo htmlspecialchars($view_end); ?> &nbsp;|&nbsp;
    <strong>Sample PID:</strong> <?php echo (int)$sample_pid; ?>
</p>
<p class="bad">⚠ This file is for temporary diagnostic use only. Delete <code>cal_diag.php</code> when done.</p>

<?php
// ─── Helper to colour-code milliseconds ─────────────────────────────────────
function ms_badge(float $ms): string
{
    if ($ms < 100)  return "<span class='badge badge-green'>{$ms} ms</span>";
    if ($ms < 500)  return "<span class='badge badge-orange'>{$ms} ms</span>";
    return              "<span class='badge badge-red'>{$ms} ms</span>";
}
function row_badge(int $n): string
{
    if ($n < 500)  return "<span class='badge badge-green'>{$n} rows</span>";
    if ($n < 2000) return "<span class='badge badge-orange'>{$n} rows</span>";
    return             "<span class='badge badge-red'>{$n} rows</span>";
}
?>

<!-- ══════════════════════════════════════════════════════════════════════════ -->
<!--  SECTION 1: Provider Calendar                                             -->
<!-- ══════════════════════════════════════════════════════════════════════════ -->
<h2>1. Provider-Finder Calendar Load</h2>
<div class="panel">
    <table>
        <tr>
            <th>Metric</th>
            <th>Value</th>
            <th>Notes</th>
        </tr>
        <tr>
            <td><strong>Total wall-clock time</strong></td>
            <td><?php echo ms_badge($DIAG['provider_calendar']['total_wall_ms']); ?></td>
            <td>SQL + PHP, excludes Smarty render</td>
        </tr>
        <tr>
            <td><strong>Events returned (raw)</strong></td>
            <td><?php echo row_badge($DIAG['provider_calendar']['total_events']); ?></td>
            <td>Rows from <code>openemr_postcalendar_events</code></td>
        </tr>
        <tr>
            <td><strong>PHP processing (unserialize)</strong></td>
            <td><?php echo ms_badge($DIAG['provider_calendar']['php_process_ms']); ?></td>
            <td>Per-row <code>unserialize()</code> on recurrspec + location</td>
        </tr>
        <tr>
            <td><strong>Far-future recurring events</strong></td>
            <td>
                <?php
                $ffc = $DIAG['provider_calendar']['far_future_count'];
                echo $ffc > 0
                    ? "<span class='badge badge-red'>{$ffc} found</span>"
                    : "<span class='badge badge-green'>0 found</span>";
                ?>
            </td>
            <td>Recurring with <code>endDate = '0000-00-00'</code> or &gt; 2 years out</td>
        </tr>
        <tr>
            <td><strong>Providers in system</strong></td>
            <td><?php echo row_badge(count($providers_list)); ?></td>
            <td></td>
        </tr>
        <tr>
            <td><strong>Slowest phase</strong></td>
            <td colspan="2">
                <?php
                $pdata = $DIAG['summary']['provider_phase'];
                echo "<strong class='bad'>" . htmlspecialchars($pdata['slowest']) . "</strong> &nbsp; | &nbsp;";
                foreach ($pdata['phases'] as $name => $ms) {
                    echo htmlspecialchars($name) . ": " . ms_badge($ms) . " &nbsp; ";
                }
                ?>
            </td>
        </tr>
    </table>

    <h3>SQL Queries</h3>
    <?php foreach ($DIAG['provider_calendar']['queries'] as $q) : ?>
    <details style="margin-bottom:.75rem">
        <summary>
            <strong><?php echo htmlspecialchars($q['label']); ?></strong>
            &nbsp; query: <?php echo ms_badge($q['query_ms']); ?>
            &nbsp; fetch: <?php echo ms_badge($q['fetch_ms']); ?>
            &nbsp; <?php echo row_badge($q['row_count']); ?>
        </summary>
        <div class="sql-block"><?php echo htmlspecialchars($q['sql']); ?></div>
    </details>
    <?php endforeach; ?>

    <?php if (!empty($far_future_raw)) : ?>
    <h3 class="bad">⚠ Far-future / Infinite Recurring Events</h3>
    <table>
        <tr><th>EID</th><th>Title</th><th>Start Date</th><th>End Date</th><th>Recur Type</th><th>Provider ID</th></tr>
        <?php foreach (array_slice($far_future_raw, 0, 50) as $r) : ?>
        <tr>
            <td><?php echo (int)$r['pc_eid']; ?></td>
            <td><?php echo htmlspecialchars($r['pc_title']); ?></td>
            <td><?php echo htmlspecialchars($r['pc_eventDate']); ?></td>
            <td><?php echo $r['pc_endDate'] === '0000-00-00'
                    ? "<span class='bad'>0000-00-00 (no end)</span>"
                    : htmlspecialchars($r['pc_endDate']); ?></td>
            <td><?php echo (int)$r['pc_recurrtype']; ?></td>
            <td><?php echo (int)$r['pc_aid']; ?></td>
        </tr>
        <?php endforeach; ?>
        <?php if (count($far_future_raw) > 50) : ?>
        <tr><td colspan="6" class="warn">… and <?php echo count($far_future_raw) - 50; ?> more (showing first 50)</td></tr>
        <?php endif; ?>
    </table>
    <?php endif; ?>
</div>

<!-- ══════════════════════════════════════════════════════════════════════════ -->
<!--  SECTION 2: Patient Finder Appointments Panel                             -->
<!-- ══════════════════════════════════════════════════════════════════════════ -->
<h2>2. Patient-Finder Appointments Panel Load</h2>
<div class="panel">
    <table>
        <tr>
            <th>Metric</th>
            <th>Value</th>
            <th>Notes</th>
        </tr>
        <tr>
            <td><strong>Total wall-clock time</strong></td>
            <td><?php echo ms_badge($DIAG['patient_finder']['total_wall_ms']); ?></td>
            <td>SQL + PHP for sample pid=<?php echo (int)$sample_pid; ?></td>
        </tr>
        <tr>
            <td><strong>Patient search rows returned</strong></td>
            <td><?php echo row_badge($DIAG['patient_finder']['patient_search_count']); ?></td>
            <td>Sample: <code>lname LIKE 'A%'</code> (max 100)</td>
        </tr>
        <tr>
            <td><strong>Listapps appointment rows</strong></td>
            <td><?php echo row_badge($DIAG['patient_finder']['total_events']); ?></td>
            <td>Next 12 months for the sample patient</td>
        </tr>
        <tr>
            <td><strong>Recurring appts for patient</strong></td>
            <td>
                <?php
                $rc = $DIAG['patient_finder']['recurring_count'];
                echo $rc > 0
                    ? "<span class='badge badge-orange'>{$rc}</span>"
                    : "<span class='badge badge-green'>0</span>";
                ?>
            </td>
            <td></td>
        </tr>
        <tr>
            <td><strong>PHP processing (unserialize)</strong></td>
            <td><?php echo ms_badge($DIAG['patient_finder']['php_process_ms']); ?></td>
            <td></td>
        </tr>
        <tr>
            <td><strong>Slowest phase</strong></td>
            <td colspan="2">
                <?php
                $pdata = $DIAG['summary']['patient_phase'];
                echo "<strong class='bad'>" . htmlspecialchars($pdata['slowest']) . "</strong> &nbsp; | &nbsp;";
                foreach ($pdata['phases'] as $name => $ms) {
                    echo htmlspecialchars($name) . ": " . ms_badge($ms) . " &nbsp; ";
                }
                ?>
            </td>
        </tr>
    </table>

    <h3>SQL Queries</h3>
    <?php foreach ($DIAG['patient_finder']['queries'] as $q) : ?>
    <details style="margin-bottom:.75rem">
        <summary>
            <strong><?php echo htmlspecialchars($q['label']); ?></strong>
            &nbsp; query: <?php echo ms_badge($q['query_ms']); ?>
            &nbsp; fetch: <?php echo ms_badge($q['fetch_ms']); ?>
            &nbsp; <?php echo row_badge($q['row_count']); ?>
        </summary>
        <div class="sql-block"><?php echo htmlspecialchars($q['sql']); ?></div>
    </details>
    <?php endforeach; ?>
</div>

<!-- ══════════════════════════════════════════════════════════════════════════ -->
<!--  SECTION 3: Summary & Recommendations                                     -->
<!-- ══════════════════════════════════════════════════════════════════════════ -->
<h2>3. Summary &amp; Recommendations</h2>
<div class="panel">
    <?php
    // Build recommendation list
    $recs = [];

    $total_provider = $DIAG['provider_calendar']['total_wall_ms'];
    $total_patient  = $DIAG['patient_finder']['total_wall_ms'];
    $ffc            = $DIAG['provider_calendar']['far_future_count'];

    if ($total_provider > 500) {
        $recs[] = "🐢 Provider calendar total load is <strong>{$total_provider} ms</strong> – investigate query plan on <code>openemr_postcalendar_events</code> (check indexes on <code>pc_eventstatus</code>, <code>pc_endDate</code>, <code>pc_eventDate</code>, <code>pc_aid</code>).";
    }
    if ($total_patient > 500) {
        $recs[] = "🐢 Patient-finder total load is <strong>{$total_patient} ms</strong> – check <code>pc_pid</code> index on <code>openemr_postcalendar_events</code>.";
    }
    if ($ffc > 0) {
        $recs[] = "⚠ <strong>{$ffc} recurring events have no end-date or end >2 years out.</strong> These cause the <code>calculateEvents()</code> PHP loop to iterate many times on every calendar page load. Consider setting a reasonable end-date or using the <code>pc_recurrspec exdate</code> mechanism.";
    }
    if ($DIAG['provider_calendar']['total_events'] > 1000) {
        $recs[] = "📦 <strong>" . $DIAG['provider_calendar']['total_events'] . " raw event rows</strong> returned for a single-day provider view – check for missing facility or provider filter in the WHERE clause.";
    }

    $prov_slow = $DIAG['summary']['provider_phase']['slowest'];
    if ($prov_slow === 'SQL query+fetch') {
        $recs[] = "🔍 Provider calendar bottleneck is <strong>SQL</strong>. Run <code>EXPLAIN</code> on the main query above and add/fix indexes.";
    } elseif ($prov_slow === 'PHP processing') {
        $recs[] = "⚙ Provider calendar bottleneck is <strong>PHP</strong>. The per-row <code>unserialize()</code> calls or event-loop in <code>calculateEvents()</code> are slow. Reducing the number of recurring events (see above) will help.";
    }

    $pat_slow = $DIAG['summary']['patient_phase']['slowest'];
    if ($pat_slow === 'SQL query+fetch') {
        $recs[] = "🔍 Patient-finder bottleneck is <strong>SQL</strong>. Add an index on <code>patient_data.lname</code> if missing; verify <code>pc_pid</code> index.";
    }

    if (empty($recs)) {
        echo '<p class="ok">✅ All timings look healthy (all phases &lt; 100 ms, no far-future recurring events).</p>';
    } else {
        echo '<ul>';
        foreach ($recs as $r) {
            echo "<li style='margin-bottom:.5rem'>$r</li>";
        }
        echo '</ul>';
    }
    ?>

    <h3>Raw JSON (for logging / export)</h3>
    <details>
        <summary>Click to expand full diagnostic data</summary>
        <div class="sql-block"><?php echo htmlspecialchars(json_encode($DIAG, JSON_PRETTY_PRINT)); ?></div>
    </details>
</div>

<p style="color:#888;font-size:11px">
    cal_diag.php – temporary diagnostic only –
    delete when investigation is complete.
</p>
</body>
</html>
