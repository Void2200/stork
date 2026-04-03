-- Database updates for enhanced functionality
-- Add expiry tracking and notifications

-- Add expiry date column to products (if not exists)
ALTER TABLE products 
ADD COLUMN IF NOT EXISTS expiry_date DATE NULL,
ADD COLUMN IF NOT EXISTS total_sales INT DEFAULT 0,
ADD COLUMN IF NOT EXISTS last_sale_date DATE NULL,
ADD COLUMN IF NOT EXISTS is_slow_moving BOOLEAN DEFAULT 0;

-- Add notifications table
CREATE TABLE IF NOT EXISTS notifications (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT,
    title VARCHAR(200) NOT NULL,
    message TEXT NOT NULL,
    type ENUM('info', 'success', 'warning', 'error', 'expiry', 'low_stock') DEFAULT 'info',
    is_read BOOLEAN DEFAULT FALSE,
    priority ENUM('low', 'medium', 'high') DEFAULT 'medium',
    action_url VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_user_id (user_id),
    INDEX idx_is_read (is_read),
    INDEX idx_type (type),
    INDEX idx_created_at (created_at)
);

-- Update product_summary view to include expiry information
DROP VIEW IF EXISTS product_summary;
CREATE VIEW product_summary AS
SELECT 
    p.id,
    p.barcode,
    p.name,
    c.name as category_name,
    p.cost_price,
    p.selling_price,
    p.quantity_in_stock,
    p.minimum_stock_level,
    p.expiry_date,
    DATEDIFF(p.expiry_date, CURDATE()) as days_to_expiry,
    CASE 
        WHEN p.expiry_date IS NULL THEN 'No Expiry'
        WHEN p.expiry_date < CURDATE() THEN 'Expired'
        WHEN p.expiry_date <= DATE_ADD(CURDATE(), INTERVAL 7 DAY) THEN 'Expiring Soon'
        WHEN p.expiry_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) THEN 'Near Expiry'
        ELSE 'Active'
    END as expiry_status,
    p.total_sales,
    p.last_sale_date,
    p.is_slow_moving,
    CASE 
        WHEN p.quantity_in_stock <= p.minimum_stock_level THEN 'Low Stock'
        WHEN p.quantity_in_stock = 0 THEN 'Out of Stock'
        ELSE 'In Stock'
    END as stock_status,
    (p.selling_price - p.cost_price) as profit_margin,
    p.is_active
FROM products p
LEFT JOIN categories c ON p.category_id = c.id;

-- Create trigger to update slow moving products
DROP TRIGGER IF EXISTS update_slow_moving_products;
DELIMITER //
CREATE TRIGGER update_slow_moving_products
AFTER UPDATE ON products
FOR EACH ROW
BEGIN
    IF NEW.last_sale_date IS NOT NULL THEN
        UPDATE products 
        SET is_slow_moving = CASE 
            WHEN DATEDIFF(CURDATE(), NEW.last_sale_date) > 30 THEN 1
            ELSE 0
        END
        WHERE id = NEW.id;
    END IF;
END//
DELIMITER ;

-- Create procedure to generate expiry notifications
DELIMITER //
CREATE PROCEDURE GenerateExpiryNotifications()
BEGIN
    DECLARE expired_count INT DEFAULT 0;
    DECLARE near_expiry_count INT DEFAULT 0;
    
    -- Count expired products
    SELECT COUNT(*) INTO expired_count
    FROM products 
    WHERE expiry_date < CURDATE() AND is_active = TRUE;
    
    -- Count products expiring in 7 days
    SELECT COUNT(*) INTO near_expiry_count
    FROM products 
    WHERE expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY) 
    AND is_active = TRUE;
    
    -- Create notifications for all admin users
    IF expired_count > 0 THEN
        INSERT INTO notifications (user_id, title, message, type, priority, action_url)
        SELECT id, 
               CONCAT('Expired Products Alert'), 
               CONCAT('You have ', expired_count, ' expired products that need attention.'),
               'expiry', 'high', 'products.php'
        FROM users 
        WHERE role = 'admin' AND is_active = TRUE;
    END IF;
    
    IF near_expiry_count > 0 THEN
        INSERT INTO notifications (user_id, title, message, type, priority, action_url)
        SELECT id, 
               CONCAT('Products Expiring Soon'), 
               CONCAT('You have ', near_expiry_count, ' products expiring in the next 7 days.'),
               'expiry', 'medium', 'products.php'
        FROM users 
        WHERE role = 'admin' AND is_active = TRUE;
    END IF;
END//
DELIMITER ;
