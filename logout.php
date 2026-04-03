<?php
require_once 'config.php';

// Log activity before destroying session
if (isLoggedIn()) {
    logActivity($_SESSION['user_id'], 'logout', [
        'table' => 'users',
        'record_id' => $_SESSION['user_id']
    ]);
    
    // Invalidate session in database
    try {
        $stmt = $pdo->prepare("UPDATE user_sessions SET is_active = FALSE WHERE user_id = ?");
        $stmt->execute([$_SESSION['user_id']]);
    } catch (PDOException $e) {
        error_log("Logout session update error: " . $e->getMessage());
    }
}

// Destroy session
session_destroy();

// Clear session cookie
if (isset($_COOKIE[session_name()])) {
    setcookie(session_name(), '', time() - 3600, '/');
}

// Redirect to login page
header('Location: login.php');
exit();
?>
