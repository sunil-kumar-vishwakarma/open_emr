<?php

/**
 * Read-only demographics for embedding in the add/edit appointment dialog (iframe).
 * - "Patient" snapshot row (matches clinic popup: incl. fields often hidden with uor=0 in layout display)
 * - Full DEM tabs (Patient, Contact, Choices, …)
 *
 * @package openemr
 */

require_once(__DIR__ . '/../../globals.php');
require_once($GLOBALS['srcdir'] . '/patient.inc');
require_once($GLOBALS['srcdir'] . '/options.inc.php');
require_once($GLOBALS['srcdir'] . '/pid.inc');

use OpenEMR\Common\Acl\AclMain;
use OpenEMR\Common\Twig\TwigContainer;
use OpenEMR\Core\Header;
use OpenEMR\Events\PatientDemographics\ViewEvent;

/**
 * @param array $patientRow
 * @param array $layoutRow layout_options row
 */
function appt_demo_panel_field_html($patientRow, $layoutRow)
{
    $layoutRow['form_id'] = 'DEM';
    $fid = $layoutRow['field_id'] ?? '';
    $val = $patientRow[$fid] ?? '';
    ob_start();
    generate_display_field($layoutRow, $val);
    return ob_get_clean();
}

/**
 * @return array{0: ?array, 1: ?array} therapy field, patient-status field
 */
function appt_demo_panel_find_special_layout_fields()
{
    $therapy = sqlQuery(
        "SELECT * FROM layout_options WHERE form_id = 'DEM' AND field_id != '' AND uor > 0 AND ( " .
        "LOWER(COALESCE(title,'')) LIKE '%therapy%' OR LOWER(COALESCE(title,'')) LIKE '%intend to pay%' OR " .
        "LOWER(COALESCE(description,'')) LIKE '%therapy%' OR LOWER(COALESCE(description,'')) LIKE '%pay for your therapy%' " .
        ") ORDER BY seq LIMIT 1"
    );
    $pstatus = sqlQuery(
        "SELECT * FROM layout_options WHERE form_id = 'DEM' AND field_id != '' AND uor > 0 AND ( " .
        "LOWER(COALESCE(title,'')) LIKE '%patient status%' OR LOWER(COALESCE(title,'')) LIKE '%client status%' OR " .
        "LOWER(COALESCE(field_id,'')) LIKE '%patient_status%' OR LOWER(COALESCE(field_id,'')) LIKE '%pt_status%' " .
        ") ORDER BY seq LIMIT 1"
    );

    return [$therapy ?: null, $pstatus ?: null];
}

$requestPid = isset($_GET['pid']) ? (int) $_GET['pid'] : 0;

if ($requestPid < 1) {
    ?>
<!DOCTYPE html>
<html>
<head>
    <?php Header::setupHeader(['common']); ?>
    <title><?php echo xlt('Patient'); ?></title>
</head>
<body class="p-2">
    <p class="text-muted small mb-0"><?php echo xlt('Select a patient to view demographics.'); ?></p>
</body>
</html>
    <?php
    exit;
}

if ($requestPid != (int) ($_SESSION['pid'] ?? 0)) {
    setpid($requestPid);
}

$panelPid = (int) ($_SESSION['pid'] ?? $requestPid);

if (!AclMain::aclCheckCore('patients', 'demo')) {
    echo (new TwigContainer(null, $GLOBALS['kernel']))->getTwig()->render('core/unauthorized.html.twig', ['pageTitle' => xlt('Patient Demographics')]);
    exit;
}

$viewEvent = new ViewEvent($panelPid);
$viewEvent = $GLOBALS['kernel']->getEventDispatcher()->dispatch(ViewEvent::EVENT_HANDLE, $viewEvent, 10);
if (!$viewEvent->authorized()) {
    echo (new TwigContainer(null, $GLOBALS['kernel']))->getTwig()->render('core/unauthorized.html.twig', ['pageTitle' => xlt('Patient Demographics')]);
    exit;
}

$result = getPatientData($panelPid, "*, DATE_FORMAT(DOB,'%Y-%m-%d') as DOB_YMD");
$result2 = getEmployerData($panelPid);

if (!empty($result['squad']) && !AclMain::aclCheckCore('squads', $result['squad'])) {
    ?>
<!DOCTYPE html>
<html>
<head>
    <?php Header::setupHeader(['common']); ?>
    <title><?php echo xlt('Patient'); ?></title>
</head>
<body class="p-2">
    <p class="text-muted small mb-0"><?php echo xlt('You are not authorized to access this squad.'); ?></p>
</body>
</html>
    <?php
    exit;
}

$insPrimary = sqlQuery(
    "SELECT * FROM insurance_data WHERE pid = ? AND type = 'primary' ORDER BY date DESC LIMIT 1",
    array($panelPid)
);
if (!is_array($insPrimary)) {
    $insPrimary = [];
}

[$therapyLayout, $patientStatusLayout] = appt_demo_panel_find_special_layout_fields();
if (empty($patientStatusLayout)) {
    $patientStatusLayout = sqlQuery(
        "SELECT * FROM layout_options WHERE form_id = 'DEM' AND field_id = 'care_team_status' LIMIT 1"
    );
}

// Core DEM rows used in the snapshot
$layoutDob = sqlQuery("SELECT * FROM layout_options WHERE form_id = 'DEM' AND field_id = 'DOB' LIMIT 1");
$layoutSex = sqlQuery("SELECT * FROM layout_options WHERE form_id = 'DEM' AND field_id = 'sex' LIMIT 1");
$layoutOrient = sqlQuery("SELECT * FROM layout_options WHERE form_id = 'DEM' AND field_id = 'sexual_orientation' LIMIT 1");
$layoutPubpid = sqlQuery("SELECT * FROM layout_options WHERE form_id = 'DEM' AND field_id = 'pubpid' LIMIT 1");
$layoutMarital = sqlQuery("SELECT * FROM layout_options WHERE form_id = 'DEM' AND field_id = 'status' LIMIT 1");
$layoutPrice = sqlQuery("SELECT * FROM layout_options WHERE form_id = 'DEM' AND field_id = 'pricelevel' LIMIT 1");

$fullName = trim(
    ($result['fname'] ?? '') . ' ' . ($result['mname'] ?? '') . ' ' . ($result['lname'] ?? '')
);

?>
<!DOCTYPE html>
<html>
<head>
    <?php Header::setupHeader(['common']); ?>
    <title><?php echo xlt('Patient demographics'); ?></title>
    <?php require_once($GLOBALS['srcdir'] . '/options.js.php'); ?>
<script>
$(function () {
    tabbify();
});
</script>
<style>
    body.demographics-panel-embed {
        margin: 0;
        padding: 0.35rem 0.5rem;
        background: #fce8e6;
        overflow-x: hidden;
    }
    #DEM_container .tabNav {
        margin-bottom: 0.25rem;
    }
    .patient-panel-snapshot {
        background: #fff5f4;
        border: 1px solid var(--gray300, #ccc);
        border-radius: 4px;
        padding: 0.4rem 0.5rem;
        margin-bottom: 0.5rem;
    }
    .patient-panel-snapshot table {
        width: 100%;
    }
    .patient-panel-snapshot .label_custom {
        width: 38%;
        vertical-align: top;
        padding: 0.15rem 0.35rem 0.15rem 0;
    }
    .patient-panel-snapshot .text.data {
        vertical-align: top;
        padding: 0.15rem 0;
    }
    .patient-panel-snapshot h6 {
        font-size: 0.95rem;
        margin: 0 0 0.35rem 0;
        font-weight: 600;
    }
<?php
$grparr = [];
getLayoutProperties('DEM', $grparr, 'grp_size');
if (!empty($grparr['']['grp_size'])) {
    $FONTSIZE = round($grparr['']['grp_size'] * 1.333333);
    $FONTSIZE = round($FONTSIZE * 0.0625, 2);
    ?>
    #DEM .groupname { font-size: <?php echo attr($FONTSIZE); ?>rem; }
    #DEM .label { font-size: <?php echo attr($FONTSIZE); ?>rem; }
    #DEM .label_custom { font-size: <?php echo attr($FONTSIZE); ?>rem; }
    #DEM .data { font-size: <?php echo attr($FONTSIZE); ?>rem; }
    #DEM .data td { font-size: <?php echo attr($FONTSIZE); ?>rem; }
<?php } ?>
</style>
</head>
<body class="demographics-panel-embed">
<div class="patient-panel-snapshot">
    <h6><?php echo xlt('Patient'); ?></h6>
    <table border="0" cellpadding="0">
        <tr>
            <td class="label_custom font-weight-bold"><?php echo xlt('Name'); ?>:</td>
            <td class="text data"><?php echo text($fullName); ?></td>
        </tr>
        <?php if (!empty($layoutDob)) { ?>
        <tr>
            <td class="label_custom font-weight-bold"><?php echo text(xl_layout_label($layoutDob['title'] ?: $layoutDob['description'])); ?>:</td>
            <td class="text data"><?php echo appt_demo_panel_field_html($result, $layoutDob); ?></td>
        </tr>
        <?php } ?>
        <?php if (!empty($layoutSex)) { ?>
        <tr>
            <td class="label_custom font-weight-bold"><?php echo text(xl_layout_label($layoutSex['title'] ?: $layoutSex['description'])); ?>:</td>
            <td class="text data"><?php echo appt_demo_panel_field_html($result, $layoutSex); ?></td>
        </tr>
        <?php } ?>
        <?php if (!empty($layoutOrient)) { ?>
        <tr>
            <td class="label_custom font-weight-bold"><?php echo text(xl_layout_label($layoutOrient['title'] ?: $layoutOrient['description'])); ?>:</td>
            <td class="text data"><?php echo appt_demo_panel_field_html($result, $layoutOrient); ?></td>
        </tr>
        <?php } ?>
        <?php if (!empty($layoutPubpid)) { ?>
        <tr>
            <td class="label_custom font-weight-bold"><?php echo text(xl_layout_label($layoutPubpid['title'] ?: $layoutPubpid['description'])); ?>:</td>
            <td class="text data"><?php echo appt_demo_panel_field_html($result, $layoutPubpid); ?></td>
        </tr>
        <?php } ?>
        <?php if (!empty($layoutMarital)) { ?>
        <tr>
            <td class="label_custom font-weight-bold"><?php echo text(xl_layout_label($layoutMarital['title'] ?: $layoutMarital['description'])); ?>:</td>
            <td class="text data"><?php echo appt_demo_panel_field_html($result, $layoutMarital); ?></td>
        </tr>
        <?php } ?>
        <?php if (!empty($therapyLayout)) { ?>
        <tr>
            <td class="label_custom font-weight-bold"><?php echo text(xl_layout_label($therapyLayout['title'] ?: $therapyLayout['description'])); ?>:</td>
            <td class="text data"><?php echo appt_demo_panel_field_html($result, $therapyLayout); ?></td>
        </tr>
        <?php } ?>
        <?php if (!empty($patientStatusLayout)) { ?>
        <tr>
            <td class="label_custom font-weight-bold"><?php echo text(xl_layout_label($patientStatusLayout['title'] ?: $patientStatusLayout['description'])); ?>:</td>
            <td class="text data"><?php echo appt_demo_panel_field_html($result, $patientStatusLayout); ?></td>
        </tr>
        <?php } ?>
        <?php
            $copay = $insPrimary['copay'] ?? '';
        ?>
        <tr>
            <td class="label_custom font-weight-bold"><?php echo xlt('CoPay'); ?>:</td>
            <td class="text data"><?php echo ($copay !== '' && $copay !== null) ? text($copay) : '&mdash;'; ?></td>
        </tr>
            <?php
            foreach (['coinsurance' => xlt('Co-Insurance'), 'co_insurance' => xlt('Co-Insurance'), 'deductible' => xlt('Deductible')] as $col => $lbl) {
                if (!array_key_exists($col, $insPrimary)) {
                    continue;
                }
                $v = $insPrimary[$col];
                ?>
        <tr>
            <td class="label_custom font-weight-bold"><?php echo text($lbl); ?>:</td>
            <td class="text data"><?php echo ($v !== '' && $v !== null) ? text($v) : '&mdash;'; ?></td>
        </tr>
                <?php
            }
        ?>
        <?php if (!empty($layoutPrice)) { ?>
        <tr>
            <td class="label_custom font-weight-bold"><?php echo text(xl_layout_label($layoutPrice['title'] ?: $layoutPrice['description'])); ?>:</td>
            <td class="text data"><?php echo appt_demo_panel_field_html($result, $layoutPrice); ?></td>
        </tr>
        <?php } elseif (!empty($result['pricelevel'])) { ?>
        <tr>
            <td class="label_custom font-weight-bold"><?php echo xlt('Price Level'); ?>:</td>
            <td class="text data"><?php echo text($result['pricelevel']); ?></td>
        </tr>
        <?php } ?>
    </table>
</div>

<div id="DEM_container">
    <div id="DEM">
        <ul class="tabNav">
            <?php display_layout_tabs('DEM', $result, $result2); ?>
        </ul>
        <div class="tabContainer">
            <?php display_layout_tabs_data('DEM', $result, $result2); ?>
        </div>
    </div>
</div>
</body>
</html>
