<?php
require_once 'config.php';

// Image upload function for products
function uploadProductImage($file, $productId = null) {
    // Check if file was uploaded
    if (!isset($file) || $file['error'] !== UPLOAD_ERR_OK) {
        return ['success' => false, 'message' => 'No file uploaded or upload error'];
    }
    
    // Validate file
    $allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif'];
    $maxSize = 2 * 1024 * 1024; // 2MB
    
    // Check file type
    if (!in_array($file['type'], $allowedTypes)) {
        return ['success' => false, 'message' => 'Invalid file type. Only JPG, PNG, GIF allowed.'];
    }
    
    // Check file size
    if ($file['size'] > $maxSize) {
        return ['success' => false, 'message' => 'File too large. Maximum size is 2MB.'];
    }
    
    // Create upload directory if it doesn't exist
    $uploadDir = 'uploads/products/';
    if (!file_exists($uploadDir)) {
        mkdir($uploadDir, 0777, true);
    }
    
    // Generate unique filename
    $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
    if ($productId) {
        $filename = 'product_' . $productId . '_' . time() . '.' . $extension;
    } else {
        $filename = 'product_' . time() . '.' . $extension;
    }
    
    $targetPath = $uploadDir . $filename;
    
    // Move uploaded file
    if (move_uploaded_file($file['tmp_name'], $targetPath)) {
        return ['success' => true, 'filename' => $filename, 'path' => $targetPath];
    } else {
        return ['success' => false, 'message' => 'Failed to move uploaded file.'];
    }
}

// Delete old image function
function deleteProductImage($imagePath) {
    if ($imagePath && file_exists($imagePath)) {
        unlink($imagePath);
        return true;
    }
    return false;
}

// Example usage in add product:
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_product'])) {
    // Handle image upload
    $imagePath = null;
    if (isset($_FILES['product_image']) && $_FILES['product_image']['error'] === UPLOAD_ERR_OK) {
        $uploadResult = uploadProductImage($_FILES['product_image']);
        if ($uploadResult['success']) {
            $imagePath = $uploadResult['filename'];
        } else {
            $error = $uploadResult['message'];
        }
    }
    
    // Save to database
    if (!isset($error)) {
        $stmt = $pdo->prepare("INSERT INTO products (name, barcode, price, image_url) VALUES (?, ?, ?, ?)");
        $stmt->execute([$_POST['name'], $_POST['barcode'], $_POST['price'], $imagePath]);
    }
}

// Example usage in edit product:
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_product'])) {
    $productId = $_POST['product_id'];
    
    // Handle new image upload
    $newImagePath = null;
    if (isset($_FILES['product_image']) && $_FILES['product_image']['error'] === UPLOAD_ERR_OK) {
        $uploadResult = uploadProductImage($_FILES['product_image'], $productId);
        if ($uploadResult['success']) {
            $newImagePath = $uploadResult['filename'];
            
            // Delete old image
            $stmt = $pdo->prepare("SELECT image_url FROM products WHERE id = ?");
            $stmt->execute([$productId]);
            $oldProduct = $stmt->fetch();
            if ($oldProduct && $oldProduct['image_url']) {
                deleteProductImage('uploads/products/' . $oldProduct['image_url']);
            }
        } else {
            $error = $uploadResult['message'];
        }
    }
    
    // Update database
    if (!isset($error)) {
        if ($newImagePath) {
            $stmt = $pdo->prepare("UPDATE products SET name = ?, barcode = ?, price = ?, image_url = ? WHERE id = ?");
            $stmt->execute([$_POST['name'], $_POST['barcode'], $_POST['price'], $newImagePath, $productId]);
        } else {
            $stmt = $pdo->prepare("UPDATE products SET name = ?, barcode = ?, price = ? WHERE id = ?");
            $stmt->execute([$_POST['name'], $_POST['barcode'], $_POST['price'], $productId]);
        }
    }
}
?>
