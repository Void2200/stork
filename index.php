<?php
require_once 'config.php';

/**
 * Main index page - handles routing and redirects
 */

function handleIndexRedirect() {
    // Check if user is logged in
    if (!isLoggedIn()) {
        // Not logged in - redirect to login page
        header('Location: login.php');
        exit();
    }
    
    // User is logged in - check if they need to change password
    $user = getCurrentUser();
    if ($user && $user['password_changed'] === 0) {
        // First time login - redirect to change password
        header('Location: change_password.php');
        exit();
    }
    
    // User is properly logged in - redirect based on role
    if (hasRole('cashier')) {
        header('Location: pos.php');
    } else {
        header('Location: dashboard.php');
    }
    exit();
}

function displaySystemInfo() {
    echo "<h1>" . APP_NAME . "</h1>";
    echo "<p>Version: " . APP_VERSION . "</p>";
    echo "<p>Status: Running</p>";
}

function checkSystemHealth() {
    global $pdo;
    
    try {
        // Check database connection
        $stmt = $pdo->query("SELECT 1");
        return true;
    } catch (Exception $e) {
        return false;
    }
}

// Main execution
if (isset($_GET['health'])) {
    // Health check endpoint
    header('Content-Type: application/json');
    echo json_encode([
        'status' => checkSystemHealth() ? 'healthy' : 'unhealthy',
        'timestamp' => date('Y-m-d H:i:s'),
        'version' => APP_VERSION
    ]);
    exit;
}

// Handle normal index page redirect
handleIndexRedirect();
?>
