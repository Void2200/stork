<?php
require_once 'config.php';

// Create default inventory clerk user
$username = 'villas';
$password = 'villas12345';
$email = 'villas@inventory.com';
$full_name = 'Villas Inventory Clerk';
$role = 'inventory_clerk';
$phone = '1234567890';
$address = 'Inventory Department';

try {
    // Check if user already exists
    $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ?");
    $stmt->execute([$username]);
    $existingUser = $stmt->fetch();
    
    if ($existingUser) {
        echo "<h2>User Already Exists</h2>";
        echo "<p>The user 'villas' already exists in the database.</p>";
        echo "<p><a href='login.php'>Go to Login</a></p>";
    } else {
        // Hash the password
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        
        // Insert the user
        $stmt = $pdo->prepare("
            INSERT INTO users (
                username, password_hash, email, full_name, role, 
                phone, address, is_active, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, 1, NOW())
        ");
        
        $result = $stmt->execute([
            $username,
            $passwordHash,
            $email,
            $full_name,
            $role,
            $phone,
            $address
        ]);
        
        if ($result) {
            echo "<h2>Default Inventory Clerk User Created Successfully!</h2>";
            echo "<div style='background: #d4edda; padding: 20px; border-radius: 10px; margin: 20px 0;'>";
            echo "<h3>Login Credentials:</h3>";
            echo "<p><strong>Username:</strong> villas</p>";
            echo "<p><strong>Password:</strong> villas12345</p>";
            echo "<p><strong>Role:</strong> Inventory Clerk</p>";
            echo "<p><strong>Email:</strong> villas@inventory.com</p>";
            echo "</div>";
            echo "<p><a href='login.php' style='background: #28a745; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px;'>Go to Login</a></p>";
            echo "<script>";
            echo "setTimeout(function() {";
            echo "    window.location.href = 'login.php';";
            echo "}, 3000);";
            echo "</script>";
        } else {
            echo "<h2>Error Creating User</h2>";
            echo "<p>There was an error creating the user. Please try again.</p>";
        }
    }
    
} catch (PDOException $e) {
    echo "<h2>Database Error</h2>";
    echo "<p>Error: " . $e->getMessage() . "</p>";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Default User</title>
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #333;
        }
        .container {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            padding: 40px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
            text-align: center;
            max-width: 500px;
        }
        h1, h2 {
            color: #11998e;
            margin-bottom: 20px;
        }
        .success {
            background: #d4edda;
            color: #155724;
            padding: 15px;
            border-radius: 10px;
            margin: 20px 0;
        }
        .error {
            background: #f8d7da;
            color: #721c24;
            padding: 15px;
            border-radius: 10px;
            margin: 20px 0;
        }
        a {
            display: inline-block;
            margin-top: 20px;
            padding: 12px 24px;
            background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%);
            color: white;
            text-decoration: none;
            border-radius: 25px;
            font-weight: 600;
            transition: transform 0.3s ease;
        }
        a:hover {
            transform: translateY(-2px);
        }
    </style>
</head>
<body>
    <div class="container">
        <h1><i class="fas fa-user-plus"></i> Create Default User</h1>
    </div>
</body>
</html>
