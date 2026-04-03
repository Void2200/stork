<?php
require_once 'config.php';
requireLogin();

// Handle sales actions
$action = $_GET['action'] ?? 'list';
$message = '';
$error = '';

// Initialize variables
$search = '';
$status = '';
$page = 1;
$totalSales = 0;
$sales = [];

switch ($action) {
    case 'view':
        $id = (int)($_GET['id'] ?? 0);
        if ($id === 0) {
            header('Location: sales.php');
            exit();
        }
        
        // Get sale details
        $stmt = $pdo->prepare("
            SELECT s.*, u.username as cashier_name 
            FROM sales s 
            LEFT JOIN users u ON s.cashier_id = u.id 
            WHERE s.id = ?
        ");
        $stmt->execute([$id]);
        $sale = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$sale) {
            header('Location: sales.php');
            exit();
        }
        
        // Get sale items
        $stmt = $pdo->prepare("
            SELECT si.*, p.name as product_name, p.code as product_code 
            FROM sale_items si 
            LEFT JOIN products p ON si.product_id = p.id 
            WHERE si.sale_id = ?
        ");
        $stmt->execute([$id]);
        $saleItems = $stmt->fetchAll(PDO::FETCH_ASSOC);
        break;
        
    case 'refund':
        $id = (int)($_GET['id'] ?? 0);
        if ($id > 0) {
            try {
                $pdo->beginTransaction();
                
                // Get sale items to restore stock
                $stmt = $pdo->prepare("SELECT product_id, quantity FROM sale_items WHERE sale_id = ?");
                $stmt->execute([$id]);
                $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                // Restore product stock
                $stmt = $pdo->prepare("UPDATE products SET quantity_in_stock = quantity_in_stock + ? WHERE id = ?");
                foreach ($items as $item) {
                    $stmt->execute([$item['quantity'], $item['product_id']]);
                }
                
                // Update sale status to refunded
                $stmt = $pdo->prepare("UPDATE sales SET payment_status = 'refunded', updated_at = NOW() WHERE id = ?");
                $stmt->execute([$id]);
                
                $pdo->commit();
                $_SESSION['success'] = 'Sale refunded successfully!';
            } catch (PDOException $e) {
                $pdo->rollBack();
                $_SESSION['error'] = 'Error refunding sale: ' . $e->getMessage();
            }
        }
        header('Location: sales.php');
        exit();
        
    case 'delete':
        $id = (int)($_GET['id'] ?? 0);
        if ($id > 0) {
            try {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare("DELETE FROM sale_items WHERE sale_id = ?");
                $stmt->execute([$id]);
                $stmt = $pdo->prepare("DELETE FROM sales WHERE id = ?");
                $stmt->execute([$id]);
                $pdo->commit();
                $_SESSION['success'] = 'Sale deleted successfully!';
            } catch (PDOException $e) {
                $pdo->rollBack();
                $_SESSION['error'] = 'Error deleting sale: ' . $e->getMessage();
            }
        }
        header('Location: sales.php');
        exit();
        
    case 'list':
    default:
        // Get sales list
        $page = (int)($_GET['page'] ?? 1);
        $search = sanitize($_GET['search'] ?? '');
        $status = $_GET['status'] ?? '';
        
        $offset = ($page - 1) * ITEMS_PER_PAGE;
        
        $whereClause = '';
        $params = [];
        
        if (!empty($search) || !empty($status)) {
            $conditions = [];
            if (!empty($search)) {
                $conditions[] = "(s.receipt_number LIKE ? OR u.username LIKE ?)";
                $params[] = "%$search%";
                $params[] = "%$search%";
            }
            if (!empty($status)) {
                $conditions[] = "s.payment_status = ?";
                $params[] = $status;
            }
            $whereClause = "WHERE " . implode(' AND ', $conditions);
        }
        
        // Get total count
        $stmt = $pdo->prepare("
            SELECT COUNT(*) as total 
            FROM sales s 
            LEFT JOIN users u ON s.cashier_id = u.id 
            $whereClause
        ");
        $stmt->execute($params);
        $totalSales = $stmt->fetch()['total'];
        
        // Get sales with pagination
        $stmt = $pdo->prepare("
            SELECT s.*, u.username as cashier_name,
                   (SELECT COUNT(*) FROM sale_items WHERE sale_id = s.id) as total_items
            FROM sales s 
            LEFT JOIN users u ON s.cashier_id = u.id 
            $whereClause
            ORDER BY s.created_at DESC 
            LIMIT ? OFFSET ?
        ");
        $params[] = ITEMS_PER_PAGE;
        $params[] = $offset;
        $stmt->execute($params);
        $sales = $stmt->fetchAll();
        
        break;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sales - <?php echo APP_NAME; ?></title>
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
        .status-badge {
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 0.875rem;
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
                    <h1 class="h2">Sales Management</h1>
                    <div class="btn-toolbar mb-2 mb-md-0">
                        <a href="pos.php" class="btn btn-primary">
                            <i class="fas fa-cash-register me-2"></i>New Sale
                        </a>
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

                <?php if ($action === 'list'): ?>
                    <!-- Search and Sales List -->
                    <div class="content-card mb-4">
                        <form method="GET" class="row g-3">
                            <div class="col-md-4">
                                <input type="text" class="form-control" name="search" 
                                       placeholder="Search sales..." value="<?php echo htmlspecialchars($search ?? ''); ?>">
                            </div>
                            <div class="col-md-3">
                                <select class="form-select" name="status">
                                    <option value="">All Status</option>
                                    <option value="completed" <?php echo $status === 'completed' ? 'selected' : ''; ?>>Completed</option>
                                    <option value="refunded" <?php echo $status === 'refunded' ? 'selected' : ''; ?>>Refunded</option>
                                </select>
                            </div>
                            <div class="col-md-5">
                                <button type="submit" class="btn btn-outline-primary">
                                    <i class="fas fa-search me-2"></i>Search
                                </button>
                                <?php if (!empty($search) || !empty($status)): ?>
                                    <a href="sales.php" class="btn btn-outline-secondary">
                                        <i class="fas fa-times me-2"></i>Clear
                                    </a>
                                <?php endif; ?>
                            </div>
                        </form>
                    </div>

                    <div class="content-card">
                        <?php if (empty($sales)): ?>
                            <div class="text-center py-5">
                                <i class="fas fa-chart-line fa-3x text-muted mb-3"></i>
                                <h5 class="text-muted">No sales found</h5>
                                <p class="text-muted">Start by making your first sale at the Point of Sale.</p>
                                <a href="pos.php" class="btn btn-primary">
                                    <i class="fas fa-cash-register me-2"></i>New Sale
                                </a>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Receipt #</th>
                                            <th>Date</th>
                                            <th>Cashier</th>
                                            <th>Items</th>
                                            <th>Total</th>
                                            <th>Status</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($sales as $sale): ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($sale['receipt_number']); ?></td>
                                                <td><?php echo date('M d, Y H:i', strtotime($sale['created_at'])); ?></td>
                                                <td><?php echo htmlspecialchars($sale['cashier_name'] ?? 'N/A'); ?></td>
                                                <td><?php echo $sale['total_items']; ?></td>
                                                <td><?php echo formatCurrency($sale['total_amount']); ?></td>
                                                <td>
                                                    <?php
                                                    $statusClass = [
                                                        'paid' => 'bg-success',
                                                        'refunded' => 'bg-warning'
                                                    ];
                                                    ?>
                                                    <span class="status-badge <?php echo $statusClass[$sale['payment_status']]; ?> text-white">
                                                        <?php echo ucfirst($sale['payment_status']); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <div class="btn-group btn-group-sm">
                                                        <a href="sales.php?action=view&id=<?php echo $sale['id']; ?>" 
                                                           class="btn btn-outline-primary">
                                                            <i class="fas fa-eye"></i>
                                                        </a>
                                                        <?php if ($sale['payment_status'] === 'paid'): ?>
                                                        <a href="sales.php?action=refund&id=<?php echo $sale['id']; ?>" 
                                                           class="btn btn-outline-warning" 
                                                           onclick="return confirm('Are you sure you want to refund this sale?')">
                                                            <i class="fas fa-undo"></i>
                                                        </a>
                                                        <?php endif; ?>
                                                        <a href="sales.php?action=delete&id=<?php echo $sale['id']; ?>" 
                                                           class="btn btn-outline-danger" 
                                                           onclick="return confirm('Are you sure you want to delete this sale?')">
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

                <?php elseif ($action === 'view'): ?>
                    <!-- View Sale Details -->
                    <div class="content-card">
                        <div class="d-flex justify-content-between align-items-start mb-4">
                            <div>
                                <h5>Receipt #<?php echo htmlspecialchars($sale['receipt_number']); ?></h5>
                                <p class="text-muted mb-1">Cashier: <?php echo htmlspecialchars($sale['cashier_name']); ?></p>
                                <p class="text-muted mb-1">Date: <?php echo date('M d, Y H:i:s', strtotime($sale['created_at'])); ?></p>
                                <?php if ($sale['customer_name']): ?>
                                    <p class="text-muted mb-1">Customer: <?php echo htmlspecialchars($sale['customer_name']); ?></p>
                                <?php endif; ?>
                            </div>
                            <div>
                                <span class="status-badge <?php echo $statusClass[$sale['payment_status']]; ?> text-white">
                                    <?php echo ucfirst($sale['payment_status']); ?>
                                </span>
                            </div>
                        </div>
                        
                        <?php if ($sale['notes']): ?>
                            <div class="mb-3">
                                <strong>Notes:</strong><br>
                                <?php echo nl2br(htmlspecialchars($sale['notes'])); ?>
                            </div>
                        <?php endif; ?>
                        
                        <h6 class="mb-3">Sale Items</h6>
                        <div class="table-responsive">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Product</th>
                                        <th>Quantity</th>
                                        <th>Unit Price</th>
                                        <th>Total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php 
                                    foreach ($saleItems as $item): 
                                    ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($item['product_name']); ?></td>
                                            <td><?php echo $item['quantity']; ?></td>
                                            <td><?php echo formatCurrency($item['unit_price']); ?></td>
                                            <td><?php echo formatCurrency($item['total_price']); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                                <tfoot>
                                    <tr>
                                        <th colspan="3">Subtotal:</th>
                                        <th><?php echo formatCurrency($sale['subtotal']); ?></th>
                                    </tr>
                                    <?php if ($sale['tax_amount'] > 0): ?>
                                    <tr>
                                        <th colspan="3">Tax:</th>
                                        <th><?php echo formatCurrency($sale['tax_amount']); ?></th>
                                    </tr>
                                    <?php endif; ?>
                                    <?php if ($sale['discount_amount'] > 0): ?>
                                    <tr>
                                        <th colspan="3">Discount:</th>
                                        <th>-<?php echo formatCurrency($sale['discount_amount']); ?></th>
                                    </tr>
                                    <?php endif; ?>
                                    <tr>
                                        <th colspan="3">Total:</th>
                                        <th><?php echo formatCurrency($sale['total_amount']); ?></th>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                        
                        <div class="mt-4">
                            <a href="sales.php" class="btn btn-secondary">
                                <i class="fas fa-arrow-left me-2"></i>Back to Sales
                            </a>
                            <?php if ($sale['payment_status'] === 'paid'): ?>
                                <a href="sales.php?action=refund&id=<?php echo $sale['id']; ?>" 
                                   class="btn btn-warning" 
                                   onclick="return confirm('Are you sure you want to refund this sale?')">
                                    <i class="fas fa-undo me-2"></i>Refund Sale
                                </a>
                            <?php endif; ?>
                            <button type="button" class="btn btn-primary" onclick="window.print()">
                                <i class="fas fa-print me-2"></i>Print Receipt
                            </button>
                        </div>
                    </div>
                <?php endif; ?>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
