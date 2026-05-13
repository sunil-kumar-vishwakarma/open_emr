<?php

/**
 * Batch File Lookup Page
 * 
 * Allows users to search for encounters by batch file name
 * 
 * @package   OpenEMR
 * @link      http://www.open-emr.org
 * @author    Generated for batch file lookup
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

require_once(__DIR__ . "/../globals.php");

use OpenEMR\Common\Acl\AclMain;
use OpenEMR\Common\Twig\TwigContainer;
use OpenEMR\Core\Header;

// Check access control
if (!AclMain::aclCheckCore('acct', 'bill', '', array('write', 'view'))) {
    echo (new TwigContainer(null, $GLOBALS['kernel']))->getTwig()->render('core/unauthorized.html.twig', ['pageTitle' => xl("Batch File Lookup")]);
    exit;
}

$batch_file_name = $_GET['batch_file_name'] ?? '';
$results = [];
$error = '';

if (!empty($batch_file_name)) {
    // Query batch file mapping table
    $query = "SELECT 
                bfem.id,
                bfem.batch_file_name,
                bfem.encounter,
                bfem.pid,
                bfem.eid,
                bfem.x12_partner_id,
                bfem.created_at,
                pd.fname,
                pd.lname,
                pd.DOB,
                fe.date as encounter_date,
                xp.name as partner_name,
                e.pc_title as event_title
            FROM batch_file_encounter_mapping bfem
            LEFT JOIN patient_data pd ON pd.pid = bfem.pid
            LEFT JOIN form_encounter fe ON fe.encounter = bfem.encounter
            LEFT JOIN x12_partners xp ON xp.id = bfem.x12_partner_id
            LEFT JOIN openemr_postcalendar_events e ON e.pc_eid = bfem.eid
            WHERE bfem.batch_file_name = ?
            ORDER BY bfem.created_at DESC, bfem.id DESC";
    
    $result = sqlStatement($query, [$batch_file_name]);
    
    while ($row = sqlFetchArray($result)) {
        $results[] = $row;
    }
    
    if (empty($results)) {
        $error = xl('No encounters found for this batch file name.');
    }
}

?>
<!DOCTYPE html>
<html>
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <?php Header::setupHeader(['common', 'datatables', 'datatables-bs']); ?>
    <title><?php echo xlt('Batch File Lookup'); ?></title>
    <style>
        .search-container {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        .results-container {
            margin-top: 20px;
        }
        .no-results {
            text-align: center;
            padding: 40px;
            color: #666;
        }
    </style>
</head>
<body class="body_top">
    <div class="container-fluid">
        <div class="row">
            <div class="col-12">
                <h2><?php echo xlt('Batch File Lookup'); ?></h2>
                <p class="text-muted"><?php echo xlt('Enter a batch file name to find all encounters included in that batch file.'); ?></p>
                
                <div class="search-container">
                    <form method="GET" action="<?php echo attr($GLOBALS['web_root']); ?>/interface/billing/batch_file_lookup.php" class="form-inline">
                        <div class="form-group mr-3" style="flex: 1; max-width: 500px;">
                            <label for="batch_file_name" class="sr-only"><?php echo xlt('Batch File Name'); ?></label>
                            <input 
                                type="text" 
                                class="form-control" 
                                id="batch_file_name" 
                                name="batch_file_name" 
                                placeholder="<?php echo xla('Enter batch file name (e.g., x12_837_20240101_123456.txt)'); ?>"
                                value="<?php echo attr($batch_file_name); ?>"
                                style="width: 100%;"
                                required
                            />
                        </div>
                        <button type="submit" class="btn btn-primary">
                            <i class="fa fa-search"></i> <?php echo xlt('Search'); ?>
                        </button>
                    </form>
                </div>

                <?php if (!empty($error)): ?>
                    <div class="alert alert-warning">
                        <?php echo text($error); ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($results)): ?>
                    <div class="results-container">
                        <h3><?php echo xlt('Results'); ?> (<?php echo count($results); ?>)</h3>
                        <div class="table-responsive">
                            <table id="batchFileResults" class="table table-striped table-bordered table-sm">
                                <thead>
                                    <tr>
                                        <th><?php echo xlt('Patient Name'); ?></th>
                                        <th><?php echo xlt('Patient ID'); ?></th>
                                        <th><?php echo xlt('DOB'); ?></th>
                                        <th><?php echo xlt('Encounter ID'); ?></th>
                                        <th><?php echo xlt('Encounter Date'); ?></th>
                                        <th><?php echo xlt('Event ID'); ?></th>
                                        <th><?php echo xlt('Event Title'); ?></th>
                                        <th><?php echo xlt('X12 Partner'); ?></th>
                                        <th><?php echo xlt('Created At'); ?></th>
                                        <th><?php echo xlt('Actions'); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($results as $row): ?>
                                        <tr>
                                            <td>
                                                <?php 
                                                $patient_name = trim(($row['fname'] ?? '') . ' ' . ($row['lname'] ?? ''));
                                                echo text($patient_name ?: 'N/A'); 
                                                ?>
                                            </td>
                                            <td><?php echo text($row['pid']); ?></td>
                                            <td><?php echo text($row['DOB'] ? oeFormatShortDate($row['DOB']) : 'N/A'); ?></td>
                                            <td><?php echo text($row['encounter']); ?></td>
                                            <td><?php echo text($row['encounter_date'] ? oeFormatShortDate($row['encounter_date']) : 'N/A'); ?></td>
                                            <td><?php echo text($row['eid'] ?: 'N/A'); ?></td>
                                            <td><?php echo text($row['event_title'] ?: 'N/A'); ?></td>
                                            <td><?php echo text($row['partner_name'] ?: 'N/A'); ?></td>
                                            <td><?php echo text($row['created_at'] ? oeFormatDateTime($row['created_at']) : 'N/A'); ?></td>
                                            <td>
                                                <?php if ($row['pid']): ?>
                                                    <a href="<?php echo $GLOBALS['web_root']; ?>/interface/patient_file/summary/demographics.php?set_pid=<?php echo attr($row['pid']); ?>" 
                                                       class="btn btn-sm btn-primary" 
                                                       target="_blank"
                                                       title="<?php echo xla('View Patient'); ?>">
                                                        <i class="fa fa-user"></i> <?php echo xlt('Patient'); ?>
                                                    </a>
                                                <?php endif; ?>
                                                <?php if ($row['encounter']): ?>
                                                    <a href="<?php echo $GLOBALS['web_root']; ?>/interface/patient_file/encounter/encounter_top.php?set_encounter=<?php echo attr($row['encounter']); ?>" 
                                                       class="btn btn-sm btn-info" 
                                                       target="_blank"
                                                       title="<?php echo xla('View Encounter'); ?>">
                                                        <i class="fa fa-file-medical"></i> <?php echo xlt('Encounter'); ?>
                                                    </a>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php elseif (!empty($batch_file_name)): ?>
                    <div class="no-results">
                        <i class="fa fa-info-circle fa-3x text-muted mb-3"></i>
                        <p><?php echo xlt('No encounters found for this batch file name.'); ?></p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
        $(document).ready(function() {
            <?php if (!empty($results)): ?>
            $('#batchFileResults').DataTable({
                "pageLength": 25,
                "order": [[8, 'desc']], // Order by Created At descending
                "language": {
                    "search": "<?php echo xlj('Search'); ?>:",
                    "lengthMenu": "<?php echo xlj('Show _MENU_ entries'); ?>",
                    "info": "<?php echo xlj('Showing _START_ to _END_ of _TOTAL_ entries'); ?>",
                    "infoEmpty": "<?php echo xlj('No entries to show'); ?>",
                    "infoFiltered": "<?php echo xlj('(filtered from _MAX_ total entries)'); ?>",
                    "zeroRecords": "<?php echo xlj('No matching records found'); ?>"
                }
            });
            <?php endif; ?>
        });
    </script>
</body>
</html>
