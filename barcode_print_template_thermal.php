<?php
require_once 'config.php';

// Thermal Barcode Print Template
class ThermalBarcodePrinter {
    private $labelWidth = 100;  // mm (4 inches)
    private $labelHeight = 50;  // mm (2 inches)
    private $dpi = 203;         // Standard thermal printer DPI
    
    public function generateThermalLayout($products, $layout = 'standard') {
        header('Content-Type: text/html; charset=UTF-8');
        
        echo '<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Thermal Barcode Labels</title>
    <style>
        @page {
            size: auto;
            margin: 2mm; /* Minimal margins for thermal printer */
            size: ' . ($this->labelWidth + 4) . 'mm ' . ($this->labelHeight + 4) . 'mm;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: "Arial", sans-serif;
            background: white;
            font-size: 7pt;
            width: ' . $this->labelWidth . 'mm;
            height: ' . $this->labelHeight . 'mm;
            overflow: hidden;
        }
        
        .thermal-label {
            width: 100%;
            height: 100%;
            border: none;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            padding: 2mm;
            background: white;
            page-break-inside: avoid;
            page-break-after: always;
        }
        
        .product-name {
            font-size: 6pt;
            font-weight: bold;
            text-align: center;
            line-height: 1.0;
            height: 8mm;
            overflow: hidden;
            text-transform: uppercase;
            word-break: break-all;
        }
        
        .barcode-area {
            height: 25mm;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .barcode-svg {
            width: 90%;
            height: 20mm;
        }
        
        .barcode-text {
            font-size: 6pt;
            font-weight: bold;
            text-align: center;
            font-family: "Courier New", monospace;
            height: 6mm;
            line-height: 1.0;
        }
        
        .price-area {
            font-size: 7pt;
            font-weight: bold;
            text-align: center;
            height: 6mm;
            line-height: 1.0;
        }
        
        /* Print optimization */
        @media print {
            body {
                margin: 0;
                padding: 0;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            
            .thermal-label {
                page-break-inside: avoid;
                page-break-after: always;
            }
        }
        
        /* No screen display - print only */
        @media screen {
            body {
                background: #f0f0f0;
                display: flex;
                flex-wrap: wrap;
                gap: 2mm;
                padding: 2mm;
            }
            
            .thermal-label {
                border: 1px dashed #ccc;
                page-break-after: auto;
                margin-bottom: 2mm;
            }
        }
    </style>
</head>
<body>';

        foreach ($products as $product) {
            $this->generateThermalLabel($product);
        }
        
        echo '</body></html>';
    }
    
    private function generateThermalLabel($product) {
        $barcode = $product['barcode'];
        $name = $product['name'];
        $price = $product['selling_price'] ?? 0;
        
        // Truncate name to fit
        $name = substr(strtoupper($name), 0, 25);
        
        echo '<div class="thermal-label">
            <div class="product-name">' . htmlspecialchars($name) . '</div>
            <div class="barcode-area">
                <svg class="barcode-svg" viewBox="0 0 100 40" preserveAspectRatio="xMidYMid meet">
                    ' . $this->generateSVGBarcode($barcode) . '
                </svg>
            </div>
            <div class="barcode-text">' . htmlspecialchars($barcode) . '</div>
            <div class="price-area">₱' . number_format($price, 2) . '</div>
        </div>';
    }
    
    private function generateSVGBarcode($barcode) {
        $pattern = $this->generateBarcodePattern($barcode);
        $svg = '';
        $barWidth = 100 / strlen($pattern);
        
        for ($i = 0; $i < strlen($pattern); $i++) {
            if ($pattern[$i] == '1') {
                $x = $i * $barWidth;
                $svg .= '<rect x="' . $x . '" y="2" width="' . ($barWidth * 0.9) . '" height="30" fill="black"/>';
            }
        }
        
        return $svg;
    }
    
    private function generateBarcodePattern($barcode) {
        $pattern = '110';
        
        for ($i = 0; $i < strlen($barcode); $i++) {
            $charCode = ord($barcode[$i]);
            $binary = str_pad(decbin($charCode), 7, '0', STR_PAD_LEFT);
            
            for ($j = 0; $j < strlen($binary); $j++) {
                $pattern .= $binary[$j] == '1' ? '11' : '1';
            }
            $pattern .= '0';
        }
        
        $pattern .= '110';
        return $pattern;
    }
    
    public function generateRollLayout($products) {
        // Continuous roll layout for thermal printers
        header('Content-Type: text/html; charset=UTF-8');
        
        echo '<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Thermal Roll Labels</title>
    <style>
        @page {
            size: 100mm auto;
            margin: 0;
        }
        
        body {
            font-family: "Arial", sans-serif;
            background: white;
            font-size: 7pt;
            margin: 0;
            padding: 0;
        }
        
        .roll-label {
            width: 100mm;
            height: 30mm;
            border-bottom: 1px dashed #ccc;
            display: flex;
            align-items: center;
            padding: 2mm;
            page-break-inside: avoid;
        }
        
        .label-content {
            display: flex;
            width: 100%;
            height: 100%;
            align-items: center;
        }
        
        .product-info {
            flex: 1;
            font-size: 6pt;
            font-weight: bold;
            text-transform: uppercase;
        }
        
        .barcode-section {
            width: 60mm;
            height: 25mm;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
        }
        
        .barcode-svg {
            width: 55mm;
            height: 18mm;
        }
        
        .barcode-text {
            font-size: 6pt;
            font-family: "Courier New", monospace;
            font-weight: bold;
            margin-top: 1mm;
        }
        
        .price-tag {
            width: 15mm;
            text-align: center;
            font-size: 8pt;
            font-weight: bold;
        }
        
        @media print {
            .roll-label {
                border-bottom: none;
                page-break-after: always;
            }
        }
    </style>
</head>
<body>';

        foreach ($products as $product) {
            $this->generateRollLabel($product);
        }
        
        echo '</body></html>';
    }
    
    private function generateRollLabel($product) {
        $barcode = $product['barcode'];
        $name = substr(strtoupper($product['name']), 0, 20);
        $price = $product['selling_price'] ?? 0;
        
        echo '<div class="roll-label">
            <div class="label-content">
                <div class="product-info">' . htmlspecialchars($name) . '</div>
                <div class="barcode-section">
                    <svg class="barcode-svg" viewBox="0 0 150 50" preserveAspectRatio="xMidYMid meet">
                        ' . $this->generateSVGBarcode($barcode) . '
                    </svg>
                    <div class="barcode-text">' . htmlspecialchars($barcode) . '</div>
                </div>
                <div class="price-tag">₱' . number_format($price, 2) . '</div>
            </div>
        </div>';
    }
}

// Handle the request
$action = $_GET['action'] ?? 'view';
$layout = $_GET['layout'] ?? 'standard';

if ($action === 'print' && isset($_GET['products'])) {
    $productIds = explode(',', $_GET['products']);
    
    try {
        $placeholders = str_repeat('?,', count($productIds) - 1) . '?';
        $stmt = $pdo->prepare("SELECT * FROM products WHERE id IN ($placeholders) AND is_active = TRUE");
        $stmt->execute($productIds);
        $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Ensure all products have barcodes
        foreach ($products as &$product) {
            if (empty($product['barcode'])) {
                $product['barcode'] = 'STK' . date('Y') . str_pad($product['id'], 8, '0', STR_PAD_LEFT);
            }
        }
        
        $printer = new ThermalBarcodePrinter();
        
        if ($layout === 'roll') {
            $printer->generateRollLayout($products);
        } else {
            $printer->generateThermalLayout($products);
        }
        
    } catch (PDOException $e) {
        error_log("Thermal print error: " . $e->getMessage());
        echo "Error generating thermal labels.";
    }
} else {
    echo "Invalid request.";
}
?>
