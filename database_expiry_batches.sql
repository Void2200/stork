-- Database updates for expiration-based inventory tracking
-- This will create separate batches for each product expiration date

-- Create product_batches table for tracking expiration-based quantities
CREATE TABLE IF NOT EXISTS product_batches (
    id INT PRIMARY KEY AUTO_INCREMENT,
    product_id INT NOT NULL,
    batch_number VARCHAR(50) NOT NULL,
    expiry_date DATE NOT NULL,
    quantity INT DEFAULT 0,
    original_quantity INT DEFAULT 0,
    cost_price DECIMAL(10,2) NOT NULL,
    selling_price DECIMAL(10,2) NOT NULL,
    supplier_id INT NULL,
    location VARCHAR(100) DEFAULT 'Main Store',
    status ENUM('active', 'expired', 'quarantined', 'sold_out') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    created_by INT,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    FOREIGN KEY (created_by) REFERENCES users(id),
    INDEX idx_product_expiry (product_id, expiry_date),
    INDEX idx_expiry_date (expiry_date),
    INDEX idx_status (status),
    INDEX idx_batch_number (batch_number)
);

-- Create batch_movements table for tracking stock movements per batch
CREATE TABLE IF NOT EXISTS batch_movements (
    id INT PRIMARY KEY AUTO_INCREMENT,
    batch_id INT NOT NULL,
    movement_type ENUM('in', 'out', 'adjustment', 'transfer', 'return') NOT NULL,
    quantity INT NOT NULL,
    reference_type ENUM('purchase', 'sale', 'adjustment', 'transfer', 'return', 'expiry') NOT NULL,
    reference_id INT NULL,
    reason TEXT NULL,
    user_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (batch_id) REFERENCES product_batches(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id),
    INDEX idx_batch_id (batch_id),
    INDEX idx_movement_type (movement_type),
    INDEX idx_created_at (created_at)
);

-- Update products table to show total quantity across all batches
ALTER TABLE products 
ADD COLUMN IF NOT EXISTS total_quantity INT DEFAULT 0,
ADD COLUMN IF NOT EXISTS total_batches INT DEFAULT 0,
ADD COLUMN IF NOT EXISTS nearest_expiry_date DATE NULL,
ADD COLUMN IF NOT EXISTS days_to_nearest_expiry INT NULL;

-- Create view for product summary with batch information
DROP VIEW IF EXISTS product_batch_summary;
CREATE VIEW product_batch_summary AS
SELECT 
    p.id as product_id,
    p.name as product_name,
    p.barcode,
    c.name as category_name,
    COUNT(pb.id) as total_batches,
    COALESCE(SUM(pb.quantity), 0) as total_quantity,
    MIN(pb.expiry_date) as nearest_expiry_date,
    DATEDIFF(MIN(pb.expiry_date), CURDATE()) as days_to_expiry,
    CASE 
        WHEN MIN(pb.expiry_date) < CURDATE() THEN 'Expired'
        WHEN MIN(pb.expiry_date) <= DATE_ADD(CURDATE(), INTERVAL 7 DAY) THEN 'Expiring Soon'
        WHEN MIN(pb.expiry_date) <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) THEN 'Near Expiry'
        ELSE 'Good'
    END as expiry_status,
    CASE 
        WHEN COALESCE(SUM(pb.quantity), 0) = 0 THEN 'Out of Stock'
        WHEN COALESCE(SUM(pb.quantity), 0) <= p.minimum_stock_level THEN 'Low Stock'
        ELSE 'In Stock'
    END as stock_status,
    AVG(pb.cost_price) as avg_cost_price,
    AVG(pb.selling_price) as avg_selling_price,
    p.is_active
FROM products p
LEFT JOIN categories c ON p.category_id = c.id
LEFT JOIN product_batches pb ON p.id = pb.product_id AND pb.status = 'active'
WHERE p.is_active = TRUE
GROUP BY p.id, p.name, p.barcode, c.name, p.minimum_stock_level, p.is_active;

-- Create procedure to migrate existing products to batch system
DELIMITER //
CREATE PROCEDURE MigrateToBatchSystem()
BEGIN
    DECLARE done INT DEFAULT FALSE;
    DECLARE prod_id INT;
    DECLARE prod_name VARCHAR(255);
    DECLARE prod_quantity INT;
    DECLARE prod_cost DECIMAL(10,2);
    DECLARE prod_selling DECIMAL(10,2);
    DECLARE prod_barcode VARCHAR(50);
    DECLARE prod_expiry DATE;
    DECLARE batch_count INT DEFAULT 0;
    
    -- Cursor for products
    DECLARE product_cursor CURSOR FOR 
        SELECT id, name, quantity_in_stock, cost_price, selling_price, barcode, expiry_date 
        FROM products 
        WHERE is_active = TRUE AND quantity_in_stock > 0;
    
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET done = TRUE;
    
    OPEN product_cursor;
    
    read_loop: LOOP
        FETCH product_cursor INTO prod_id, prod_name, prod_quantity, prod_cost, prod_selling, prod_barcode, prod_expiry;
        IF done THEN
            LEAVE read_loop;
        END IF;
        
        -- Create batch for this product
        SET batch_count = batch_count + 1;
        
        -- Generate batch number
        SET @batch_number = CONCAT('BATCH', DATE_FORMAT(CURDATE(), '%Y%m%d'), LPAD(batch_count, 4, '0'));
        
        -- Set default expiry if not present (1 year from now)
        IF prod_expiry IS NULL OR prod_expiry = '0000-00-00' THEN
            SET prod_expiry = DATE_ADD(CURDATE(), INTERVAL 1 YEAR);
        END IF;
        
        -- Insert batch
        INSERT INTO product_batches (
            product_id, batch_number, expiry_date, quantity, original_quantity,
            cost_price, selling_price, created_by
        ) VALUES (
            prod_id, @batch_number, prod_expiry, prod_quantity, prod_quantity,
            prod_cost, prod_selling, 1
        );
        
        -- Record movement
        SET @last_batch_id = LAST_INSERT_ID();
        INSERT INTO batch_movements (
            batch_id, movement_type, quantity, reference_type, reference_id, reason, user_id
        ) VALUES (
            @last_batch_id, 'in', prod_quantity, 'purchase', NULL, 
            'Initial stock migration', 1
        );
        
    END LOOP;
    
    CLOSE product_cursor;
    
    -- Update products table
    UPDATE products p 
    SET 
        total_quantity = (SELECT COALESCE(SUM(quantity), 0) FROM product_batches WHERE product_id = p.id AND status = 'active'),
        total_batches = (SELECT COUNT(*) FROM product_batches WHERE product_id = p.id AND status = 'active'),
        nearest_expiry_date = (SELECT MIN(expiry_date) FROM product_batches WHERE product_id = p.id AND status = 'active')
    WHERE is_active = TRUE;
    
END//
DELIMITER ;

-- Create trigger to update product totals when batch changes
DELIMITER //
CREATE TRIGGER update_product_totals_on_batch_change
AFTER UPDATE ON product_batches
FOR EACH ROW
BEGIN
    UPDATE products 
    SET 
        total_quantity = (SELECT COALESCE(SUM(quantity), 0) FROM product_batches WHERE product_id = NEW.product_id AND status = 'active'),
        total_batches = (SELECT COUNT(*) FROM product_batches WHERE product_id = NEW.product_id AND status = 'active'),
        nearest_expiry_date = (SELECT MIN(expiry_date) FROM product_batches WHERE product_id = NEW.product_id AND status = 'active')
    WHERE id = NEW.product_id;
END//
DELIMITER ;

-- Create trigger to update product totals when batch is deleted
DELIMITER //
CREATE TRIGGER update_product_totals_on_batch_delete
AFTER DELETE ON product_batches
FOR EACH ROW
BEGIN
    UPDATE products 
    SET 
        total_quantity = (SELECT COALESCE(SUM(quantity), 0) FROM product_batches WHERE product_id = OLD.product_id AND status = 'active'),
        total_batches = (SELECT COUNT(*) FROM product_batches WHERE product_id = OLD.product_id AND status = 'active'),
        nearest_expiry_date = (SELECT MIN(expiry_date) FROM product_batches WHERE product_id = OLD.product_id AND status = 'active')
    WHERE id = OLD.product_id;
END//
DELIMITER ;

-- Create procedure to add new stock batch
DELIMITER //
CREATE PROCEDURE AddStockBatch(
    IN p_product_id INT,
    IN p_quantity INT,
    IN p_cost_price DECIMAL(10,2),
    IN p_selling_price DECIMAL(10,2),
    IN p_expiry_date DATE,
    IN p_supplier_id INT,
    IN p_user_id INT,
    IN p_reason TEXT
)
BEGIN
    DECLARE batch_count INT DEFAULT 0;
    DECLARE new_batch_number VARCHAR(50);
    
    -- Get current batch count for today
    SELECT COUNT(*) INTO batch_count 
    FROM product_batches 
    WHERE DATE(created_at) = CURDATE();
    
    -- Generate batch number
    SET new_batch_number = CONCAT('BATCH', DATE_FORMAT(CURDATE(), '%Y%m%d'), LPAD(batch_count + 1, 4, '0'));
    
    -- Set default expiry if not provided
    IF p_expiry_date IS NULL OR p_expiry_date = '0000-00-00' THEN
        SET p_expiry_date = DATE_ADD(CURDATE(), INTERVAL 1 YEAR);
    END IF;
    
    -- Insert new batch
    INSERT INTO product_batches (
        product_id, batch_number, expiry_date, quantity, original_quantity,
        cost_price, selling_price, supplier_id, created_by
    ) VALUES (
        p_product_id, new_batch_number, p_expiry_date, p_quantity, p_quantity,
        p_cost_price, p_selling_price, p_supplier_id, p_user_id
    );
    
    -- Record movement
    INSERT INTO batch_movements (
        batch_id, movement_type, quantity, reference_type, reference_id, reason, user_id
    ) VALUES (
        LAST_INSERT_ID(), 'in', p_quantity, 'purchase', NULL, p_reason, p_user_id
    );
    
    -- Update product totals
    UPDATE products 
    SET 
        total_quantity = total_quantity + p_quantity,
        total_batches = total_batches + 1
    WHERE id = p_product_id;
    
    SELECT new_batch_number as batch_number, LAST_INSERT_ID() as batch_id;
END//
DELIMITER ;

-- Create procedure to sell from specific batch (FIFO - First In, First Out)
DELIMITER //
CREATE PROCEDURE SellFromBatch(
    IN p_product_id INT,
    IN p_quantity INT,
    IN p_user_id INT,
    IN p_reference_id INT
)
BEGIN
    DECLARE remaining_quantity INT DEFAULT p_quantity;
    DECLARE batch_id INT;
    DECLARE batch_quantity INT;
    DECLARE done INT DEFAULT FALSE;
    
    -- Cursor for batches (ordered by expiry date - FIFO)
    DECLARE batch_cursor CURSOR FOR 
        SELECT id, quantity 
        FROM product_batches 
        WHERE product_id = p_product_id AND status = 'active' AND quantity > 0
        ORDER BY expiry_date ASC;
    
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET done = TRUE;
    
    OPEN batch_cursor;
    
    sell_loop: LOOP
        FETCH batch_cursor INTO batch_id, batch_quantity;
        IF done OR remaining_quantity <= 0 THEN
            LEAVE sell_loop;
        END IF;
        
        IF batch_quantity <= remaining_quantity THEN
            -- Sell entire batch
            UPDATE product_batches 
            SET quantity = 0, status = 'sold_out'
            WHERE id = batch_id;
            
            -- Record movement
            INSERT INTO batch_movements (
                batch_id, movement_type, quantity, reference_type, reference_id, reason, user_id
            ) VALUES (
                batch_id, 'out', batch_quantity, 'sale', p_reference_id, 'Product sale', p_user_id
            );
            
            SET remaining_quantity = remaining_quantity - batch_quantity;
        ELSE
            -- Sell partial quantity
            UPDATE product_batches 
            SET quantity = quantity - remaining_quantity
            WHERE id = batch_id;
            
            -- Record movement
            INSERT INTO batch_movements (
                batch_id, movement_type, quantity, reference_type, reference_id, reason, user_id
            ) VALUES (
                batch_id, 'out', remaining_quantity, 'sale', p_reference_id, 'Product sale', p_user_id
            );
            
            SET remaining_quantity = 0;
        END IF;
        
    END LOOP;
    
    CLOSE batch_cursor;
    
    -- Update product totals
    UPDATE products 
    SET total_quantity = total_quantity - p_quantity
    WHERE id = p_product_id;
    
    SELECT 'Sale completed successfully' as message;
END//
DELIMITER ;

-- Create procedure to check expired products
DELIMITER //
CREATE PROCEDURE CheckExpiredProducts()
BEGIN
    -- Update expired batches
    UPDATE product_batches 
    SET status = 'expired'
    WHERE expiry_date < CURDATE() AND status = 'active';
    
    -- Record expiry movements
    INSERT INTO batch_movements (batch_id, movement_type, quantity, reference_type, reason, user_id)
    SELECT 
        id, 'out', quantity, 'expiry', 
        CONCAT('Batch expired on ', expiry_date), 1
    FROM product_batches 
    WHERE expiry_date < CURDATE() AND status = 'expired'
    AND id NOT IN (
        SELECT batch_id FROM batch_movements 
        WHERE reference_type = 'expiry' AND batch_id = product_batches.id
    );
    
    SELECT COUNT(*) as expired_batches FROM product_batches WHERE status = 'expired';
END//
DELIMITER ;
