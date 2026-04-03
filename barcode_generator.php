<?php
require_once 'config.php';
requireLogin();

// Check permissions
if (!hasRole('admin') && !hasRole('cashier')) {
    redirectWithMessage('dashboard.php', 'Access denied', 'danger');
}

// HTML/CSS Barcode Generator (No GD required)
class SimpleBarcodeGenerator {
    private $width = 300;
    private $height = 100;
    
    public function __construct($width = 300, $height = 100) {
        $this->width = $width;
        $this->height = $height;
    }
    
    public function generateBarcodeHTML($barcode, $productName = '') {
        // Generate barcode pattern
        $pattern = $this->generateBarcodePattern($barcode);
        
        // Create HTML barcode
        $html = '<div style="width: ' . $this->width . 'px; height: ' . $this->height . 'px; border: 1px solid #000; background: white; font-family: monospace; position: relative;">';
        
        if ($productName) {
            $html .= '<div style="text-align: center; font-size: 12px; font-weight: bold; padding: 2px;">' . htmlspecialchars($productName) . '</div>';
        }
        
        // Generate barcode bars
        $barWidth = ($this->width - 40) / strlen($pattern);
        $barcodeHTML = '<div style="display: flex; justify-content: center; align-items: center; height: 50px; margin: 10px 20px;">';
        
        for ($i = 0; $i < strlen($pattern); $i++) {
            if ($pattern[$i] == '1') {
                $barcodeHTML .= '<div style="width: ' . $barWidth . 'px; height: 40px; background: black;"></div>';
            } else {
                $barcodeHTML .= '<div style="width: ' . $barWidth . 'px; height: 40px; background: white;"></div>';
            }
        }
        
        $barcodeHTML .= '</div>';
        $html .= $barcodeHTML;
        
        // Add barcode number
        $html .= '<div style="text-align: center; font-size: 10px; padding: 2px;">' . htmlspecialchars($barcode) . '</div>';
        $html .= '</div>';
        
        return $html;
    }
    
    public function generateBarcodeCSS($barcode, $productName = '') {
        $pattern = $this->generateBarcodePattern($barcode);
        $barWidth = ($this->width - 40) / strlen($pattern);
        
        $css = ".barcode-container {
            width: {$this->width}px;
            height: {$this->height}px;
            border: 1px solid #000;
            background: white;
            font-family: 'Courier New', monospace;
            position: relative;
            padding: 5px;
            box-sizing: border-box;
        }
        .barcode-title {
            text-align: center;
            font-size: 12px;
            font-weight: bold;
            margin-bottom: 5px;
        }
        .barcode {
            display: flex;
            justify-content: center;
            height: 40px;
            margin: 5px 0;
        }
        .barcode-number {
            text-align: center;
            font-size: 10px;
            margin-top: 5px;
        }";
        
        $bars = '';
        for ($i = 0; $i < strlen($pattern); $i++) {
            $color = $pattern[$i] == '1' ? 'black' : 'white';
            $bars .= ".bar-{$i} { background: {$color}; width: {$barWidth}px; } ";
        }
        
        $html = '<style>' . $css . $bars . '</style>';
        $html .= '<div class="barcode-container">';
        if ($productName) {
            $html .= '<div class="barcode-title">' . htmlspecialchars($productName) . '</div>';
        }
        $html .= '<div class="barcode">';
        for ($i = 0; $i < strlen($pattern); $i++) {
            $html .= '<div class="bar-' . $i . '"></div>';
        }
        $html .= '</div>';
        $html .= '<div class="barcode-number">' . htmlspecialchars($barcode) . '</div>';
        $html .= '</div>';
        
        return $html;
    }
    
    private function generateBarcodePattern($barcode) {
        // Generate a simple but recognizable barcode pattern
        $pattern = '';
        
        // Start pattern
        $pattern .= '110';
        
        // Convert each character to bars
        for ($i = 0; $i < strlen($barcode); $i++) {
            $charCode = ord($barcode[$i]);
            $binary = str_pad(decbin($charCode), 7, '0', STR_PAD_LEFT);
            
            // Convert binary to bar pattern
            for ($j = 0; $j < strlen($binary); $j++) {
                $pattern .= $binary[$j] == '1' ? '11' : '1';
            }
            $pattern .= '0'; // Space between characters
        }
        
        // End pattern
        $pattern .= '110';
        
        return $pattern;
    }
    
    public function saveBarcodeHTML($barcode, $productName, $filename) {
        $html = '<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Barcode - ' . htmlspecialchars($barcode) . '</title>
    <style>
        body { margin: 0; padding: 20px; display: flex; justify-content: center; align-items: center; min-height: 100vh; }
        @media print { body { padding: 0; } }
    </style>
</head>
<body>
    ' . $this->generateBarcodeHTML($barcode, $productName) . '
</body>
</html>';
        
        return file_put_contents($filename, $html) !== false;
    }
}

$action = $_GET['action'] ?? 'generate';
$message = '';
$error = '';

switch ($action) {
    case 'generate':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $productId = (int)($_POST['product_id'] ?? 0);
            $barcodeType = $_POST['barcode_type'] ?? 'CODE128';
            $quantity = (int)($_POST['quantity'] ?? 1);
            
            if ($productId <= 0) {
                $error = 'Please select a product.';
            } elseif ($quantity <= 0 || $quantity > 100) {
                $error = 'Quantity must be between 1 and 100.';
            } else {
                try {
                    // Get product info
                    $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
                    $stmt->execute([$productId]);
                    $product = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    if (!$product) {
                        $error = 'Product not found.';
                    } else {
                        // Generate new barcode if not exists
                        if (empty($product['barcode']) || $product['barcode'] === '') {
                            $newBarcode = 'STK' . date('Y') . str_pad($productId, 8, '0', STR_PAD_LEFT);
                            
                            $stmt = $pdo->prepare("UPDATE products SET barcode = ? WHERE id = ?");
                            $stmt->execute([$newBarcode, $productId]);
                            
                            $product['barcode'] = $newBarcode;
                        }
                        
                        // Create barcodes directory if not exists
                        $barcodeDir = 'uploads/barcodes/';
                        if (!file_exists($barcodeDir)) {
                            mkdir($barcodeDir, 0755, true);
                        }
                        
                        // Generate barcode HTML files
                        $generator = new SimpleBarcodeGenerator(300, 100);
                        $generatedBarcodes = [];
                        
                        for ($i = 0; $i < $quantity; $i++) {
                            $filename = $barcodeDir . 'barcode_' . $product['id'] . '_' . $product['barcode'] . '_' . time() . '_' . $i . '.html';
                            
                            if ($generator->saveBarcodeHTML($product['barcode'], $product['name'], $filename)) {
                                $generatedBarcodes[] = $filename;
                                
                                // Save to database (if barcode_images table exists)
                                try {
                                    $stmt = $pdo->prepare("
                                        INSERT INTO barcode_images (product_id, barcode, image_path, barcode_type, width, height, generated_by)
                                        VALUES (?, ?, ?, ?, 300, 100, ?)
                                    ");
                                    $stmt->execute([$productId, $product['barcode'], $filename, $barcodeType, $_SESSION['user_id']]);
                                } catch (Exception $e) {
                                    // Table might not exist yet, continue anyway
                                }
                            }
                        }
                        
                        // Update product with latest barcode image
                        if (!empty($generatedBarcodes)) {
                            $stmt = $pdo->prepare("UPDATE products SET barcode_image = ? WHERE id = ?");
                            $stmt->execute([$generatedBarcodes[0], $productId]);
                        }
                        
                        $message = "Successfully generated $quantity barcode(s) for {$product['name']}";
                    }
                } catch (Exception $e) {
                    $error = 'Error generating barcode: ' . $e->getMessage();
                }
            }
        }
        break;
        
    case 'print':
        $productId = (int)($_GET['id'] ?? 0);
        
        if ($productId > 0) {
            try {
                $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
                $stmt->execute([$productId]);
                $product = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if (!$product) {
                    die('Product not found');
                }
                
                // Generate barcode HTML
                $generator = new SimpleBarcodeGenerator(300, 100);
                
                // Output HTML page
                header('Content-Type: text/html');
                echo '<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Barcode - ' . htmlspecialchars($product['barcode']) . '</title>
    <style>
        body { margin: 0; padding: 20px; display: flex; justify-content: center; align-items: center; min-height: 100vh; font-family: Arial, sans-serif; }
        @media print { 
            body { padding: 0; background: white; } 
            .no-print { display: none; }
        }
        .print-btn { 
            position: fixed; top: 20px; right: 20px; 
            padding: 10px 20px; background: #007bff; color: white; 
            border: none; border-radius: 5px; cursor: pointer; 
            text-decoration: none; 
        }
        .print-btn:hover { background: #0056b3; }
    </style>
</head>
<body>
    <a href="javascript:window.print()" class="print-btn no-print">🖨️ Print</a>
    ' . $generator->generateBarcodeHTML($product['barcode'], $product['name']) . '
    <script>
        // Auto-print after load
        window.onload = function() {
            setTimeout(function() {
                window.print();
            }, 500);
        };
    </script>
</body>
</html>';
                exit();
                
            } catch (Exception $e) {
                die('Error generating barcode: ' . $e->getMessage());
            }
        }
        break;
        
    case 'batch_print':
        $productIds = $_POST['product_ids'] ?? [];
        
        if (empty($productIds)) {
            die('No products selected');
        }
        
        try {
            $placeholders = str_repeat('?,', count($productIds) - 1) . '?';
            $stmt = $pdo->prepare("SELECT * FROM products WHERE id IN ($placeholders)");
            $stmt->execute($productIds);
            $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Generate batch HTML
            $generator = new SimpleBarcodeGenerator(200, 80);
            
            $html = '<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Barcode Sheet</title>
    <style>
        body { margin: 10px; font-family: Arial, sans-serif; }
        .barcode-sheet { 
            display: grid; 
            grid-template-columns: repeat(4, 1fr); 
            gap: 20px; 
            padding: 20px;
        }
        @media print {
            body { margin: 0; }
            .barcode-sheet { gap: 10px; padding: 10px; }
            .no-print { display: none; }
        }
        .print-btn { 
            position: fixed; top: 20px; right: 20px; 
            padding: 10px 20px; background: #007bff; color: white; 
            border: none; border-radius: 5px; cursor: pointer; 
            text-decoration: none; margin-bottom: 20px;
        }
    </style>
</head>
<body>
    <a href="javascript:window.print()" class="print-btn no-print">🖨️ Print Sheet</a>
    <div class="barcode-sheet">';
            
            foreach ($products as $product) {
                $html .= $generator->generateBarcodeHTML($product['barcode'], $product['name']);
            }
            
            $html .= '</div>
    <script>
        window.onload = function() {
            setTimeout(function() {
                window.print();
            }, 500);
        };
    </script>
</body>
</html>';
            
            header('Content-Type: text/html');
            echo $html;
            exit();
            
        } catch (Exception $e) {
            die('Error generating barcode sheet: ' . $e->getMessage());
        }
        break;
}

// Get products for the form
$products = [];
try {
    $stmt = $pdo->prepare("SELECT id, name, barcode FROM products ORDER BY name");
    $stmt->execute();
    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $error = 'Error loading products: ' . $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Barcode Generator - Stork POS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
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
                    <h1 class="h2">Barcode Generator</h1>
                    <div class="btn-toolbar mb-2 mb-md-0">
                        <div class="btn-group me-2">
                            <?php if (isset($_SESSION['generated_barcodes']) && !empty($_SESSION['generated_barcodes'])): ?>
                                <a href="barcode_generator.php?action=download" class="btn btn-success">
                                    <i class="fas fa-download me-2"></i>Download ZIP
                                </a>
                                <a href="barcode_generator.php?action=print" class="btn btn-primary" target="_blank">
                                    <i class="fas fa-print me-2"></i>Print
                                </a>
                            <?php endif; ?>
                        </div>
                        <a href="products.php" class="btn btn-outline-secondary">
                            <i class="fas fa-box me-2"></i>Manage Products
                        </a>
                    </div>
                </div>

                <?php displayFlashMessage(); ?>

                <!-- Features Overview -->
                <div class="row mb-4">
                    <div class="col-md-4 mb-3">
                        <div class="feature-card">
                            <div class="feature-icon">
                                <i class="fas fa-barcode"></i>
                            </div>
                            <h5>Single Barcode</h5>
                            <p>Generate barcode for individual products with custom quantity</p>
                        </div>
                    </div>
                    <div class="col-md-4 mb-3">
                        <div class="feature-card">
                            <div class="feature-icon">
                                <i class="fas fa-layer-group"></i>
                            </div>
                            <h5>Bulk Generation</h5>
                            <p>Generate barcodes for multiple products at once</p>
                        </div>
                    </div>
                    <div class="col-md-4 mb-3">
                        <div class="feature-card">
                            <div class="feature-icon">
                                <i class="fas fa-print"></i>
                            </div>
                            <h5>Print Ready</h5>
                            <p>Download or print barcodes in various formats</p>
                        </div>
                    </div>
                </div>

                <!-- Single Barcode Generation -->
                <div class="content-card mb-4">
                    <h5 class="mb-4">Generate Single Product Barcode</h5>
                    
                    <?php if ($error): ?>
                        <div class="alert alert-danger"><?php echo $error; ?></div>
                    <?php endif; ?>
                    
                    <?php if ($message): ?>
                        <div class="alert alert-success">
                            <?php echo $message; ?>
                            <?php if (isset($_SESSION['generated_barcodes']) && !empty($_SESSION['generated_barcodes'])): ?>
                                <div class="mt-3">
                                    <a href="barcode_generator.php?action=download" class="btn btn-success btn-sm me-2">
                                        <i class="fas fa-download me-1"></i>Download All
                                    </a>
                                    <a href="barcode_generator.php?action=print" class="btn btn-primary btn-sm" target="_blank">
                                        <i class="fas fa-print me-1"></i>Print All
                                    </a>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    
                    <form method="POST" action="barcode_generator.php?action=generate" class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Select Product *</label>
                            <select class="form-select" name="product_id" required>
                                <option value="">Choose a product...</option>
                                <?php foreach ($products as $product): ?>
                                    <option value="<?php echo $product['id']; ?>">
                                        <?php echo htmlspecialchars($product['name']); ?> 
                                        (<?php echo htmlspecialchars($product['barcode'] ?? 'No barcode'); ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="col-md-3">
                            <label class="form-label">Barcode Type</label>
                            <select class="form-select" name="barcode_type">
                                <option value="CODE128">CODE128</option>
                                <option value="EAN13">EAN-13</option>
                                <option value="UPC">UPC-A</option>
                                <option value="QR">QR Code</option>
                            </select>
                        </div>
                        
                        <div class="col-md-3">
                            <label class="form-label">Quantity</label>
                            <input type="number" class="form-control" name="quantity" 
                                   min="1" max="100" value="1" required>
                        </div>
                        
                        <div class="col-12">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-barcode me-2"></i>Generate Barcode
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Bulk Barcode Generation -->
                <div class="content-card mb-4">
                    <h5 class="mb-4">Bulk Barcode Generation</h5>
                    
                    <form method="POST" action="barcode_generator.php?action=bulk" class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Category (Optional)</label>
                            <select class="form-select" name="category_id">
                                <option value="0">All Categories</option>
                                <?php foreach ($categories as $category): ?>
                                    <option value="<?php echo $category['id']; ?>">
                                        <?php echo htmlspecialchars($category['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="col-md-6">
                            <label class="form-label">Barcode Type</label>
                            <select class="form-select" name="barcode_type">
                                <option value="CODE128">CODE128</option>
                                <option value="EAN13">EAN-13</option>
                                <option value="UPC">UPC-A</option>
                                <option value="QR">QR Code</option>
                            </select>
                        </div>
                        
                        <div class="col-12">
                            <button type="submit" class="btn btn-warning">
                                <i class="fas fa-layer-group me-2"></i>Generate Bulk Barcodes
                            </button>
                            <small class="text-muted ms-2">
                                This will generate barcodes for all products that don't have one yet.
                            </small>
                        </div>
                    </form>
                </div>

                <!-- Barcode Generation History -->
                <div class="content-card">
                    <h5 class="mb-4">Recent Generations</h5>
                    
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Date & Time</th>
                                    <th>Product</th>
                                    <th>Barcode</th>
                                    <th>Type</th>
                                    <th>Generated By</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($barcodeHistory)): ?>
                                    <tr>
                                        <td colspan="5" class="text-center text-muted">No barcode generation history found</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($barcodeHistory as $history): ?>
                                        <tr>
                                            <td><?php echo date('M j, Y H:i', strtotime($history['generated_at'])); ?></td>
                                            <td><?php echo htmlspecialchars($history['product_name']); ?></td>
                                            <td><code><?php echo htmlspecialchars($history['barcode']); ?></code></td>
                                            <td>
                                                <span class="badge bg-info"><?php echo $history['barcode_type']; ?></span>
                                            </td>
                                            <td><?php echo htmlspecialchars($history['generated_by_name']); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Auto-refresh history every 30 seconds
        setInterval(function() {
            location.reload();
        }, 30000);
    </script>
</body>
</html>
