<?php

/**
 * Cross-patient attendance rows from therapy_groups_participant_attendance (same lineage as Progress Report /
 * generate_report.php). Links calendar events via form_groups_encounter.appt_id → openemr_postcalendar_events.pc_eid.
 *
 * @package OpenEMR
 */

require_once(dirname(__FILE__) . "/../../globals.php");
require_once($GLOBALS['srcdir'] . "/options.inc.php");
require_once(dirname(__FILE__) . "/pat_attendance_columns.inc.php");

use OpenEMR\Common\Acl\AclMain;
use OpenEMR\Common\Csrf\CsrfUtils;
use OpenEMR\Core\Header;
use OpenEMR\OeUI\OemrUI;

if (
    !AclMain::aclCheckCore('patients', 'appt', '', ['view','write','wsome'])
    && !AclMain::aclCheckCore('groups', 'glog', '', ['view'])
) {
    echo xlt('Not authorized');
    exit;
}

if (!sqlNumRows(sqlStatement("SHOW TABLES LIKE 'patient_attendance_list_prefs'"))) {
    sqlStatement(
        "CREATE TABLE IF NOT EXISTS `patient_attendance_list_prefs` (
          `user_id` bigint(20) NOT NULL,
          `prefs_json` mediumtext NOT NULL,
          PRIMARY KEY (`user_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
}

$user_id = (int) ($_SESSION['authUserID'] ?? 0);
$prefRow = $user_id > 0 ? sqlQuery(
    "SELECT prefs_json FROM patient_attendance_list_prefs WHERE user_id = ?",
    [$user_id]
) : null;
$prefsDecoded = [];
if (is_array($prefRow) && !empty($prefRow['prefs_json'])) {
    $prefsDecoded = json_decode((string) $prefRow['prefs_json'], true);
    if (!is_array($prefsDecoded)) {
        $prefsDecoded = [];
    }
}

$colTitles = patAttendanceListColumnTitles();
$colVisible = [];
foreach (array_keys($colTitles) as $k) {
    // Default visible when no prefs saved
    $colVisible[$k] = !array_key_exists($k, $prefsDecoded)
        ? 1
        : (int) !empty($prefsDecoded[$k]);
}

$visibleOrderedKeys = patAttendanceVisibleOrderedKeys($colVisible);
$sortColIndex = 0;
foreach ($visibleOrderedKeys as $i => $k) {
    if ($k === 'session_date_day') {
        $sortColIndex = $i;
        break;
    }
}

$dtColsJson = '';
foreach ($visibleOrderedKeys as $k) {
    if ($dtColsJson !== '') {
        $dtColsJson .= ",\n        ";
    }
    $dtColsJson .= '{"sName": ' . json_encode($k, JSON_UNESCAPED_UNICODE) . '}';
}

if ($dtColsJson !== '') {
    $dtColsJson .= ",\n        ";
}

$dtColsJson .= '{"sName": "_action_"}';

if ($visibleOrderedKeys !== []) {
    $orderJson = json_encode([[(int) $sortColIndex, 'desc']]);
} else {
    $orderJson = '[]';
}

$dlgUrlBase = $GLOBALS['webroot'] . '/interface/main/calendar/add_edit_event.php';

$arrOeUiSettings = [
    'heading_title' => xl('Patient attendance'),
    'include_patient_name' => false,
    'expandable' => false,
    'expandable_files' => [],
    'action' => '',
    'action_title' => '',
    'action_href' => '',
    'show_help_icon' => false,
];
$oemr_ui = new OemrUI($arrOeUiSettings);
$loading = "<div class=\"spinner-border\" role=\"status\"><span class=\"sr-only\">" . xlt('Loading') . "...</span></div>";
?>
<!DOCTYPE html>
<html>
<head>
    <?php Header::setupHeader(['common', 'datatables', 'datatables-dt', 'datatables-bs']); ?>
    <title><?php echo xlt('Patient attendance'); ?></title>
    <style>
        div.dataTables_wrapper div.dataTables_processing {
            width: auto;
            margin: 0;
            color: var(--danger);
        }

        div.dataTables_length select {
            width: auto !important;
            min-width: 4rem;
        }
    </style>
    <script>
        var patAttendanceColVisible = <?php echo json_encode($colVisible); ?>;
        var patAttendanceCalendarBaseUrl = <?php echo json_encode($dlgUrlBase, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

        $(function () {
            var serverUrl = "patient_attendance_ajax.php?csrf_token_form=" + <?php echo js_url(CsrfUtils::collectCsrfToken()); ?>;
            var patAttActionCol = <?php echo (int) count($visibleOrderedKeys); ?>;
            var oTable = $("#pat_attendance_table").dataTable({
                processing: true,
                serverSide: true,
                sAjaxSource: serverUrl,
                fnServerParams: function (aoData) {
                    aoData.push({ name: 'colvis', value: JSON.stringify(patAttendanceColVisible) });
                },
                columns: [
                    <?php echo $dtColsJson; ?>
                ],
                order: <?php echo $orderJson; ?>,
                lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
                pageLength: 25,
                columnDefs: [
                    {
                        targets: patAttActionCol,
                        orderable: false,
                        searchable: false,
                        render: function (data, type) {
                            var d = (data == null || data === '') ? '' : data;
                            if (type === 'display' || type === 'filter') {
                                return d;
                            }
                            if (type === 'sort' || type === 'type') {
                                return '';
                            }
                            try {
                                return $('<div />').append($.parseHTML(d, null, false)).text().trim();
                            } catch (e) {
                                return '';
                            }
                        }
                    }
                ],
                <?php $translationsDatatablesOverride = array('processing' => $loading); ?>
                <?php require($GLOBALS['srcdir'] . '/js/xl/datatables-net.js.php'); ?>
            });

            $(document).off('click.patAttEvt').on(
                'click.patAttEvt',
                '#pat_attendance_table_wrapper .btn-view-event, #pat_attendance_table .btn-view-event',
                function () {
                var eid = $(this).attr('data-eid');
                var baseUrl = patAttendanceCalendarBaseUrl;
                if (!eid) {
                    return;
                }
                if (!window.top || typeof top.restoreSession !== 'function') {
                    window.open(baseUrl + '?eid=' + encodeURIComponent(eid), '_blank', 'noopener');
                    return;
                }
                top.restoreSession();
                if (typeof dlgopen === 'function') {
                    dlgopen(
                        baseUrl + '?eid=' + encodeURIComponent(eid),
                        '_blank',
                        1024,
                        760,
                        '',
                        <?php echo js_escape(xl('Edit event')); ?>
                    );
                } else {
                    window.open(baseUrl + '?eid=' + encodeURIComponent(eid), '_blank', 'noopener');
                }
            });
        });
    </script>
</head>
<body>
<div class="<?php echo attr($oemr_ui->oeContainer()); ?> mt-3">
    <?php echo $oemr_ui->pageHeading() . "\n"; ?>

    <?php if (!empty($_GET['pat_att_saved'])) { ?>
        <div class="alert alert-success"><?php echo xlt('Column settings saved.'); ?></div>
    <?php } elseif (!empty($_GET['pat_att_err'])) { ?>
        <div class="alert alert-warning"><?php echo xlt('Could not save column settings.'); ?></div>
    <?php } ?>

    <div class="mb-3 d-flex gap-2 flex-wrap align-items-center">
        <button type="button" class="btn btn-secondary" onclick="history.back();">
            <?php echo xlt('Back'); ?>
        </button> &nbsp;&nbsp;&nbsp;&nbsp;
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#patientAttendanceColsModal">
            <?php echo xlt('Select columns'); ?>
        </button>
        <span class="small text-muted">
            <?php echo text(xlt(' Source') . ': therapy_groups_participant_attendance / group attendance forms'); ?>
        </span>
    </div>

    <div class="table-responsive card p-2">
        <table class="table table-sm table-striped display" id="pat_attendance_table" style="width:100%">
            <thead class="thead-light">
                <tr>
                    <?php if (!empty($colVisible['patient_name'])) { ?>
                        <th><?php echo xlt('Patient'); ?></th>
                    <?php } ?>
                    <?php if (!empty($colVisible['pid'])) { ?>
                        <th><?php echo xlt('PID'); ?></th>
                    <?php } ?>
                    <?php if (!empty($colVisible['row_id'])) { ?>
                        <th><?php echo xlt('Id'); ?></th>
                    <?php } ?>
                    <?php if (!empty($colVisible['session_date_day'])) { ?>
                        <th><?php echo xlt('Last session date'); ?> / <?php echo xlt('Day'); ?></th>
                    <?php } ?>
                    <?php if (!empty($colVisible['status_excuse'])) { ?>
                        <th><?php echo xlt('Status'); ?> / <?php echo xlt('Excuse'); ?></th>
                    <?php } ?>
                    <?php if (!empty($colVisible['session_purpose'])) { ?>
                        <th><?php echo xlt('Session purpose'); ?></th>
                    <?php } ?>
                    <?php if (!empty($colVisible['last_session_purpose'])) { ?>
                        <th><?php echo xlt('Last session purpose'); ?></th>
                    <?php } ?>
                    <?php if (!empty($colVisible['treatment_plan'])) { ?>
                        <th><?php echo xlt('Treatment plan'); ?></th>
                    <?php } ?>
                    <?php if (!empty($colVisible['group_name'])) { ?>
                        <th><?php echo xlt('Group'); ?></th>
                    <?php } ?>
                    <th><?php echo xlt('Action (view event form)'); ?></th>
                </tr>
            </thead>
            <tbody>
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="patientAttendanceColsModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><?php echo xlt('Select columns to show'); ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?php echo xla('Close'); ?>"></button>
            </div>
            <form method="post" action="save_patient_attendance_columns.php">
                <input type="hidden" name="csrf_token_form" value="<?php echo attr(CsrfUtils::collectCsrfToken()); ?>" />
                <div class="modal-body row">
                    <?php foreach ($colTitles as $key => $enTitle) {
                        $checked = !empty($colVisible[$key]);
                        ?>
                        <div class="col-md-6 mb-2">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox"
                                    name="columns[]" id="pat_att_<?php echo attr($key); ?>"
                                    value="<?php echo attr($key); ?>" <?php echo $checked ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="pat_att_<?php echo attr($key); ?>">
                                    <?php echo xlt($enTitle); ?>
                                </label>
                            </div>
                        </div>
                    <?php } ?>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <?php echo xlt('Close'); ?>
                    </button>
                    <button type="submit" class="btn btn-primary"><?php echo xlt('Save'); ?></button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php echo $oemr_ui->oeBelowContainerDiv(); ?>
</body>
</html>
