<?php
// manage_users.php
// User management page for OnlineBookstore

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

// Initialize variables
$action = $_POST['action'] ?? '';
$message = '';
$error = '';
$edit_mode = false;
$edit_user_id = 0;
$user_data = [];

// Handle form actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($action === 'add_user') {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        $first_name = trim($_POST['first_name'] ?? '');
        $last_name = trim($_POST['last_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $role = $_POST['role'] ?? 'customer';

        // Validation
        $errors = [];
        
        if (empty($username) || strlen($username) > 50) {
            $errors[] = 'Username is required and must be 50 characters or less';
        }
        
        if (empty($password) || strlen($password) < 6) {
            $errors[] = 'Password must be at least 6 characters long';
        }
        
        if ($password !== $confirm_password) {
            $errors[] = 'Passwords do not match';
        }
        
        if (empty($first_name) || strlen($first_name) > 50) {
            $errors[] = 'First name is required and must be 50 characters or less';
        }
        
        if (empty($last_name) || strlen($last_name) > 50) {
            $errors[] = 'Last name is required and must be 50 characters or less';
        }
        
        if (empty($email) || strlen($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Valid email is required and must be 100 characters or less';
        }
        
        if (!empty($phone) && strlen($phone) > 20) {
            $errors[] = 'Phone number must be 20 characters or less';
        }
        
        // Check for duplicate username
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM Users WHERE username = ?");
        $stmt->execute([$username]);
        if ($stmt->fetchColumn() > 0) {
            $errors[] = 'Username already exists';
        }
        
        // Check for duplicate email
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM Users WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetchColumn() > 0) {
            $errors[] = 'Email already exists';
        }
        
        if (empty($errors)) {
            try {
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                
                $stmt = $pdo->prepare("
                    INSERT INTO Users (username, password, first_name, last_name, email, phone, address, role)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ");
                
                $stmt->execute([
                    $username,
                    $hashed_password,
                    $first_name,
                    $last_name,
                    $email,
                    empty($phone) ? null : $phone,
                    empty($address) ? null : $address,
                    $role
                ]);
                
                $message = "User '$username' added successfully!";
                
                // Clear form
                $_POST = [];
                
            } catch (Exception $e) {
                $error = "Error adding user: " . $e->getMessage();
            }
        } else {
            $error = implode('<br>', $errors);
        }
        
    } elseif ($action === 'edit_user') {
        $user_id = intval($_POST['user_id'] ?? 0);
        $first_name = trim($_POST['first_name'] ?? '');
        $last_name = trim($_POST['last_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $role = $_POST['role'] ?? 'customer';
        
        if ($user_id > 0) {
            // Check if user exists and is not the current admin (prevent self-demotion)
            $stmt = $pdo->prepare("SELECT user_id, role FROM Users WHERE user_id = ?");
            $stmt->execute([$user_id]);
            $user = $stmt->fetch();
            
            if ($user) {
                // Prevent admin from changing their own role
                if ($user_id == $_SESSION['user_id'] && $role != 'admin') {
                    $error = "You cannot change your own role!";
                } else {
                    $errors = [];
                    
                    if (empty($first_name) || strlen($first_name) > 50) {
                        $errors[] = 'First name is required and must be 50 characters or less';
                    }
                    
                    if (empty($last_name) || strlen($last_name) > 50) {
                        $errors[] = 'Last name is required and must be 50 characters or less';
                    }
                    
                    if (empty($email) || strlen($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                        $errors[] = 'Valid email is required and must be 100 characters or less';
                    }
                    
                    if (!empty($phone) && strlen($phone) > 20) {
                        $errors[] = 'Phone number must be 20 characters or less';
                    }
                    
                    // Check for duplicate email (excluding current user)
                    $stmt = $pdo->prepare("SELECT COUNT(*) FROM Users WHERE email = ? AND user_id != ?");
                    $stmt->execute([$email, $user_id]);
                    if ($stmt->fetchColumn() > 0) {
                        $errors[] = 'Email already exists for another user';
                    }
                    
                    if (empty($errors)) {
                        try {
                            $stmt = $pdo->prepare("
                                UPDATE Users 
                                SET first_name = ?, last_name = ?, email = ?, phone = ?, address = ?, role = ?
                                WHERE user_id = ?
                            ");
                            
                            $stmt->execute([
                                $first_name,
                                $last_name,
                                $email,
                                empty($phone) ? null : $phone,
                                empty($address) ? null : $address,
                                $role,
                                $user_id
                            ]);
                            
                            $message = "User updated successfully!";
                            
                        } catch (Exception $e) {
                            $error = "Error updating user: " . $e->getMessage();
                        }
                    } else {
                        $error = implode('<br>', $errors);
                    }
                }
            } else {
                $error = "User not found!";
            }
        }
        
    } elseif ($action === 'delete_user') {
        $user_id = intval($_POST['user_id'] ?? 0);
        
        if ($user_id > 0) {
            // Prevent self-deletion
            if ($user_id == $_SESSION['user_id']) {
                $error = "You cannot delete your own account!";
            } else {
                try {
                    // Check if user has any sales
                    $stmt = $pdo->prepare("SELECT COUNT(*) FROM Sales WHERE user_id = ?");
                    $stmt->execute([$user_id]);
                    $has_sales = $stmt->fetchColumn() > 0;
                    
                    if ($has_sales) {
                        // Instead of deleting, maybe disable or keep as archive
                        // For now, we'll change username and email to mark as deleted
                        $new_username = 'deleted_' . time() . '_' . $user_id;
                        $new_email = 'deleted_' . time() . '_' . $user_id . '@deleted.com';
                        
                        $stmt = $pdo->prepare("
                            UPDATE Users 
                            SET username = ?, email = ?, first_name = 'Deleted', last_name = 'User', 
                                phone = NULL, address = NULL, role = 'customer'
                            WHERE user_id = ?
                        ");
                        $stmt->execute([$new_username, $new_email, $user_id]);
                        
                        $message = "User account has been deactivated (marked as deleted).";
                    } else {
                        // Delete user (cascade will handle related cart and cart_items)
                        $stmt = $pdo->prepare("DELETE FROM Users WHERE user_id = ?");
                        $stmt->execute([$user_id]);
                        
                        $message = "User deleted successfully!";
                    }
                    
                } catch (Exception $e) {
                    $error = "Error deleting user: " . $e->getMessage();
                }
            }
        }
        
    } elseif ($action === 'reset_password') {
        $user_id = intval($_POST['user_id'] ?? 0);
        $new_password = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        
        if ($user_id > 0) {
            if (empty($new_password) || strlen($new_password) < 6) {
                $error = 'New password must be at least 6 characters long';
            } elseif ($new_password !== $confirm_password) {
                $error = 'Passwords do not match';
            } else {
                try {
                    $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                    
                    $stmt = $pdo->prepare("UPDATE Users SET password = ? WHERE user_id = ?");
                    $stmt->execute([$hashed_password, $user_id]);
                    
                    $message = "Password reset successfully!";
                    
                } catch (Exception $e) {
                    $error = "Error resetting password: " . $e->getMessage();
                }
            }
        }
    }
}

// Handle edit mode
if (isset($_GET['edit'])) {
    $edit_user_id = intval($_GET['edit']);
    $stmt = $pdo->prepare("SELECT * FROM Users WHERE user_id = ?");
    $stmt->execute([$edit_user_id]);
    $user_data = $stmt->fetch();
    
    if ($user_data) {
        $edit_mode = true;
    } else {
        $error = "User not found!";
    }
}

// Get filter parameters
$role_filter = $_GET['role'] ?? '';
$search_query = $_GET['search'] ?? '';
$currentPage = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$itemsPerPage = 15;

// Build WHERE clause for filtering
$whereClauses = [];
$params = [];

if ($role_filter && in_array($role_filter, ['admin', 'customer'])) {
    $whereClauses[] = "role = :role";
    $params[':role'] = $role_filter;
}

if (!empty($search_query)) {
    $whereClauses[] = "(username LIKE :search OR email LIKE :search OR first_name LIKE :search OR last_name LIKE :search)";
    $params[':search'] = "%$search_query%";
}

$whereSQL = !empty($whereClauses) ? 'WHERE ' . implode(' AND ', $whereClauses) : '';

// Get total count for pagination
$countSql = "SELECT COUNT(*) as total FROM Users $whereSQL";
$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);
$totalItems = $countStmt->fetch()['total'];
$totalPages = ceil($totalItems / $itemsPerPage);

// Calculate offset
$offset = ($currentPage - 1) * $itemsPerPage;

// Get users data with pagination
$sql = "
    SELECT 
        user_id,
        username,
        first_name,
        last_name,
        email,
        phone,
        address,
        role,
        registration_date,
        (SELECT COUNT(*) FROM Sales WHERE user_id = Users.user_id) as total_orders,
        (SELECT COALESCE(SUM(total_amount), 0) FROM Sales WHERE user_id = Users.user_id AND status = 'completed') as total_spent
    FROM Users
    $whereSQL
    ORDER BY registration_date DESC
    LIMIT :offset, :limit
";

$stmt = $pdo->prepare($sql);

// Bind parameters
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->bindValue(':limit', $itemsPerPage, PDO::PARAM_INT);
$stmt->execute();
$users = $stmt->fetchAll();

// Get user statistics
$statsSql = "
    SELECT 
        COUNT(*) as total_users,
        COUNT(CASE WHEN role = 'admin' THEN 1 END) as total_admins,
        COUNT(CASE WHEN role = 'customer' THEN 1 END) as total_customers,
        COUNT(CASE WHEN registration_date >= CURDATE() - INTERVAL 7 DAY THEN 1 END) as new_this_week,
        COUNT(CASE WHEN registration_date >= CURDATE() - INTERVAL 30 DAY THEN 1 END) as new_this_month
    FROM Users
";

$statsStmt = $pdo->prepare($statsSql);
$statsStmt->execute();
$stats = $statsStmt->fetch();

// Helper functions
function formatDate($date) {
    if (!$date) return '-';
    return date('M j, Y', strtotime($date));
}

function money($v) {
    return number_format((float)$v, 2);
}

function getRoleBadge($role) {
    if ($role === 'admin') {
        return '<span class="role-badge role-admin">Admin</span>';
    } else {
        return '<span class="role-badge role-customer">Customer</span>';
    }
}

function isCurrentUser($user_id) {
    return $user_id == $_SESSION['user_id'];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Users | OnlineBookstore Admin</title>
    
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

        .header-actions {
            display: flex;
            gap: 15px;
            align-items: center;
        }

        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 0.9rem;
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
        }

        .stat-card .stat-title {
            font-size: 0.9rem;
            color: var(--secondary);
            margin-bottom: 10px;
            font-weight: 500;
        }

        .stat-card .stat-value {
            font-size: 1.8rem;
            font-weight: 700;
            color: var(--dark);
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

        /* User Form */
        .user-form-container {
            background: #f8f9fa;
            padding: 25px;
            border-radius: 8px;
            margin-bottom: 25px;
            border: 1px solid #e0e6ef;
        }

        .user-form-container h3 {
            margin-bottom: 20px;
            color: var(--dark);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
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

        .form-group .required {
            color: var(--danger);
        }

        .form-control {
            padding: 10px 15px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 0.9rem;
            width: 100%;
            transition: all 0.3s;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(67, 97, 238, 0.1);
        }

        .form-control.textarea {
            min-height: 100px;
            resize: vertical;
        }

        .form-actions {
            display: flex;
            gap: 15px;
            margin-top: 20px;
            padding-top: 20px;
            border-top: 1px solid #e0e6ef;
        }

        /* Alerts */
        .alert {
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 12px;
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

        /* Filters */
        .filters {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 25px;
        }

        .filter-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 15px;
        }

        /* Tables */
        .table-container {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        thead {
            background: #f8f9fa;
        }

        th {
            padding: 15px;
            text-align: left;
            font-weight: 600;
            color: var(--dark);
            border-bottom: 2px solid #e0e6ef;
            white-space: nowrap;
        }

        td {
            padding: 12px 15px;
            border-bottom: 1px solid #e0e6ef;
            vertical-align: top;
        }

        tbody tr:hover {
            background: #f8f9fa;
        }

        /* Role Badges */
        .role-badge {
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 600;
            display: inline-block;
        }

        .role-admin {
            background: #d4edda;
            color: #155724;
        }

        .role-customer {
            background: #cce5ff;
            color: #004085;
        }

        /* User Info */
        .user-info {
            display: flex;
            flex-direction: column;
        }

        .user-name {
            font-weight: 600;
            color: var(--dark);
            margin-bottom: 3px;
        }

        .user-username {
            font-size: 0.85rem;
            color: var(--secondary);
            font-family: monospace;
        }

        .user-email {
            font-size: 0.85rem;
            color: var(--dark);
            word-break: break-all;
        }

        /* Action Buttons */
        .action-buttons {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .action-btn {
            padding: 6px 12px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 0.8rem;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            transition: background 0.3s;
            text-decoration: none;
        }

        .action-btn.edit {
            background: #d1ecf1;
            color: #0c5460;
        }

        .action-btn.edit:hover {
            background: #bee5eb;
        }

        .action-btn.delete {
            background: #f8d7da;
            color: #721c24;
        }

        .action-btn.delete:hover {
            background: #f5c6cb;
        }

        .action-btn.reset {
            background: #fff3cd;
            color: #856404;
        }

        .action-btn.reset:hover {
            background: #ffeaa7;
        }

        /* No Results */
        .no-results {
            text-align: center;
            padding: 50px 20px;
            color: var(--secondary);
        }

        .no-results i {
            font-size: 3rem;
            margin-bottom: 20px;
            opacity: 0.5;
            display: block;
        }

        /* Pagination */
        .pagination {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 10px;
            margin-top: 30px;
        }

        .page-link {
            padding: 8px 15px;
            background: white;
            border: 1px solid #ddd;
            border-radius: 6px;
            color: var(--dark);
            text-decoration: none;
            transition: all 0.3s;
        }

        .page-link:hover {
            background: #f8f9fa;
        }

        .page-link.active {
            background: var(--primary);
            color: white;
            border-color: var(--primary);
        }

        .page-link.disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        /* Modal */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 10000;
            justify-content: center;
            align-items: center;
        }

        .modal-content {
            background: white;
            border-radius: 12px;
            width: 90%;
            max-width: 500px;
            max-height: 90vh;
            overflow-y: auto;
            padding: 30px;
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }

        .modal-header h3 {
            margin: 0;
            color: var(--dark);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .close-modal {
            background: none;
            border: none;
            font-size: 1.5rem;
            cursor: pointer;
            color: var(--secondary);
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
            
            .header-actions {
                width: 100%;
                justify-content: space-between;
            }
            
            .filter-row {
                grid-template-columns: 1fr;
            }
            
            .form-grid {
                grid-template-columns: 1fr;
            }
            
            .action-buttons {
                flex-direction: column;
                min-width: 100px;
            }
        }

        @media (max-width: 768px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .form-actions {
                flex-direction: column;
            }
            
            .btn {
                width: 100%;
                justify-content: center;
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar">
        <div class="sidebar-header">
            <h2>Bookstore Admin</h2>
            <div class="subtitle">User Management</div>
        </div>
        
        <ul class="nav-links">
            <li><a href="admin_dashboard.php"><i class="fas fa-tachometer-alt"></i> <span>Dashboard</span></a></li>
            <li><a href="manage_books.php"><i class="fas fa-book"></i> <span>Manage Books</span></a></li>
            <li><a href="add_publisher.php"><i class="fas fa-building"></i> <span>Add Publisher</span></a></li>
            <li><a href="replenishment_orders.php"><i class="fas fa-truck-loading"></i> <span>Replenishment</span></a></li>
            <li><a href="manage_users.php" class="active"><i class="fas fa-users"></i> <span>Manage Users</span></a></li>
            <li><a href="sales.php"><i class="fas fa-shopping-cart"></i> <span>Sales</span></a></li>
            <li><a href="reports.php"><i class="fas fa-chart-bar"></i> <span>Reports</span></a></li>
            <li><a href="logout.php"><i class="fas fa-sign-out-alt"></i> <span>Logout</span></a></li>
        </ul>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Header -->
        <div class="header">
            <h1><i class="fas fa-users"></i> Manage Users</h1>
            <div class="header-actions">
                <form method="GET" action="" style="display: flex; gap: 10px;">
                    <input type="text" name="search" value="<?= htmlspecialchars($search_query) ?>" 
                           placeholder="Search users..." class="form-control" style="width: 200px;">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-search"></i> Search
                    </button>
                </form>
            </div>
        </div>

        <!-- Messages -->
        <?php if ($message): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i>
                <?= $message ?>
            </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle"></i>
                <?= $error ?>
            </div>
        <?php endif; ?>

        <!-- Statistics -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-title">Total Users</div>
                <div class="stat-value"><?= $stats['total_users'] ?></div>
            </div>
            <div class="stat-card" style="border-left-color: var(--success);">
                <div class="stat-title">Administrators</div>
                <div class="stat-value"><?= $stats['total_admins'] ?></div>
            </div>
            <div class="stat-card" style="border-left-color: var(--info);">
                <div class="stat-title">Customers</div>
                <div class="stat-value"><?= $stats['total_customers'] ?></div>
            </div>
            <div class="stat-card" style="border-left-color: var(--warning);">
                <div class="stat-title">New This Week</div>
                <div class="stat-value"><?= $stats['new_this_week'] ?></div>
            </div>
        </div>

        <!-- User Form (Add/Edit) -->
        <div class="card">
            <div class="card-header">
                <h3><i class="<?= $edit_mode ? 'fas fa-edit' : 'fas fa-user-plus' ?>"></i> 
                    <?= $edit_mode ? 'Edit User' : 'Add New User' ?>
                </h3>
                <?php if ($edit_mode): ?>
                    <a href="manage_users.php" class="btn btn-outline">
                        <i class="fas fa-times"></i> Cancel Edit
                    </a>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <form method="POST" action="" class="user-form-container">
                    <input type="hidden" name="action" value="<?= $edit_mode ? 'edit_user' : 'add_user' ?>">
                    <?php if ($edit_mode): ?>
                        <input type="hidden" name="user_id" value="<?= $user_data['user_id'] ?>">
                    <?php endif; ?>
                    
                    <div class="form-grid">
                        <?php if (!$edit_mode): ?>
                            <div class="form-group">
                                <label for="username">Username <span class="required">*</span></label>
                                <input type="text" id="username" name="username" class="form-control" 
                                       value="<?= htmlspecialchars($_POST['username'] ?? '') ?>" 
                                       placeholder="Enter username" required maxlength="50">
                            </div>
                            
                            <div class="form-group">
                                <label for="password">Password <span class="required">*</span></label>
                                <input type="password" id="password" name="password" class="form-control" 
                                       placeholder="Enter password" required minlength="6">
                            </div>
                            
                            <div class="form-group">
                                <label for="confirm_password">Confirm Password <span class="required">*</span></label>
                                <input type="password" id="confirm_password" name="confirm_password" class="form-control" 
                                       placeholder="Confirm password" required minlength="6">
                            </div>
                        <?php endif; ?>
                        
                        <div class="form-group">
                            <label for="first_name">First Name <span class="required">*</span></label>
                            <input type="text" id="first_name" name="first_name" class="form-control" 
                                   value="<?= htmlspecialchars($edit_mode ? $user_data['first_name'] : ($_POST['first_name'] ?? '')) ?>" 
                                   placeholder="Enter first name" required maxlength="50">
                        </div>
                        
                        <div class="form-group">
                            <label for="last_name">Last Name <span class="required">*</span></label>
                            <input type="text" id="last_name" name="last_name" class="form-control" 
                                   value="<?= htmlspecialchars($edit_mode ? $user_data['last_name'] : ($_POST['last_name'] ?? '')) ?>" 
                                   placeholder="Enter last name" required maxlength="50">
                        </div>
                        
                        <div class="form-group">
                            <label for="email">Email <span class="required">*</span></label>
                            <input type="email" id="email" name="email" class="form-control" 
                                   value="<?= htmlspecialchars($edit_mode ? $user_data['email'] : ($_POST['email'] ?? '')) ?>" 
                                   placeholder="Enter email" required maxlength="100">
                        </div>
                        
                        <div class="form-group">
                            <label for="phone">Phone</label>
                            <input type="tel" id="phone" name="phone" class="form-control" 
                                   value="<?= htmlspecialchars($edit_mode ? $user_data['phone'] : ($_POST['phone'] ?? '')) ?>" 
                                   placeholder="Enter phone number" maxlength="20">
                        </div>
                        
                        <div class="form-group">
                            <label for="address">Address</label>
                            <textarea id="address" name="address" class="form-control textarea" 
                                      placeholder="Enter address" rows="3"><?= htmlspecialchars($edit_mode ? $user_data['address'] : ($_POST['address'] ?? '')) ?></textarea>
                        </div>
                        
                        <div class="form-group">
                            <label for="role">Role <span class="required">*</span></label>
                            <select id="role" name="role" class="form-control" required>
                                <option value="customer" <?= ($edit_mode ? $user_data['role'] : ($_POST['role'] ?? '')) === 'customer' ? 'selected' : '' ?>>Customer</option>
                                <option value="admin" <?= ($edit_mode ? $user_data['role'] : ($_POST['role'] ?? '')) === 'admin' ? 'selected' : '' ?>>Administrator</option>
                            </select>
                            <?php if ($edit_mode && isCurrentUser($user_data['user_id'])): ?>
                                <small style="color: var(--warning); display: block; margin-top: 5px;">
                                    <i class="fas fa-exclamation-triangle"></i> You cannot change your own role.
                                </small>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> <?= $edit_mode ? 'Update User' : 'Add User' ?>
                        </button>
                        <?php if (!$edit_mode): ?>
                            <button type="reset" class="btn btn-outline">
                                <i class="fas fa-redo"></i> Reset Form
                            </button>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>

        <!-- Filters -->
        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-filter"></i> Filter Users</h3>
                <span style="font-size: 0.9rem; color: var(--secondary);">
                    <?= $totalItems ?> user(s) found
                </span>
            </div>
            <div class="card-body">
                <form method="GET" class="filters">
                    <div class="filter-row">
                        <div class="form-group">
                            <label for="role"><i class="fas fa-tag"></i> Role</label>
                            <select name="role" id="role" class="form-control">
                                <option value="">All Roles</option>
                                <option value="admin" <?= $role_filter === 'admin' ? 'selected' : '' ?>>Administrator</option>
                                <option value="customer" <?= $role_filter === 'customer' ? 'selected' : '' ?>>Customer</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <button type="submit" class="btn btn-primary" style="margin-top: 25px;">
                                <i class="fas fa-search"></i> Apply Filters
                            </button>
                            <a href="manage_users.php" class="btn btn-outline" style="margin-top: 25px;">
                                <i class="fas fa-times"></i> Clear Filters
                            </a>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- Users Table -->
        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-list"></i> User List</h3>
                <div style="font-size: 0.9rem; color: var(--secondary);">
                    Showing <?= min(($currentPage - 1) * $itemsPerPage + 1, $totalItems) ?>-<?= min($currentPage * $itemsPerPage, $totalItems) ?> of <?= $totalItems ?> users
                </div>
            </div>
            
            <div class="card-body">
                <?php if (empty($users)): ?>
                    <div class="no-results">
                        <i class="fas fa-users"></i>
                        <h3>No Users Found</h3>
                        <p>No users match your filters.</p>
                        <?php if ($role_filter || $search_query): ?>
                            <a href="manage_users.php" class="btn btn-primary" style="margin-top: 15px;">
                                Clear Filters
                            </a>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="table-container">
                        <table>
                            <thead>
                                <tr>
                                    <th>User Info</th>
                                    <th>Role</th>
                                    <th>Registration Date</th>
                                    <th>Orders</th>
                                    <th>Total Spent</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($users as $user): ?>
                                    <tr>
                                        <td>
                                            <div class="user-info">
                                                <div class="user-name">
                                                    <?= htmlspecialchars($user['first_name'] . ' ' . $user['last_name']) ?>
                                                    <?php if (isCurrentUser($user['user_id'])): ?>
                                                        <small style="color: var(--primary); font-weight: 600;">(You)</small>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="user-username">
                                                    @<?= htmlspecialchars($user['username']) ?>
                                                </div>
                                                <div class="user-email">
                                                    <?= htmlspecialchars($user['email']) ?>
                                                </div>
                                                <?php if ($user['phone']): ?>
                                                    <div style="font-size: 0.85rem; color: var(--secondary);">
                                                        <i class="fas fa-phone"></i> <?= htmlspecialchars($user['phone']) ?>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td>
                                            <?= getRoleBadge($user['role']) ?>
                                        </td>
                                        <td>
                                            <?= formatDate($user['registration_date']) ?>
                                        </td>
                                        <td>
                                            <?= $user['total_orders'] ?>
                                        </td>
                                        <td>
                                            $<?= money($user['total_spent']) ?>
                                        </td>
                                        <td>
                                            <div class="action-buttons">
                                                <a href="?edit=<?= $user['user_id'] ?>" class="action-btn edit">
                                                    <i class="fas fa-edit"></i> Edit
                                                </a>
                                                
                                                <?php if (!isCurrentUser($user['user_id'])): ?>
                                                    <button class="action-btn delete" onclick="confirmDelete(<?= $user['user_id'] ?>, '<?= htmlspecialchars(addslashes($user['first_name'] . ' ' . $user['last_name'])) ?>')">
                                                        <i class="fas fa-trash"></i> Delete
                                                    </button>
                                                <?php endif; ?>
                                                
                                                <button class="action-btn reset" onclick="openResetPasswordModal(<?= $user['user_id'] ?>, '<?= htmlspecialchars(addslashes($user['first_name'] . ' ' . $user['last_name'])) ?>')">
                                                    <i class="fas fa-key"></i> Reset Password
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <!-- Pagination -->
                    <?php if ($totalPages > 1): ?>
                        <div class="pagination">
                            <a href="?page=1<?= $role_filter ? "&role=$role_filter" : '' ?><?= $search_query ? "&search=" . urlencode($search_query) : '' ?>" 
                               class="page-link <?= $currentPage == 1 ? 'disabled' : '' ?>">
                                <i class="fas fa-angle-double-left"></i>
                            </a>
                            <a href="?page=<?= max(1, $currentPage - 1) ?><?= $role_filter ? "&role=$role_filter" : '' ?><?= $search_query ? "&search=" . urlencode($search_query) : '' ?>" 
                               class="page-link <?= $currentPage == 1 ? 'disabled' : '' ?>">
                                <i class="fas fa-angle-left"></i>
                            </a>
                            
                            <?php 
                            $startPage = max(1, $currentPage - 2);
                            $endPage = min($totalPages, $currentPage + 2);
                            
                            for ($i = $startPage; $i <= $endPage; $i++): 
                            ?>
                                <a href="?page=<?= $i ?><?= $role_filter ? "&role=$role_filter" : '' ?><?= $search_query ? "&search=" . urlencode($search_query) : '' ?>" 
                                   class="page-link <?= $i == $currentPage ? 'active' : '' ?>">
                                    <?= $i ?>
                                </a>
                            <?php endfor; ?>
                            
                            <a href="?page=<?= min($totalPages, $currentPage + 1) ?><?= $role_filter ? "&role=$role_filter" : '' ?><?= $search_query ? "&search=" . urlencode($search_query) : '' ?>" 
                               class="page-link <?= $currentPage == $totalPages ? 'disabled' : '' ?>">
                                <i class="fas fa-angle-right"></i>
                            </a>
                            <a href="?page=<?= $totalPages ?><?= $role_filter ? "&role=$role_filter" : '' ?><?= $search_query ? "&search=" . urlencode($search_query) : '' ?>" 
                               class="page-link <?= $currentPage == $totalPages ? 'disabled' : '' ?>">
                                <i class="fas fa-angle-double-right"></i>
                            </a>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Reset Password Modal -->
    <div id="resetPasswordModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-key"></i> Reset Password</h3>
                <button class="close-modal" onclick="closeModal()">&times;</button>
            </div>
            
            <form id="resetPasswordForm" method="POST" action="">
                <input type="hidden" name="action" value="reset_password">
                <input type="hidden" id="reset_user_id" name="user_id" value="">
                
                <div class="form-group">
                    <label for="new_password">New Password <span class="required">*</span></label>
                    <input type="password" id="new_password" name="new_password" class="form-control" 
                           placeholder="Enter new password" required minlength="6">
                </div>
                
                <div class="form-group">
                    <label for="confirm_password">Confirm Password <span class="required">*</span></label>
                    <input type="password" id="confirm_password" name="confirm_password" class="form-control" 
                           placeholder="Confirm new password" required minlength="6">
                </div>
                
                <div class="form-actions" style="margin-top: 20px; border-top: none;">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> Reset Password
                    </button>
                    <button type="button" class="btn btn-outline" onclick="closeModal()">
                        <i class="fas fa-times"></i> Cancel
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Delete Confirmation Form -->
    <form id="deleteForm" method="POST" action="" style="display: none;">
        <input type="hidden" name="action" value="delete_user">
        <input type="hidden" id="delete_user_id" name="user_id" value="">
    </form>

    <script>
        // Confirm user deletion
        function confirmDelete(userId, userName) {
            if (confirm(`Are you sure you want to delete user "${userName}"?`)) {
                document.getElementById('delete_user_id').value = userId;
                document.getElementById('deleteForm').submit();
            }
        }

        // Reset password modal
        function openResetPasswordModal(userId, userName) {
            document.getElementById('reset_user_id').value = userId;
            document.getElementById('resetPasswordModal').style.display = 'flex';
            
            // Update modal title with user name
            document.querySelector('#resetPasswordModal h3').innerHTML = 
                `<i class="fas fa-key"></i> Reset Password for "${userName}"`;
        }

        function closeModal() {
            document.getElementById('resetPasswordModal').style.display = 'none';
            document.getElementById('resetPasswordForm').reset();
        }

        // Close modal when clicking outside
        document.getElementById('resetPasswordModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeModal();
            }
        });

        // Auto-close alerts after 5 seconds
        setTimeout(() => {
            document.querySelectorAll('.alert').forEach(alert => {
                alert.style.transition = 'opacity 0.5s';
                alert.style.opacity = '0';
                setTimeout(() => alert.remove(), 500);
            });
        }, 5000);

        // Password validation for reset form
        document.getElementById('resetPasswordForm').addEventListener('submit', function(e) {
            const newPassword = document.getElementById('new_password').value;
            const confirmPassword = document.getElementById('confirm_password').value;
            
            if (newPassword.length < 6) {
                e.preventDefault();
                alert('Password must be at least 6 characters long.');
                return;
            }
            
            if (newPassword !== confirmPassword) {
                e.preventDefault();
                alert('Passwords do not match.');
                return;
            }
        });

        // Phone number formatting
        document.getElementById('phone')?.addEventListener('input', function(e) {
            this.value = this.value.replace(/[^\d+]/g, '').substring(0, 20);
        });

        // Prevent self-role change
        document.addEventListener('DOMContentLoaded', function() {
            const roleSelect = document.getElementById('role');
            const isCurrentUser = <?= $edit_mode && isCurrentUser($user_data['user_id']) ? 'true' : 'false' ?>;
            
            if (roleSelect && isCurrentUser) {
                roleSelect.disabled = true;
                roleSelect.title = "You cannot change your own role";
            }
        });
    </script>
</body>
</html>