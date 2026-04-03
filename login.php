<?php
require_once 'config.php';

// Redirect to dashboard if already logged in
if (isLoggedIn()) {
    header('Location: dashboard.php');
    exit();
}

$error = '';
$success = '';

// Handle login form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = sanitize($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $remember = isset($_POST['remember']);
    
    // Validate input
    if (empty($username) || empty($password)) {
        $error = 'Please enter both username and password.';
    } else {
        try {
            // Check if user is locked out
            $stmt = $pdo->prepare("
                SELECT COUNT(*) as failed_attempts, 
                       MAX(created_at) as last_attempt
                FROM user_sessions 
                WHERE user_id = (SELECT id FROM users WHERE username = ?) 
                AND created_at > DATE_SUB(NOW(), INTERVAL ? SECOND)
                AND is_active = FALSE
            ");
            $stmt->execute([$username, LOCKOUT_DURATION]);
            $lockoutInfo = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($lockoutInfo['failed_attempts'] >= MAX_LOGIN_ATTEMPTS) {
                $error = 'Account temporarily locked due to multiple failed attempts. Please try again later.';
            } else {
                // Verify user credentials
                $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? AND is_active = TRUE");
                $stmt->execute([$username]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($user && verifyPassword($password, $user['password_hash'])) {
                    // Successful login
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['user'] = [
                        'id' => $user['id'],
                        'username' => $user['username'],
                        'full_name' => $user['full_name'],
                        'role' => $user['role'],
                        'branch_id' => $user['branch_id']
                    ];
                    
                    // Log successful login
                    logActivity($user['id'], 'login', 'User logged in successfully');
                    
                    // Clear failed attempts
                    $stmt = $pdo->prepare("UPDATE user_sessions SET is_active = TRUE WHERE user_id = ? AND is_active = FALSE");
                    $stmt->execute([$user['id']]);
                    
                    // Redirect based on role
                    if ($user['role'] === 'cashier') {
                        header('Location: pos.php');
                    } else {
                        // All other roles go to main dashboard
                        header('Location: dashboard.php');
                    }
                    exit();
                } else {
                    // Failed login
                    $error = 'Invalid username or password.';
                    
                    // Log failed attempt
                    if ($user) {
                        logActivity($user['id'], 'login_failed', 'Failed login attempt');
                        
                        // Record failed attempt
                        $stmt = $pdo->prepare("
                            INSERT INTO user_sessions (user_id, ip_address, user_agent, is_active) 
                            VALUES (?, ?, ?, FALSE)
                        ");
                        $stmt->execute([$user['id'], $_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_USER_AGENT']]);
                    }
                }
            }
        } catch (PDOException $e) {
            error_log("Login error: " . $e->getMessage());
            $error = 'An error occurred. Please try again.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --bs-primary: #3f6ad8;
            --bs-secondary: #6c757d;
            --bs-success: #1cbb8c;
            --bs-info: #33b5e5;
            --bs-warning: #f7b731;
            --bs-danger: #fc4c6e;
            --bs-light: #f8f9fa;
            --bs-dark: #343a40;
        }
        
        body {
            font-family: "Source Sans Pro", -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .login-container {
            background: white;
            border-radius: 15px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            overflow: hidden;
            max-width: 900px;
            width: 100%;
            margin: 20px;
        }
        
        .login-image {
            background: linear-gradient(135deg, var(--bs-primary) 0%, #5a8dee 100%);
            color: white;
            padding: 60px 40px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            min-height: 500px;
        }
        
        .logo {
            font-size: 3rem;
            margin-bottom: 20px;
            text-align: center;
        }
        
        .login-image h2 {
            font-weight: 700;
            margin-bottom: 20px;
            text-align: center;
        }
        
        .login-image p {
            opacity: 0.9;
            margin-bottom: 30px;
            text-align: center;
        }
        
        .feature-list {
            list-style: none;
            padding: 0;
        }
        
        .feature-list li {
            padding: 8px 0;
            display: flex;
            align-items: center;
        }
        
        .feature-list li i {
            margin-right: 10px;
            color: rgba(255,255,255,0.9);
        }
        
        .login-form {
            padding: 60px 40px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            min-height: 500px;
        }
        
        .login-form h3 {
            font-weight: 700;
            color: var(--bs-dark);
            margin-bottom: 10px;
        }
        
        .login-form .text-muted {
            margin-bottom: 30px;
        }
        
        .form-label {
            font-weight: 600;
            color: var(--bs-dark);
            margin-bottom: 8px;
        }
        
        .input-group {
            margin-bottom: 20px;
        }
        
        .input-group-text {
            background: var(--bs-light);
            border: 1px solid #dee2e6;
            color: var(--bs-secondary);
        }
        
        .form-control {
            border: 1px solid #dee2e6;
            padding: 12px 15px;
            font-size: 16px;
        }
        
        .form-control:focus {
            border-color: var(--bs-primary);
            box-shadow: 0 0 0 0.2rem rgba(63, 106, 216, 0.25);
        }
        
        .btn-login {
            background: linear-gradient(135deg, var(--bs-primary) 0%, #5a8dee 100%);
            border: none;
            color: white;
            padding: 12px 30px;
            font-weight: 600;
            border-radius: 8px;
            width: 100%;
            transition: all 0.3s;
        }
        
        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(63, 106, 216, 0.3);
        }
        
        .alert {
            border-radius: 8px;
            border: none;
            margin-bottom: 20px;
        }
        
        .form-check-input:checked {
            background-color: var(--bs-primary);
            border-color: var(--bs-primary);
        }
        
        @media (max-width: 768px) {
            .login-image {
                display: none;
            }
            
            .login-form {
                padding: 40px 30px;
            }
            
            .login-container {
                margin: 10px;
            }
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="row g-0">
            <div class="col-lg-6">
                <div class="login-image">
                    <div class="logo">
                        <i class="fas fa-dove"></i>
                    </div>
                    <h2><?php echo APP_NAME; ?></h2>
                    <p class="mb-4">Complete POS & Inventory Management Solution</p>
                    <ul class="feature-list">
                        <li><i class="fas fa-check-circle"></i> Real-time Inventory Tracking</li>
                        <li><i class="fas fa-check-circle"></i> Barcode Generation & Scanning</li>
                        <li><i class="fas fa-check-circle"></i> Multi-user Role Management</li>
                        <li><i class="fas fa-check-circle"></i> Sales & Purchase Orders</li>
                        <li><i class="fas fa-check-circle"></i> Advanced Reporting</li>
                    </ul>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="login-form">
                    <h3 class="mb-4">Welcome Back</h3>
                    <p class="text-muted mb-4">Please login to your account</p>
                    
                    <?php if ($error): ?>
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <?php echo htmlspecialchars($error); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <?php if ($success): ?>
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            <?php echo htmlspecialchars($success); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <form method="POST" action="">
                        <div class="mb-3">
                            <label for="username" class="form-label">Username</label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="fas fa-user"></i></span>
                                <input type="text" class="form-control" id="username" name="username" 
                                       value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>" required>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label for="password" class="form-label">Password</label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="fas fa-lock"></i></span>
                                <input type="password" class="form-control" id="password" name="password" required>
                            </div>
                        </div>
                        
                        <div class="mb-3 form-check">
                            <input type="checkbox" class="form-check-input" id="remember" name="remember">
                            <label class="form-check-label" for="remember">
                                Remember me
                            </label>
                        </div>
                        
                        <button type="submit" class="btn btn-login mb-3">
                            <i class="fas fa-sign-in-alt me-2"></i> Login
                        </button>
                    </form>
                    
                    <div class="text-center mt-4">
                        <small class="text-muted">
                            Default Admin: admin / admin123
                        </small>
                        <!--
                        <div class="mt-3">
                            <p class="mb-2">Don't have an account?</p>
                            <a href="registration.php" class="btn btn-outline-primary">
                                <i class="fas fa-user-plus me-2"></i> Register Now
                            </a>
                        </div>
                        -->
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Auto-hide alerts after 5 seconds
        setTimeout(function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(function(alert) {
                const bsAlert = new bootstrap.Alert(alert);
                bsAlert.close();
            });
        }, 5000);
        
        // Focus on username field
        document.getElementById('username').focus();
    </script>
</body>
</html>
