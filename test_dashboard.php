<?php
// Test dashboard functionality
require_once 'config.php';

// Check if functions exist
echo "Testing dashboard functions...<br>";

// Test database connection
try {
    $stmt = $pdo->query("SELECT 1");
    echo "✅ Database connection: OK<br>";
} catch (Exception $e) {
    echo "❌ Database connection: " . $e->getMessage() . "<br>";
    die();
}

// Test functions file
if (file_exists('dashboard_functions.php')) {
    echo "✅ dashboard_functions.php exists<br>";
    require_once 'dashboard_functions.php';
    
    // Test function exists
    if (function_exists('getDashboardStats')) {
        echo "✅ getDashboardStats function exists<br>";
        
        // Test stats
        $stats = getDashboardStats();
        echo "✅ Stats retrieved successfully<br>";
        echo "Total Products: " . $stats['totalProducts'] . "<br>";
        
    } else {
        echo "❌ getDashboardStats function missing<br>";
    }
    
    if (function_exists('renderDashboardHeader')) {
        echo "✅ renderDashboardHeader function exists<br>";
    } else {
        echo "❌ renderDashboardHeader function missing<br>";
    }
    
} else {
    echo "❌ dashboard_functions.php not found<br>";
}

echo "<br><a href='dashboard.php'>Go to Dashboard</a>";
?>
