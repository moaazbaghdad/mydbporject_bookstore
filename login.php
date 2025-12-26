<?php
// login.php
session_start();

// Database configuration
$dbHost = '127.0.0.1';
$dbName = 'OnlineBookstore';
$dbUser = 'root';
$dbPass = ''; // set your password
$dsn = "mysql:host=$dbHost;dbname=$dbName;charset=utf8mb4";

$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
];

try {
    $pdo = new PDO($dsn, $dbUser, $dbPass, $options);
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

$error = '';
$success = '';

// Check if already logged in - redirect based on role
if (isset($_SESSION['user_id']) && isset($_SESSION['role'])) {
    if ($_SESSION['role'] === 'admin') {
        header('Location: admin_dashboard.php');
    } else {
        header('Location: customer_dashboard.php');
    }
    exit;
}

// Handle login form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    
    if (empty($username) || empty($password)) {
        $error = 'Please enter both username and password.';
    } else {
        // Modified query - allow both admin and customer login
        $stmt = $pdo->prepare("SELECT user_id, username, password_hash, role FROM Users WHERE username = ?");
        $stmt->execute([$username]);
        $user = $stmt->fetch();
        
        if ($user) {
            // Check password - try multiple methods
            $password_correct = false;
            
            // Method 1: Try password_verify (for bcrypt hash)
            if (password_verify($password, $user['password_hash'])) {
                $password_correct = true;
            }
            // Method 2: Try direct comparison (for plain text in development)
            elseif ($password === $user['password_hash']) {
                $password_correct = true;
            }
            // Method 3: Try MD5 comparison
            elseif (md5($password) === $user['password_hash']) {
                $password_correct = true;
            }
            
            if ($password_correct) {
                // Login successful
                $_SESSION['user_id'] = $user['user_id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['role'] = $user['role'];
                
                // Set a cookie for session
                setcookie('logged_in', '1', time() + (86400 * 7), "/"); // 7 days
                
                // Redirect based on role
                if ($user['role'] === 'admin') {
                    header('Location: admin_dashboard.php');
                } else {
                    header('Location: customer_dashboard.php');
                }
                exit;
            } else {
                $error = 'Invalid password.';
            }
        } else {
            $error = 'User not found.';
        }
    }
}

// Check if moaaz_magdy exists, if not create it
$stmt = $pdo->prepare("SELECT COUNT(*) as count FROM Users WHERE username = ?");
$stmt->execute(['moaaz_magdy']);
$user_exists = $stmt->fetch()['count'];

if ($user_exists == 0) {
    // Create moaaz_magdy user with plain password for testing
    try {
        $stmt = $pdo->prepare("INSERT INTO Users (username, password_hash, first_name, last_name, email, phone, address, role) 
                               VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            'moaaz_magdy',
            '12345', // Plain password for testing
            'Moaz',
            'Magdy',
            'moaaz@bookstore.com',
            '+201234567890',
            'Alexandria, Egypt',
            'admin'
        ]);
        $success = 'Admin user moaaz_magdy created. Password: 12345';
    } catch (Exception $e) {
        $error = 'Could not create user: ' . $e->getMessage();
    }
}

// Also check if any admin exists
$stmt = $pdo->query("SELECT COUNT(*) as count FROM Users WHERE role = 'admin'");
$admin_count = $stmt->fetch()['count'];

if ($admin_count == 0) {
    // Create a default admin user
    try {
        $stmt = $pdo->prepare("INSERT INTO Users (username, password_hash, first_name, last_name, email, role) 
                               VALUES (?, ?, ?, ?, ?, 'admin')");
        $stmt->execute([
            'admin',
            'admin123', // Plain password
            'System',
            'Administrator',
            'admin@bookstore.com'
        ]);
        $success = ($success ? $success . '<br>' : '') . 'Default admin user created. Username: admin, Password: admin123';
    } catch (Exception $e) {
        $error = 'Could not create admin user: ' . $e->getMessage();
    }
}

// Create a demo customer user if none exists
$stmt = $pdo->query("SELECT COUNT(*) as count FROM Users WHERE role = 'customer'");
$customer_count = $stmt->fetch()['count'];

if ($customer_count == 0) {
    try {
        $stmt = $pdo->prepare("INSERT INTO Users (username, password_hash, first_name, last_name, email, phone, address, role) 
                               VALUES (?, ?, ?, ?, ?, ?, ?, 'customer')");
        $stmt->execute([
            'customer',
            'customer123', // Plain password
            'Demo',
            'Customer',
            'customer@bookstore.com',
            '+201987654321',
            'Cairo, Egypt'
        ]);
        $success = ($success ? $success . '<br>' : '') . 'Demo customer user created. Username: customer, Password: customer123';
    } catch (Exception $e) {
        // Silently fail if customer creation fails
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | OnlineBookstore</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: #4361ee;
            --secondary: #6c757d;
            --success: #2ecc71;
            --danger: #e74c3c;
            --dark: #2c3e50;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }
        
        .login-container {
            width: 100%;
            max-width: 450px;
        }
        
        .login-card {
            background: white;
            border-radius: 15px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        .login-header {
            background: var(--dark);
            color: white;
            padding: 30px;
            text-align: center;
        }
        
        .login-header h1 {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            font-size: 1.8rem;
            margin-bottom: 5px;
        }
        
        .login-header p {
            opacity: 0.8;
            font-size: 0.9rem;
        }
        
        .login-body {
            padding: 30px;
        }
        
        .alert {
            padding: 12px 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 0.9rem;
        }
        
        .alert-success {
            background: #d4edda;
            color: #155724;
            border-left: 4px solid var(--success);
        }
        
        .alert-error {
            background: #f8d7da;
            color: #721c24;
            border-left: 4px solid var(--danger);
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--dark);
            font-size: 0.9rem;
        }
        
        .input-with-icon {
            position: relative;
        }
        
        .input-with-icon i {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--secondary);
        }
        
        .input-with-icon input {
            width: 100%;
            padding: 12px 15px 12px 45px;
            border: 1px solid #ddd;
            border-radius: 8px;
            font-size: 1rem;
            transition: all 0.3s;
        }
        
        .input-with-icon input:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(67, 97, 238, 0.1);
        }
        
        .btn {
            width: 100%;
            padding: 14px;
            background: var(--primary);
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            transition: all 0.3s;
        }
        
        .btn:hover {
            background: #3a56d4;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        
        .login-footer {
            text-align: center;
            margin-top: 20px;
            color: var(--secondary);
            font-size: 0.9rem;
        }
        
        .login-footer a {
            color: var(--primary);
            text-decoration: none;
        }
        
        .login-footer a:hover {
            text-decoration: underline;
        }
        
        .demo-note {
            background: #fff3cd;
            border: 1px solid #ffeaa7;
            border-radius: 8px;
            padding: 15px;
            margin-top: 20px;
            font-size: 0.85rem;
            color: #856404;
        }
        
        .demo-note h4 {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 10px;
        }
        
        .demo-note code {
            background: #f8f9fa;
            padding: 2px 5px;
            border-radius: 3px;
            font-family: monospace;
        }
        
        .credentials-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            margin-top: 10px;
        }
        
        .credential-box {
            background: white;
            padding: 10px;
            border-radius: 5px;
            border-left: 3px solid var(--primary);
        }
        
        .credential-box h5 {
            font-size: 0.8rem;
            margin-bottom: 5px;
            color: var(--dark);
        }
        
        .credential-box p {
            margin: 3px 0;
            font-size: 0.8rem;
        }
        
        @media (max-width: 480px) {
            .login-container {
                max-width: 100%;
            }
            
            .login-header, .login-body {
                padding: 20px;
            }
            
            .credentials-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="login-card">
            <div class="login-header">
                <h1><i class="fas fa-book"></i> OnlineBookstore</h1>
                <p>Login to your account</p>
            </div>
            
            <div class="login-body">
                <?php if ($success): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i> <?= $success ?>
                </div>
                <?php endif; ?>
                
                <?php if ($error): ?>
                <div class="alert alert-error">
                    <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?>
                </div>
                <?php endif; ?>
                
                <form method="POST" action="login.php">
                    <div class="form-group">
                        <label for="username">Username</label>
                        <div class="input-with-icon">
                            <i class="fas fa-user"></i>
                            <input type="text" id="username" name="username" 
                                   placeholder="Enter your username" required autofocus
                                   value="<?= isset($_POST['username']) ? htmlspecialchars($_POST['username']) : '' ?>">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="password">Password</label>
                        <div class="input-with-icon">
                            <i class="fas fa-lock"></i>
                            <input type="password" id="password" name="password" 
                                   placeholder="Enter your password" required>
                        </div>
                    </div>
                    
                    <button type="submit" class="btn">
                        <i class="fas fa-sign-in-alt"></i> Login
                    </button>
                </form>
                
                <div class="demo-note">
                    <h4><i class="fas fa-info-circle"></i> Demo Login Credentials</h4>
                    
                    <div class="credentials-grid">
                        <div class="credential-box">
                            <h5><i class="fas fa-user-shield"></i> Admin Account</h5>
                            <p><strong>User:</strong> <code>moaaz_magdy</code></p>
                            <p><strong>Pass:</strong> <code>12345</code></p>
                        </div>
                        
                        <div class="credential-box">
                            <h5><i class="fas fa-user"></i> Customer Account</h5>
                            <p><strong>User:</strong> <code>customer</code></p>
                            <p><strong>Pass:</strong> <code>customer123</code></p>
                        </div>
                    </div>
                </div>
                
                <div class="login-footer">
                    <p>OnlineBookstore System &copy; <?= date('Y') ?></p>
                </div>
            </div>
        </div>
    </div>
</body>
</html>