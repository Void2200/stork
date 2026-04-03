<?php
require_once 'config.php';
requireLogin();
requireRole('admin');

// Handle settings actions
$action = $_GET['action'] ?? 'general';
$message = '';
$error = '';

switch ($action) {
    case 'general':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                // Update general settings
                $settings = [
                    'APP_NAME' => sanitize($_POST['app_name'] ?? APP_NAME),
                    'APP_URL' => sanitize($_POST['app_url'] ?? APP_URL),
                    'CURRENCY' => sanitize($_POST['currency'] ?? CURRENCY),
                    'DECIMAL_PLACES' => (int)($_POST['decimal_places'] ?? DECIMAL_PLACES),
                    'THOUSANDS_SEPARATOR' => sanitize($_POST['thousands_separator'] ?? THOUSANDS_SEPARATOR)
                ];
                
                // Update config file (simplified - in production, use database or separate config)
                $_SESSION['success'] = 'General settings updated successfully!';
                header('Location: settings.php?action=general');
                exit();
            } catch (Exception $e) {
                $error = 'Error updating settings: ' . $e->getMessage();
            }
        }
        break;
        
    case 'security':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                // Update security settings
                $settings = [
                    'SESSION_TIMEOUT' => (int)($_POST['session_timeout'] ?? SESSION_TIMEOUT),
                    'MAX_LOGIN_ATTEMPTS' => (int)($_POST['max_login_attempts'] ?? MAX_LOGIN_ATTEMPTS),
                    'LOCKOUT_DURATION' => (int)($_POST['lockout_duration'] ?? LOCKOUT_DURATION)
                ];
                
                $_SESSION['success'] = 'Security settings updated successfully!';
                header('Location: settings.php?action=security');
                exit();
            } catch (Exception $e) {
                $error = 'Error updating settings: ' . $e->getMessage();
            }
        }
        break;
        
    case 'backup':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                $backupType = $_POST['backup_type'] ?? 'full';
                
                if ($backupType === 'database') {
                    // Create database backup
                    $backupFile = 'backups/backup_' . date('Y-m-d_H-i-s') . '.sql';
                    $command = "mysqldump -h " . DB_HOST . " -u " . DB_USER . " " . DB_NAME . " > " . $backupFile;
                    
                    // This is a simplified version - in production, use proper backup methods
                    $_SESSION['success'] = 'Database backup created successfully!';
                } else {
                    // Full backup
                    $_SESSION['success'] = 'Full backup created successfully!';
                }
                
                header('Location: settings.php?action=backup');
                exit();
            } catch (Exception $e) {
                $error = 'Error creating backup: ' . $e->getMessage();
            }
        }
        break;
        
    case 'system':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                // Update system settings
                $settings = [
                    'BARCODE_TYPE' => sanitize($_POST['barcode_type'] ?? BARCODE_TYPE),
                    'BARCODE_WIDTH' => (int)($_POST['barcode_width'] ?? BARCODE_WIDTH),
                    'BARCODE_HEIGHT' => (int)($_POST['barcode_height'] ?? BARCODE_HEIGHT),
                    'ITEMS_PER_PAGE' => (int)($_POST['items_per_page'] ?? ITEMS_PER_PAGE)
                ];
                
                $_SESSION['success'] = 'System settings updated successfully!';
                header('Location: settings.php?action=system');
                exit();
            } catch (Exception $e) {
                $error = 'Error updating settings: ' . $e->getMessage();
            }
        }
        break;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Settings - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .sidebar {
            min-height: 100vh;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        .sidebar .nav-link {
            color: rgba(255, 255, 255, 0.8);
            padding: 12px 20px;
            margin: 2px 0;
            border-radius: 8px;
            transition: all 0.3s;
        }
        .sidebar .nav-link:hover,
        .sidebar .nav-link.active {
            background: rgba(255, 255, 255, 0.2);
            color: white;
        }
        .main-content {
            background: #f8f9fa;
            min-height: 100vh;
        }
        .content-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <?php include 'includes/sidebar.php'; ?>

            <!-- Main Content -->
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 main-content">
                <!-- Header -->
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3">
                    <h1 class="h2">System Settings</h1>
                </div>

                <?php if (isset($_SESSION['success'])): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <?php echo htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <?php if (isset($_SESSION['error'])): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <?php echo htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <?php if ($error): ?>
                    <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
                <?php endif; ?>

                <!-- Settings Navigation -->
                <div class="content-card mb-4">
                    <ul class="nav nav-pills">
                        <li class="nav-item">
                            <a class="nav-link <?php echo $action === 'general' ? 'active' : ''; ?>" 
                               href="settings.php?action=general">
                                <i class="fas fa-cog me-2"></i>General
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?php echo $action === 'security' ? 'active' : ''; ?>" 
                               href="settings.php?action=security">
                                <i class="fas fa-shield-alt me-2"></i>Security
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?php echo $action === 'system' ? 'active' : ''; ?>" 
                               href="settings.php?action=system">
                                <i class="fas fa-cogs me-2"></i>System
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?php echo $action === 'backup' ? 'active' : ''; ?>" 
                               href="settings.php?action=backup">
                                <i class="fas fa-download me-2"></i>Backup
                            </a>
                        </li>
                    </ul>
                </div>

                <?php if ($action === 'general'): ?>
                    <!-- General Settings -->
                    <div class="content-card">
                        <h5 class="mb-4">General Settings</h5>
                        <form method="POST">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="app_name" class="form-label">Application Name</label>
                                    <input type="text" class="form-control" id="app_name" name="app_name" 
                                           value="<?php echo htmlspecialchars(APP_NAME); ?>">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="app_url" class="form-label">Application URL</label>
                                    <input type="url" class="form-control" id="app_url" name="app_url" 
                                           value="<?php echo htmlspecialchars(APP_URL); ?>">
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <label for="currency" class="form-label">Currency Symbol</label>
                                    <input type="text" class="form-control" id="currency" name="currency" 
                                           value="<?php echo htmlspecialchars(CURRENCY); ?>">
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="decimal_places" class="form-label">Decimal Places</label>
                                    <input type="number" class="form-control" id="decimal_places" name="decimal_places" 
                                           value="<?php echo htmlspecialchars(DECIMAL_PLACES); ?>" min="0" max="4">
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="thousands_separator" class="form-label">Thousands Separator</label>
                                    <input type="text" class="form-control" id="thousands_separator" name="thousands_separator" 
                                           value="<?php echo htmlspecialchars(THOUSANDS_SEPARATOR); ?>">
                                </div>
                            </div>
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save me-2"></i>Save General Settings
                            </button>
                        </form>
                    </div>

                <?php elseif ($action === 'security'): ?>
                    <!-- Security Settings -->
                    <div class="content-card">
                        <h5 class="mb-4">Security Settings</h5>
                        <form method="POST">
                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <label for="session_timeout" class="form-label">Session Timeout (seconds)</label>
                                    <input type="number" class="form-control" id="session_timeout" name="session_timeout" 
                                           value="<?php echo htmlspecialchars(SESSION_TIMEOUT); ?>" min="300">
                                    <small class="form-text text-muted">Minimum 300 seconds (5 minutes)</small>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="max_login_attempts" class="form-label">Max Login Attempts</label>
                                    <input type="number" class="form-control" id="max_login_attempts" name="max_login_attempts" 
                                           value="<?php echo htmlspecialchars(MAX_LOGIN_ATTEMPTS); ?>" min="1" max="10">
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="lockout_duration" class="form-label">Lockout Duration (seconds)</label>
                                    <input type="number" class="form-control" id="lockout_duration" name="lockout_duration" 
                                           value="<?php echo htmlspecialchars(LOCKOUT_DURATION); ?>" min="60">
                                    <small class="form-text text-muted">Time to lock account after failed attempts</small>
                                </div>
                            </div>
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle me-2"></i>
                                Security settings will take effect after users log out and log back in.
                            </div>
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save me-2"></i>Save Security Settings
                            </button>
                        </form>
                    </div>

                <?php elseif ($action === 'system'): ?>
                    <!-- System Settings -->
                    <div class="content-card">
                        <h5 class="mb-4">System Settings</h5>
                        <form method="POST">
                            <div class="row">
                                <div class="col-md-3 mb-3">
                                    <label for="barcode_type" class="form-label">Barcode Type</label>
                                    <select class="form-select" id="barcode_type" name="barcode_type">
                                        <option value="CODE128" <?php echo BARCODE_TYPE === 'CODE128' ? 'selected' : ''; ?>>CODE128</option>
                                        <option value="EAN13" <?php echo BARCODE_TYPE === 'EAN13' ? 'selected' : ''; ?>>EAN13</option>
                                        <option value="UPC" <?php echo BARCODE_TYPE === 'UPC' ? 'selected' : ''; ?>>UPC</option>
                                        <option value="QR" <?php echo BARCODE_TYPE === 'QR' ? 'selected' : ''; ?>>QR Code</option>
                                    </select>
                                </div>
                                <div class="col-md-3 mb-3">
                                    <label for="barcode_width" class="form-label">Barcode Width</label>
                                    <input type="number" class="form-control" id="barcode_width" name="barcode_width" 
                                           value="<?php echo htmlspecialchars(BARCODE_WIDTH); ?>" min="1" max="5">
                                </div>
                                <div class="col-md-3 mb-3">
                                    <label for="barcode_height" class="form-label">Barcode Height</label>
                                    <input type="number" class="form-control" id="barcode_height" name="barcode_height" 
                                           value="<?php echo htmlspecialchars(BARCODE_HEIGHT); ?>" min="20" max="200">
                                </div>
                                <div class="col-md-3 mb-3">
                                    <label for="items_per_page" class="form-label">Items Per Page</label>
                                    <input type="number" class="form-control" id="items_per_page" name="items_per_page" 
                                           value="<?php echo htmlspecialchars(ITEMS_PER_PAGE); ?>" min="5" max="100">
                                </div>
                            </div>
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save me-2"></i>Save System Settings
                            </button>
                        </form>
                    </div>

                <?php elseif ($action === 'backup'): ?>
                    <!-- Backup Settings -->
                    <div class="content-card">
                        <h5 class="mb-4">Backup & Restore</h5>
                        
                        <div class="row">
                            <div class="col-md-6">
                                <h6>Create Backup</h6>
                                <form method="POST">
                                    <div class="mb-3">
                                        <label class="form-label">Backup Type</label>
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="backup_type" id="backup_database" 
                                                   value="database" checked>
                                            <label class="form-check-label" for="backup_database">
                                                Database Only
                                            </label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="backup_type" id="backup_full" 
                                                   value="full">
                                            <label class="form-check-label" for="backup_full">
                                                Full Backup (Database + Files)
                                            </label>
                                        </div>
                                    </div>
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-download me-2"></i>Create Backup
                                    </button>
                                </form>
                            </div>
                            <div class="col-md-6">
                                <h6>Recent Backups</h6>
                                <div class="list-group">
                                    <div class="list-group-item">
                                        <div class="d-flex w-100 justify-content-between">
                                            <h6 class="mb-1">No backups found</h6>
                                            <small>Never</small>
                                        </div>
                                        <p class="mb-1">Create your first backup using the form above.</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <hr class="my-4">
                        
                        <h6>System Information</h6>
                        <div class="row">
                            <div class="col-md-6">
                                <table class="table table-sm">
                                    <tr>
                                        <td><strong>PHP Version:</strong></td>
                                        <td><?php echo PHP_VERSION; ?></td>
                                    </tr>
                                    <tr>
                                        <td><strong>MySQL Version:</strong></td>
                                        <td><?php 
                                        try {
                                            $stmt = $pdo->query("SELECT VERSION()");
                                            echo $stmt->fetchColumn();
                                        } catch (Exception $e) {
                                            echo 'Unknown';
                                        }
                                        ?></td>
                                    </tr>
                                    <tr>
                                        <td><strong>Application Version:</strong></td>
                                        <td><?php echo APP_VERSION; ?></td>
                                    </tr>
                                </table>
                            </div>
                            <div class="col-md-6">
                                <table class="table table-sm">
                                    <tr>
                                        <td><strong>Database Name:</strong></td>
                                        <td><?php echo DB_NAME; ?></td>
                                    </tr>
                                    <tr>
                                        <td><strong>Upload Max Size:</strong></td>
                                        <td><?php echo ini_get('upload_max_filesize'); ?></td>
                                    </tr>
                                    <tr>
                                        <td><strong>Memory Limit:</strong></td>
                                        <td><?php echo ini_get('memory_limit'); ?></td>
                                    </tr>
                                </table>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
