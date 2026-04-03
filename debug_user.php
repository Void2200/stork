<?php
require_once 'config.php';

// Test database connection and check user
echo "<h2>Database Connection Test</h2>";

try {
    // Test database connection
    $stmt = $pdo->query("SELECT 1");
    echo "<p style='color: green;'>✅ Database connection successful</p>";
    
    // Check if user exists
    $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
    $stmt->execute(['villas']);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($user) {
        echo "<h3>User Found:</h3>";
        echo "<p><strong>ID:</strong> " . $user['id'] . "</p>";
        echo "<p><strong>Username:</strong> " . $user['username'] . "</p>";
        echo "<p><strong>Email:</strong> " . $user['email'] . "</p>";
        echo "<p><strong>Full Name:</strong> " . $user['full_name'] . "</p>";
        echo "<p><strong>Role:</strong> " . $user['role'] . "</p>";
        echo "<p><strong>Active:</strong> " . ($user['is_active'] ? 'Yes' : 'No') . "</p>";
        echo "<p><strong>Created:</strong> " . $user['created_at'] . "</p>";
        
        // Test password verification
        $password = 'villas12345';
        if (password_verify($password, $user['password_hash'])) {
            echo "<p style='color: green;'>✅ Password verification successful</p>";
        } else {
            echo "<p style='color: red;'>❌ Password verification failed</p>";
            echo "<p>Let's reset the password...</p>";
            
            // Reset password
            $newPasswordHash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("UPDATE users SET password_hash = ? WHERE username = ?");
            $stmt->execute([$newPasswordHash, 'villas']);
            
            echo "<p style='color: green;'>✅ Password reset successful</p>";
        }
        
        // Test role check
        echo "<h3>Role Test:</h3>";
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['user'] = [
            'id' => $user['id'],
            'username' => $user['username'],
            'full_name' => $user['full_name'],
            'role' => $user['role'],
            'branch_id' => $user['branch_id']
        ];
        
        // Test hasRole function
        if (function_exists('hasRole')) {
            if (hasRole('inventory_clerk')) {
                echo "<p style='color: green;'>✅ hasRole('inventory_clerk') returns true</p>";
            } else {
                echo "<p style='color: red;'>❌ hasRole('inventory_clerk') returns false</p>";
            }
        } else {
            echo "<p style='color: orange;'>⚠️ hasRole function not found</p>";
        }
        
        // Test login redirect
        echo "<h3>Login Redirect Test:</h3>";
        if ($user['role'] === 'inventory_clerk') {
            echo "<p style='color: green;'>✅ Should redirect to inventory_clerk.php</p>";
        } else {
            echo "<p style='color: red;'>❌ Role is: " . $user['role'] . " (should be inventory_clerk)</p>";
        }
        
    } else {
        echo "<p style='color: red;'>❌ User 'villas' not found in database</p>";
        echo "<p>Creating user now...</p>";
        
        // Create user
        $passwordHash = password_hash('villas12345', PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("
            INSERT INTO users (
                username, password_hash, email, full_name, role, 
                phone, address, is_active, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, 1, NOW())
        ");
        
        $result = $stmt->execute([
            'villas',
            $passwordHash,
            'villas@inventory.com',
            'Villas Inventory Clerk',
            'inventory_clerk',
            '1234567890',
            'Inventory Department'
        ]);
        
        if ($result) {
            echo "<p style='color: green;'>✅ User created successfully</p>";
        } else {
            echo "<p style='color: red;'>❌ Failed to create user</p>";
        }
    }
    
    // Check session functions
    echo "<h3>Session Functions Test:</h3>";
    if (function_exists('isLoggedIn')) {
        echo "<p style='color: green;'>✅ isLoggedIn function exists</p>";
    } else {
        echo "<p style='color: red;'>❌ isLoggedIn function not found</p>";
    }
    
    if (function_exists('hasRole')) {
        echo "<p style='color: green;'>✅ hasRole function exists</p>";
    } else {
        echo "<p style='color: red;'>❌ hasRole function not found</p>";
    }
    
    if (function_exists('requireLogin')) {
        echo "<p style='color: green;'>✅ requireLogin function exists</p>";
    } else {
        echo "<p style='color: red;'>❌ requireLogin function not found</p>";
    }
    
} catch (PDOException $e) {
    echo "<p style='color: red;'>❌ Database error: " . $e->getMessage() . "</p>";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Debug Test</title>
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%);
            min-height: 100vh;
            padding: 20px;
            color: #333;
        }
        .container {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            padding: 40px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
            max-width: 800px;
            margin: 0 auto;
        }
        h1, h2, h3 {
            color: #11998e;
            margin-bottom: 20px;
        }
        .test-links {
            margin-top: 30px;
            text-align: center;
        }
        .test-links a {
            display: inline-block;
            margin: 10px;
            padding: 12px 24px;
            background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%);
            color: white;
            text-decoration: none;
            border-radius: 25px;
            font-weight: 600;
            transition: transform 0.3s ease;
        }
        .test-links a:hover {
            transform: translateY(-2px);
        }
    </style>
</head>
<body>
    <div class="container">
        <h1><i class="fas fa-bug"></i> User Debug Test</h1>
        
        <div class="test-links">
            <a href="login.php">
                <i class="fas fa-sign-in-alt"></i> Go to Login
            </a>
            <a href="inventory_clerk.php">
                <i class="fas fa-warehouse"></i> Go to Inventory Clerk
            </a>
            <a href="dashboard.php">
                <i class="fas fa-home"></i> Go to Dashboard
            </a>
        </div>
    </div>
</body>
</html>
