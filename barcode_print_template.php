<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Barcode Labels - <?php echo APP_NAME; ?></title>
    <style>
        @page {
            size: auto;
            margin: 10mm;
        }
        
        body {
            font-family: Arial, sans-serif;
            margin: 0;
            padding: 20px;
            background: white;
        }
        
        .barcode-container {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 10px;
            page-break-inside: avoid;
        }
        
        .barcode-label {
            border: 1px solid #000;
            padding: 10px;
            text-align: center;
            width: 180px;
            height: 100px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            page-break-inside: avoid;
        }
        
        .barcode-label img {
            max-width: 100%;
            height: 50px;
            object-fit: contain;
        }
        
        .product-name {
            font-size: 10px;
            font-weight: bold;
            margin-bottom: 2px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        
        .barcode-text {
            font-family: 'Courier New', monospace;
            font-size: 8px;
            margin-top: 2px;
        }
        
        .price {
            font-size: 9px;
            font-weight: bold;
            color: #000;
        }
        
        @media print {
            .no-print {
                display: none !important;
            }
            
            body {
                padding: 0;
            }
            
            .barcode-container {
                grid-template-columns: repeat(4, 1fr);
            }
        }
        
        @media (max-width: 800px) {
            .barcode-container {
                grid-template-columns: repeat(3, 1fr);
            }
        }
        
        @media (max-width: 600px) {
            .barcode-container {
                grid-template-columns: repeat(2, 1fr);
            }
        }
    </style>
</head>
<body>
    <div class="no-print" style="text-align: center; margin-bottom: 20px;">
        <button type="button" onclick="window.print()" class="btn btn-primary">
            <i class="fas fa-print me-2"></i>Print Barcodes
        </button>
        <button type="button" onclick="window.close()" class="btn btn-secondary">
            <i class="fas fa-times me-2"></i>Close
        </button>
    </div>
    
    <?php if (isset($product) && !empty($barcodes)): ?>
        <div class="barcode-container">
            <?php foreach ($barcodes as $filename): ?>
                <div class="barcode-label">
                    <div>
                        <div class="product-name"><?php echo htmlspecialchars($product['name']); ?></div>
                        <img src="uploads/barcodes/<?php echo htmlspecialchars($filename); ?>" alt="Barcode">
                        <div class="barcode-text"><?php echo htmlspecialchars($product['barcode']); ?></div>
                    </div>
                    <div class="price"><?php echo formatCurrency($product['selling_price']); ?></div>
                </div>
            <?php endforeach; ?>
        </div>
        
        <div style="text-align: center; margin-top: 20px; font-size: 12px; color: #666;">
            Generated on <?php echo date('Y-m-d H:i:s'); ?> by <?php echo htmlspecialchars($_SESSION['full_name']); ?>
        </div>
    <?php else: ?>
        <div style="text-align: center; padding: 50px;">
            <h3>No barcodes to display</h3>
            <p>Please generate barcodes first.</p>
        </div>
    <?php endif; ?>
    
    <script>
        // Auto-print dialog
        window.onload = function() {
            setTimeout(function() {
                if (confirm('Do you want to print these barcode labels?')) {
                    window.print();
                }
            }, 500);
        };
    </script>
</body>
</html>
