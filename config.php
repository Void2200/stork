<?php
/**
 * Stork POS and Inventory Management System
 * Configuration File
 */

// Database Configuration
define('DB_HOST', 'localhost');
define('DB_NAME', 'stork');
define('DB_USER', 'root');
define('DB_PASS', '');

// Application Configuration
define('APP_NAME', 'Stork POS System');
define('APP_VERSION', '1.0.0');
define('APP_URL', 'http://localhost/stork');

// Security Configuration
define('ENCRYPTION_KEY', 'your-secret-encryption-key-here');
define('SESSION_TIMEOUT', 1800); // 30 minutes in seconds
define('MAX_LOGIN_ATTEMPTS', 5);
define('LOCKOUT_DURATION', 900); // 15 minutes in seconds

// Barcode Configuration
define('BARCODE_TYPE', 'CODE128');
define('BARCODE_WIDTH', 2);
define('BARCODE_HEIGHT', 50);
define('BARCODE_FORMAT', 'PNG');

// File Upload Configuration
define('UPLOAD_PATH', 'uploads/');
define('MAX_FILE_SIZE', 5242880); // 5MB in bytes
define('ALLOWED_FILE_TYPES', ['jpg', 'jpeg', 'png', 'gif', 'pdf']);

// Email Configuration (for notifications)
define('SMTP_HOST', 'smtp.example.com');
define('SMTP_PORT', 587);
define('SMTP_USERNAME', 'your-email@example.com');
define('SMTP_PASSWORD', 'your-email-password');
define('FROM_EMAIL', 'noreply@stork.com');
define('FROM_NAME', 'Stork POS System');

// Pagination Configuration
define('ITEMS_PER_PAGE', 20);

// Currency and Number Formatting
define('CURRENCY', '₱');
define('DECIMAL_PLACES', 2);
define('THOUSANDS_SEPARATOR', ',');

// Error Reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/logs/error.log');

// Timezone
date_default_timezone_set('UTC');

// Start session
session_start();

// Include database connection
require_once __DIR__ . '/database.php';

// Include utility functions
require_once __DIR__ . '/functions.php';

// Set headers for security
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('X-XSS-Protection: 1; mode=block');
header('Referrer-Policy: strict-origin-when-cross-origin');

// Check if user is logged in
function isLoggedIn() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

// Check user role
function hasRole($role) {
    if (!isLoggedIn()) {
        return false;
    }
    
    global $pdo;
    try {
        $stmt = $pdo->prepare("SELECT role FROM users WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        return $user && $user['role'] === $role;
    } catch (PDOException $e) {
        error_log("Role check error: " . $e->getMessage());
        return false;
    }
}

// Redirect if not logged in
function requireLogin() {
    if (!isLoggedIn()) {
        header('Location: login.php');
        exit();
    }
}

// Redirect if user doesn't have required role
function requireRole($requiredRole) {
    if (!hasRole($requiredRole)) {
        $_SESSION['error'] = 'Access denied. Insufficient permissions.';
        header('Location: dashboard.php');
        exit();
    }
}

// Generate CSRF token
function generateCSRFToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

// Verify CSRF token
function verifyCSRFToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

// Log user activity
function logActivity($userId, $action, $details = null) {
    global $pdo;
    try {
        $stmt = $pdo->prepare("
            INSERT INTO audit_logs (user_id, action, table_name, record_id, old_values, new_values, ip_address, user_agent)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $userId,
            $action,
            $details['table'] ?? null,
            $details['record_id'] ?? null,
            json_encode($details['old_values'] ?? []),
            json_encode($details['new_values'] ?? []),
            $_SERVER['REMOTE_ADDR'] ?? null,
            $_SERVER['HTTP_USER_AGENT'] ?? null
        ]);
    } catch (PDOException $e) {
        error_log("Activity logging error: " . $e->getMessage());
    }
}

// Get current user info
function getCurrentUser() {
    if (!isLoggedIn()) {
        return null;
    }
    
    global $pdo;
    try {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Get current user error: " . $e->getMessage());
        return null;
    }
}

// Format currency
function formatCurrency($amount) {
    return CURRENCY . number_format($amount, DECIMAL_PLACES, '.', THOUSANDS_SEPARATOR);
}

// Generate unique receipt number
function generateReceiptNumber() {
    return 'RCP' . date('Y') . str_pad(mt_rand(1, 99999), 5, '0', STR_PAD_LEFT);
}

// Generate unique purchase order number
function generatePurchaseOrderNumber() {
    return 'PO' . date('Y') . str_pad(mt_rand(1, 99999), 5, '0', STR_PAD_LEFT);
}

// Check low stock and send alerts
function checkLowStock() {
    global $pdo;
    try {
        $stmt = $pdo->prepare("
            SELECT p.*, c.name as category_name 
            FROM products p 
            LEFT JOIN categories c ON p.category_id = c.id 
            WHERE p.quantity_in_stock <= p.minimum_stock_level AND p.is_active = TRUE
        ");
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Low stock check error: " . $e->getMessage());
        return [];
    }
}

// Send email notification (placeholder function)
function sendEmail($to, $subject, $message) {
    // This is a placeholder. Implement actual email sending functionality
    error_log("Email sent to: $to, Subject: $subject");
    return true;
}

// Clean up expired sessions
function cleanupExpiredSessions() {
    global $pdo;
    try {
        $stmt = $pdo->prepare("DELETE FROM user_sessions WHERE expires_at < NOW()");
        $stmt->execute();
    } catch (PDOException $e) {
        error_log("Session cleanup error: " . $e->getMessage());
    }
}

// Run cleanup on every page load
cleanupExpiredSessions();
?>
