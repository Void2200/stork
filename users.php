<?php
require_once 'config.php';
requireLogin();
requireRole('admin');

// Handle user actions
$action = $_GET['action'] ?? 'list';
$message = '';
$error = '';

// Initialize variables to prevent undefined errors
$search = '';
$role = '';
$status = '';
$page = 1;
$totalUsers = 0;
$users = [];
$roles = ['admin', 'inventory_clerk', 'cashier', 'supplier', 'purchasing_clerk'];

switch ($action) {
    case 'add':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $data = [
                'username' => sanitize($_POST['username'] ?? ''),
                'email' => sanitize($_POST['email'] ?? ''),
                'password' => $_POST['password'] ?? '',
                'confirm_password' => $_POST['confirm_password'] ?? '',
                'full_name' => sanitize($_POST['full_name'] ?? ''),
                'role' => $_POST['role'] ?? '',
                'phone' => sanitize($_POST['phone'] ?? ''),
                'address' => sanitize($_POST['address'] ?? '')
            ];
            
            // Validate required fields
            $required = ['username', 'email', 'password', 'full_name', 'role'];
            $errors = validateRequired($data, $required);
            
            // Validate email format
            if (!validateEmail($data['email'])) {
                $errors['email'] = 'Invalid email format';
            }
            
            // Validate password match
            if ($data['password'] !== $data['confirm_password']) {
                $errors['password'] = 'Passwords do not match';
            }
            
            // Validate password strength
            if (strlen($data['password']) < 8) {
                $errors['password'] = 'Password must be at least 8 characters long';
            }
            
            // Check if username already exists
            $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ?");
            $stmt->execute([$data['username']]);
            if ($stmt->fetch()) {
                $errors['username'] = 'Username already exists';
            }
            
            // Check if email already exists
            $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
            $stmt->execute([$data['email']]);
            if ($stmt->fetch()) {
                $errors['email'] = 'Email already exists';
            }
            
            if (empty($errors)) {
                try {
                    $stmt = $pdo->prepare("
                        INSERT INTO users (username, email, password_hash, full_name, role, phone, address)
                        VALUES (?, ?, ?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([
                        $data['username'],
                        $data['email'],
                        hashPassword($data['password']),
                        $data['full_name'],
                        $data['role'],
                        $data['phone'],
                        $data['address']
                    ]);
                    
                    logActivity($_SESSION['user_id'], 'user_created', [
                        'table' => 'users',
                        'record_id' => $pdo->lastInsertId(),
                        'new_values' => $data
                    ]);
                    
                    $message = 'User created successfully!';
                    $action = 'list';
                } catch (PDOException $e) {
                    $error = 'Error creating user: ' . $e->getMessage();
                }
            } else {
                $error = 'Please fix the errors below.';
            }
        }
        break;
        
    case 'edit':
        $userId = (int)($_GET['id'] ?? 0);
        
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $data = [
                'username' => sanitize($_POST['username'] ?? ''),
                'email' => sanitize($_POST['email'] ?? ''),
                'full_name' => sanitize($_POST['full_name'] ?? ''),
                'role' => $_POST['role'] ?? '',
                'phone' => sanitize($_POST['phone'] ?? ''),
                'address' => sanitize($_POST['address'] ?? ''),
                'is_active' => isset($_POST['is_active']) ? 1 : 0
            ];
            
            // Password change is optional
            $password = $_POST['password'] ?? '';
            $confirmPassword = $_POST['confirm_password'] ?? '';
            
            // Validate required fields
            $required = ['username', 'email', 'full_name', 'role'];
            $errors = validateRequired($data, $required);
            
            // Validate email format
            if (!validateEmail($data['email'])) {
                $errors['email'] = 'Invalid email format';
            }
            
            // Validate password if provided
            if (!empty($password)) {
                if ($password !== $confirmPassword) {
                    $errors['password'] = 'Passwords do not match';
                } elseif (strlen($password) < 8) {
                    $errors['password'] = 'Password must be at least 8 characters long';
                }
            }
            
            // Check if username already exists (excluding current user)
            $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
            $stmt->execute([$data['username'], $userId]);
            if ($stmt->fetch()) {
                $errors['username'] = 'Username already exists';
            }
            
            // Check if email already exists (excluding current user)
            $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
            $stmt->execute([$data['email'], $userId]);
            if ($stmt->fetch()) {
                $errors['email'] = 'Email already exists';
            }
            
            if (empty($errors)) {
                try {
                    // Get old user data for audit log
                    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
                    $stmt->execute([$userId]);
                    $oldUserData = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    // Update user
                    if (!empty($password)) {
                        $stmt = $pdo->prepare("
                            UPDATE users 
                            SET username = ?, email = ?, password_hash = ?, full_name = ?, 
                                role = ?, phone = ?, address = ?, is_active = ?
                            WHERE id = ?
                        ");
                        $stmt->execute([
                            $data['username'],
                            $data['email'],
                            hashPassword($password),
                            $data['full_name'],
                            $data['role'],
                            $data['phone'],
                            $data['address'],
                            $data['is_active'],
                            $userId
                        ]);
                    } else {
                        $stmt = $pdo->prepare("
                            UPDATE users 
                            SET username = ?, email = ?, full_name = ?, 
                                role = ?, phone = ?, address = ?, is_active = ?
                            WHERE id = ?
                        ");
                        $stmt->execute([
                            $data['username'],
                            $data['email'],
                            $data['full_name'],
                            $data['role'],
                            $data['phone'],
                            $data['address'],
                            $data['is_active'],
                            $userId
                        ]);
                    }
                    
                    logActivity($_SESSION['user_id'], 'user_updated', [
                        'table' => 'users',
                        'record_id' => $userId,
                        'old_values' => $oldUserData,
                        'new_values' => $data
                    ]);
                    
                    $message = 'User updated successfully!';
                    $action = 'list';
                } catch (PDOException $e) {
                    $error = 'Error updating user: ' . $e->getMessage();
                }
            } else {
                $error = 'Please fix the errors below.';
            }
        } else {
            // Get user data for editing
            $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
            $stmt->execute([$userId]);
            $userData = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$userData) {
                $error = 'User not found.';
                $action = 'list';
            }
        }
        break;
        
    case 'delete':
        $userId = (int)($_GET['id'] ?? 0);
        
        if ($userId === $_SESSION['user_id']) {
            $error = 'You cannot delete your own account.';
        } else {
            try {
                // Get user data for audit log
                $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
                $stmt->execute([$userId]);
                $userData = $stmt->fetch(PDO::FETCH_ASSOC);
                
                // Soft delete by deactivating
                $stmt = $pdo->prepare("UPDATE users SET is_active = FALSE WHERE id = ?");
                $stmt->execute([$userId]);
                
                logActivity($_SESSION['user_id'], 'user_deleted', [
                    'table' => 'users',
                    'record_id' => $userId,
                    'old_values' => $userData
                ]);
                
                $message = 'User deleted successfully!';
            } catch (PDOException $e) {
                $error = 'Error deleting user: ' . $e->getMessage();
            }
        }
        $action = 'list';
        break;
        
    case 'list':
    default:
        // Get users list
        $page = (int)($_GET['page'] ?? 1);
        $search = sanitize($_GET['search'] ?? '');
        $role = $_GET['role'] ?? '';
        $status = $_GET['status'] ?? '';
        
        $offset = ($page - 1) * ITEMS_PER_PAGE;
        
        $whereConditions = [];
        $params = [];
        
        if (!empty($search)) {
            $whereConditions[] = "(username LIKE ? OR full_name LIKE ? OR email LIKE ?)";
            $searchParam = "%$search%";
            $params[] = $searchParam;
            $params[] = $searchParam;
            $params[] = $searchParam;
        }
        
        if (!empty($role)) {
            $whereConditions[] = "role = ?";
            $params[] = $role;
        }
        
        if ($status !== '') {
            $whereConditions[] = "is_active = ?";
            $params[] = $status;
        }
        
        $whereClause = !empty($whereConditions) ? 'WHERE ' . implode(' AND ', $whereConditions) : '';
        
        // Get total count
        $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM users $whereClause");
        $stmt->execute($params);
        $totalUsers = $stmt->fetch()['total'];
        
        // Get users with pagination
        $stmt = $pdo->prepare("
            SELECT * FROM users 
            $whereClause
            ORDER BY created_at DESC 
            LIMIT ? OFFSET ?
        ");
        $params[] = ITEMS_PER_PAGE;
        $params[] = $offset;
        $stmt->execute($params);
        $users = $stmt->fetchAll();
        
        break;
}

// Get roles for dropdown
$roles = ['admin', 'inventory_clerk', 'cashier', 'supplier'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Users - <?php echo APP_NAME; ?></title>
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
        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
        }
        .status-badge {
            font-size: 0.8rem;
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
                    <h1 class="h2">User Management</h1>
                    <div class="btn-toolbar mb-2 mb-md-0">
                        <?php if ($action === 'list'): ?>
                        <a href="users.php?action=add" class="btn btn-primary">
                            <i class="fas fa-plus me-2"></i>Add User
                        </a>
                        <?php else: ?>
                        <a href="users.php" class="btn btn-secondary">
                            <i class="fas fa-arrow-left me-2"></i>Back to Users
                        </a>
                        <?php endif; ?>
                    </div>
                </div>

                <?php displayFlashMessage(); ?>

                <?php if ($action === 'list'): ?>
                    <!-- Search and Filters -->
                    <div class="content-card mb-4">
                        <form method="GET" class="row g-3">
                            <div class="col-md-4">
                                <input type="text" class="form-control" name="search" 
                                       placeholder="Search users..." value="<?php echo htmlspecialchars($search ?? ''); ?>">
                            </div>
                            <div class="col-md-2">
                                <select class="form-select" name="role">
                                    <option value="">All Roles</option>
                                    <?php foreach ($roles as $r): ?>
                                        <option value="<?php echo $r; ?>" <?php echo $role === $r ? 'selected' : ''; ?>>
                                            <?php echo ucfirst(str_replace('_', ' ', $r)); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <select class="form-select" name="status">
                                    <option value="">All Status</option>
                                    <option value="1" <?php echo $status === '1' ? 'selected' : ''; ?>>Active</option>
                                    <option value="0" <?php echo $status === '0' ? 'selected' : ''; ?>>Inactive</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <button type="submit" class="btn btn-primary w-100">
                                    <i class="fas fa-search me-2"></i>Search
                                </button>
                            </div>
                            <div class="col-md-2">
                                <a href="users.php" class="btn btn-outline-secondary w-100">
                                    <i class="fas fa-times me-2"></i>Clear
                                </a>
                            </div>
                        </form>
                    </div>

                    <!-- Users Table -->
                    <div class="content-card">
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>User</th>
                                        <th>Username</th>
                                        <th>Email</th>
                                        <th>Role</th>
                                        <th>Status</th>
                                        <th>Last Login</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($users)): ?>
                                        <tr>
                                            <td colspan="7" class="text-center text-muted">No users found</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($users as $user): ?>
                                            <tr>
                                                <td>
                                                    <div class="d-flex align-items-center">
                                                        <div class="user-avatar me-3">
                                                            <?php echo strtoupper(substr($user['full_name'], 0, 1)); ?>
                                                        </div>
                                                        <div>
                                                            <div class="fw-bold"><?php echo htmlspecialchars($user['full_name']); ?></div>
                                                            <small class="text-muted"><?php echo htmlspecialchars($user['phone'] ?? 'N/A'); ?></small>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td><?php echo htmlspecialchars($user['username']); ?></td>
                                                <td><?php echo htmlspecialchars($user['email']); ?></td>
                                                <td>
                                                    <span class="badge bg-info">
                                                        <?php echo ucfirst(str_replace('_', ' ', $user['role'])); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <?php if ($user['is_active']): ?>
                                                        <span class="badge bg-success status-badge">Active</span>
                                                    <?php else: ?>
                                                        <span class="badge bg-danger status-badge">Inactive</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php echo $user['last_login'] ? date('M j, Y H:i', strtotime($user['last_login'])) : 'Never'; ?>
                                                </td>
                                                <td>
                                                    <div class="btn-group btn-group-sm">
                                                        <a href="users.php?action=edit&id=<?php echo $user['id']; ?>" 
                                                           class="btn btn-outline-primary" title="Edit">
                                                            <i class="fas fa-edit"></i>
                                                        </a>
                                                        <?php if ($user['id'] !== $_SESSION['user_id']): ?>
                                                        <button type="button" class="btn btn-outline-danger" 
                                                                onclick="confirmDelete(<?php echo $user['id']; ?>, '<?php echo htmlspecialchars($user['full_name']); ?>')" 
                                                                title="Delete">
                                                            <i class="fas fa-trash"></i>
                                                        </button>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        
                        <!-- Pagination -->
                        <?php if ($totalUsers > ITEMS_PER_PAGE): ?>
                            <?php 
                            echo generatePagination(
                                $totalUsers, 
                                ITEMS_PER_PAGE, 
                                $page, 
                                'users.php?page={page}&search=' . urlencode($search) . '&role=' . urlencode($role) . '&status=' . urlencode($status)
                            ); 
                            ?>
                        <?php endif; ?>
                    </div>

                <?php elseif ($action === 'add' || $action === 'edit'): ?>
                    <!-- Add/Edit User Form -->
                    <div class="content-card">
                        <h5 class="mb-4"><?php echo $action === 'add' ? 'Add New User' : 'Edit User'; ?></h5>
                        
                        <?php if ($error): ?>
                            <div class="alert alert-danger"><?php echo $error; ?></div>
                        <?php endif; ?>
                        
                        <form method="POST" class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Full Name *</label>
                                <input type="text" class="form-control" name="full_name" 
                                       value="<?php echo htmlspecialchars($userData['full_name'] ?? ''); ?>" required>
                                <?php if (isset($errors['full_name'])): ?>
                                    <div class="text-danger small"><?php echo $errors['full_name']; ?></div>
                                <?php endif; ?>
                            </div>
                            
                            <div class="col-md-6">
                                <label class="form-label">Username *</label>
                                <input type="text" class="form-control" name="username" 
                                       value="<?php echo htmlspecialchars($userData['username'] ?? ''); ?>" required>
                                <?php if (isset($errors['username'])): ?>
                                    <div class="text-danger small"><?php echo $errors['username']; ?></div>
                                <?php endif; ?>
                            </div>
                            
                            <div class="col-md-6">
                                <label class="form-label">Email *</label>
                                <input type="email" class="form-control" name="email" 
                                       value="<?php echo htmlspecialchars($userData['email'] ?? ''); ?>" required>
                                <?php if (isset($errors['email'])): ?>
                                    <div class="text-danger small"><?php echo $errors['email']; ?></div>
                                <?php endif; ?>
                            </div>
                            
                            <div class="col-md-6">
                                <label class="form-label">Role *</label>
                                <select class="form-select" name="role" required>
                                    <option value="">Select Role</option>
                                    <?php foreach ($roles as $r): ?>
                                        <option value="<?php echo $r; ?>" 
                                                <?php echo (isset($userData['role']) && $userData['role'] === $r) ? 'selected' : ''; ?>>
                                            <?php echo ucfirst(str_replace('_', ' ', $r)); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if (isset($errors['role'])): ?>
                                    <div class="text-danger small"><?php echo $errors['role']; ?></div>
                                <?php endif; ?>
                            </div>
                            
                            <div class="col-md-6">
                                <label class="form-label">Password <?php echo $action === 'edit' ? '(leave blank to keep current)' : '*'; ?></label>
                                <input type="password" class="form-control" name="password" 
                                       <?php echo $action === 'add' ? 'required' : ''; ?>>
                                <?php if (isset($errors['password'])): ?>
                                    <div class="text-danger small"><?php echo $errors['password']; ?></div>
                                <?php endif; ?>
                            </div>
                            
                            <div class="col-md-6">
                                <label class="form-label">Confirm Password <?php echo $action === 'edit' ? '' : '*'; ?></label>
                                <input type="password" class="form-control" name="confirm_password" 
                                       <?php echo $action === 'add' ? 'required' : ''; ?>>
                            </div>
                            
                            <div class="col-md-6">
                                <label class="form-label">Phone</label>
                                <input type="tel" class="form-control" name="phone" 
                                       value="<?php echo htmlspecialchars($userData['phone'] ?? ''); ?>">
                            </div>
                            
                            <div class="col-md-6">
                                <label class="form-label">Address</label>
                                <input type="text" class="form-control" name="address" 
                                       value="<?php echo htmlspecialchars($userData['address'] ?? ''); ?>">
                            </div>
                            
                            <?php if ($action === 'edit'): ?>
                            <div class="col-12">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="is_active" 
                                           id="is_active" <?php echo ($userData['is_active'] ?? 0) ? 'checked' : ''; ?>>
                                    <label class="form-check-label" for="is_active">
                                        Active User
                                    </label>
                                </div>
                            </div>
                            <?php endif; ?>
                            
                            <div class="col-12">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-save me-2"></i><?php echo $action === 'add' ? 'Create User' : 'Update User'; ?>
                                </button>
                                <a href="users.php" class="btn btn-secondary ms-2">
                                    <i class="fas fa-times me-2"></i>Cancel
                                </a>
                            </div>
                        </form>
                    </div>
                <?php endif; ?>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function confirmDelete(userId, userName) {
            if (confirm(`Are you sure you want to delete user "${userName}"? This action cannot be undone.`)) {
                window.location.href = `users.php?action=delete&id=${userId}`;
            }
        }
    </script>
</body>
</html>
