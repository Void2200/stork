<?php
require_once 'config.php';
requireLogin();

// Check permissions
if (!hasRole('admin') && !hasRole('cashier')) {
    redirectWithMessage('dashboard.php', 'Access denied', 'danger');
}

// Professional Barcode Printer Generator
class BarcodePrinterGenerator {
    private $labelWidth = 100;  // mm (standard 4-inch label)
    private $labelHeight = 50;  // mm
    private $dpi = 300;         // DPI for high quality
    
    public function __construct($labelWidth = 100, $labelHeight = 50, $dpi = 300) {
        $this->labelWidth = $labelWidth;
        $this->labelHeight = $labelHeight;
        $this->dpi = $dpi;
    }
    
    public function generatePrintableHTML($products, $layout = 'standard') {
        $html = '<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Barcode Labels - Printer Layout</title>
    <style>
        @page {
            size: auto;
            margin: 5mm; /* Minimal margins for barcode printer */
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: "Arial Black", Arial, sans-serif;
            background: white;
            font-size: 8pt;
        }
        
        .barcode-sheet {
            width: 100%;
            display: grid;
            gap: 2mm;
            padding: 2mm;
        }
        
        /* Standard Layout - 2x4 labels per sheet */
        .layout-standard {
            grid-template-columns: repeat(4, 1fr);
            grid-template-rows: repeat(8, 1fr);
        }
        
        /* Compact Layout - 3x6 labels per sheet */
        .layout-compact {
            grid-template-columns: repeat(6, 1fr);
            grid-template-rows: repeat(6, 1fr);
        }
        
        /* Large Layout - 2x3 labels per sheet */
        .layout-large {
            grid-template-columns: repeat(3, 1fr);
            grid-template-rows: repeat(4, 1fr);
        }
        
        .barcode-label {
            border: 1px solid #000;
            width: ' . $this->labelWidth . 'mm;
            height: ' . $this->labelHeight . 'mm;
            padding: 2mm;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            page-break-inside: avoid;
            background: white;
        }
        
        .product-name {
            font-size: 6pt;
            font-weight: bold;
            text-align: center;
            line-height: 1.1;
            max-height: 12mm;
            overflow: hidden;
            text-transform: uppercase;
        }
        
        .barcode-container {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 1mm 0;
        }
        
        .barcode-svg {
            width: 100%;
            height: 20mm;
            max-width: 90%;
        }
        
        .barcode-number {
            font-size: 7pt;
            font-weight: bold;
            text-align: center;
            font-family: "Courier New", monospace;
            letter-spacing: 0.5px;
        }
        
        .price-tag {
            font-size: 8pt;
            font-weight: bold;
            text-align: center;
            color: #000;
        }
        
        /* Print-specific styles */
        @media print {
            body {
                margin: 0;
                padding: 0;
            }
            
            .barcode-sheet {
                margin: 0;
                padding: 0;
            }
            
            .barcode-label {
                page-break-inside: avoid;
                page-break-after: auto;
            }
        }
        
        /* Thermal printer optimization */
        .thermal-print {
            color: #000 !important;
            background: #fff !important;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
    </style>
</head>
<body class="thermal-print">
    <div class="barcode-sheet layout-' . $layout . '">';
        
        foreach ($products as $product) {
            $html .= $this->generateLabelHTML($product);
        }
        
        $html .= '</div>
</body>
</html>';
        
        return $html;
    }
    
    public function generateLabelHTML($product) {
        $barcode = $product['barcode'];
        $productName = $product['name'];
        $price = $product['selling_price'] ?? 0;
        
        // Generate SVG barcode
        $svgBarcode = $this->generateSVGBarcode($barcode);
        
        $html = '<div class="barcode-label">
            <div class="product-name">' . htmlspecialchars(substr(strtoupper($productName), 0, 30)) . '</div>
            <div class="barcode-container">
                <svg class="barcode-svg" viewBox="0 0 150 60" preserveAspectRatio="xMidYMid meet">
                    ' . $svgBarcode . '
                </svg>
            </div>
            <div class="barcode-number">' . htmlspecialchars($barcode) . '</div>
            <div class="price-tag">₱' . number_format($price, 2) . '</div>
        </div>';
        
        return $html;
    }
    
    private function generateSVGBarcode($barcode) {
        $pattern = $this->generateBarcodePattern($barcode);
        $svg = '';
        $barWidth = 150 / strlen($pattern);
        
        for ($i = 0; $i < strlen($pattern); $i++) {
            if ($pattern[$i] == '1') {
                $x = $i * $barWidth;
                $svg .= '<rect x="' . $x . '" y="5" width="' . ($barWidth * 0.8) . '" height="40" fill="black"/>';
            }
        }
        
        return $svg;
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
    
    public function generateZPL($product) {
        // ZPL (Zebra Programming Language) for thermal printers
        $barcode = $product['barcode'];
        $name = substr($product['name'], 0, 20);
        $price = number_format($product['selling_price'] ?? 0, 2);
        
        $zpl = '^XA
^FO20,20^A0N,25,25^FD' . $name . '^FS
^FO20,50^BCN,50,Y,N,N^FD' . $barcode . '^FS
^FO20,110^A0N,20,20^FD' . $barcode . '^FS
^FO20,130^A0N,25,25^FD₱' . $price . '^FS
^XZ';
        
        return $zpl;
    }
}

// Handle actions
$action = $_GET['action'] ?? 'view';
$message = '';
$error = '';

switch ($action) {
    case 'generate':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $selectedProducts = $_POST['products'] ?? [];
            $layout = $_POST['layout'] ?? 'standard';
            $format = $_POST['format'] ?? 'html';
            
            if (empty($selectedProducts)) {
                $error = 'Please select at least one product.';
            } else {
                try {
                    $placeholders = str_repeat('?,', count($selectedProducts) - 1) . '?';
                    $stmt = $pdo->prepare("SELECT * FROM products WHERE id IN ($placeholders) AND is_active = TRUE");
                    $stmt->execute($selectedProducts);
                    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
                    
                    // Ensure all products have barcodes
                    foreach ($products as &$product) {
                        if (empty($product['barcode'])) {
                            $product['barcode'] = 'STK' . date('Y') . str_pad($product['id'], 8, '0', STR_PAD_LEFT);
                        }
                    }
                    
                    if ($format === 'html') {
                        $generator = new BarcodePrinterGenerator();
                        $html = $generator->generatePrintableHTML($products, $layout);
                        
                        // Save to file for download
                        $filename = 'uploads/barcodes_print_' . time() . '.html';
                        file_put_contents($filename, $html);
                        
                        header('Content-Type: text/html');
                        header('Content-Disposition: inline; filename="barcode_labels.html"');
                        echo $html;
                        exit;
                    } elseif ($format === 'zpl') {
                        // Generate ZPL for thermal printers
                        $zplContent = '';
                        foreach ($products as $product) {
                            $generator = new BarcodePrinterGenerator();
                            $zplContent .= $generator->generateZPL($product) . "\n";
                        }
                        
                        header('Content-Type: text/plain');
                        header('Content-Disposition: attachment; filename="barcode_labels.zpl"');
                        echo $zplContent;
                        exit;
                    } elseif ($format === 'thermal') {
                        // Redirect to thermal printer template
                        $productIds = implode(',', array_column($products, 'id'));
                        $layoutParam = $layout === 'roll' ? 'roll' : 'standard';
                        header('Location: barcode_print_template_thermal.php?action=print&products=' . $productIds . '&layout=' . $layoutParam);
                        exit;
                    }
                    
                    $message = "Barcode labels generated successfully!";
                    
                } catch (PDOException $e) {
                    error_log("Barcode generation error: " . $e->getMessage());
                    $error = "Failed to generate barcode labels.";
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
                    
                    $generator = new BarcodePrinterGenerator();
                    $html = $generator->generatePrintableHTML([$product], 'standard');
                    
                    echo $html;
                    exit;
                }
            } catch (Exception $e) {
                error_log("Preview error: " . $e->getMessage());
            }
        }
        break;
}

// Get products for selection
$products = [];
try {
    $stmt = $pdo->query("SELECT id, name, barcode, selling_price FROM products WHERE is_active = TRUE ORDER BY name");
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
    <title>Barcode Printer Layout - <?php echo APP_NAME; ?></title>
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
        
        .printer-preview {
            background: white;
            border: 2px solid #000;
            border-radius: 0.5rem;
            padding: 1rem;
            margin: 1rem 0;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        
        .label-preview {
            border: 1px solid #000;
            width: 100px;
            height: 50px;
            padding: 2px;
            font-size: 6px;
            font-family: Arial, sans-serif;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            text-align: center;
            margin: 5px;
        }
        
        .product-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 1rem;
            max-height: 400px;
            overflow-y: auto;
        }
        
        .product-card {
            border: 1px solid #e3e6f0;
            border-radius: 0.25rem;
            padding: 0.5rem;
        }
        
        .product-card:hover {
            background: #f8f9fc;
        }
        
        .layout-option {
            border: 2px solid #e3e6f0;
            border-radius: 0.5rem;
            padding: 1rem;
            margin: 0.5rem 0;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        
        .layout-option:hover, .layout-option.selected {
            border-color: var(--primary-color);
            background: #f8f9fc;
        }
        
        .layout-preview {
            display: grid;
            gap: 2px;
            margin: 0.5rem 0;
        }
        
        .layout-standard .layout-preview {
            grid-template-columns: repeat(4, 1fr);
        }
        
        .layout-compact .layout-preview {
            grid-template-columns: repeat(6, 1fr);
        }
        
        .layout-large .layout-preview {
            grid-template-columns: repeat(3, 1fr);
        }
        
        .mini-label {
            border: 1px solid #ccc;
            aspect-ratio: 2/1;
            font-size: 2px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
    </style>
</head>
<body>
    <div class="container mt-4">
        <div class="row">
            <div class="col-md-12">
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h1 class="h3 mb-0">
                            <i class="fas fa-print me-2"></i>
                            Barcode Printer Layout
                        </h1>
                        <small class="text-white-50">Optimized for thermal and barcode printers</small>
                    </div>
                    <div class="card-body">
                        <?php if ($message): ?>
                            <div class="alert alert-success">
                                <i class="fas fa-check-circle me-2"></i>
                                <?php echo htmlspecialchars($message); ?>
                            </div>
                        <?php endif; ?>
                        
                        <?php if ($error): ?>
                            <div class="alert alert-danger">
                                <i class="fas fa-exclamation-triangle me-2"></i>
                                <?php echo htmlspecialchars($error); ?>
                            </div>
                        <?php endif; ?>
                        
                        <form method="POST" action="barcode_printer_layout.php?action=generate">
                            <!-- Layout Selection -->
                            <div class="row mb-4">
                                <div class="col-md-12">
                                    <h5><i class="fas fa-th me-2"></i>Select Printer Layout</h5>
                                    <div class="row">
                                        <div class="col-md-4">
                                            <div class="layout-option layout-standard" onclick="selectLayout('standard')">
                                                <h6>Standard (4x8 labels)</h6>
                                                <p class="small text-muted">32 labels per sheet - 100x50mm</p>
                                                <div class="layout-preview">
                                                    <?php for($i = 0; $i < 12; $i++): ?>
                                                        <div class="mini-label"></div>
                                                    <?php endfor; ?>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="layout-option layout-compact" onclick="selectLayout('compact')">
                                                <h6>Compact (6x6 labels)</h6>
                                                <p class="small text-muted">36 labels per sheet - 80x40mm</p>
                                                <div class="layout-preview">
                                                    <?php for($i = 0; $i < 12; $i++): ?>
                                                        <div class="mini-label"></div>
                                                    <?php endfor; ?>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="layout-option layout-large" onclick="selectLayout('large')">
                                                <h6>Large (3x4 labels)</h6>
                                                <p class="small text-muted">12 labels per sheet - 120x60mm</p>
                                                <div class="layout-preview">
                                                    <?php for($i = 0; $i < 6; $i++): ?>
                                                        <div class="mini-label"></div>
                                                    <?php endfor; ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <input type="hidden" name="layout" id="selectedLayout" value="standard">
                                </div>
                            </div>
                            
                            <!-- Format Selection -->
                            <div class="row mb-4">
                                <div class="col-md-6">
                                    <h5><i class="fas fa-file-code me-2"></i>Output Format</h5>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="format" id="format_html" value="html" checked>
                                        <label class="form-check-label" for="format_html">
                                            <i class="fas fa-file-code me-2"></i>HTML (Print from browser)
                                        </label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="format" id="format_zpl" value="zpl">
                                        <label class="form-check-label" for="format_zpl">
                                            <i class="fas fa-print me-2"></i>ZPL (Zebra thermal printer)
                                        </label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="format" id="format_thermal" value="thermal">
                                        <label class="form-check-label" for="format_thermal">
                                            <i class="fas fa-receipt me-2"></i>Thermal (Direct print)
                                        </label>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <h5><i class="fas fa-cog me-2"></i>Printer Settings</h5>
                                    <div class="small text-muted">
                                        <strong>Label Size:</strong> 100x50mm (4x2 inches)<br>
                                        <strong>DPI:</strong> 300 (high quality)<br>
                                        <strong>Margins:</strong> 5mm (minimal)<br>
                                        <strong>Orientation:</strong> Portrait
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Product Selection -->
                            <div class="row mb-4">
                                <div class="col-md-12">
                                    <h5><i class="fas fa-boxes me-2"></i>Select Products</h5>
                                    <div class="mb-3">
                                        <button type="button" class="btn btn-sm btn-outline-primary" onclick="selectAllProducts()">
                                            <i class="fas fa-check-square me-1"></i>Select All
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="deselectAllProducts()">
                                            <i class="fas fa-square me-1"></i>Deselect All
                                        </button>
                                    </div>
                                    <div class="product-grid">
                                        <?php foreach ($products as $product): ?>
                                            <div class="product-card">
                                                <div class="form-check">
                                                    <input class="form-check-input" type="checkbox" name="products[]" 
                                                           value="<?php echo $product['id']; ?>" id="product_<?php echo $product['id']; ?>">
                                                    <label class="form-check-label" for="product_<?php echo $product['id']; ?>">
                                                        <strong><?php echo htmlspecialchars($product['name']); ?></strong><br>
                                                        <small class="text-muted">
                                                            <?php echo htmlspecialchars($product['barcode'] ?? 'N/A'); ?><br>
                                                            ₱<?php echo number_format($product['selling_price'] ?? 0, 2); ?>
                                                        </small>
                                                    </label>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Generate Button -->
                            <div class="row">
                                <div class="col-md-12">
                                    <button type="submit" class="btn btn-primary btn-lg">
                                        <i class="fas fa-print me-2"></i>Generate Printable Labels
                                    </button>
                                    <button type="button" class="btn btn-outline-secondary ms-2" onclick="previewSample()">
                                        <i class="fas fa-eye me-2"></i>Preview Sample
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    
    <script>
        function selectLayout(layout) {
            document.querySelectorAll('.layout-option').forEach(el => el.classList.remove('selected'));
            document.querySelector('.layout-' + layout).classList.add('selected');
            document.getElementById('selectedLayout').value = layout;
        }
        
        function selectAllProducts() {
            document.querySelectorAll('input[name="products[]"]').forEach(cb => cb.checked = true);
        }
        
        function deselectAllProducts() {
            document.querySelectorAll('input[name="products[]"]').forEach(cb => cb.checked = false);
        }
        
        function previewSample() {
            const selectedProducts = Array.from(document.querySelectorAll('input[name="products[]"]:checked'))
                .map(cb => cb.value);
            
            if (selectedProducts.length === 0) {
                Swal.fire('Error', 'Please select at least one product to preview', 'error');
                return;
            }
            
            window.open('barcode_printer_layout.php?action=preview&product_id=' + selectedProducts[0], 
                        '_blank', 'width=400,height=300');
        }
        
        // Initialize
        selectLayout('standard');
        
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
