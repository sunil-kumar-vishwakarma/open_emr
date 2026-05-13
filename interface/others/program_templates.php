<?php
require_once("../globals.php");
require_once("$srcdir/sql.inc");
use OpenEMR\Common\Acl\AclMain;

// Check if user has admin privileges
if (!AclMain::aclCheckCore('admin', 'super')) {
    echo "<div style='color: red; text-align: center; margin: 50px;'>Access Denied. Admin privileges required.</div>";
    exit;
}

$message = '';
$error = '';

// Handle form submissions
if ($_POST) {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'add':
                $program_code = trim($_POST['program_code']);
                $phase = isset($_POST['phase']) && $_POST['phase'] !== '' ? (int)$_POST['phase'] : null;
                $template_data = trim($_POST['template_data']);
                $show_attendance = isset($_POST['show_attendance']) ? 1 : 0;
                $session_threshold = isset($_POST['session_threshold']) && $_POST['session_threshold'] !== '' ? (int)$_POST['session_threshold'] : 0;
                
                if (empty($program_code) || empty($template_data)) {
                    $error = "Program code and template data are required.";
                } else {
                    try {
                        $result = sqlQuery("INSERT INTO program_templates (program_code, phase, template_data, show_attendance, session_threshold) VALUES (?, ?, ?, ?, ?)", 
                                         [$program_code, $phase, $template_data, $show_attendance, $session_threshold]);
                        $message = "Template added successfully.";
                    } catch (Exception $e) {
                        $error = "Error adding template: " . $e->getMessage();
                    }
                }
                break;
                
            case 'update':
                $id = (int)$_POST['id'];
                $program_code = trim($_POST['program_code']);
                $phase = isset($_POST['phase']) && $_POST['phase'] !== '' ? (int)$_POST['phase'] : null;
                $template_data = trim($_POST['template_data']);
                $show_attendance = isset($_POST['show_attendance']) ? 1 : 0;
                $session_threshold = isset($_POST['session_threshold']) && $_POST['session_threshold'] !== '' ? (int)$_POST['session_threshold'] : 0;
                
                if (empty($program_code) || empty($template_data)) {
                    $error = "Program code and template data are required.";
                } else {
                    try {
                        $result = sqlQuery("UPDATE program_templates SET program_code = ?, phase = ?, template_data = ?, show_attendance = ?, session_threshold = ? WHERE id = ?", 
                                         [$program_code, $phase, $template_data, $show_attendance, $session_threshold, $id]);
                        $message = "Template updated successfully.";
                    } catch (Exception $e) {
                        $error = "Error updating template: " . $e->getMessage();
                    }
                }
                break;
                
            case 'delete':
                $id = (int)$_POST['id'];
                try {
                    $result = sqlQuery("DELETE FROM program_templates WHERE id = ?", [$id]);
                    $message = "Template deleted successfully.";
                } catch (Exception $e) {
                    $error = "Error deleting template: " . $e->getMessage();
                }
                break;
        }
    }
}

// Get all templates
$templates = [];
try {
    $result = sqlStatement("SELECT * FROM program_templates ORDER BY program_code, phase");
    while ($row = sqlFetchArray($result)) {
        $templates[] = $row;
    }
} catch (Exception $e) {
    $error = "Error fetching templates: " . $e->getMessage();
}

// Get template for editing
$edit_template = null;
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $edit_id = (int)$_GET['edit'];
    try {
        $edit_template = sqlQuery("SELECT * FROM program_templates WHERE id = ?", [$edit_id]);
    } catch (Exception $e) {
        $error = "Error fetching template for editing: " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Program Templates Management</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; background: #f5f5f5; }
        .container { max-width: 1200px; margin: auto; background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .header { text-align: center; margin-bottom: 30px; color: #333; }
        .message { padding: 10px; margin: 10px 0; border-radius: 4px; }
        .success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .form-section { margin-bottom: 30px; padding: 20px; border: 1px solid #ddd; border-radius: 4px; }
        .form-group { margin-bottom: 15px; }
        label { display: block; margin-bottom: 5px; font-weight: bold; }
        input[type="text"], input[type="number"], textarea { width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px; box-sizing: border-box; }
        textarea { height: 150px; resize: vertical; }
        .btn { padding: 10px 20px; border: none; border-radius: 4px; cursor: pointer; font-size: 14px; margin-right: 10px; }
        .btn-primary { background: #007bff; color: white; }
        .btn-success { background: #28a745; color: white; }
        .btn-warning { background: #ffc107; color: #212529; }
        .btn-danger { background: #dc3545; color: white; }
        .btn:hover { opacity: 0.8; }
        table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        th, td { padding: 12px; text-align: left; border-bottom: 1px solid #ddd; }
        th { background: #f8f9fa; font-weight: bold; }
        .actions { white-space: nowrap; }
        .template-text { max-width: 400px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .back-btn { margin-bottom: 20px; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>Program Templates Management</h1>
            <p>Manage program templates for progress reports</p>
        </div>

        <?php if ($message): ?>
            <div class="message success"><?php echo htmlspecialchars($message); ?></div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="message error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <!-- Add/Edit Form -->
        <div class="form-section">
            <h2><?php echo $edit_template ? 'Edit Template' : 'Add New Template'; ?></h2>
            <form method="POST">
                <input type="hidden" name="action" value="<?php echo $edit_template ? 'update' : 'add'; ?>">
                <?php if ($edit_template): ?>
                    <input type="hidden" name="id" value="<?php echo $edit_template['id']; ?>">
                <?php endif; ?>
                
                <div class="form-group">
                    <label for="program_code">Program Code:</label>
                    <input type="text" id="program_code" name="program_code" 
                           value="<?php echo $edit_template ? htmlspecialchars($edit_template['program_code']) : ''; ?>" 
                           placeholder="e.g., SBP, AM, DV" required>
                </div>
                
                <div class="form-group">
                    <label for="phase">Phase (leave empty for programs without phases):</label>
                    <input type="number" id="phase" name="phase" min="0" 
                           value="<?php echo $edit_template ? htmlspecialchars($edit_template['phase']) : ''; ?>" 
                           placeholder="0, 1, 2, etc.">
                </div>
                
                <div class="form-group">
                    <label for="session_threshold">Session Threshold (minimum sessions required for this phase):</label>
                    <input type="number" id="session_threshold" name="session_threshold" min="0" 
                           value="<?php echo $edit_template ? htmlspecialchars($edit_template['session_threshold'] ?? 0) : '0'; ?>" 
                           placeholder="0, 16, 32, etc.">
                    <small style="color: #666; font-size: 0.9em;">Enter the minimum number of attended sessions required to enter this phase (e.g., Phase 0 = 0, Phase 1 = 16)</small>
                </div>
                
                <div class="form-group">
                    <label for="template_data">Template Text:</label>
                    <textarea id="template_data" name="template_data" required 
                              placeholder="Enter the template text for this program/phase..."><?php echo $edit_template ? htmlspecialchars($edit_template['template_data']) : ''; ?></textarea>
                </div>
                
                <div class="form-group">
                    <label>
                        <input type="checkbox" name="show_attendance" value="1" 
                               <?php echo ($edit_template && isset($edit_template['show_attendance']) && $edit_template['show_attendance']) ? 'checked' : ''; ?>>
                        Show Attendance in Report
                    </label>
                </div>
                
                <div class="form-group">
                    <button type="submit" class="btn btn-success">
                        <?php echo $edit_template ? 'Update Template' : 'Add Template'; ?>
                    </button>
                    <?php if ($edit_template): ?>
                        <button type="button" class="btn btn-warning" onclick="window.location.href='program_templates.php'">Cancel Edit</button>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <!-- Templates List -->
        <div class="form-section">
            <h2>Existing Templates</h2>
            <?php if (empty($templates)): ?>
                <p>No templates found. Add your first template above.</p>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Program Code</th>
                            <th>Phase</th>
                            <th>Session Threshold</th>
                            <th>Template Text</th>
                            <th>Show Attendance</th>
                            <th>Created</th>
                            <th>Updated</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($templates as $template): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($template['id']); ?></td>
                                <td><?php echo htmlspecialchars($template['program_code']); ?></td>
                                <td><?php echo $template['phase'] !== null ? htmlspecialchars($template['phase']) : 'N/A'; ?></td>
                                <td><?php echo htmlspecialchars($template['session_threshold'] ?? 0); ?></td>
                                <td class="template-text" title="<?php echo htmlspecialchars($template['template_data']); ?>">
                                    <?php echo htmlspecialchars(substr($template['template_data'], 0, 100)) . (strlen($template['template_data']) > 100 ? '...' : ''); ?>
                                </td>
                                <td><?php echo (isset($template['show_attendance']) && $template['show_attendance']) ? 'Yes' : 'No'; ?></td>
                                <td><?php echo htmlspecialchars($template['created_date']); ?></td>
                                <td><?php echo htmlspecialchars($template['updated_date']); ?></td>
                                <td class="actions">
                                    <button class="btn btn-warning" onclick="window.location.href='?edit=<?php echo $template['id']; ?>'">Edit</button>
                                    <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete this template?');">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?php echo $template['id']; ?>">
                                        <button type="submit" class="btn btn-danger">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
</body>
</html> 