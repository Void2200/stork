<?php
require_once 'config.php';
requireLogin();

// Only admin can access database workbench
if (!hasRole('admin')) {
    redirectWithMessage('dashboard.php', 'Access denied. Only administrators can access the database workbench.', 'danger');
}

$action = $_GET['action'] ?? 'overview';
$message = '';
$error = '';

// Get database statistics
try {
    $dbName = $pdo->query("SELECT DATABASE()")->fetchColumn();
    
    // Get table statistics
    $stmt = $pdo->query("SHOW TABLE STATUS");
    $tables = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Calculate totals
    $totalSize = 0;
    $totalRows = 0;
    foreach ($tables as $table) {
        $totalSize += $table['Data_length'] + $table['Index_length'];
        $totalRows += $table['Rows'];
    }
    
} catch (Exception $e) {
    $error = 'Error loading database information: ' . $e->getMessage();
}

// Handle actions
switch ($action) {
    case 'query':
        $query = $_POST['query'] ?? '';
        $queryResult = [];
        $queryError = '';
        $queryTime = 0;
        
        if ($query && $_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                $startTime = microtime(true);
                $stmt = $pdo->query($query);
                $queryTime = round((microtime(true) - $startTime) * 1000, 2);
                
                if ($stmt) {
                    $queryResult = $stmt->fetchAll(PDO::FETCH_ASSOC);
                    $message = 'Query executed successfully in ' . $queryTime . 'ms. ' . count($queryResult) . ' rows returned.';
                }
            } catch (Exception $e) {
                $queryError = $e->getMessage();
                $error = 'Query failed: ' . $queryError;
            }
        }
        break;
        
    case 'browse':
        $tableName = $_GET['table'] ?? '';
        $page = (int)($_GET['page'] ?? 1);
        $perPage = 50;
        
        if ($tableName) {
            try {
                // Get table structure
                $stmt = $pdo->query("DESCRIBE `$tableName`");
                $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                // Get total count
                $stmt = $pdo->query("SELECT COUNT(*) FROM `$tableName`");
                $totalRows = $stmt->fetchColumn();
                
                // Get data
                $offset = ($page - 1) * $perPage;
                $stmt = $pdo->query("SELECT * FROM `$tableName` LIMIT $offset, $perPage");
                $tableData = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                $totalPages = ceil($totalRows / $perPage);
                
            } catch (Exception $e) {
                $error = 'Error browsing table: ' . $e->getMessage();
            }
        }
        break;
        
    case 'structure':
        $tableName = $_GET['table'] ?? '';
        
        if ($tableName) {
            try {
                // Get table structure
                $stmt = $pdo->query("DESCRIBE `$tableName`");
                $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                // Get indexes
                $stmt = $pdo->query("SHOW INDEX FROM `$tableName`");
                $indexes = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                // Get CREATE TABLE statement
                $stmt = $pdo->query("SHOW CREATE TABLE `$tableName`");
                $createTable = $stmt->fetch(PDO::FETCH_ASSOC);
                
            } catch (Exception $e) {
                $error = 'Error getting table structure: ' . $e->getMessage();
            }
        }
        break;
        
    case 'export':
        $tableName = $_GET['table'] ?? '';
        
        if ($tableName) {
            try {
                $stmt = $pdo->query("SELECT * FROM `$tableName`");
                $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                // Generate CSV
                if (!empty($data)) {
                    $filename = $tableName . '_export_' . date('Y-m-d_H-i-s') . '.csv';
                    header('Content-Type: text/csv');
                    header('Content-Disposition: attachment; filename="' . $filename . '"');
                    
                    $output = fopen('php://output', 'w');
                    fputcsv($output, array_keys($data[0]));
                    
                    foreach ($data as $row) {
                        fputcsv($output, $row);
                    }
                    
                    fclose($output);
                    exit();
                }
            } catch (Exception $e) {
                $error = 'Error exporting table: ' . $e->getMessage();
            }
        }
        break;
        
    case 'backup':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                // Simple backup (structure only for security)
                $backup = "-- Stork POS Database Backup\n";
                $backup .= "-- Generated: " . date('Y-m-d H:i:s') . "\n\n";
                
                foreach ($tables as $table) {
                    $tableName = $table['Name'];
                    
                    // Get CREATE TABLE
                    $stmt = $pdo->query("SHOW CREATE TABLE `$tableName`");
                    $createTable = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    $backup .= "-- Table structure for `$tableName`\n";
                    $backup .= "DROP TABLE IF EXISTS `$tableName`;\n";
                    $backup .= $createTable['Create Table'] . ";\n\n";
                }
                
                $filename = 'stork_backup_' . date('Y-m-d_H-i-s') . '.sql';
                header('Content-Type: application/sql');
                header('Content-Disposition: attachment; filename="' . $filename . '"');
                echo $backup;
                exit();
                
            } catch (Exception $e) {
                $error = 'Error creating backup: ' . $e->getMessage();
            }
        }
        break;
        
    case 'optimize':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                foreach ($tables as $table) {
                    $pdo->query("OPTIMIZE TABLE `" . $table['Name'] . "`");
                }
                $message = 'All tables optimized successfully!';
            } catch (Exception $e) {
                $error = 'Error optimizing tables: ' . $e->getMessage();
            }
        }
        break;
}

// Function to format bytes
function formatBytes($bytes) {
    $units = ['B', 'KB', 'MB', 'GB'];
    $unitIndex = 0;
    
    while ($bytes >= 1024 && $unitIndex < count($units) - 1) {
        $bytes /= 1024;
        $unitIndex++;
    }
    
    return round($bytes, 2) . ' ' . $units[$unitIndex];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Database Workbench - Stork POS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --sidebar-width: 250px;
            --primary-color: #1a237e;
            --accent-color: #00bcd4;
            --danger-color: #f44336;
            --success-color: #4caf50;
            --warning-color: #ff9800;
            --bg-color: #f5f5f5;
            --card-bg: #ffffff;
        }

        body {
            background-color: var(--bg-color);
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
        }

        .sidebar {
            position: fixed;
            top: 0;
            left: 0;
            height: 100vh;
            width: var(--sidebar-width);
            background: linear-gradient(180deg, var(--primary-color) 0%, #0d1642 100%);
            color: white;
            padding: 20px 0;
            overflow-y: auto;
            z-index: 1000;
        }

        .sidebar-brand {
            padding: 0 20px 20px;
            border-bottom: 1px solid rgba(255,255,255,0.1);
            margin-bottom: 20px;
        }

        .sidebar-brand h4 {
            color: white;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .sidebar-menu {
            list-style: none;
            padding: 0;
            margin: 0;
        }

        .sidebar-menu li {
            margin: 5px 0;
        }

        .sidebar-menu a {
            color: rgba(255,255,255,0.8);
            text-decoration: none;
            padding: 12px 20px;
            display: flex;
            align-items: center;
            gap: 12px;
            transition: all 0.3s ease;
        }

        .sidebar-menu a:hover, .sidebar-menu a.active {
            color: white;
            background: rgba(255,255,255,0.1);
            border-right: 3px solid var(--accent-color);
        }

        .main-content {
            margin-left: var(--sidebar-width);
            padding: 30px;
        }

        .content-card {
            background: var(--card-bg);
            border-radius: 12px;
            padding: 25px;
            box-shadow: 0 2px 12px rgba(0,0,0,0.08);
            margin-bottom: 25px;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: var(--card-bg);
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 2px 12px rgba(0,0,0,0.08);
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .stat-icon {
            width: 50px;
            height: 50px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
        }

        .stat-icon.blue { background: rgba(0,188,212,0.1); color: var(--accent-color); }
        .stat-icon.green { background: rgba(76,175,80,0.1); color: var(--success-color); }
        .stat-icon.orange { background: rgba(255,152,0,0.1); color: var(--warning-color); }
        .stat-icon.red { background: rgba(244,67,54,0.1); color: var(--danger-color); }

        .stat-info h3 {
            margin: 0;
            font-size: 24px;
            font-weight: 600;
            color: var(--primary-color);
        }

        .stat-info p {
            margin: 0;
            color: #666;
            font-size: 14px;
        }

        .table-responsive {
            border-radius: 8px;
            overflow: hidden;
        }

        .table {
            margin: 0;
        }

        .table thead th {
            background: var(--primary-color);
            color: white;
            font-weight: 500;
            border: none;
            padding: 12px 15px;
        }

        .table tbody td {
            padding: 12px 15px;
            border-bottom: 1px solid #eee;
            vertical-align: middle;
        }

        .table tbody tr:hover {
            background: #f8f9fa;
        }

        .btn-group-actions .btn {
            padding: 5px 10px;
            font-size: 13px;
        }

        .sql-editor {
            font-family: 'Courier New', monospace;
            min-height: 150px;
        }

        .query-result {
            max-height: 400px;
            overflow: auto;
        }

        .badge-custom {
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 500;
        }

        .page-header {
            margin-bottom: 30px;
        }

        .page-header h2 {
            color: var(--primary-color);
            margin: 0;
            font-weight: 600;
        }

        @media (max-width: 768px) {
            .sidebar {
                transform: translateX(-100%);
                transition: transform 0.3s ease;
            }
            
            .sidebar.show {
                transform: translateX(0);
            }
            
            .main-content {
                margin-left: 0;
                padding: 20px;
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <nav class="sidebar">
        <div class="sidebar-brand">
            <h4><i class="fas fa-database"></i> DB Workbench</h4>
        </div>
        <ul class="sidebar-menu">
            <li>
                <a href="workbench.php?action=overview" class="<?php echo $action === 'overview' ? 'active' : ''; ?>">
                    <i class="fas fa-chart-pie"></i> Overview
                </a>
            </li>
            <li>
                <a href="workbench.php?action=query" class="<?php echo $action === 'query' ? 'active' : ''; ?>">
                    <i class="fas fa-terminal"></i> SQL Query
                </a>
            </li>
            <li>
                <a href="workbench.php?action=browse" class="<?php echo $action === 'browse' ? 'active' : ''; ?>">
                    <i class="fas fa-table"></i> Browse Tables
                </a>
            </li>
            <li>
                <a href="workbench.php?action=backup" class="<?php echo $action === 'backup' ? 'active' : ''; ?>">
                    <i class="fas fa-download"></i> Backup
                </a>
            </li>
            <li>
                <a href="dashboard.php">
                    <i class="fas fa-arrow-left"></i> Back to Dashboard
                </a>
            </li>
        </ul>
    </nav>

    <!-- Main Content -->
    <main class="main-content">
        <div class="page-header">
            <h2><i class="fas fa-database me-2"></i>Database Workbench - <?php echo htmlspecialchars($dbName ?? 'Unknown'); ?></h2>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-success alert-dismissible fade show">
                <i class="fas fa-check-circle me-2"></i><?php echo $message; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <i class="fas fa-exclamation-triangle me-2"></i><?php echo $error; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if ($action === 'overview'): ?>
            <!-- Overview Stats -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon blue">
                        <i class="fas fa-table"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo count($tables); ?></h3>
                        <p>Total Tables</p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon green">
                        <i class="fas fa-database"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo number_format($totalRows); ?></h3>
                        <p>Total Rows</p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon orange">
                        <i class="fas fa-hdd"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo formatBytes($totalSize); ?></h3>
                        <p>Database Size</p>
                    </div>
                </div>
            </div>

            <!-- Tables List -->
            <div class="content-card">
                <h5 class="mb-4"><i class="fas fa-table me-2"></i>Database Tables</h5>
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Table Name</th>
                                <th>Engine</th>
                                <th>Rows</th>
                                <th>Size</th>
                                <th>Created</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($tables as $table): ?>
                            <tr>
                                <td>
                                    <strong><?php echo htmlspecialchars($table['Name']); ?></strong>
                                </td>
                                <td><?php echo htmlspecialchars($table['Engine']); ?></td>
                                <td><?php echo number_format($table['Rows']); ?></td>
                                <td><?php echo formatBytes($table['Data_length'] + $table['Index_length']); ?></td>
                                <td><?php echo date('Y-m-d', strtotime($table['Create_time'])); ?></td>
                                <td>
                                    <div class="btn-group btn-group-actions">
                                        <a href="workbench.php?action=browse&table=<?php echo urlencode($table['Name']); ?>" 
                                           class="btn btn-outline-primary btn-sm" title="Browse">
                                            <i class="fas fa-eye"></i>
                                        </a>
                                        <a href="workbench.php?action=structure&table=<?php echo urlencode($table['Name']); ?>" 
                                           class="btn btn-outline-info btn-sm" title="Structure">
                                            <i class="fas fa-info-circle"></i>
                                        </a>
                                        <a href="workbench.php?action=export&table=<?php echo urlencode($table['Name']); ?>" 
                                           class="btn btn-outline-success btn-sm" title="Export CSV">
                                            <i class="fas fa-download"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Database Actions -->
            <div class="content-card">
                <h5 class="mb-4"><i class="fas fa-tools me-2"></i>Database Actions</h5>
                <div class="row">
                    <div class="col-md-6">
                        <form method="POST" action="workbench.php?action=backup" class="mb-3">
                            <button type="submit" class="btn btn-primary w-100">
                                <i class="fas fa-download me-2"></i>Download Structure Backup
                            </button>
                        </form>
                    </div>
                    <div class="col-md-6">
                        <form method="POST" action="workbench.php?action=optimize">
                            <button type="submit" class="btn btn-warning w-100">
                                <i class="fas fa-magic me-2"></i>Optimize All Tables
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($action === 'query'): ?>
            <!-- SQL Query Editor -->
            <div class="content-card">
                <h5 class="mb-4"><i class="fas fa-terminal me-2"></i>SQL Query Editor</h5>
                <form method="POST" action="workbench.php?action=query">
                    <div class="mb-3">
                        <textarea name="query" class="form-control sql-editor" placeholder="Enter your SQL query here..."><?php echo htmlspecialchars($query ?? ''); ?></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-play me-2"></i>Execute Query
                    </button>
                </form>
            </div>

            <?php if (!empty($queryResult)): ?>
            <div class="content-card">
                <h5 class="mb-4"><i class="fas fa-list me-2"></i>Query Results (<?php echo count($queryResult); ?> rows)</h5>
                <div class="query-result table-responsive">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <?php foreach (array_keys($queryResult[0]) as $column): ?>
                                <th><?php echo htmlspecialchars($column); ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($queryResult as $row): ?>
                            <tr>
                                <?php foreach ($row as $value): ?>
                                <td><?php echo htmlspecialchars(is_null($value) ? 'NULL' : $value); ?></td>
                                <?php endforeach; ?>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>

            <?php if ($queryError): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-triangle me-2"></i><?php echo htmlspecialchars($queryError); ?>
            </div>
            <?php endif; ?>

            <!-- Quick Queries -->
            <div class="content-card">
                <h5 class="mb-4"><i class="fas fa-bolt me-2"></i>Quick Queries</h5>
                <div class="row">
                    <div class="col-md-6 mb-2">
                        <button class="btn btn-outline-secondary w-100" onclick="setQuery('SHOW TABLES')">
                            Show Tables
                        </button>
                    </div>
                    <div class="col-md-6 mb-2">
                        <button class="btn btn-outline-secondary w-100" onclick="setQuery('SELECT * FROM products LIMIT 10')">
                            Sample Products
                        </button>
                    </div>
                    <div class="col-md-6 mb-2">
                        <button class="btn btn-outline-secondary w-100" onclick="setQuery('SELECT * FROM sales ORDER BY sale_date DESC LIMIT 10')">
                            Recent Sales
                        </button>
                    </div>
                    <div class="col-md-6 mb-2">
                        <button class="btn btn-outline-secondary w-100" onclick="setQuery('SELECT COUNT(*) as total_products FROM products')">
                            Count Products
                        </button>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($action === 'browse' && isset($tableData)): ?>
            <!-- Table Browser -->
            <div class="content-card">
                <h5 class="mb-4">
                    <i class="fas fa-table me-2"></i>Browsing: <?php echo htmlspecialchars($tableName); ?>
                    <span class="badge bg-secondary ms-2"><?php echo number_format($totalRows); ?> rows</span>
                </h5>
                
                <div class="table-responsive query-result">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <?php foreach ($columns as $column): ?>
                                <th><?php echo htmlspecialchars($column['Field']); ?> 
                                    <small class="text-muted">(<?php echo htmlspecialchars($column['Type']); ?>)</small>
                                </th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($tableData as $row): ?>
                            <tr>
                                <?php foreach ($row as $value): ?>
                                <td><?php echo htmlspecialchars(is_null($value) ? 'NULL' : substr($value, 0, 100)); ?></td>
                                <?php endforeach; ?>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <?php if ($totalPages > 1): ?>
                <nav aria-label="Table pagination" class="mt-3">
                    <ul class="pagination justify-content-center">
                        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                        <li class="page-item <?php echo $i === $page ? 'active' : ''; ?>">
                            <a class="page-link" href="workbench.php?action=browse&table=<?php echo urlencode($tableName); ?>&page=<?php echo $i; ?>">
                                <?php echo $i; ?>
                            </a>
                        </li>
                        <?php endfor; ?>
                    </ul>
                </nav>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if ($action === 'structure' && isset($columns)): ?>
            <!-- Table Structure -->
            <div class="content-card">
                <h5 class="mb-4"><i class="fas fa-info-circle me-2"></i>Table Structure: <?php echo htmlspecialchars($tableName); ?></h5>
                
                <h6 class="mb-3">Columns</h6>
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Field</th>
                                <th>Type</th>
                                <th>Null</th>
                                <th>Key</th>
                                <th>Default</th>
                                <th>Extra</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($columns as $column): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($column['Field']); ?></strong></td>
                                <td><?php echo htmlspecialchars($column['Type']); ?></td>
                                <td><?php echo htmlspecialchars($column['Null']); ?></td>
                                <td><?php echo htmlspecialchars($column['Key']); ?></td>
                                <td><?php echo htmlspecialchars($column['Default'] ?? 'NULL'); ?></td>
                                <td><?php echo htmlspecialchars($column['Extra']); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if (!empty($indexes)): ?>
                <h6 class="mb-3 mt-4">Indexes</h6>
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Key Name</th>
                                <th>Column</th>
                                <th>Type</th>
                                <th>Unique</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($indexes as $index): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($index['Key_name']); ?></td>
                                <td><?php echo htmlspecialchars($index['Column_name']); ?></td>
                                <td><?php echo htmlspecialchars($index['Index_type']); ?></td>
                                <td><?php echo $index['Non_unique'] ? 'No' : 'Yes'; ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>

                <?php if (isset($createTable)): ?>
                <h6 class="mb-3 mt-4">CREATE TABLE Statement</h6>
                <pre class="bg-light p-3 rounded"><code><?php echo htmlspecialchars($createTable['Create Table']); ?></code></pre>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if ($action === 'backup'): ?>
            <!-- Backup Page -->
            <div class="content-card">
                <h5 class="mb-4"><i class="fas fa-download me-2"></i>Database Backup</h5>
                <p class="text-muted mb-4">Download a backup of your database structure. This includes all table definitions but not the data for security reasons.</p>
                
                <form method="POST" action="workbench.php?action=backup">
                    <button type="submit" class="btn btn-primary btn-lg">
                        <i class="fas fa-download me-2"></i>Download Structure Backup (.sql)
                    </button>
                </form>
            </div>
        <?php endif; ?>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function setQuery(query) {
            document.querySelector('.sql-editor').value = query;
        }
    </script>
</body>
</html>
