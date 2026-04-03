<?php
require_once 'config.php';
requireLogin();
requireRole('admin');

// Handle branch actions
$action = $_GET['action'] ?? 'list';
$message = '';
$error = '';

// Initialize variables
$search = '';
$page = 1;
$totalBranches = 0;
$branches = [];

switch ($action) {
    case 'add':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $data = [
                'name' => sanitize($_POST['name'] ?? ''),
                'code' => sanitize($_POST['code'] ?? ''),
                'address' => sanitize($_POST['address'] ?? ''),
                'phone' => sanitize($_POST['phone'] ?? ''),
                'email' => sanitize($_POST['email'] ?? ''),
                'manager_name' => sanitize($_POST['manager_name'] ?? ''),
                'is_active' => isset($_POST['is_active'])
            ];
            
            // Validate required fields
            $required = ['name', 'code'];
            $errors = validateRequired($data, $required);
            
            // Validate email format if provided
            if (!empty($data['email']) && !validateEmail($data['email'])) {
                $errors['email'] = 'Invalid email format';
            }
            
            // Check if branch code already exists
            $stmt = $pdo->prepare("SELECT id FROM branches WHERE code = ?");
            $stmt->execute([$data['code']]);
            if ($stmt->fetch()) {
                $errors['code'] = 'Branch code already exists';
            }
            
            if (empty($errors)) {
                try {
                    $stmt = $pdo->prepare("
                        INSERT INTO branches (name, code, address, phone, email, manager_name, is_active, created_at) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
                    ");
                    $stmt->execute([
                        $data['name'],
                        $data['code'],
                        $data['address'],
                        $data['phone'],
                        $data['email'],
                        $data['manager_name'],
                        $data['is_active']
                    ]);
                    
                    $_SESSION['success'] = 'Branch created successfully!';
                    header('Location: branches.php');
                    exit();
                } catch (PDOException $e) {
                    $error = 'Error creating branch: ' . $e->getMessage();
                }
            } else {
                $error = 'Please fill in all required fields.';
            }
        }
        break;
        
    case 'edit':
        $id = (int)($_GET['id'] ?? 0);
        if ($id === 0) {
            header('Location: branches.php');
            exit();
        }
        
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $data = [
                'name' => sanitize($_POST['name'] ?? ''),
                'code' => sanitize($_POST['code'] ?? ''),
                'address' => sanitize($_POST['address'] ?? ''),
                'phone' => sanitize($_POST['phone'] ?? ''),
                'email' => sanitize($_POST['email'] ?? ''),
                'manager_name' => sanitize($_POST['manager_name'] ?? ''),
                'is_active' => isset($_POST['is_active'])
            ];
            
            // Validate required fields
            $required = ['name', 'code'];
            $errors = validateRequired($data, $required);
            
            // Check if branch code already exists (excluding current branch)
            $stmt = $pdo->prepare("SELECT id FROM branches WHERE code = ? AND id != ?");
            $stmt->execute([$data['code'], $id]);
            if ($stmt->fetch()) {
                $errors['code'] = 'Branch code already exists';
            }
            
            if (empty($errors)) {
                try {
                    $stmt = $pdo->prepare("
                        UPDATE branches SET 
                        name = ?, code = ?, address = ?, phone = ?, email = ?, manager_name = ?, is_active = ?, updated_at = NOW()
                        WHERE id = ?
                    ");
                    $stmt->execute([
                        $data['name'],
                        $data['code'],
                        $data['address'],
                        $data['phone'],
                        $data['email'],
                        $data['manager_name'],
                        $data['is_active'],
                        $id
                    ]);
                    
                    $_SESSION['success'] = 'Branch updated successfully!';
                    header('Location: branches.php');
                    exit();
                } catch (PDOException $e) {
                    $error = 'Error updating branch: ' . $e->getMessage();
                }
            } else {
                $error = 'Please fill in all required fields.';
            }
        }
        
        // Get branch data
        $stmt = $pdo->prepare("SELECT * FROM branches WHERE id = ?");
        $stmt->execute([$id]);
        $branch = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$branch) {
            header('Location: branches.php');
            exit();
        }
        break;
        
    case 'delete':
        $id = (int)($_GET['id'] ?? 0);
        if ($id > 0) {
            try {
                // Check if branch has users
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE branch_id = ?");
                $stmt->execute([$id]);
                $userCount = $stmt->fetchColumn();
                
                if ($userCount > 0) {
                    $_SESSION['error'] = 'Cannot delete branch. It has ' . $userCount . ' associated users.';
                } else {
                    $stmt = $pdo->prepare("DELETE FROM branches WHERE id = ?");
                    $stmt->execute([$id]);
                    $_SESSION['success'] = 'Branch deleted successfully!';
                }
            } catch (PDOException $e) {
                $_SESSION['error'] = 'Error deleting branch: ' . $e->getMessage();
            }
        }
        header('Location: branches.php');
        exit();
        
    case 'list':
    default:
        // Get branches list
        $page = (int)($_GET['page'] ?? 1);
        $search = sanitize($_GET['search'] ?? '');
        
        $offset = ($page - 1) * ITEMS_PER_PAGE;
        
        $whereClause = '';
        $params = [];
        
        if (!empty($search)) {
            $whereClause = "WHERE name LIKE ? OR code LIKE ? OR manager_name LIKE ?";
            $params = ["%$search%", "%$search%", "%$search%"];
        }
        
        // Get total count
        $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM branches $whereClause");
        $stmt->execute($params);
        $totalBranches = $stmt->fetch()['total'];
        
        // Get branches with pagination
        $stmt = $pdo->prepare("
            SELECT * FROM branches 
            $whereClause
            ORDER BY created_at DESC 
            LIMIT ? OFFSET ?
        ");
        $params[] = ITEMS_PER_PAGE;
        $params[] = $offset;
        $stmt->execute($params);
        $branches = $stmt->fetchAll();
        
        break;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Branches - <?php echo APP_NAME; ?></title>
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
                    <h1 class="h2">Branch Management</h1>
                    <div class="btn-toolbar mb-2 mb-md-0">
                        <?php if ($action === 'list'): ?>
                        <a href="branches.php?action=add" class="btn btn-primary">
                            <i class="fas fa-plus me-2"></i>Add Branch
                        </a>
                        <?php else: ?>
                        <a href="branches.php" class="btn btn-secondary">
                            <i class="fas fa-arrow-left me-2"></i>Back to Branches
                        </a>
                        <?php endif; ?>
                    </div>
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

                <?php if ($action === 'list'): ?>
                    <!-- Search and Branches List -->
                    <div class="content-card mb-4">
                        <form method="GET" class="row g-3">
                            <div class="col-md-8">
                                <input type="text" class="form-control" name="search" 
                                       placeholder="Search branches..." value="<?php echo htmlspecialchars($search ?? ''); ?>">
                            </div>
                            <div class="col-md-4">
                                <button type="submit" class="btn btn-outline-primary">
                                    <i class="fas fa-search me-2"></i>Search
                                </button>
                                <?php if (!empty($search)): ?>
                                    <a href="branches.php" class="btn btn-outline-secondary">
                                        <i class="fas fa-times me-2"></i>Clear
                                    </a>
                                <?php endif; ?>
                            </div>
                        </form>
                    </div>

                    <div class="content-card">
                        <?php if (empty($branches)): ?>
                            <div class="text-center py-5">
                                <i class="fas fa-building fa-3x text-muted mb-3"></i>
                                <h5 class="text-muted">No branches found</h5>
                                <p class="text-muted">Start by adding your first branch.</p>
                                <a href="branches.php?action=add" class="btn btn-primary">
                                    <i class="fas fa-plus me-2"></i>Add Branch
                                </a>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Branch Code</th>
                                            <th>Name</th>
                                            <th>Manager</th>
                                            <th>Phone</th>
                                            <th>Status</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($branches as $branch): ?>
                                            <tr>
                                                <td>
                                                    <span class="badge bg-primary"><?php echo htmlspecialchars($branch['code']); ?></span>
                                                </td>
                                                <td>
                                                    <strong><?php echo htmlspecialchars($branch['name']); ?></strong>
                                                    <?php if ($branch['address']): ?>
                                                        <br><small class="text-muted"><?php echo htmlspecialchars($branch['address']); ?></small>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?php echo htmlspecialchars($branch['manager_name'] ?? 'N/A'); ?></td>
                                                <td><?php echo htmlspecialchars($branch['phone'] ?? 'N/A'); ?></td>
                                                <td>
                                                    <?php if ($branch['is_active']): ?>
                                                        <span class="badge bg-success">Active</span>
                                                    <?php else: ?>
                                                        <span class="badge bg-secondary">Inactive</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <div class="btn-group btn-group-sm">
                                                        <a href="branches.php?action=edit&id=<?php echo $branch['id']; ?>" 
                                                           class="btn btn-outline-primary">
                                                            <i class="fas fa-edit"></i>
                                                        </a>
                                                        <a href="branches.php?action=delete&id=<?php echo $branch['id']; ?>" 
                                                           class="btn btn-outline-danger" 
                                                           onclick="return confirm('Are you sure you want to delete this branch?')">
                                                            <i class="fas fa-trash"></i>
                                                        </a>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>

                <?php elseif ($action === 'add' || $action === 'edit'): ?>
                    <!-- Add/Edit Branch Form -->
                    <div class="content-card">
                        <h5 class="mb-4"><?php echo $action === 'add' ? 'Add New Branch' : 'Edit Branch'; ?></h5>
                        
                        <form method="POST">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="name" class="form-label">Branch Name *</label>
                                    <input type="text" class="form-control" id="name" name="name" 
                                           value="<?php echo htmlspecialchars($branch['name'] ?? ''); ?>" required>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="code" class="form-label">Branch Code *</label>
                                    <input type="text" class="form-control" id="code" name="code" 
                                           value="<?php echo htmlspecialchars($branch['code'] ?? ''); ?>" 
                                           maxlength="10" required>
                                    <small class="form-text text-muted">Unique code for the branch (e.g., BR001)</small>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="manager_name" class="form-label">Manager Name</label>
                                    <input type="text" class="form-control" id="manager_name" name="manager_name" 
                                           value="<?php echo htmlspecialchars($branch['manager_name'] ?? ''); ?>">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="phone" class="form-label">Phone Number</label>
                                    <input type="tel" class="form-control" id="phone" name="phone" 
                                           value="<?php echo htmlspecialchars($branch['phone'] ?? ''); ?>">
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="email" class="form-label">Email Address</label>
                                    <input type="email" class="form-control" id="email" name="email" 
                                           value="<?php echo htmlspecialchars($branch['email'] ?? ''); ?>">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <div class="form-check mt-4">
                                        <input class="form-check-input" type="checkbox" id="is_active" name="is_active" 
                                               <?php echo (isset($branch['is_active']) && $branch['is_active']) || $action === 'add' ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="is_active">
                                            Active Branch
                                        </label>
                                    </div>
                                </div>
                            </div>
                            <div class="mb-3">
                                <label for="address" class="form-label">Address</label>
                                <textarea class="form-control" id="address" name="address" rows="3"><?php echo htmlspecialchars($branch['address'] ?? ''); ?></textarea>
                            </div>
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save me-2"></i>
                                <?php echo $action === 'add' ? 'Create Branch' : 'Update Branch'; ?>
                            </button>
                        </form>
                    </div>
                <?php endif; ?>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
