<?php
require_once 'config.php';
requireLogin();

// Check permissions
if (!hasRole('admin') && !hasRole('cashier')) {
    redirectWithMessage('dashboard.php', 'Access denied', 'danger');
}

// Enhanced Barcode Generator (No GD required)
class EnhancedBarcodeGenerator {
    private $width = 300;
    private $height = 100;
    
    public function __construct($width = 300, $height = 100) {
        $this->width = $width;
        $this->height = $height;
    }
    
    public function generateBarcodeHTML($barcode, $productName = '') {
        $pattern = $this->generateBarcodePattern($barcode);
        $barWidth = ($this->width - 40) / strlen($pattern);
        
        $html = '<div style="width: ' . $this->width . 'px; height: ' . $this->height . 'px; border: 2px solid #000; background: white; font-family: monospace; position: relative; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">';
        
        if ($productName) {
            $html .= '<div style="text-align: center; font-size: 12px; font-weight: bold; padding: 2px; background: #f8f9fa;">' . htmlspecialchars($productName) . '</div>';
        }
        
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
        $html .= '<div style="text-align: center; font-size: 11px; font-weight: bold; padding: 2px; background: #f8f9fa;">' . htmlspecialchars($barcode) . '</div>';
        $html .= '</div>';
        
        return $html;
    }
    
    private function generateBarcodePattern($barcode) {
        $pattern = '110'; // Start
        
        for ($i = 0; $i < strlen($barcode); $i++) {
            $charCode = ord($barcode[$i]);
            $binary = str_pad(decbin($charCode), 7, '0', STR_PAD_LEFT);
            
            for ($j = 0; $j < strlen($binary); $j++) {
                $pattern .= $binary[$j] == '1' ? '11' : '1';
            }
            $pattern .= '0';
        }
        
        $pattern .= '110'; // End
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

// Handle actions
$action = $_GET['action'] ?? 'generate';
$message = '';
$error = '';

switch ($action) {
    case 'generate':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $productId = (int)($_POST['product_id'] ?? 0);
            $quantity = (int)($_POST['quantity'] ?? 1);
            
            if ($productId <= 0) {
                $error = 'Please select a product.';
            } else {
                try {
                    $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ? AND is_active = TRUE");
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
                        
                        // Create barcodes directory
                        $barcodeDir = 'uploads/barcodes/';
                        if (!file_exists($barcodeDir)) {
                            mkdir($barcodeDir, 0755, true);
                        }
                        
                        // Generate barcodes
                        $generator = new EnhancedBarcodeGenerator(300, 100);
                        $generatedBarcodes = [];
                        
                        for ($i = 0; $i < $quantity; $i++) {
                            $filename = $barcodeDir . 'barcode_' . $product['id'] . '_' . $product['barcode'] . '_' . time() . '_' . $i . '.html';
                            
                            if ($generator->saveBarcodeHTML($product['barcode'], $product['name'], $filename)) {
                                $generatedBarcodes[] = $filename;
                            }
                        }
                        
                        $_SESSION['generated_barcodes'] = $generatedBarcodes;
                        $message = "Successfully generated {$quantity} barcode(s) for {$product['name']}";
                    }
                } catch (PDOException $e) {
                    error_log("Barcode generation error: " . $e->getMessage());
                    $error = "Failed to generate barcode. Please try again.";
                }
            }
        }
        break;
        
    case 'download':
        if (isset($_SESSION['generated_barcodes']) && !empty($_SESSION['generated_barcodes'])) {
            $zipFile = 'uploads/barcodes_' . time() . '.zip';
            $zip = new ZipArchive();
            
            if ($zip->open($zipFile, ZipArchive::CREATE) === TRUE) {
                foreach ($_SESSION['generated_barcodes'] as $barcodeFile) {
                    if (file_exists($barcodeFile)) {
                        $zip->addFile($barcodeFile, basename($barcodeFile));
                    }
                }
                $zip->close();
                
                header('Content-Type: application/zip');
                header('Content-Disposition: attachment; filename="barcodes.zip"');
                header('Content-Length: ' . filesize($zipFile));
                readfile($zipFile);
                unlink($zipFile);
                exit;
            }
        }
        break;
}

// Get products for dropdown
$products = [];
try {
    $stmt = $pdo->query("SELECT id, name, barcode FROM products WHERE is_active = TRUE ORDER BY name");
    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Products fetch error: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Barcode Generator - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css" rel="stylesheet">
    
    <style>
        :root {
            --primary-color: #4e73df;
            --success-color: #1cc88a;
            --warning-color: #f6c23e;
            --danger-color: #e74a3b;
        }
        
        body {
            background: #f8f9fc;
            font-family: 'Nunito', sans-serif;
        }
        
        .barcode-preview {
            background: white;
            border: 1px solid #e3e6f0;
            border-radius: 0.5rem;
            padding: 1rem;
            margin: 1rem 0;
            box-shadow: 0 0.125rem 0.25rem rgba(0,0,0,0.075);
        }
    </style>
</head>
<body>
    <div class="container mt-4">
        <div class="row justify-content-center">
            <div class="col-md-8">
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h1 class="h3 mb-0">
                            <i class="fas fa-barcode me-2"></i>
                            Barcode Generator
                        </h1>
                    </div>
                    <div class="card-body">
                        <?php if ($message): ?>
                            <div class="alert alert-success">
                                <i class="fas fa-check-circle me-2"></i>
                                <?php echo htmlspecialchars($message); ?>
                                <?php if (isset($_SESSION['generated_barcodes']) && !empty($_SESSION['generated_barcodes'])): ?>
                                    <div class="mt-3">
                                        <a href="barcode_generator_fixed.php?action=download" class="btn btn-success btn-sm me-2">
                                            <i class="fas fa-download me-1"></i>Download All
                                        </a>
                                        <a href="barcode_print_template.php" class="btn btn-info btn-sm">
                                            <i class="fas fa-print me-1"></i>Print Labels
                                        </a>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                        
                        <?php if ($error): ?>
                            <div class="alert alert-danger">
                                <i class="fas fa-exclamation-triangle me-2"></i>
                                <?php echo htmlspecialchars($error); ?>
                            </div>
                        <?php endif; ?>
                        
                        <form method="POST" action="barcode_generator_fixed.php?action=generate" class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Select Product *</label>
                                <select class="form-select" name="product_id" required>
                                    <option value="">Choose a product...</option>
                                    <?php foreach ($products as $product): ?>
                                        <option value="<?php echo $product['id']; ?>">
                                            <?php echo htmlspecialchars($product['name']); ?>
                                            <?php if ($product['barcode']): ?>
                                                (<?php echo htmlspecialchars($product['barcode']); ?>)
                                            <?php endif; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="col-md-3">
                                <label class="form-label">Quantity *</label>
                                <input type="number" class="form-control" name="quantity" value="1" min="1" max="50" required>
                            </div>
                            
                            <div class="col-md-3">
                                <label class="form-label">&nbsp;</label>
                                <button type="submit" class="btn btn-primary w-100">
                                    <i class="fas fa-barcode me-2"></i>Generate
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</body>
</html>
