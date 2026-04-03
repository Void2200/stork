-- Stork POS and Inventory Management System Database Schema
-- Created: March 2026
-- Description: Complete database structure for inventory management, POS, barcode generation, and user management

-- Create database
CREATE DATABASE IF NOT EXISTS stork_inventory_pos;
USE stork_inventory_pos;

-- Users table for authentication and role management
CREATE TABLE users (
    id INT PRIMARY KEY AUTO_INCREMENT,
    username VARCHAR(50) UNIQUE NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    full_name VARCHAR(100) NOT NULL,
    role ENUM('admin', 'inventory_clerk', 'cashier', 'supplier') NOT NULL,
    phone VARCHAR(20),
    address TEXT,
    is_active BOOLEAN DEFAULT TRUE,
    last_login DATETIME,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_username (username),
    INDEX idx_email (email),
    INDEX idx_role (role)
);

-- Categories for products
CREATE TABLE categories (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    description TEXT,
    parent_category_id INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (parent_category_id) REFERENCES categories(id) ON DELETE SET NULL,
    INDEX idx_name (name)
);

-- Suppliers table
CREATE TABLE suppliers (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    contact_person VARCHAR(100),
    email VARCHAR(100),
    phone VARCHAR(20),
    address TEXT,
    tax_id VARCHAR(50),
    license_number VARCHAR(50),
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_name (name),
    INDEX idx_email (email)
);

-- Products/Inventory table
CREATE TABLE products (
    id INT PRIMARY KEY AUTO_INCREMENT,
    barcode VARCHAR(50) UNIQUE NOT NULL,
    sku VARCHAR(50) UNIQUE NOT NULL,
    name VARCHAR(200) NOT NULL,
    description TEXT,
    category_id INT,
    supplier_id INT,
    cost_price DECIMAL(10,2) NOT NULL,
    selling_price DECIMAL(10,2) NOT NULL,
    quantity_in_stock INT DEFAULT 0,
    minimum_stock_level INT DEFAULT 10,
    maximum_stock_level INT DEFAULT 1000,
    unit_of_measure VARCHAR(20) DEFAULT 'pcs',
    weight DECIMAL(8,3),
    dimensions VARCHAR(50),
    is_active BOOLEAN DEFAULT TRUE,
    image_url VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL,
    FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE SET NULL,
    INDEX idx_barcode (barcode),
    INDEX idx_sku (sku),
    INDEX idx_name (name),
    INDEX idx_category (category_id),
    INDEX idx_supplier (supplier_id)
);

-- Stock movements for tracking inventory changes
CREATE TABLE stock_movements (
    id INT PRIMARY KEY AUTO_INCREMENT,
    product_id INT NOT NULL,
    movement_type ENUM('purchase', 'sale', 'adjustment', 'return', 'damage') NOT NULL,
    quantity INT NOT NULL,
    reference_type ENUM('purchase_order', 'sale', 'adjustment', 'return') NOT NULL,
    reference_id INT,
    notes TEXT,
    user_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_product (product_id),
    INDEX idx_movement_type (movement_type),
    INDEX idx_created_at (created_at)
);

-- Purchase orders
CREATE TABLE purchase_orders (
    id INT PRIMARY KEY AUTO_INCREMENT,
    order_number VARCHAR(50) UNIQUE NOT NULL,
    supplier_id INT NOT NULL,
    status ENUM('draft', 'sent', 'confirmed', 'received', 'cancelled') DEFAULT 'draft',
    total_amount DECIMAL(12,2) NOT NULL,
    order_date DATE NOT NULL,
    expected_delivery_date DATE,
    actual_delivery_date DATE,
    notes TEXT,
    created_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE RESTRICT,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT,
    INDEX idx_order_number (order_number),
    INDEX idx_supplier (supplier_id),
    INDEX idx_status (status),
    INDEX idx_order_date (order_date)
);

-- Purchase order items
CREATE TABLE purchase_order_items (
    id INT PRIMARY KEY AUTO_INCREMENT,
    purchase_order_id INT NOT NULL,
    product_id INT NOT NULL,
    quantity INT NOT NULL,
    unit_cost DECIMAL(10,2) NOT NULL,
    total_cost DECIMAL(12,2) NOT NULL,
    received_quantity INT DEFAULT 0,
    FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT,
    INDEX idx_purchase_order (purchase_order_id),
    INDEX idx_product (product_id)
);

-- Sales transactions
CREATE TABLE sales (
    id INT PRIMARY KEY AUTO_INCREMENT,
    receipt_number VARCHAR(50) UNIQUE NOT NULL,
    customer_name VARCHAR(100),
    customer_email VARCHAR(100),
    customer_phone VARCHAR(20),
    subtotal DECIMAL(12,2) NOT NULL,
    tax_amount DECIMAL(12,2) DEFAULT 0,
    discount_amount DECIMAL(12,2) DEFAULT 0,
    total_amount DECIMAL(12,2) NOT NULL,
    payment_method ENUM('cash', 'card', 'mobile_money', 'bank_transfer', 'credit') NOT NULL,
    payment_status ENUM('paid', 'partial', 'pending', 'refunded') DEFAULT 'paid',
    sale_date DATETIME NOT NULL,
    cashier_id INT NOT NULL,
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (cashier_id) REFERENCES users(id) ON DELETE RESTRICT,
    INDEX idx_receipt_number (receipt_number),
    INDEX idx_sale_date (sale_date),
    INDEX idx_cashier (cashier_id),
    INDEX idx_payment_status (payment_status)
);

-- Sale items
CREATE TABLE sale_items (
    id INT PRIMARY KEY AUTO_INCREMENT,
    sale_id INT NOT NULL,
    product_id INT NOT NULL,
    quantity INT NOT NULL,
    unit_price DECIMAL(10,2) NOT NULL,
    total_price DECIMAL(12,2) NOT NULL,
    cost_price DECIMAL(10,2) NOT NULL,
    FOREIGN KEY (sale_id) REFERENCES sales(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT,
    INDEX idx_sale (sale_id),
    INDEX idx_product (product_id)
);

-- Barcode generation tracking
CREATE TABLE barcode_generations (
    id INT PRIMARY KEY AUTO_INCREMENT,
    product_id INT NOT NULL,
    barcode VARCHAR(50) NOT NULL,
    barcode_type ENUM('CODE128', 'EAN13', 'UPC', 'QR') DEFAULT 'CODE128',
    generated_by INT NOT NULL,
    generated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    FOREIGN KEY (generated_by) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_product (product_id),
    INDEX idx_barcode (barcode)
);

-- User sessions for security
CREATE TABLE user_sessions (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    session_token VARCHAR(255) UNIQUE NOT NULL,
    ip_address VARCHAR(45),
    user_agent TEXT,
    is_active BOOLEAN DEFAULT TRUE,
    expires_at DATETIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user (user_id),
    INDEX idx_session_token (session_token),
    INDEX idx_expires_at (expires_at)
);

-- Audit logs for security
CREATE TABLE audit_logs (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT,
    action VARCHAR(100) NOT NULL,
    table_name VARCHAR(50),
    record_id INT,
    old_values JSON,
    new_values JSON,
    ip_address VARCHAR(45),
    user_agent TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_user (user_id),
    INDEX idx_action (action),
    INDEX idx_table_name (table_name),
    INDEX idx_created_at (created_at)
);

-- System settings
CREATE TABLE system_settings (
    id INT PRIMARY KEY AUTO_INCREMENT,
    setting_key VARCHAR(100) UNIQUE NOT NULL,
    setting_value TEXT,
    description TEXT,
    updated_by INT,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_setting_key (setting_key)
);

-- Reports table for storing generated reports
CREATE TABLE reports (
    id INT PRIMARY KEY AUTO_INCREMENT,
    report_name VARCHAR(100) NOT NULL,
    report_type ENUM('inventory', 'sales', 'purchase', 'financial', 'user_activity') NOT NULL,
    parameters JSON,
    file_path VARCHAR(255),
    generated_by INT NOT NULL,
    generated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (generated_by) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_report_type (report_type),
    INDEX idx_generated_at (generated_at),
    INDEX idx_generated_by (generated_by)
);

-- Insert default admin user (password: admin123)
INSERT INTO users (username, email, password_hash, full_name, role) VALUES 
('admin', 'admin@stork.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'System Administrator', 'admin');

-- Insert default categories
INSERT INTO categories (name, description) VALUES 
('Electronics', 'Electronic devices and accessories'),
('Clothing', 'Apparel and fashion items'),
('Food & Beverages', 'Food items and drinks'),
('Home & Garden', 'Home improvement and garden supplies'),
('Office Supplies', 'Office and stationery items'),
('Health & Beauty', 'Healthcare and beauty products'),
('Sports & Outdoors', 'Sports equipment and outdoor gear'),
('Toys & Games', 'Children toys and games');

-- Insert default system settings
INSERT INTO system_settings (setting_key, setting_value, description) VALUES 
('company_name', 'Stork Inventory System', 'Company name for receipts and reports'),
('company_address', '123 Business Street, City, Country', 'Company address'),
('company_phone', '+1234567890', 'Company contact phone'),
('company_email', 'info@stork.com', 'Company contact email'),
('tax_rate', '0.10', 'Default tax rate (10%)'),
('currency', 'USD', 'Default currency symbol'),
('low_stock_alert', '1', 'Enable low stock alerts (1=enabled, 0=disabled)'),
('barcode_type', 'CODE128', 'Default barcode type'),
('receipt_footer', 'Thank you for shopping with us!', 'Footer text for receipts'),
('session_timeout', '30', 'Session timeout in minutes');

-- Create triggers for automatic stock updates
DELIMITER //

CREATE TRIGGER after_sale_insert 
AFTER INSERT ON sale_items
FOR EACH ROW
BEGIN
    UPDATE products 
    SET quantity_in_stock = quantity_in_stock - NEW.quantity
    WHERE id = NEW.product_id;
    
    INSERT INTO stock_movements (product_id, movement_type, quantity, reference_type, reference_id, user_id)
    VALUES (NEW.product_id, 'sale', -NEW.quantity, 'sale', NEW.sale_id, 
            (SELECT cashier_id FROM sales WHERE id = NEW.sale_id));
END//

CREATE TRIGGER after_sale_delete 
AFTER DELETE ON sale_items
FOR EACH ROW
BEGIN
    UPDATE products 
    SET quantity_in_stock = quantity_in_stock + OLD.quantity
    WHERE id = OLD.product_id;
    
    INSERT INTO stock_movements (product_id, movement_type, quantity, reference_type, reference_id, user_id)
    VALUES (OLD.product_id, 'sale', OLD.quantity, 'sale', OLD.sale_id, 
            (SELECT cashier_id FROM sales WHERE id = OLD.sale_id));
END//

CREATE TRIGGER after_purchase_order_receive 
AFTER UPDATE ON purchase_order_items
FOR EACH ROW
BEGIN
    IF NEW.received_quantity > OLD.received_quantity THEN
        UPDATE products 
        SET quantity_in_stock = quantity_in_stock + (NEW.received_quantity - OLD.received_quantity)
        WHERE id = NEW.product_id;
        
        INSERT INTO stock_movements (product_id, movement_type, quantity, reference_type, reference_id, user_id)
        VALUES (NEW.product_id, 'purchase', NEW.received_quantity - OLD.received_quantity, 'purchase_order', NEW.purchase_order_id, 1);
    END IF;
END//

DELIMITER ;

-- Create views for common queries
CREATE VIEW product_summary AS
SELECT 
    p.id,
    p.barcode,
    p.sku,
    p.name,
    c.name as category_name,
    s.name as supplier_name,
    p.cost_price,
    p.selling_price,
    p.quantity_in_stock,
    p.minimum_stock_level,
    CASE 
        WHEN p.quantity_in_stock <= p.minimum_stock_level THEN 'Low Stock'
        WHEN p.quantity_in_stock = 0 THEN 'Out of Stock'
        ELSE 'In Stock'
    END as stock_status,
    (p.selling_price - p.cost_price) as profit_margin,
    p.is_active
FROM products p
LEFT JOIN categories c ON p.category_id = c.id
LEFT JOIN suppliers s ON p.supplier_id = s.id;

CREATE VIEW daily_sales_summary AS
SELECT 
    DATE(sale_date) as sale_date,
    COUNT(*) as total_transactions,
    SUM(total_amount) as total_sales,
    SUM(subtotal) as gross_sales,
    SUM(tax_amount) as total_tax,
    SUM(discount_amount) as total_discount
FROM sales
GROUP BY DATE(sale_date);

CREATE VIEW low_stock_products AS
SELECT 
    p.id,
    p.barcode,
    p.sku,
    p.name,
    p.quantity_in_stock,
    p.minimum_stock_level,
    (p.minimum_stock_level - p.quantity_in_stock) as needed_quantity,
    c.name as category_name
FROM products p
LEFT JOIN categories c ON p.category_id = c.id
WHERE p.quantity_in_stock <= p.minimum_stock_level AND p.is_active = TRUE;

-- Create stored procedures for common operations
DELIMITER //

CREATE PROCEDURE GenerateBarcode(IN product_id INT, IN barcode_type VARCHAR(20), IN user_id INT)
BEGIN
    DECLARE new_barcode VARCHAR(50);
    
    SET new_barcode = CONCAT('STK', LPAD(product_id, 8, '0'));
    
    UPDATE products SET barcode = new_barcode WHERE id = product_id;
    
    INSERT INTO barcode_generations (product_id, barcode, barcode_type, generated_by)
    VALUES (product_id, new_barcode, barcode_type, user_id);
    
    SELECT new_barcode as generated_barcode;
END//

CREATE PROCEDURE GetInventoryReport(IN category_id INT, IN date_from DATE, IN date_to DATE)
BEGIN
    SELECT 
        p.id,
        p.barcode,
        p.sku,
        p.name,
        c.name as category_name,
        p.quantity_in_stock,
        p.cost_price,
        p.selling_price,
        (p.quantity_in_stock * p.cost_price) as total_cost_value,
        (p.quantity_in_stock * p.selling_price) as total_sell_value,
        ((p.quantity_in_stock * p.selling_price) - (p.quantity_in_stock * p.cost_price)) as potential_profit
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.id
    WHERE (category_id IS NULL OR p.category_id = category_id)
    AND p.is_active = TRUE
    ORDER BY c.name, p.name;
END//

DELIMITER ;
