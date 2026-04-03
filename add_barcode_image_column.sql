-- Add barcode image column to products table
ALTER TABLE products 
ADD COLUMN barcode_image VARCHAR(255) DEFAULT NULL AFTER image_url;

-- Create barcode_images table for better management
CREATE TABLE IF NOT EXISTS barcode_images (
    id INT AUTO_INCREMENT PRIMARY KEY,
    product_id INT NOT NULL,
    barcode VARCHAR(50) NOT NULL,
    image_path VARCHAR(255) NOT NULL,
    barcode_type VARCHAR(20) DEFAULT 'CODE128',
    width INT DEFAULT 300,
    height INT DEFAULT 100,
    generated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    generated_by INT,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    FOREIGN KEY (generated_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_product_barcode (product_id, barcode)
);
