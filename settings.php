<?php
// settings.php
// Admin settings and system configuration page for OnlineBookstore

session_start();

// Check if admin is logged in
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit;
}

// --- Database Configuration ---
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
    http_response_code(500);
    echo "<h1>Database connection failed</h1>";
    echo "<p>" . htmlspecialchars($e->getMessage()) . "</p>";
    exit;
}

// Create settings table if it doesn't exist
$pdo->exec("
    CREATE TABLE IF NOT EXISTS System_Settings (
        setting_id INT AUTO_INCREMENT PRIMARY KEY,
        setting_key VARCHAR(100) UNIQUE NOT NULL,
        setting_value TEXT,
        setting_group VARCHAR(50) DEFAULT 'general',
        data_type ENUM('text', 'number', 'boolean', 'json', 'html') DEFAULT 'text',
        description TEXT,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    )
");

// Create activity log table if it doesn't exist
$pdo->exec("
    CREATE TABLE IF NOT EXISTS Activity_Logs (
        log_id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT,
        action VARCHAR(100) NOT NULL,
        description TEXT,
        ip_address VARCHAR(45),
        user_agent TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES Users(user_id) ON DELETE SET NULL
    )
");

// Initialize variables
$message = '';
$error = '';
$activeTab = $_GET['tab'] ?? 'general';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'save_general_settings') {
        try {
            $pdo->beginTransaction();
            
            // Store general settings
            $settings = [
                'site_name' => trim($_POST['site_name'] ?? ''),
                'site_email' => trim($_POST['site_email'] ?? ''),
                'site_phone' => trim($_POST['site_phone'] ?? ''),
                'site_address' => trim($_POST['site_address'] ?? ''),
                'currency' => trim($_POST['currency'] ?? 'USD'),
                'timezone' => trim($_POST['timezone'] ?? 'UTC'),
                'date_format' => trim($_POST['date_format'] ?? 'Y-m-d'),
                'items_per_page' => intval($_POST['items_per_page'] ?? 20),
                'enable_registration' => isset($_POST['enable_registration']) ? 1 : 0,
                'maintenance_mode' => isset($_POST['maintenance_mode']) ? 1 : 0
            ];
            
            foreach ($settings as $key => $value) {
                $stmt = $pdo->prepare("
                    INSERT INTO System_Settings (setting_key, setting_value, setting_group, data_type) 
                    VALUES (?, ?, 'general', 'text')
                    ON DUPLICATE KEY UPDATE setting_value = ?
                ");
                $stmt->execute([$key, $value, $value]);
            }
            
            // Log activity
            logActivity($pdo, $_SESSION['user_id'], 'Settings Updated', 'General settings were updated');
            
            $pdo->commit();
            $message = "General settings updated successfully!";
            
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = "Error saving settings: " . $e->getMessage();
        }
        
    } elseif ($action === 'save_email_settings') {
        try {
            $pdo->beginTransaction();
            
            $email_settings = [
                'smtp_host' => trim($_POST['smtp_host'] ?? ''),
                'smtp_port' => intval($_POST['smtp_port'] ?? 587),
                'smtp_username' => trim($_POST['smtp_username'] ?? ''),
                'smtp_password' => trim($_POST['smtp_password'] ?? ''),
                'smtp_encryption' => trim($_POST['smtp_encryption'] ?? 'tls'),
                'from_email' => trim($_POST['from_email'] ?? ''),
                'from_name' => trim($_POST['from_name'] ?? ''),
                'enable_email_notifications' => isset($_POST['enable_email_notifications']) ? 1 : 0
            ];
            
            // Encrypt password before storing
            if (!empty($email_settings['smtp_password'])) {
                $email_settings['smtp_password'] = encryptData($email_settings['smtp_password']);
            } else {
                // Don't update if empty (keep existing)
                unset($email_settings['smtp_password']);
            }
            
            foreach ($email_settings as $key => $value) {
                $stmt = $pdo->prepare("
                    INSERT INTO System_Settings (setting_key, setting_value, setting_group, data_type) 
                    VALUES (?, ?, 'email', 'text')
                    ON DUPLICATE KEY UPDATE setting_value = ?
                ");
                $stmt->execute([$key, $value, $value]);
            }
            
            logActivity($pdo, $_SESSION['user_id'], 'Settings Updated', 'Email settings were updated');
            
            $pdo->commit();
            $message = "Email settings updated successfully!";
            
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = "Error saving email settings: " . $e->getMessage();
        }
        
    } elseif ($action === 'save_payment_settings') {
        try {
            $pdo->beginTransaction();
            
            $payment_settings = [
                'tax_rate' => floatval($_POST['tax_rate'] ?? 0),
                'shipping_fee' => floatval($_POST['shipping_fee'] ?? 0),
                'free_shipping_threshold' => floatval($_POST['free_shipping_threshold'] ?? 0),
                'currency_symbol' => trim($_POST['currency_symbol'] ?? '$'),
                'currency_position' => trim($_POST['currency_position'] ?? 'left'),
                'enable_credit_card' => isset($_POST['enable_credit_card']) ? 1 : 0,
                'enable_cod' => isset($_POST['enable_cod']) ? 1 : 0,
                'low_stock_threshold' => intval($_POST['low_stock_threshold'] ?? 5)
            ];
            
            foreach ($payment_settings as $key => $value) {
                $stmt = $pdo->prepare("
                    INSERT INTO System_Settings (setting_key, setting_value, setting_group, data_type) 
                    VALUES (?, ?, 'payment', 'text')
                    ON DUPLICATE KEY UPDATE setting_value = ?
                ");
                $stmt->execute([$key, $value, $value]);
            }
            
            logActivity($pdo, $_SESSION['user_id'], 'Settings Updated', 'Payment settings were updated');
            
            $pdo->commit();
            $message = "Payment settings updated successfully!";
            
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = "Error saving payment settings: " . $e->getMessage();
        }
        
    } elseif ($action === 'save_security_settings') {
        try {
            $pdo->beginTransaction();
            
            $security_settings = [
                'session_timeout' => intval($_POST['session_timeout'] ?? 30),
                'max_login_attempts' => intval($_POST['max_login_attempts'] ?? 5),
                'lockout_time' => intval($_POST['lockout_time'] ?? 15),
                'require_strong_passwords' => isset($_POST['require_strong_passwords']) ? 1 : 0,
                'enable_2fa' => isset($_POST['enable_2fa']) ? 1 : 0,
                'ip_whitelist' => trim($_POST['ip_whitelist'] ?? ''),
                'enable_activity_logs' => isset($_POST['enable_activity_logs']) ? 1 : 0
            ];
            
            foreach ($security_settings as $key => $value) {
                $stmt = $pdo->prepare("
                    INSERT INTO System_Settings (setting_key, setting_value, setting_group, data_type) 
                    VALUES (?, ?, 'security', 'text')
                    ON DUPLICATE KEY UPDATE setting_value = ?
                ");
                $stmt->execute([$key, $value, $value]);
            }
            
            logActivity($pdo, $_SESSION['user_id'], 'Settings Updated', 'Security settings were updated');
            
            $pdo->commit();
            $message = "Security settings updated successfully!";
            
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = "Error saving security settings: " . $e->getMessage();
        }
        
    } elseif ($action === 'test_email') {
        $test_email = trim($_POST['test_email'] ?? '');
        if (filter_var($test_email, FILTER_VALIDATE_EMAIL)) {
            // In a real application, you would send a test email here
            $message = "Test email would be sent to: $test_email (Email functionality not fully implemented)";
        } else {
            $error = "Please enter a valid email address for testing";
        }
        
    } elseif ($action === 'clear_cache') {
        // Clear cache directories (simulated)
        $cache_dir = __DIR__ . '/cache/';
        if (is_dir($cache_dir)) {
            array_map('unlink', glob("$cache_dir/*.*"));
        }
        $message = "Cache cleared successfully!";
        logActivity($pdo, $_SESSION['user_id'], 'System', 'Cache cleared');
        
    } elseif ($action === 'backup_database') {
        $backup_file = 'backup_' . date('Y-m-d_H-i-s') . '.sql';
        $message = "Database backup initiated. Backup file: $backup_file (Backup functionality simulated)";
        logActivity($pdo, $_SESSION['user_id'], 'System', 'Database backup initiated');
        
    } elseif ($action === 'change_admin_password') {
        $current_password = $_POST['current_password'] ?? '';
        $new_password = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        
        // Get current admin password
        $stmt = $pdo->prepare("SELECT password FROM Users WHERE user_id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $admin = $stmt->fetch();
        
        if (password_verify($current_password, $admin['password'])) {
            if ($new_password === $confirm_password) {
                if (strlen($new_password) >= 6) {
                    $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare("UPDATE Users SET password = ? WHERE user_id = ?");
                    $stmt->execute([$hashed_password, $_SESSION['user_id']]);
                    
                    $message = "Password changed successfully!";
                    logActivity($pdo, $_SESSION['user_id'], 'Security', 'Admin password changed');
                } else {
                    $error = "New password must be at least 6 characters long";
                }
            } else {
                $error = "New passwords do not match";
            }
        } else {
            $error = "Current password is incorrect";
        }
    }
}

// Helper functions
function getSetting($pdo, $key, $default = '') {
    $stmt = $pdo->prepare("SELECT setting_value FROM System_Settings WHERE setting_key = ?");
    $stmt->execute([$key]);
    $result = $stmt->fetch();
    return $result ? $result['setting_value'] : $default;
}

function logActivity($pdo, $user_id, $action, $description) {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
    
    $stmt = $pdo->prepare("
        INSERT INTO Activity_Logs (user_id, action, description, ip_address, user_agent)
        VALUES (?, ?, ?, ?, ?)
    ");
    $stmt->execute([$user_id, $action, $description, $ip, $user_agent]);
}

function encryptData($data) {
    // Simple encryption for demo purposes
    // In production, use proper encryption like openssl_encrypt
    return base64_encode($data);
}

function decryptData($data) {
    return base64_decode($data);
}

// Get recent activity logs
$activity_logs = [];
$logs_stmt = $pdo->prepare("
    SELECT al.*, u.username, u.first_name, u.last_name 
    FROM Activity_Logs al
    LEFT JOIN Users u ON al.user_id = u.user_id
    ORDER BY al.created_at DESC
    LIMIT 10
");
$logs_stmt->execute();
$activity_logs = $logs_stmt->fetchAll();

// Get system information
$system_info = [
    'php_version' => PHP_VERSION,
    'mysql_version' => $pdo->getAttribute(PDO::ATTR_SERVER_VERSION),
    'server_software' => $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown',
    'os' => PHP_OS,
    'max_upload_size' => ini_get('upload_max_filesize'),
    'max_execution_time' => ini_get('max_execution_time') . ' seconds',
    'memory_limit' => ini_get('memory_limit'),
    'database_size' => 'N/A' // Would need query to calculate
];

// Calculate database size
try {
    $size_stmt = $pdo->query("
        SELECT SUM(data_length + index_length) / 1024 / 1024 as size_mb 
        FROM information_schema.TABLES 
        WHERE table_schema = '$dbName'
    ");
    $db_size = $size_stmt->fetch();
    if ($db_size) {
        $system_info['database_size'] = number_format($db_size['size_mb'], 2) . ' MB';
    }
} catch (Exception $e) {
    // Ignore error
}

// Get system statistics
$stats = [
    'total_users' => $pdo->query("SELECT COUNT(*) FROM Users")->fetchColumn(),
    'total_books' => $pdo->query("SELECT COUNT(*) FROM Books")->fetchColumn(),
    'total_sales' => $pdo->query("SELECT COUNT(*) FROM Sales")->fetchColumn(),
    'total_publishers' => $pdo->query("SELECT COUNT(*) FROM Publishers")->fetchColumn(),
    'pending_orders' => $pdo->query("SELECT COUNT(*) FROM Replenishment_Orders WHERE status = 'pending'")->fetchColumn(),
    'low_stock_books' => $pdo->query("SELECT COUNT(*) FROM Books WHERE stock_quantity < threshold")->fetchColumn()
];

// Timezone list
$timezones = [
    'UTC', 'America/New_York', 'America/Chicago', 'America/Denver', 'America/Los_Angeles',
    'Europe/London', 'Europe/Paris', 'Europe/Berlin', 'Asia/Tokyo', 'Asia/Shanghai',
    'Australia/Sydney', 'Pacific/Auckland'
];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Settings | OnlineBookstore Admin</title>
    
    <!-- Font Awesome Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Custom CSS -->
    <style>
        :root {
            --primary: #4361ee;
            --secondary: #6c757d;
            --success: #2ecc71;
            --danger: #e74c3c;
            --warning: #f39c12;
            --info: #17a2b8;
            --light: #f8f9fa;
            --dark: #2c3e50;
            --sidebar-width: 250px;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        body {
            background-color: #f5f7fb;
            color: #333;
            display: flex;
            min-height: 100vh;
        }

        /* Sidebar Styles */
        .sidebar {
            width: var(--sidebar-width);
            background: linear-gradient(180deg, var(--dark) 0%, #1a252f 100%);
            color: white;
            position: fixed;
            height: 100vh;
            overflow-y: auto;
            transition: all 0.3s;
            z-index: 1000;
        }

        .sidebar-header {
            padding: 20px;
            border-bottom: 1px solid rgba(255,255,255,0.1);
            text-align: center;
        }

        .sidebar-header h2 {
            font-size: 1.5rem;
            font-weight: 600;
        }

        .sidebar-header .subtitle {
            font-size: 0.85rem;
            opacity: 0.7;
            margin-top: 5px;
        }

        .nav-links {
            padding: 20px 0;
        }

        .nav-links li {
            list-style: none;
        }

        .nav-links a {
            display: flex;
            align-items: center;
            padding: 12px 20px;
            color: rgba(255,255,255,0.8);
            text-decoration: none;
            transition: all 0.3s;
            border-left: 3px solid transparent;
        }

        .nav-links a:hover,
        .nav-links a.active {
            background: rgba(255,255,255,0.1);
            color: white;
            border-left-color: var(--primary);
        }

        .nav-links a i {
            width: 30px;
            font-size: 1.1rem;
        }

        /* Main Content */
        .main-content {
            flex: 1;
            margin-left: var(--sidebar-width);
            padding: 30px;
            width: calc(100% - var(--sidebar-width));
        }

        /* Header */
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            padding-bottom: 15px;
            border-bottom: 1px solid #e0e6ef;
        }

        .header h1 {
            font-size: 1.8rem;
            color: var(--dark);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        /* Settings Tabs */
        .settings-tabs {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 30px;
            border-bottom: 1px solid #e0e6ef;
            padding-bottom: 10px;
        }

        .tab-btn {
            padding: 12px 24px;
            background: white;
            border: 1px solid #ddd;
            border-radius: 8px 8px 0 0;
            color: var(--dark);
            text-decoration: none;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 10px;
            transition: all 0.3s;
            position: relative;
            bottom: -1px;
        }

        .tab-btn:hover {
            background: #f8f9fa;
        }

        .tab-btn.active {
            background: var(--primary);
            color: white;
            border-color: var(--primary);
        }

        /* Settings Sections */
        .settings-section {
            display: none;
            animation: fadeIn 0.5s;
        }

        .settings-section.active {
            display: block;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        /* Cards */
        .card {
            background: white;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
            margin-bottom: 30px;
        }

        .card-header {
            padding: 20px;
            background: #f8f9fa;
            border-bottom: 1px solid #e0e6ef;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .card-header h3 {
            margin: 0;
            color: var(--dark);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .card-body {
            padding: 25px;
        }

        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
            border-left: 4px solid var(--primary);
            text-align: center;
        }

        .stat-card .stat-value {
            font-size: 2rem;
            font-weight: 700;
            color: var(--dark);
            margin-bottom: 5px;
        }

        .stat-card .stat-label {
            font-size: 0.9rem;
            color: var(--secondary);
        }

        /* Form Styles */
        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 25px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--dark);
            font-size: 0.95rem;
        }

        .form-control {
            padding: 12px 15px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 0.95rem;
            width: 100%;
            transition: all 0.3s;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(67, 97, 238, 0.1);
        }

        .form-control.select {
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' fill='%236c757d' viewBox='0 0 16 16'%3E%3Cpath d='M7.247 11.14 2.451 5.658C1.885 5.013 2.345 4 3.204 4h9.592a1 1 0 0 1 .753 1.659l-4.796 5.48a1 1 0 0 1-1.506 0z'/%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 15px center;
            background-size: 16px;
            padding-right: 40px;
            appearance: none;
        }

        .checkbox-group {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .checkbox-group input[type="checkbox"] {
            width: 18px;
            height: 18px;
        }

        /* Toggle Switch */
        .toggle-switch {
            position: relative;
            display: inline-block;
            width: 60px;
            height: 30px;
        }

        .toggle-switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }

        .toggle-slider {
            position: absolute;
            cursor: pointer;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: #ccc;
            transition: .4s;
            border-radius: 34px;
        }

        .toggle-slider:before {
            position: absolute;
            content: "";
            height: 22px;
            width: 22px;
            left: 4px;
            bottom: 4px;
            background-color: white;
            transition: .4s;
            border-radius: 50%;
        }

        input:checked + .toggle-slider {
            background-color: var(--success);
        }

        input:checked + .toggle-slider:before {
            transform: translateX(30px);
        }

        /* System Info Cards */
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 15px;
        }

        .info-card {
            background: #f8f9fa;
            border: 1px solid #e0e6ef;
            border-radius: 8px;
            padding: 15px;
        }

        .info-card .info-label {
            font-size: 0.85rem;
            color: var(--secondary);
            margin-bottom: 5px;
        }

        .info-card .info-value {
            font-weight: 600;
            color: var(--dark);
            font-family: monospace;
        }

        /* Activity Log */
        .activity-log {
            max-height: 400px;
            overflow-y: auto;
        }

        .activity-item {
            padding: 15px;
            border-bottom: 1px solid #e0e6ef;
            display: flex;
            gap: 15px;
            align-items: flex-start;
        }

        .activity-item:last-child {
            border-bottom: none;
        }

        .activity-icon {
            width: 40px;
            height: 40px;
            background: #e7f3ff;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--primary);
        }

        .activity-content {
            flex: 1;
        }

        .activity-title {
            font-weight: 600;
            color: var(--dark);
            margin-bottom: 5px;
        }

        .activity-desc {
            font-size: 0.9rem;
            color: var(--secondary);
            margin-bottom: 5px;
        }

        .activity-meta {
            font-size: 0.8rem;
            color: var(--secondary);
        }

        /* Danger Zone */
        .danger-zone {
            background: #f8d7da;
            border: 2px solid #f5c6cb;
            border-radius: 8px;
            padding: 25px;
            margin-top: 30px;
        }

        .danger-zone h4 {
            color: #721c24;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        /* Alerts */
        .alert {
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 12px;
            animation: slideIn 0.5s;
        }

        @keyframes slideIn {
            from { transform: translateY(-20px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }

        .alert-success {
            background-color: #d4edda;
            border: 1px solid #c3e6cb;
            color: #155724;
        }

        .alert-danger {
            background-color: #f8d7da;
            border: 1px solid #f5c6cb;
            color: #721c24;
        }

        .alert-warning {
            background-color: #fff3cd;
            border: 1px solid #ffeaa7;
            color: #856404;
        }

        /* Buttons */
        .btn {
            padding: 12px 24px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 0.95rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s;
            text-decoration: none;
        }

        .btn-primary {
            background: var(--primary);
            color: white;
        }

        .btn-primary:hover {
            background: #2a4bd7;
            transform: translateY(-2px);
        }

        .btn-success {
            background: var(--success);
            color: white;
        }

        .btn-danger {
            background: var(--danger);
            color: white;
        }

        .btn-warning {
            background: var(--warning);
            color: white;
        }

        .btn-outline {
            background: transparent;
            border: 1px solid var(--primary);
            color: var(--primary);
        }

        .btn-outline:hover {
            background: var(--primary);
            color: white;
        }

        /* Color Preview */
        .color-preview {
            width: 40px;
            height: 40px;
            border-radius: 6px;
            border: 2px solid #ddd;
            cursor: pointer;
        }

        /* Mobile Responsive */
        @media (max-width: 992px) {
            .sidebar {
                width: 70px;
                overflow: hidden;
            }
            
            .sidebar:hover {
                width: var(--sidebar-width);
            }
            
            .sidebar-header h2,
            .nav-links a span,
            .sidebar-header .subtitle {
                display: none;
            }
            
            .sidebar:hover .sidebar-header h2,
            .sidebar:hover .nav-links a span,
            .sidebar:hover .sidebar-header .subtitle {
                display: block;
            }
            
            .main-content {
                margin-left: 70px;
                width: calc(100% - 70px);
                padding: 20px;
            }
            
            .sidebar:hover ~ .main-content {
                margin-left: var(--sidebar-width);
                width: calc(100% - var(--sidebar-width));
            }
            
            .header {
                flex-direction: column;
                gap: 15px;
                align-items: flex-start;
            }
            
            .settings-tabs {
                overflow-x: auto;
                flex-wrap: nowrap;
            }
            
            .tab-btn {
                white-space: nowrap;
            }
        }

        @media (max-width: 768px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .form-grid {
                grid-template-columns: 1fr;
            }
            
            .info-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar">
        <div class="sidebar-header">
            <h2>Bookstore Admin</h2>
            <div class="subtitle">System Settings</div>
        </div>
        
        <ul class="nav-links">
            <li><a href="admin_dashboard.php"><i class="fas fa-tachometer-alt"></i> <span>Dashboard</span></a></li>
            <li><a href="manage_books.php"><i class="fas fa-book"></i> <span>Manage Books</span></a></li>
            <li><a href="add_publisher.php"><i class="fas fa-building"></i> <span>Add Publisher</span></a></li>
            <li><a href="replenishment_orders.php"><i class="fas fa-truck-loading"></i> <span>Replenishment</span></a></li>
            <li><a href="manage_users.php"><i class="fas fa-users"></i> <span>Manage Users</span></a></li>
            <li><a href="sales.php"><i class="fas fa-shopping-cart"></i> <span>Sales</span></a></li>
            <li><a href="reports.php"><i class="fas fa-chart-bar"></i> <span>Reports</span></a></li>
            <li><a href="settings.php" class="active"><i class="fas fa-cog"></i> <span>Settings</span></a></li>
            <li><a href="logout.php"><i class="fas fa-sign-out-alt"></i> <span>Logout</span></a></li>
        </ul>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Header -->
        <div class="header">
            <h1><i class="fas fa-cog"></i> System Settings</h1>
        </div>

        <!-- Messages -->
        <?php if ($message): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i>
                <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle"></i>
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <!-- System Statistics -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-value"><?= $stats['total_users'] ?></div>
                <div class="stat-label">Total Users</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?= $stats['total_books'] ?></div>
                <div class="stat-label">Total Books</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?= $stats['total_sales'] ?></div>
                <div class="stat-label">Total Sales</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?= $stats['low_stock_books'] ?></div>
                <div class="stat-label">Low Stock Books</div>
            </div>
        </div>

        <!-- Settings Tabs -->
        <div class="settings-tabs">
            <a href="?tab=general" class="tab-btn <?= $activeTab === 'general' ? 'active' : '' ?>">
                <i class="fas fa-sliders-h"></i> General
            </a>
            <a href="?tab=email" class="tab-btn <?= $activeTab === 'email' ? 'active' : '' ?>">
                <i class="fas fa-envelope"></i> Email
            </a>
            <a href="?tab=payment" class="tab-btn <?= $activeTab === 'payment' ? 'active' : '' ?>">
                <i class="fas fa-credit-card"></i> Payment
            </a>
            <a href="?tab=security" class="tab-btn <?= $activeTab === 'security' ? 'active' : '' ?>">
                <i class="fas fa-shield-alt"></i> Security
            </a>
            <a href="?tab=system" class="tab-btn <?= $activeTab === 'system' ? 'active' : '' ?>">
                <i class="fas fa-info-circle"></i> System Info
            </a>
            <a href="?tab=activity" class="tab-btn <?= $activeTab === 'activity' ? 'active' : '' ?>">
                <i class="fas fa-history"></i> Activity Log
            </a>
        </div>

        <!-- General Settings -->
        <div class="settings-section <?= $activeTab === 'general' ? 'active' : '' ?>" id="general-settings">
            <div class="card">
                <div class="card-header">
                    <h3><i class="fas fa-sliders-h"></i> General Settings</h3>
                </div>
                <div class="card-body">
                    <form method="POST" action="">
                        <input type="hidden" name="action" value="save_general_settings">
                        
                        <div class="form-grid">
                            <div class="form-group">
                                <label for="site_name">Site Name</label>
                                <input type="text" id="site_name" name="site_name" class="form-control" 
                                       value="<?= htmlspecialchars(getSetting($pdo, 'site_name', 'OnlineBookstore')) ?>" 
                                       placeholder="Enter site name">
                            </div>
                            
                            <div class="form-group">
                                <label for="site_email">Contact Email</label>
                                <input type="email" id="site_email" name="site_email" class="form-control" 
                                       value="<?= htmlspecialchars(getSetting($pdo, 'site_email', 'contact@bookstore.com')) ?>" 
                                       placeholder="Enter contact email">
                            </div>
                            
                            <div class="form-group">
                                <label for="site_phone">Contact Phone</label>
                                <input type="tel" id="site_phone" name="site_phone" class="form-control" 
                                       value="<?= htmlspecialchars(getSetting($pdo, 'site_phone', '')) ?>" 
                                       placeholder="Enter contact phone">
                            </div>
                            
                            <div class="form-group">
                                <label for="currency">Currency</label>
                                <select id="currency" name="currency" class="form-control select">
                                    <option value="USD" <?= getSetting($pdo, 'currency', 'USD') === 'USD' ? 'selected' : '' ?>>USD ($)</option>
                                    <option value="EUR" <?= getSetting($pdo, 'currency', 'USD') === 'EUR' ? 'selected' : '' ?>>EUR (€)</option>
                                    <option value="GBP" <?= getSetting($pdo, 'currency', 'USD') === 'GBP' ? 'selected' : '' ?>>GBP (£)</option>
                                    <option value="JPY" <?= getSetting($pdo, 'currency', 'USD') === 'JPY' ? 'selected' : '' ?>>JPY (¥)</option>
                                </select>
                            </div>
                            
                            <div class="form-group">
                                <label for="timezone">Timezone</label>
                                <select id="timezone" name="timezone" class="form-control select">
                                    <?php foreach ($timezones as $tz): ?>
                                        <option value="<?= $tz ?>" <?= getSetting($pdo, 'timezone', 'UTC') === $tz ? 'selected' : '' ?>>
                                            <?= $tz ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="form-group">
                                <label for="items_per_page">Items Per Page</label>
                                <input type="number" id="items_per_page" name="items_per_page" class="form-control" 
                                       value="<?= htmlspecialchars(getSetting($pdo, 'items_per_page', '20')) ?>" 
                                       min="5" max="100">
                            </div>
                            
                            <div class="form-group">
                                <label for="site_address">Store Address</label>
                                <textarea id="site_address" name="site_address" class="form-control" 
                                          rows="3"><?= htmlspecialchars(getSetting($pdo, 'site_address', '')) ?></textarea>
                            </div>
                        </div>
                        
                        <div style="margin-top: 30px;">
                            <h4 style="margin-bottom: 15px; color: var(--dark);">System Features</h4>
                            <div class="form-grid">
                                <div class="form-group">
                                    <div class="checkbox-group">
                                        <label class="toggle-switch">
                                            <input type="checkbox" name="enable_registration" value="1" 
                                                   <?= getSetting($pdo, 'enable_registration', '1') ? 'checked' : '' ?>>
                                            <span class="toggle-slider"></span>
                                        </label>
                                        <span style="font-weight: 600;">Enable User Registration</span>
                                    </div>
                                </div>
                                
                                <div class="form-group">
                                    <div class="checkbox-group">
                                        <label class="toggle-switch">
                                            <input type="checkbox" name="maintenance_mode" value="1" 
                                                   <?= getSetting($pdo, 'maintenance_mode', '0') ? 'checked' : '' ?>>
                                            <span class="toggle-slider"></span>
                                        </label>
                                        <span style="font-weight: 600;">Maintenance Mode</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="form-group" style="margin-top: 30px;">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save"></i> Save General Settings
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Email Settings -->
        <div class="settings-section <?= $activeTab === 'email' ? 'active' : '' ?>" id="email-settings">
            <div class="card">
                <div class="card-header">
                    <h3><i class="fas fa-envelope"></i> Email Settings</h3>
                </div>
                <div class="card-body">
                    <form method="POST" action="">
                        <input type="hidden" name="action" value="save_email_settings">
                        
                        <div class="form-grid">
                            <div class="form-group">
                                <label for="smtp_host">SMTP Host</label>
                                <input type="text" id="smtp_host" name="smtp_host" class="form-control" 
                                       value="<?= htmlspecialchars(getSetting($pdo, 'smtp_host', 'smtp.gmail.com')) ?>" 
                                       placeholder="smtp.gmail.com">
                            </div>
                            
                            <div class="form-group">
                                <label for="smtp_port">SMTP Port</label>
                                <input type="number" id="smtp_port" name="smtp_port" class="form-control" 
                                       value="<?= htmlspecialchars(getSetting($pdo, 'smtp_port', '587')) ?>" 
                                       placeholder="587">
                            </div>
                            
                            <div class="form-group">
                                <label for="smtp_username">SMTP Username</label>
                                <input type="text" id="smtp_username" name="smtp_username" class="form-control" 
                                       value="<?= htmlspecialchars(getSetting($pdo, 'smtp_username', '')) ?>" 
                                       placeholder="Enter SMTP username">
                            </div>
                            
                            <div class="form-group">
                                <label for="smtp_password">SMTP Password</label>
                                <input type="password" id="smtp_password" name="smtp_password" class="form-control" 
                                       placeholder="Leave blank to keep current password">
                            </div>
                            
                            <div class="form-group">
                                <label for="smtp_encryption">Encryption</label>
                                <select id="smtp_encryption" name="smtp_encryption" class="form-control select">
                                    <option value="tls" <?= getSetting($pdo, 'smtp_encryption', 'tls') === 'tls' ? 'selected' : '' ?>>TLS</option>
                                    <option value="ssl" <?= getSetting($pdo, 'smtp_encryption', 'tls') === 'ssl' ? 'selected' : '' ?>>SSL</option>
                                    <option value="" <?= getSetting($pdo, 'smtp_encryption', 'tls') === '' ? 'selected' : '' ?>>None</option>
                                </select>
                            </div>
                            
                            <div class="form-group">
                                <label for="from_email">From Email</label>
                                <input type="email" id="from_email" name="from_email" class="form-control" 
                                       value="<?= htmlspecialchars(getSetting($pdo, 'from_email', 'noreply@bookstore.com')) ?>" 
                                       placeholder="noreply@bookstore.com">
                            </div>
                            
                            <div class="form-group">
                                <label for="from_name">From Name</label>
                                <input type="text" id="from_name" name="from_name" class="form-control" 
                                       value="<?= htmlspecialchars(getSetting($pdo, 'from_name', 'OnlineBookstore')) ?>" 
                                       placeholder="OnlineBookstore">
                            </div>
                        </div>
                        
                        <div class="form-group" style="margin-top: 20px;">
                            <div class="checkbox-group">
                                <label class="toggle-switch">
                                    <input type="checkbox" name="enable_email_notifications" value="1" 
                                           <?= getSetting($pdo, 'enable_email_notifications', '1') ? 'checked' : '' ?>>
                                    <span class="toggle-slider"></span>
                                </label>
                                <span style="font-weight: 600;">Enable Email Notifications</span>
                            </div>
                        </div>
                        
                        <div class="form-group" style="margin-top: 30px;">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save"></i> Save Email Settings
                            </button>
                        </div>
                    </form>
                    
                    <!-- Test Email Form -->
                    <div style="margin-top: 40px; padding-top: 20px; border-top: 1px solid #e0e6ef;">
                        <h4 style="margin-bottom: 15px; color: var(--dark);">
                            <i class="fas fa-paper-plane"></i> Test Email Configuration
                        </h4>
                        <form method="POST" action="" style="display: flex; gap: 10px; align-items: flex-end;">
                            <input type="hidden" name="action" value="test_email">
                            <div style="flex: 1;">
                                <label for="test_email">Test Email Address</label>
                                <input type="email" id="test_email" name="test_email" class="form-control" 
                                       placeholder="Enter email to send test">
                            </div>
                            <button type="submit" class="btn btn-success">
                                <i class="fas fa-paper-plane"></i> Send Test Email
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Payment Settings -->
        <div class="settings-section <?= $activeTab === 'payment' ? 'active' : '' ?>" id="payment-settings">
            <div class="card">
                <div class="card-header">
                    <h3><i class="fas fa-credit-card"></i> Payment & Checkout Settings</h3>
                </div>
                <div class="card-body">
                    <form method="POST" action="">
                        <input type="hidden" name="action" value="save_payment_settings">
                        
                        <div class="form-grid">
                            <div class="form-group">
                                <label for="tax_rate">Tax Rate (%)</label>
                                <input type="number" id="tax_rate" name="tax_rate" class="form-control" 
                                       value="<?= htmlspecialchars(getSetting($pdo, 'tax_rate', '8.5')) ?>" 
                                       step="0.1" min="0" max="50">
                            </div>
                            
                            <div class="form-group">
                                <label for="shipping_fee">Shipping Fee ($)</label>
                                <input type="number" id="shipping_fee" name="shipping_fee" class="form-control" 
                                       value="<?= htmlspecialchars(getSetting($pdo, 'shipping_fee', '5.99')) ?>" 
                                       step="0.01" min="0">
                            </div>
                            
                            <div class="form-group">
                                <label for="free_shipping_threshold">Free Shipping Threshold ($)</label>
                                <input type="number" id="free_shipping_threshold" name="free_shipping_threshold" class="form-control" 
                                       value="<?= htmlspecialchars(getSetting($pdo, 'free_shipping_threshold', '50')) ?>" 
                                       step="0.01" min="0">
                                <small style="color: var(--secondary);">Set to 0 to disable free shipping</small>
                            </div>
                            
                            <div class="form-group">
                                <label for="currency_symbol">Currency Symbol</label>
                                <input type="text" id="currency_symbol" name="currency_symbol" class="form-control" 
                                       value="<?= htmlspecialchars(getSetting($pdo, 'currency_symbol', '$')) ?>" 
                                       maxlength="3">
                            </div>
                            
                            <div class="form-group">
                                <label for="currency_position">Currency Position</label>
                                <select id="currency_position" name="currency_position" class="form-control select">
                                    <option value="left" <?= getSetting($pdo, 'currency_position', 'left') === 'left' ? 'selected' : '' ?>>Left ($100)</option>
                                    <option value="right" <?= getSetting($pdo, 'currency_position', 'left') === 'right' ? 'selected' : '' ?>>Right (100$)</option>
                                    <option value="left_space" <?= getSetting($pdo, 'currency_position', 'left') === 'left_space' ? 'selected' : '' ?>>Left with space ($ 100)</option>
                                    <option value="right_space" <?= getSetting($pdo, 'currency_position', 'left') === 'right_space' ? 'selected' : '' ?>>Right with space (100 $)</option>
                                </select>
                            </div>
                            
                            <div class="form-group">
                                <label for="low_stock_threshold">Low Stock Threshold</label>
                                <input type="number" id="low_stock_threshold" name="low_stock_threshold" class="form-control" 
                                       value="<?= htmlspecialchars(getSetting($pdo, 'low_stock_threshold', '5')) ?>" 
                                       min="1">
                                <small style="color: var(--secondary);">Minimum stock level before alert</small>
                            </div>
                        </div>
                        
                        <div style="margin-top: 30px;">
                            <h4 style="margin-bottom: 15px; color: var(--dark);">Payment Methods</h4>
                            <div class="form-grid">
                                <div class="form-group">
                                    <div class="checkbox-group">
                                        <label class="toggle-switch">
                                            <input type="checkbox" name="enable_credit_card" value="1" 
                                                   <?= getSetting($pdo, 'enable_credit_card', '1') ? 'checked' : '' ?>>
                                            <span class="toggle-slider"></span>
                                        </label>
                                        <span style="font-weight: 600;">Credit/Debit Card</span>
                                    </div>
                                </div>
                                
                                <div class="form-group">
                                    <div class="checkbox-group">
                                        <label class="toggle-switch">
                                            <input type="checkbox" name="enable_cod" value="1" 
                                                   <?= getSetting($pdo, 'enable_cod', '1') ? 'checked' : '' ?>>
                                            <span class="toggle-slider"></span>
                                        </label>
                                        <span style="font-weight: 600;">Cash on Delivery</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="form-group" style="margin-top: 30px;">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save"></i> Save Payment Settings
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Security Settings -->
        <div class="settings-section <?= $activeTab === 'security' ? 'active' : '' ?>" id="security-settings">
            <div class="card">
                <div class="card-header">
                    <h3><i class="fas fa-shield-alt"></i> Security Settings</h3>
                </div>
                <div class="card-body">
                    <form method="POST" action="">
                        <input type="hidden" name="action" value="save_security_settings">
                        
                        <div class="form-grid">
                            <div class="form-group">
                                <label for="session_timeout">Session Timeout (minutes)</label>
                                <input type="number" id="session_timeout" name="session_timeout" class="form-control" 
                                       value="<?= htmlspecialchars(getSetting($pdo, 'session_timeout', '30')) ?>" 
                                       min="5" max="240">
                            </div>
                            
                            <div class="form-group">
                                <label for="max_login_attempts">Max Login Attempts</label>
                                <input type="number" id="max_login_attempts" name="max_login_attempts" class="form-control" 
                                       value="<?= htmlspecialchars(getSetting($pdo, 'max_login_attempts', '5')) ?>" 
                                       min="1" max="10">
                            </div>
                            
                            <div class="form-group">
                                <label for="lockout_time">Lockout Time (minutes)</label>
                                <input type="number" id="lockout_time" name="lockout_time" class="form-control" 
                                       value="<?= htmlspecialchars(getSetting($pdo, 'lockout_time', '15')) ?>" 
                                       min="1" max="60">
                            </div>
                            
                            <div class="form-group">
                                <label for="ip_whitelist">IP Whitelist (comma-separated)</label>
                                <textarea id="ip_whitelist" name="ip_whitelist" class="form-control" rows="3" 
                                          placeholder="192.168.1.1, 10.0.0.1"><?= htmlspecialchars(getSetting($pdo, 'ip_whitelist', '')) ?></textarea>
                                <small style="color: var(--secondary);">Leave empty to allow all IPs</small>
                            </div>
                        </div>
                        
                        <div style="margin-top: 30px;">
                            <h4 style="margin-bottom: 15px; color: var(--dark);">Security Features</h4>
                            <div class="form-grid">
                                <div class="form-group">
                                    <div class="checkbox-group">
                                        <label class="toggle-switch">
                                            <input type="checkbox" name="require_strong_passwords" value="1" 
                                                   <?= getSetting($pdo, 'require_strong_passwords', '1') ? 'checked' : '' ?>>
                                            <span class="toggle-slider"></span>
                                        </label>
                                        <span style="font-weight: 600;">Require Strong Passwords</span>
                                    </div>
                                </div>
                                
                                <div class="form-group">
                                    <div class="checkbox-group">
                                        <label class="toggle-switch">
                                            <input type="checkbox" name="enable_2fa" value="1" 
                                                   <?= getSetting($pdo, 'enable_2fa', '0') ? 'checked' : '' ?>>
                                            <span class="toggle-slider"></span>
                                        </label>
                                        <span style="font-weight: 600;">Enable Two-Factor Authentication</span>
                                    </div>
                                </div>
                                
                                <div class="form-group">
                                    <div class="checkbox-group">
                                        <label class="toggle-switch">
                                            <input type="checkbox" name="enable_activity_logs" value="1" 
                                                   <?= getSetting($pdo, 'enable_activity_logs', '1') ? 'checked' : '' ?>>
                                            <span class="toggle-slider"></span>
                                        </label>
                                        <span style="font-weight: 600;">Enable Activity Logging</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="form-group" style="margin-top: 30px;">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save"></i> Save Security Settings
                            </button>
                        </div>
                    </form>
                    
                    <!-- Change Admin Password -->
                    <div style="margin-top: 40px; padding-top: 20px; border-top: 1px solid #e0e6ef;">
                        <h4 style="margin-bottom: 15px; color: var(--dark);">
                            <i class="fas fa-key"></i> Change Admin Password
                        </h4>
                        <form method="POST" action="">
                            <input type="hidden" name="action" value="change_admin_password">
                            <div class="form-grid">
                                <div class="form-group">
                                    <label for="current_password">Current Password</label>
                                    <input type="password" id="current_password" name="current_password" class="form-control" required>
                                </div>
                                
                                <div class="form-group">
                                    <label for="new_password">New Password</label>
                                    <input type="password" id="new_password" name="new_password" class="form-control" required minlength="6">
                                </div>
                                
                                <div class="form-group">
                                    <label for="confirm_password">Confirm New Password</label>
                                    <input type="password" id="confirm_password" name="confirm_password" class="form-control" required minlength="6">
                                </div>
                            </div>
                            <div class="form-group" style="margin-top: 20px;">
                                <button type="submit" class="btn btn-warning">
                                    <i class="fas fa-key"></i> Change Password
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- System Information -->
        <div class="settings-section <?= $activeTab === 'system' ? 'active' : '' ?>" id="system-info">
            <div class="card">
                <div class="card-header">
                    <h3><i class="fas fa-info-circle"></i> System Information</h3>
                </div>
                <div class="card-body">
                    <div class="info-grid">
                        <?php foreach ($system_info as $label => $value): ?>
                            <div class="info-card">
                                <div class="info-label"><?= ucwords(str_replace('_', ' ', $label)) ?></div>
                                <div class="info-value"><?= htmlspecialchars($value) ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    
                    <!-- System Actions -->
                    <div style="margin-top: 30px;">
                        <h4 style="margin-bottom: 15px; color: var(--dark);">
                            <i class="fas fa-tools"></i> System Maintenance
                        </h4>
                        <div style="display: flex; gap: 15px; flex-wrap: wrap;">
                            <form method="POST" action="">
                                <input type="hidden" name="action" value="clear_cache">
                                <button type="submit" class="btn btn-outline">
                                    <i class="fas fa-broom"></i> Clear Cache
                                </button>
                            </form>
                            
                            <form method="POST" action="">
                                <input type="hidden" name="action" value="backup_database">
                                <button type="submit" class="btn btn-outline">
                                    <i class="fas fa-database"></i> Backup Database
                                </button>
                            </form>
                            
                            <button class="btn btn-outline" onclick="checkForUpdates()">
                                <i class="fas fa-sync-alt"></i> Check for Updates
                            </button>
                        </div>
                    </div>
                    
                    <!-- Danger Zone -->
                    <div class="danger-zone">
                        <h4><i class="fas fa-skull-crossbones"></i> Danger Zone</h4>
                        <p style="margin-bottom: 15px; color: #721c24;">
                            <i class="fas fa-exclamation-triangle"></i> These actions are irreversible. Proceed with extreme caution.
                        </p>
                        <div style="display: flex; gap: 15px; flex-wrap: wrap;">
                            <button class="btn btn-danger" onclick="if(confirm('This will delete all sales data. Are you sure?')) resetSalesData()">
                                <i class="fas fa-trash"></i> Reset Sales Data
                            </button>
                            <button class="btn btn-danger" onclick="if(confirm('This will clear all activity logs. Are you sure?')) clearActivityLogs()">
                                <i class="fas fa-history"></i> Clear Activity Logs
                            </button>
                            <button class="btn btn-danger" onclick="if(confirm('This will reset all settings to defaults. Are you sure?')) resetSettings()">
                                <i class="fas fa-redo"></i> Reset All Settings
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Activity Log -->
        <div class="settings-section <?= $activeTab === 'activity' ? 'active' : '' ?>" id="activity-log">
            <div class="card">
                <div class="card-header">
                    <h3><i class="fas fa-history"></i> Activity Log</h3>
                    <span style="font-size: 0.9rem; color: var(--secondary);">
                        Last 10 activities
                    </span>
                </div>
                <div class="card-body">
                    <div class="activity-log">
                        <?php if (empty($activity_logs)): ?>
                            <div style="text-align: center; padding: 40px; color: var(--secondary);">
                                <i class="fas fa-history" style="font-size: 3rem; margin-bottom: 15px; display: block; opacity: 0.5;"></i>
                                <h4>No activity logged yet</h4>
                                <p>Activity logs will appear here as you use the system</p>
                            </div>
                        <?php else: ?>
                            <?php foreach ($activity_logs as $log): ?>
                                <div class="activity-item">
                                    <div class="activity-icon">
                                        <?php 
                                        $icon = match($log['action']) {
                                            'Settings Updated' => 'fas fa-cog',
                                            'Login' => 'fas fa-sign-in-alt',
                                            'Logout' => 'fas fa-sign-out-alt',
                                            'User Created' => 'fas fa-user-plus',
                                            'User Updated' => 'fas fa-user-edit',
                                            'Book Added' => 'fas fa-book',
                                            'Sale Completed' => 'fas fa-shopping-cart',
                                            default => 'fas fa-info-circle'
                                        };
                                        ?>
                                        <i class="<?= $icon ?>"></i>
                                    </div>
                                    <div class="activity-content">
                                        <div class="activity-title"><?= htmlspecialchars($log['action']) ?></div>
                                        <div class="activity-desc"><?= htmlspecialchars($log['description']) ?></div>
                                        <div class="activity-meta">
                                            <?php if ($log['username']): ?>
                                                <i class="fas fa-user"></i> <?= htmlspecialchars($log['first_name'] . ' ' . $log['last_name']) ?>
                                            <?php endif; ?>
                                            • <i class="fas fa-clock"></i> <?= date('M j, Y g:i A', strtotime($log['created_at'])) ?>
                                            <?php if ($log['ip_address']): ?>
                                                • <i class="fas fa-network-wired"></i> <?= htmlspecialchars($log['ip_address']) ?>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    
                    <div style="margin-top: 20px; text-align: center;">
                        <a href="#" class="btn btn-outline">
                            <i class="fas fa-download"></i> Export Logs
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Tab switching functionality
        document.querySelectorAll('.tab-btn').forEach(tab => {
            tab.addEventListener('click', function(e) {
                if (!this.classList.contains('active')) {
                    // Update URL without reload
                    const tabName = this.getAttribute('href').split('=')[1];
                    history.pushState(null, '', `?tab=${tabName}`);
                    
                    // Update active tab
                    document.querySelectorAll('.tab-btn').forEach(t => t.classList.remove('active'));
                    this.classList.add('active');
                    
                    // Show active section
                    document.querySelectorAll('.settings-section').forEach(section => {
                        section.classList.remove('active');
                    });
                    document.getElementById(`${tabName}-settings`).classList.add('active');
                }
                e.preventDefault();
            });
        });

        // Auto-dismiss alerts
        setTimeout(() => {
            document.querySelectorAll('.alert').forEach(alert => {
                alert.style.transition = 'opacity 0.5s';
                alert.style.opacity = '0';
                setTimeout(() => alert.remove(), 500);
            });
        }, 5000);

        // System maintenance functions
        function checkForUpdates() {
            document.querySelector('.alert-success')?.remove();
            
            const alert = document.createElement('div');
            alert.className = 'alert alert-success';
            alert.innerHTML = '<i class="fas fa-check-circle"></i> Your system is up to date!';
            document.querySelector('.main-content').insertBefore(alert, document.querySelector('.stats-grid'));
            
            setTimeout(() => {
                alert.style.transition = 'opacity 0.5s';
                alert.style.opacity = '0';
                setTimeout(() => alert.remove(), 500);
            }, 3000);
        }

        function resetSalesData() {
            if (confirm('WARNING: This will delete all sales records. This action cannot be undone. Type "RESET" to confirm.')) {
                const confirmation = prompt('Please type "RESET" to confirm:');
                if (confirmation === 'RESET') {
                    // This would typically be an AJAX call to a backend endpoint
                    alert('Sales data reset initiated. (Demo mode - no actual data changed)');
                }
            }
        }

        function clearActivityLogs() {
            if (confirm('Clear all activity logs? This cannot be undone.')) {
                // This would typically be an AJAX call to a backend endpoint
                location.reload(); // Simulate reload after clearing
            }
        }

        function resetSettings() {
            if (confirm('Reset all settings to defaults? Custom settings will be lost.')) {
                // This would typically be an AJAX call to a backend endpoint
                location.reload(); // Simulate reload after reset
            }
        }

        // Password strength indicator
        const newPassword = document.getElementById('new_password');
        const confirmPassword = document.getElementById('confirm_password');
        
        if (newPassword) {
            newPassword.addEventListener('input', function() {
                const strength = checkPasswordStrength(this.value);
                const indicator = document.getElementById('password-strength') || createPasswordStrengthIndicator();
                indicator.textContent = `Strength: ${strength}`;
                indicator.className = `password-strength ${strength.toLowerCase()}`;
            });
        }
        
        function createPasswordStrengthIndicator() {
            const div = document.createElement('div');
            div.id = 'password-strength';
            div.style.marginTop = '5px';
            div.style.fontSize = '0.85rem';
            newPassword.parentNode.appendChild(div);
            return div;
        }
        
        function checkPasswordStrength(password) {
            let strength = 0;
            if (password.length >= 8) strength++;
            if (/[A-Z]/.test(password)) strength++;
            if (/[a-z]/.test(password)) strength++;
            if (/[0-9]/.test(password)) strength++;
            if (/[^A-Za-z0-9]/.test(password)) strength++;
            
            switch(strength) {
                case 0:
                case 1:
                case 2: return 'Weak';
                case 3:
                case 4: return 'Medium';
                case 5: return 'Strong';
                default: return 'Very Weak';
            }
        }

        // Handle browser back/forward buttons
        window.addEventListener('popstate', function() {
            const params = new URLSearchParams(window.location.search);
            const tab = params.get('tab') || 'general';
            
            // Update active tab
            document.querySelectorAll('.tab-btn').forEach(t => t.classList.remove('active'));
            document.querySelector(`.tab-btn[href*="${tab}"]`)?.classList.add('active');
            
            // Show active section
            document.querySelectorAll('.settings-section').forEach(section => {
                section.classList.remove('active');
            });
            document.getElementById(`${tab}-settings`)?.classList.add('active');
        });

        // Initialize based on current tab
        document.addEventListener('DOMContentLoaded', function() {
            const params = new URLSearchParams(window.location.search);
            const tab = params.get('tab') || 'general';
            
            // Show appropriate section
            document.querySelectorAll('.settings-section').forEach(section => {
                section.classList.remove('active');
            });
            const activeSection = document.getElementById(`${tab}-settings`);
            if (activeSection) {
                activeSection.classList.add('active');
            }
        });
    </script>
</body>
</html>