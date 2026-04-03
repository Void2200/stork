<?php
require_once 'config.php';
requireLogin();

// Check permissions
if (!hasRole('admin') && !hasRole('cashier')) {
    redirectWithMessage('dashboard.php', 'Access denied', 'danger');
}

// Visual Barcode Generator using Canvas/SVG
class VisualBarcodeGenerator {
    private $width = 300;
    private $height = 120;
    
    public function __construct($width = 300, $height = 120) {
        $this->width = $width;
        $this->height = $height;
    }
    
    public function generateBarcodeSVG($barcode, $productName = '') {
        $pattern = $this->generateBarcodePattern($barcode);
        $barWidth = ($this->width - 40) / strlen($pattern);
        
        $svg = '<?xml version="1.0" encoding="UTF-8"?>';
        $svg .= '<svg width="' . $this->width . '" height="' . $this->height . '" xmlns="http://www.w3.org/2000/svg">';
        $svg .= '<rect width="100%" height="100%" fill="white" stroke="black" stroke-width="2"/>';
        
        // Product name
        if ($productName) {
            $svg .= '<text x="50%" y="20" text-anchor="middle" font-family="Arial" font-size="12" font-weight="bold">' . htmlspecialchars($productName) . '</text>';
        }
        
        // Barcode bars
        $xPos = 20;
        for ($i = 0; $i < strlen($pattern); $i++) {
            if ($pattern[$i] == '1') {
                $svg .= '<rect x="' . $xPos . '" y="30" width="' . $barWidth . '" height="50" fill="black"/>';
            }
            $xPos += $barWidth;
        }
        
        // Barcode number
        $svg .= '<text x="50%" y="' . ($this->height - 10) . '" text-anchor="middle" font-family="Arial" font-size="11" font-weight="bold">' . htmlspecialchars($barcode) . '</text>';
        $svg .= '</svg>';
        
        return $svg;
    }
    
    public function generateBarcodePNG($barcode, $productName = '') {
        // Use SVG as base and convert to data URI
        $svg = $this->generateBarcodeSVG($barcode, $productName);
        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }
    
    private function generateBarcodePattern($barcode) {
        $pattern = '110'; // Start pattern
        
        for ($i = 0; $i < strlen($barcode); $i++) {
            $charCode = ord($barcode[$i]);
            $binary = str_pad(decbin($charCode), 7, '0', STR_PAD_LEFT);
            
            for ($j = 0; $j < strlen($binary); $j++) {
                $pattern .= $binary[$j] == '1' ? '11' : '1';
            }
            $pattern .= '0'; // Space between characters
        }
        
        $pattern .= '110'; // End pattern
        return $pattern;
    }
    
    public function saveBarcodeImage($barcode, $productName, $filename) {
        $svg = $this->generateBarcodeSVG($barcode, $productName);
        return file_put_contents($filename, $svg) !== false;
    }
}

// Handle actions
$action = $_GET['action'] ?? 'view';
$message = '';
$error = '';

switch ($action) {
    case 'generate':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $productId = (int)($_POST['product_id'] ?? 0);
            $quantity = (int)($_POST['quantity'] ?? 1);
            $format = $_POST['format'] ?? 'svg';
            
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
                        $generator = new VisualBarcodeGenerator(300, 120);
                        $generatedBarcodes = [];
                        
                        for ($i = 0; $i < $quantity; $i++) {
                            if ($format === 'svg') {
                                $filename = $barcodeDir . 'barcode_' . $product['id'] . '_' . $product['barcode'] . '_' . time() . '_' . $i . '.svg';
                                if ($generator->saveBarcodeImage($product['barcode'], $product['name'], $filename)) {
                                    $generatedBarcodes[] = $filename;
                                }
                            }
                        }
                        
                        $_SESSION['generated_barcodes'] = $generatedBarcodes;
                        $message = "Successfully generated {$quantity} barcode image(s) for {$product['name']}";
                    }
                } catch (PDOException $e) {
                    error_log("Barcode generation error: " . $e->getMessage());
                    $error = "Failed to generate barcode. Please try again.";
                }
            }
        }
        break;
        
    case 'preview':
        $productId = (int)($_GET['product_id'] ?? 0);
        if ($productId > 0) {
            try {
                $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ? AND is_active = TRUE");
                $stmt->execute([$productId]);
                $product = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($product) {
                    if (empty($product['barcode'])) {
                        $product['barcode'] = 'STK' . date('Y') . str_pad($productId, 8, '0', STR_PAD_LEFT);
                    }
                    
                    $generator = new VisualBarcodeGenerator();
                    $barcodeImage = $generator->generateBarcodeSVG($product['barcode'], $product['name']);
                    
                    header('Content-Type: image/svg+xml');
                    header('Content-Disposition: inline; filename="barcode_' . $product['barcode'] . '.svg"');
                    echo $barcodeImage;
                    exit;
                }
            } catch (Exception $e) {
                error_log("Preview error: " . $e->getMessage());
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
                header('Content-Disposition: attachment; filename="barcode_images.zip"');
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
    <title>Visual Barcode Generator - <?php echo APP_NAME; ?></title>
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
            border: 2px solid #e3e6f0;
            border-radius: 0.5rem;
            padding: 2rem;
            margin: 1rem 0;
            box-shadow: 0 0.125rem 0.25rem rgba(0,0,0,0.075);
            text-align: center;
        }
        
        .barcode-image {
            max-width: 100%;
            height: auto;
            border: 1px solid #000;
            background: white;
        }
        
        .product-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 1rem;
            margin-top: 1rem;
        }
        
        .product-card {
            border: 2px solid #e3e6f0;
            border-radius: 0.5rem;
            padding: 1rem;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        
        .product-card:hover {
            border-color: var(--primary-color);
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.15);
        }
        
        .preview-modal .modal-dialog {
            max-width: 400px;
        }
    </style>
</head>
<body>
    <div class="container mt-4">
        <div class="row justify-content-center">
            <div class="col-md-10">
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h1 class="h3 mb-0">
                            <i class="fas fa-barcode me-2"></i>
                            Visual Barcode Generator
                        </h1>
                        <small class="text-white-50">Generate actual barcode images like in photos</small>
                    </div>
                    <div class="card-body">
                        <?php if ($message): ?>
                            <div class="alert alert-success">
                                <i class="fas fa-check-circle me-2"></i>
                                <?php echo htmlspecialchars($message); ?>
                                <?php if (isset($_SESSION['generated_barcodes']) && !empty($_SESSION['generated_barcodes'])): ?>
                                    <div class="mt-3">
                                        <a href="barcode_image_generator.php?action=download" class="btn btn-success btn-sm me-2">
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
                        
                        <!-- Quick Product Grid -->
                        <div class="mb-4">
                            <h5><i class="fas fa-box me-2"></i>Quick Barcode Generation</h5>
                            <div class="product-grid">
                                <?php foreach ($products as $product): ?>
                                    <div class="product-card" onclick="previewBarcode(<?php echo $product['id']; ?>)">
                                        <div class="mb-2">
                                            <?php if (!empty($product['barcode'])): ?>
                                                <img src="barcode_image_generator.php?action=preview&product_id=<?php echo $product['id']; ?>" 
                                                     alt="Barcode" class="barcode-image" style="height: 60px;">
                                            <?php else: ?>
                                                <div class="text-muted">
                                                    <i class="fas fa-barcode fa-2x"></i>
                                                    <br><small>No barcode</small>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                        <h6 class="mb-1"><?php echo htmlspecialchars($product['name']); ?></h6>
                                        <small class="text-muted"><?php echo htmlspecialchars($product['barcode'] ?? 'N/A'); ?></small>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        
                        <!-- Generation Form -->
                        <form method="POST" action="barcode_image_generator.php?action=generate" class="row g-3">
                            <div class="col-md-4">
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
                            
                            <div class="col-md-2">
                                <label class="form-label">Quantity *</label>
                                <input type="number" class="form-control" name="quantity" value="1" min="1" max="50" required>
                            </div>
                            
                            <div class="col-md-2">
                                <label class="form-label">Format *</label>
                                <select class="form-select" name="format" required>
                                    <option value="svg">SVG Image</option>
                                    <option value="png">PNG Image</option>
                                </select>
                            </div>
                            
                            <div class="col-md-4">
                                <label class="form-label">&nbsp;</label>
                                <button type="submit" class="btn btn-primary w-100">
                                    <i class="fas fa-image me-2"></i>Generate Images
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Preview Modal -->
    <div class="modal fade preview-modal" id="previewModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Barcode Preview</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body text-center">
                    <div id="previewContent"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-primary" id="downloadPreview">
                        <i class="fas fa-download me-2"></i>Download
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    
    <script>
        let previewModal = new bootstrap.Modal(document.getElementById('previewModal'));
        let currentPreviewUrl = '';
        
        function previewBarcode(productId) {
            currentPreviewUrl = 'barcode_image_generator.php?action=preview&product_id=' + productId;
            document.getElementById('previewContent').innerHTML = 
                '<img src="' + currentPreviewUrl + '" alt="Barcode" class="barcode-image">';
            previewModal.show();
        }
        
        document.getElementById('downloadPreview').addEventListener('click', function() {
            if (currentPreviewUrl) {
                const link = document.createElement('a');
                link.href = currentPreviewUrl;
                link.download = 'barcode.svg';
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
            }
        });
        
        // Show messages
        <?php if ($message): ?>
            Swal.fire({
                icon: 'success',
                title: 'Success!',
                text: '<?php echo addslashes($message); ?>',
                timer: 3000
            });
        <?php endif; ?>
        
        <?php if ($error): ?>
            Swal.fire({
                icon: 'error',
                title: 'Error',
                text: '<?php echo addslashes($error); ?>'
            });
        <?php endif; ?>
    </script>
</body>
</html>
