-- Database Changes Made for Expiration Tracking
-- These were added to your existing database

-- 1. New columns added to 'products' table:
ALTER TABLE products 
ADD COLUMN IF NOT EXISTS has_expiration BOOLEAN DEFAULT FALSE,
ADD COLUMN IF NOT EXISTS shelf_life_days INT DEFAULT NULL,
ADD COLUMN IF NOT EXISTS track_batches BOOLEAN DEFAULT FALSE;

-- 2. New table created: 'product_batches'
CREATE TABLE IF NOT EXISTS product_batches (
    id INT PRIMARY KEY AUTO_INCREMENT,
    product_id INT NOT NULL,
    batch_number VARCHAR(50) NOT NULL,
    quantity INT NOT NULL,
    remaining_quantity INT NOT NULL,
    cost_price DECIMAL(10,2) NOT NULL,
    manufacture_date DATE,
    expiry_date DATE,
    supplier_id INT,
    notes TEXT,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE SET NULL,
    INDEX idx_product (product_id),
    INDEX idx_batch (batch_number),
    INDEX idx_expiry (expiry_date),
    UNIQUE KEY unique_product_batch (product_id, batch_number)
);

-- 3. New table created: 'stock_movements'
CREATE TABLE IF NOT EXISTS stock_movements (
    id INT PRIMARY KEY AUTO_INCREMENT,
    product_id INT NOT NULL,
    batch_id INT NULL,
    movement_type ENUM('purchase', 'sale', 'adjustment', 'return', 'expired') NOT NULL,
    quantity INT NOT NULL,
    reference_type ENUM('purchase_order', 'sale', 'adjustment', 'return') DEFAULT 'adjustment',
    reference_id INT NULL,
    notes TEXT,
    user_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    FOREIGN KEY (batch_id) REFERENCES product_batches(id) ON DELETE SET NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_product (product_id),
    INDEX idx_batch (batch_id),
    INDEX idx_movement_type (movement_type),
    INDEX idx_created (created_at)
);

-- 4. Updated existing products with default values:
UPDATE products SET has_expiration = FALSE, shelf_life_days = NULL, track_batches = FALSE WHERE has_expiration IS NULL;
