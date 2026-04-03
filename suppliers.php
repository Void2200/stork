<?php
require_once 'config.php';
requireLogin();

// Handle supplier actions
$action = $_GET['action'] ?? 'list';
$message = '';
$error = '';

// Initialize variables
$search = '';
$page = 1;
$totalSuppliers = 0;
$suppliers = [];

switch ($action) {
    case 'add':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $data = [
                'name' => sanitize($_POST['name'] ?? ''),
                'contact_person' => sanitize($_POST['contact_person'] ?? ''),
                'email' => sanitize($_POST['email'] ?? ''),
                'phone' => sanitize($_POST['phone'] ?? ''),
                'address' => sanitize($_POST['address'] ?? '')
            ];
            
            // Validate required fields
            $required = ['name', 'contact_person'];
            $errors = validateRequired($data, $required);
            
            // Validate email format if provided
            if (!empty($data['email']) && !validateEmail($data['email'])) {
                $errors['email'] = 'Invalid email format';
            }
            
            if (empty($errors)) {
                try {
                    $stmt = $pdo->prepare("
                        INSERT INTO suppliers (name, contact_person, email, phone, address, created_at) 
                        VALUES (?, ?, ?, ?, ?, NOW())
                    ");
                    $stmt->execute([
                        $data['name'],
                        $data['contact_person'],
                        $data['email'],
                        $data['phone'],
                        $data['address']
                    ]);
                    
                    $_SESSION['success'] = 'Supplier created successfully!';
                    header('Location: suppliers.php');
                    exit();
                } catch (PDOException $e) {
                    $error = 'Error creating supplier: ' . $e->getMessage();
                }
            } else {
                $error = 'Please fill in all required fields.';
            }
        }
        break;
        
    case 'edit':
        $id = (int)($_GET['id'] ?? 0);
        if ($id === 0) {
            header('Location: suppliers.php');
            exit();
        }
        
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $data = [
                'name' => sanitize($_POST['name'] ?? ''),
                'contact_person' => sanitize($_POST['contact_person'] ?? ''),
                'email' => sanitize($_POST['email'] ?? ''),
                'phone' => sanitize($_POST['phone'] ?? ''),
                'address' => sanitize($_POST['address'] ?? '')
            ];
            
            // Validate required fields
            $required = ['name', 'contact_person'];
            $errors = validateRequired($data, $required);
            
            if (empty($errors)) {
                try {
                    $stmt = $pdo->prepare("
                        UPDATE suppliers SET 
                        name = ?, contact_person = ?, email = ?, phone = ?, address = ?, updated_at = NOW()
                        WHERE id = ?
                    ");
                    $stmt->execute([
                        $data['name'],
                        $data['contact_person'],
                        $data['email'],
                        $data['phone'],
                        $data['address'],
                        $id
                    ]);
                    
                    $_SESSION['success'] = 'Supplier updated successfully!';
                    header('Location: suppliers.php');
                    exit();
                } catch (PDOException $e) {
                    $error = 'Error updating supplier: ' . $e->getMessage();
                }
            } else {
                $error = 'Please fill in all required fields.';
            }
        }
        
        // Get supplier data
        $stmt = $pdo->prepare("SELECT * FROM suppliers WHERE id = ?");
        $stmt->execute([$id]);
        $supplier = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$supplier) {
            header('Location: suppliers.php');
            exit();
        }
        break;
        
    case 'delete':
        $id = (int)($_GET['id'] ?? 0);
        if ($id > 0) {
            try {
                $stmt = $pdo->prepare("DELETE FROM suppliers WHERE id = ?");
                $stmt->execute([$id]);
                $_SESSION['success'] = 'Supplier deleted successfully!';
            } catch (PDOException $e) {
                $_SESSION['error'] = 'Error deleting supplier: ' . $e->getMessage();
            }
        }
        header('Location: suppliers.php');
        exit();
        
    case 'list':
    default:
        // Get suppliers list
        $page = (int)($_GET['page'] ?? 1);
        $search = sanitize($_GET['search'] ?? '');
        
        $offset = ($page - 1) * ITEMS_PER_PAGE;
        
        $whereClause = '';
        $params = [];
        
        if (!empty($search)) {
            $whereClause = "WHERE name LIKE ? OR contact_person LIKE ? OR email LIKE ?";
            $params = ["%$search%", "%$search%", "%$search%"];
        }
        
        // Get total count
        $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM suppliers $whereClause");
        $stmt->execute($params);
        $totalSuppliers = $stmt->fetch()['total'];
        
        // Get suppliers with pagination
        $stmt = $pdo->prepare("
            SELECT * FROM suppliers 
            $whereClause
            ORDER BY created_at DESC 
            LIMIT ? OFFSET ?
        ");
        $params[] = ITEMS_PER_PAGE;
        $params[] = $offset;
        $stmt->execute($params);
        $suppliers = $stmt->fetchAll();
        
        break;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Suppliers - <?php echo APP_NAME; ?></title>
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
                    <h1 class="h2">Supplier Management</h1>
                    <div class="btn-toolbar mb-2 mb-md-0">
                        <?php if ($action === 'list'): ?>
                        <a href="suppliers.php?action=add" class="btn btn-primary">
                            <i class="fas fa-plus me-2"></i>Add Supplier
                        </a>
                        <?php else: ?>
                        <a href="suppliers.php" class="btn btn-secondary">
                            <i class="fas fa-arrow-left me-2"></i>Back to Suppliers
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
                    <!-- Search and Suppliers List -->
                    <div class="content-card mb-4">
                        <form method="GET" class="row g-3">
                            <div class="col-md-8">
                                <input type="text" class="form-control" name="search" 
                                       placeholder="Search suppliers..." value="<?php echo htmlspecialchars($search ?? ''); ?>">
                            </div>
                            <div class="col-md-4">
                                <button type="submit" class="btn btn-outline-primary">
                                    <i class="fas fa-search me-2"></i>Search
                                </button>
                                <?php if (!empty($search)): ?>
                                    <a href="suppliers.php" class="btn btn-outline-secondary">
                                        <i class="fas fa-times me-2"></i>Clear
                                    </a>
                                <?php endif; ?>
                            </div>
                        </form>
                    </div>

                    <div class="content-card">
                        <?php if (empty($suppliers)): ?>
                            <div class="text-center py-5">
                                <i class="fas fa-truck fa-3x text-muted mb-3"></i>
                                <h5 class="text-muted">No suppliers found</h5>
                                <p class="text-muted">Start by adding your first supplier.</p>
                                <a href="suppliers.php?action=add" class="btn btn-primary">
                                    <i class="fas fa-plus me-2"></i>Add Supplier
                                </a>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Name</th>
                                            <th>Contact Person</th>
                                            <th>Email</th>
                                            <th>Phone</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($suppliers as $supplier): ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($supplier['name']); ?></td>
                                                <td><?php echo htmlspecialchars($supplier['contact_person']); ?></td>
                                                <td><?php echo htmlspecialchars($supplier['email'] ?? 'N/A'); ?></td>
                                                <td><?php echo htmlspecialchars($supplier['phone'] ?? 'N/A'); ?></td>
                                                <td>
                                                    <div class="btn-group btn-group-sm">
                                                        <a href="suppliers.php?action=edit&id=<?php echo $supplier['id']; ?>" 
                                                           class="btn btn-outline-primary">
                                                            <i class="fas fa-edit"></i>
                                                        </a>
                                                        <a href="suppliers.php?action=delete&id=<?php echo $supplier['id']; ?>" 
                                                           class="btn btn-outline-danger" 
                                                           onclick="return confirm('Are you sure you want to delete this supplier?')">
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
                    <!-- Add/Edit Supplier Form -->
                    <div class="content-card">
                        <h5 class="mb-4"><?php echo $action === 'add' ? 'Add New Supplier' : 'Edit Supplier'; ?></h5>
                        
                        <form method="POST">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="name" class="form-label">Supplier Name *</label>
                                    <input type="text" class="form-control" id="name" name="name" 
                                           value="<?php echo htmlspecialchars($supplier['name'] ?? ''); ?>" required>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="contact_person" class="form-label">Contact Person *</label>
                                    <input type="text" class="form-control" id="contact_person" name="contact_person" 
                                           value="<?php echo htmlspecialchars($supplier['contact_person'] ?? ''); ?>" required>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="email" class="form-label">Email</label>
                                    <input type="email" class="form-control" id="email" name="email" 
                                           value="<?php echo htmlspecialchars($supplier['email'] ?? ''); ?>">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="phone" class="form-label">Phone</label>
                                    <input type="tel" class="form-control" id="phone" name="phone" 
                                           value="<?php echo htmlspecialchars($supplier['phone'] ?? ''); ?>">
                                </div>
                            </div>
                            <div class="mb-3">
                                <label for="address" class="form-label">Address</label>
                                <textarea class="form-control" id="address" name="address" rows="3"><?php echo htmlspecialchars($supplier['address'] ?? ''); ?></textarea>
                            </div>
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save me-2"></i>
                                <?php echo $action === 'add' ? 'Create Supplier' : 'Update Supplier'; ?>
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
