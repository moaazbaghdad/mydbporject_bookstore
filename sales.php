<?php
// sales.php
// Sales management page for OnlineBookstore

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

// Handle status update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_status') {
    $sale_id = intval($_POST['sale_id'] ?? 0);
    $new_status = $_POST['status'] ?? '';
    
    if ($sale_id > 0 && in_array($new_status, ['pending', 'completed'])) {
        try {
            $stmt = $pdo->prepare("UPDATE Sales SET status = ? WHERE sale_id = ?");
            $stmt->execute([$new_status, $sale_id]);
            
            // Log the activity
            $log_stmt = $pdo->prepare("
                INSERT INTO Activity_Logs (user_id, action, description, ip_address, user_agent)
                VALUES (?, 'Status Update', ?, ?, ?)
            ");
            $log_stmt->execute([
                $_SESSION['user_id'],
                "Updated sale #$sale_id status to $new_status",
                $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
                $_SERVER['HTTP_USER_AGENT'] ?? ''
            ]);
            
            $_SESSION['success_message'] = "Order #$sale_id status updated to " . ucfirst($new_status);
        } catch (Exception $e) {
            $_SESSION['error_message'] = "Error updating status: " . $e->getMessage();
        }
    }
    
    // Redirect back to prevent form resubmission
    header('Location: sales.php' . (isset($_GET['status']) ? '?status=' . $_GET['status'] : ''));
    exit;
}

// Display success/error messages
if (isset($_SESSION['success_message'])) {
    $success_message = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}

if (isset($_SESSION['error_message'])) {
    $error_message = $_SESSION['error_message'];
    unset($_SESSION['error_message']);
}

// Initialize variables
$filterStatus = $_GET['status'] ?? 'all';
$filterDateFrom = $_GET['date_from'] ?? '';
$filterDateTo = $_GET['date_to'] ?? '';
$searchQuery = $_GET['search'] ?? '';
$currentPage = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$itemsPerPage = 20;

// Build WHERE clause for filtering
$whereClauses = [];
$params = [];

if ($filterStatus !== 'all') {
    $whereClauses[] = "s.status = :status";
    $params[':status'] = $filterStatus;
}

if (!empty($filterDateFrom)) {
    $whereClauses[] = "DATE(s.sale_date) >= :date_from";
    $params[':date_from'] = $filterDateFrom;
}

if (!empty($filterDateTo)) {
    $whereClauses[] = "DATE(s.sale_date) <= :date_to";
    $params[':date_to'] = $filterDateTo;
}

if (!empty($searchQuery)) {
    $whereClauses[] = "(u.first_name LIKE :search OR u.last_name LIKE :search OR u.email LIKE :search OR s.sale_id LIKE :search)";
    $params[':search'] = "%$searchQuery%";
}

$whereSQL = !empty($whereClauses) ? 'WHERE ' . implode(' AND ', $whereClauses) : '';

// Get total count for pagination
$countSql = "SELECT COUNT(*) as total FROM Sales s LEFT JOIN Users u ON s.user_id = u.user_id $whereSQL";
$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);
$totalItems = $countStmt->fetch()['total'];
$totalPages = ceil($totalItems / $itemsPerPage);

// Calculate offset
$offset = ($currentPage - 1) * $itemsPerPage;

// Get sales data with pagination
$sql = "
    SELECT 
        s.sale_id,
        s.sale_date,
        s.total_amount,
        s.status,
        s.credit_card_last4,
        s.shipping_address,
        s.user_id,
        u.first_name,
        u.last_name,
        u.email,
        (SELECT COUNT(*) FROM Sale_Items si WHERE si.sale_id = s.sale_id) as item_count
    FROM Sales s
    LEFT JOIN Users u ON s.user_id = u.user_id
    $whereSQL
    ORDER BY s.sale_date DESC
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
$sales = $stmt->fetchAll();

// Get sales statistics
$statsSql = "
    SELECT 
        COUNT(*) as total_orders,
        COALESCE(SUM(total_amount), 0) as total_revenue,
        AVG(total_amount) as avg_order_value,
        COUNT(DISTINCT user_id) as unique_customers
    FROM Sales
    WHERE 1=1
";

$statsParams = [];

if ($filterDateFrom || $filterDateTo) {
    if ($filterDateFrom) {
        $statsSql .= " AND DATE(sale_date) >= :date_from";
        $statsParams[':date_from'] = $filterDateFrom;
    }
    if ($filterDateTo) {
        $statsSql .= " AND DATE(sale_date) <= :date_to";
        $statsParams[':date_to'] = $filterDateTo;
    }
}

$statsStmt = $pdo->prepare($statsSql);
foreach ($statsParams as $key => $value) {
    $statsStmt->bindValue($key, $value);
}
$statsStmt->execute();
$stats = $statsStmt->fetch();

// Get status counts for filter badges
$statusCountSql = "
    SELECT 
        status,
        COUNT(*) as count
    FROM Sales
    GROUP BY status
    ORDER BY COUNT(*) DESC
";
$statusCounts = $pdo->query($statusCountSql)->fetchAll();

// Helper functions
function money($v) {
    return number_format((float)$v, 2);
}

function getStatusColor($status) {
    $colors = [
        'pending' => 'warning',
        'completed' => 'success',
        'cancelled' => 'danger'
    ];
    return $colors[strtolower($status)] ?? 'secondary';
}

function getStatusBadge($status) {
    $color = getStatusColor($status);
    return "<span class='status-badge $color'>" . ucfirst($status) . "</span>";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sales Management | OnlineBookstore Admin</title>
    
    <!-- Font Awesome Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Custom CSS -->
    <style>
        :root {
            --primary: #4361ee;
            --secondary: #6c757d;
            --success: #2ecc71;
            --info: #17a2b8;
            --warning: #f39c12;
            --danger: #e74c3c;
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

        .export-btn {
            background: var(--success);
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 6px;
            cursor: pointer;
            font-size: 0.9rem;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
            transition: background 0.3s;
        }

        .export-btn:hover {
            background: #27ae60;
        }

        /* Messages */
        .message {
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .message.success {
            background-color: #d4edda;
            border: 1px solid #c3e6cb;
            color: #155724;
        }

        .message.error {
            background-color: #f8d7da;
            border: 1px solid #f5c6cb;
            color: #721c24;
        }

        /* Stats Cards */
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

        /* Filters Section */
        .filters-container {
            background: white;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 30px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
        }

        .filters-container h3 {
            margin-bottom: 20px;
            color: var(--dark);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .filters-form {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            align-items: end;
        }

        .form-group {
            margin-bottom: 0;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--dark);
            font-size: 0.9rem;
        }

        .form-control {
            width: 100%;
            padding: 10px 15px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 0.9rem;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary);
        }

        .filter-buttons {
            display: flex;
            gap: 10px;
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
        }

        .btn-primary {
            background: var(--primary);
            color: white;
        }

        .btn-primary:hover {
            background: #2a4bd7;
        }

        .btn-secondary {
            background: var(--secondary);
            color: white;
        }

        .btn-secondary:hover {
            background: #5a6268;
        }

        .btn-light {
            background: #e9ecef;
            color: var(--dark);
        }

        .btn-light:hover {
            background: #dde1e6;
        }

        /* Status Filter Tabs */
        .status-tabs {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 20px;
        }

        .status-tab {
            padding: 8px 16px;
            background: white;
            border: 1px solid #ddd;
            border-radius: 20px;
            text-decoration: none;
            color: var(--dark);
            font-size: 0.9rem;
            display: flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s;
        }

        .status-tab:hover {
            background: #f8f9fa;
        }

        .status-tab.active {
            background: var(--primary);
            color: white;
            border-color: var(--primary);
        }

        .status-badge {
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .status-badge.warning { background: #fff3cd; color: #856404; }
        .status-badge.success { background: #d4edda; color: #155724; }
        .status-badge.danger { background: #f8d7da; color: #721c24; }

        /* Sales Table */
        .table-container {
            background: white;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
            margin-bottom: 30px;
        }

        .table-header {
            padding: 20px;
            background: #f8f9fa;
            border-bottom: 1px solid #e0e6ef;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .table-header h3 {
            margin: 0;
            color: var(--dark);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .table-content {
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
            padding: 15px;
            border-bottom: 1px solid #e0e6ef;
            vertical-align: top;
        }

        tbody tr:hover {
            background: #f8f9fa;
        }

        .customer-info {
            display: flex;
            flex-direction: column;
        }

        .customer-name {
            font-weight: 600;
            color: var(--dark);
        }

        .customer-email {
            font-size: 0.85rem;
            color: var(--secondary);
        }

        .amount {
            font-weight: 700;
            color: var(--dark);
        }

        .items-count {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 24px;
            height: 24px;
            background: #e7f3ff;
            color: var(--primary);
            border-radius: 50%;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .action-buttons {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .action-btn {
            padding: 6px 12px;
            background: #e9ecef;
            color: var(--dark);
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 0.8rem;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            transition: background 0.3s;
        }

        .action-btn:hover {
            background: #dde1e6;
        }

        .action-btn.view {
            background: #d1ecf1;
            color: #0c5460;
        }

        .action-btn.view:hover {
            background: #bee5eb;
        }

        /* Status Dropdown */
        .status-dropdown {
            position: relative;
            display: inline-block;
        }

        .status-select {
            padding: 6px 12px;
            border: 1px solid #ddd;
            border-radius: 4px;
            background: white;
            color: var(--dark);
            font-size: 0.8rem;
            cursor: pointer;
            min-width: 120px;
        }

        .status-select:focus {
            outline: none;
            border-color: var(--primary);
        }

        .status-select.pending {
            border-color: #fff3cd;
            background: #fff3cd;
            color: #856404;
        }

        .status-select.completed {
            border-color: #d4edda;
            background: #d4edda;
            color: #155724;
        }

        /* Quick Status Buttons */
        .quick-status-buttons {
            display: flex;
            gap: 5px;
        }

        .quick-status-btn {
            padding: 4px 8px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 0.75rem;
            font-weight: 600;
            transition: all 0.3s;
        }

        .quick-status-btn.complete {
            background: #d4edda;
            color: #155724;
        }

        .quick-status-btn.complete:hover {
            background: #c3e6cb;
        }

        .quick-status-btn.pending {
            background: #fff3cd;
            color: #856404;
        }

        .quick-status-btn.pending:hover {
            background: #ffeaa7;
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
            
            .filters-form {
                grid-template-columns: 1fr;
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
            
            .action-buttons {
                flex-direction: column;
            }
        }

        @media (max-width: 768px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .status-tabs {
                justify-content: center;
            }
            
            .quick-status-buttons {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar">
        <div class="sidebar-header">
            <h2>Bookstore Admin</h2>
            <div class="subtitle">Sales Management</div>
        </div>
        
        <ul class="nav-links">
            <li><a href="admin_dashboard.php"><i class="fas fa-tachometer-alt"></i> <span>Dashboard</span></a></li>
            <li><a href="manage_books.php"><i class="fas fa-book"></i> <span>Manage Books</span></a></li>
            <li><a href="add_publisher.php"><i class="fas fa-building"></i> <span>Add Publisher</span></a></li>
            <li><a href="replenishment_orders.php"><i class="fas fa-truck-loading"></i> <span>Replenishment</span></a></li>
            <li><a href="manage_users.php"><i class="fas fa-users"></i> <span>Manage Users</span></a></li>
            <li><a href="sales.php" class="active"><i class="fas fa-shopping-cart"></i> <span>Sales</span></a></li>
            <li><a href="reports.php"><i class="fas fa-chart-bar"></i> <span>Reports</span></a></li>
            <li><a href="logout.php"><i class="fas fa-sign-out-alt"></i> <span>Logout</span></a></li>
        </ul>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Header -->
        <div class="header">
            <h1><i class="fas fa-shopping-cart"></i> Sales Management</h1>
            <div class="header-actions">
                <form method="GET" action="" style="display: flex; gap: 10px;">
                    <input type="text" name="search" value="<?= htmlspecialchars($searchQuery) ?>" placeholder="Search sales..." class="form-control" style="width: 200px;">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-search"></i> Search
                    </button>
                </form>
                <a href="#" class="export-btn" id="exportBtn">
                    <i class="fas fa-file-export"></i> Export CSV
                </a>
            </div>
        </div>

        <!-- Messages -->
        <?php if (isset($success_message)): ?>
            <div class="message success">
                <i class="fas fa-check-circle"></i>
                <?= htmlspecialchars($success_message) ?>
            </div>
        <?php endif; ?>
        
        <?php if (isset($error_message)): ?>
            <div class="message error">
                <i class="fas fa-exclamation-circle"></i>
                <?= htmlspecialchars($error_message) ?>
            </div>
        <?php endif; ?>

        <!-- Stats Cards -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-title">Total Orders</div>
                <div class="stat-value"><?= number_format($stats['total_orders'] ?? 0) ?></div>
            </div>
            <div class="stat-card" style="border-left-color: var(--success);">
                <div class="stat-title">Total Revenue</div>
                <div class="stat-value">$<?= money($stats['total_revenue'] ?? 0) ?></div>
            </div>
            <div class="stat-card" style="border-left-color: var(--info);">
                <div class="stat-title">Average Order</div>
                <div class="stat-value">$<?= money($stats['avg_order_value'] ?? 0) ?></div>
            </div>
            <div class="stat-card" style="border-left-color: var(--warning);">
                <div class="stat-title">Unique Customers</div>
                <div class="stat-value"><?= number_format($stats['unique_customers'] ?? 0) ?></div>
            </div>
        </div>

        <!-- Status Filter Tabs -->
        <div class="status-tabs">
            <a href="?status=all" class="status-tab <?= $filterStatus === 'all' ? 'active' : '' ?>">
                All Sales
                <span class="status-badge" style="background: #e9ecef; color: #333;">
                    <?= $totalItems ?>
                </span>
            </a>
            <?php foreach ($statusCounts as $status): ?>
                <a href="?status=<?= $status['status'] ?>" class="status-tab <?= $filterStatus === $status['status'] ? 'active' : '' ?>">
                    <?= ucfirst($status['status']) ?>
                    <span class="status-badge <?= getStatusColor($status['status']) ?>">
                        <?= $status['count'] ?>
                    </span>
                </a>
            <?php endforeach; ?>
        </div>

        <!-- Filters -->
        <div class="filters-container">
            <h3><i class="fas fa-filter"></i> Filter Sales</h3>
            <form method="GET" action="" class="filters-form">
                <div class="form-group">
                    <label for="date_from">Date From</label>
                    <input type="date" id="date_from" name="date_from" class="form-control" value="<?= htmlspecialchars($filterDateFrom) ?>">
                </div>
                <div class="form-group">
                    <label for="date_to">Date To</label>
                    <input type="date" id="date_to" name="date_to" class="form-control" value="<?= htmlspecialchars($filterDateTo) ?>">
                </div>
                <div class="form-group">
                    <label for="status">Status</label>
                    <select id="status" name="status" class="form-control">
                        <option value="all" <?= $filterStatus === 'all' ? 'selected' : '' ?>>All Statuses</option>
                        <option value="pending" <?= $filterStatus === 'pending' ? 'selected' : '' ?>>Pending</option>
                        <option value="completed" <?= $filterStatus === 'completed' ? 'selected' : '' ?>>Completed</option>
                    </select>
                </div>
                <div class="filter-buttons">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-filter"></i> Apply Filters
                    </button>
                    <a href="sales.php" class="btn btn-light">
                        <i class="fas fa-redo"></i> Reset
                    </a>
                </div>
            </form>
        </div>

        <!-- Sales Table -->
        <div class="table-container">
            <div class="table-header">
                <h3><i class="fas fa-list"></i> Sales Records</h3>
                <div style="font-size: 0.9rem; color: var(--secondary);">
                    Showing <?= min(($currentPage - 1) * $itemsPerPage + 1, $totalItems) ?>-<?= min($currentPage * $itemsPerPage, $totalItems) ?> of <?= $totalItems ?> sales
                </div>
            </div>
            
            <div class="table-content">
                <?php if (!empty($sales)): ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Order ID</th>
                                <th>Customer</th>
                                <th>Date & Time</th>
                                <th>Items</th>
                                <th>Amount</th>
                                <th>Status</th>
                                <th>Payment</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($sales as $sale): ?>
                                <tr>
                                    <td><strong>#<?= $sale['sale_id'] ?></strong></td>
                                    <td>
                                        <div class="customer-info">
                                            <?php if ($sale['user_id']): ?>
                                                <div class="customer-name">
                                                    <?= htmlspecialchars($sale['first_name'] . ' ' . $sale['last_name']) ?>
                                                </div>
                                                <div class="customer-email">
                                                    <?= htmlspecialchars($sale['email']) ?>
                                                </div>
                                            <?php else: ?>
                                                <div class="customer-name">Guest Customer</div>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td>
                                        <?= date('M d, Y', strtotime($sale['sale_date'])) ?><br>
                                        <small style="color: var(--secondary);">
                                            <?= date('h:i A', strtotime($sale['sale_date'])) ?>
                                        </small>
                                    </td>
                                    <td>
                                        <span class="items-count"><?= $sale['item_count'] ?></span>
                                    </td>
                                    <td class="amount">$<?= money($sale['total_amount']) ?></td>
                                    <td><?= getStatusBadge($sale['status']) ?></td>
                                    <td>
                                        <?php if ($sale['credit_card_last4']): ?>
                                            <div>Card: ****<?= $sale['credit_card_last4'] ?></div>
                                        <?php else: ?>
                                            <div>Other Payment</div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="action-buttons">
                                            <!-- Quick Status Change Buttons -->
                                            <div class="quick-status-buttons">
                                                <?php if ($sale['status'] === 'pending'): ?>
                                                    <form method="POST" action="" style="display: inline;">
                                                        <input type="hidden" name="action" value="update_status">
                                                        <input type="hidden" name="sale_id" value="<?= $sale['sale_id'] ?>">
                                                        <input type="hidden" name="status" value="completed">
                                                        <button type="submit" class="quick-status-btn complete" 
                                                                onclick="return confirm('Mark order #<?= $sale['sale_id'] ?> as completed?')">
                                                            <i class="fas fa-check"></i> Complete
                                                        </button>
                                                    </form>
                                                <?php else: ?>
                                                    <form method="POST" action="" style="display: inline;">
                                                        <input type="hidden" name="action" value="update_status">
                                                        <input type="hidden" name="sale_id" value="<?= $sale['sale_id'] ?>">
                                                        <input type="hidden" name="status" value="pending">
                                                        <button type="submit" class="quick-status-btn pending" 
                                                                onclick="return confirm('Mark order #<?= $sale['sale_id'] ?> as pending?')">
                                                            <i class="fas fa-clock"></i> Pending
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
                                            
                                            <!-- Status Dropdown -->
                                            <form method="POST" action="" style="display: inline;">
                                                <input type="hidden" name="action" value="update_status">
                                                <input type="hidden" name="sale_id" value="<?= $sale['sale_id'] ?>">
                                                <select name="status" class="status-select <?= $sale['status'] ?>" 
                                                        onchange="this.form.submit()">
                                                    <option value="pending" <?= $sale['status'] === 'pending' ? 'selected' : '' ?>>Pending</option>
                                                    <option value="completed" <?= $sale['status'] === 'completed' ? 'selected' : '' ?>>Completed</option>
                                                </select>
                                            </form>
                                            
                                            <!-- View Button -->
                                            <button class="action-btn view" onclick="viewSaleDetails(<?= $sale['sale_id'] ?>)">
                                                <i class="fas fa-eye"></i> View
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <div class="no-results">
                        <i class="fas fa-shopping-cart"></i>
                        <h3>No Sales Found</h3>
                        <p>Try adjusting your filters or check back later</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Pagination -->
        <?php if ($totalPages > 1): ?>
            <div class="pagination">
                <a href="?page=1<?= $filterStatus !== 'all' ? "&status=$filterStatus" : '' ?><?= $filterDateFrom ? "&date_from=$filterDateFrom" : '' ?><?= $filterDateTo ? "&date_to=$filterDateTo" : '' ?><?= $searchQuery ? "&search=" . urlencode($searchQuery) : '' ?>" 
                   class="page-link <?= $currentPage == 1 ? 'disabled' : '' ?>">
                    <i class="fas fa-angle-double-left"></i>
                </a>
                <a href="?page=<?= max(1, $currentPage - 1) ?><?= $filterStatus !== 'all' ? "&status=$filterStatus" : '' ?><?= $filterDateFrom ? "&date_from=$filterDateFrom" : '' ?><?= $filterDateTo ? "&date_to=$filterDateTo" : '' ?><?= $searchQuery ? "&search=" . urlencode($searchQuery) : '' ?>" 
                   class="page-link <?= $currentPage == 1 ? 'disabled' : '' ?>">
                    <i class="fas fa-angle-left"></i>
                </a>
                
                <?php 
                $startPage = max(1, $currentPage - 2);
                $endPage = min($totalPages, $currentPage + 2);
                
                for ($i = $startPage; $i <= $endPage; $i++): 
                ?>
                    <a href="?page=<?= $i ?><?= $filterStatus !== 'all' ? "&status=$filterStatus" : '' ?><?= $filterDateFrom ? "&date_from=$filterDateFrom" : '' ?><?= $filterDateTo ? "&date_to=$filterDateTo" : '' ?><?= $searchQuery ? "&search=" . urlencode($searchQuery) : '' ?>" 
                       class="page-link <?= $i == $currentPage ? 'active' : '' ?>">
                        <?= $i ?>
                    </a>
                <?php endfor; ?>
                
                <a href="?page=<?= min($totalPages, $currentPage + 1) ?><?= $filterStatus !== 'all' ? "&status=$filterStatus" : '' ?><?= $filterDateFrom ? "&date_from=$filterDateFrom" : '' ?><?= $filterDateTo ? "&date_to=$filterDateTo" : '' ?><?= $searchQuery ? "&search=" . urlencode($searchQuery) : '' ?>" 
                   class="page-link <?= $currentPage == $totalPages ? 'disabled' : '' ?>">
                    <i class="fas fa-angle-right"></i>
                </a>
                <a href="?page=<?= $totalPages ?><?= $filterStatus !== 'all' ? "&status=$filterStatus" : '' ?><?= $filterDateFrom ? "&date_from=$filterDateFrom" : '' ?><?= $filterDateTo ? "&date_to=$filterDateTo" : '' ?><?= $searchQuery ? "&search=" . urlencode($searchQuery) : '' ?>" 
                   class="page-link <?= $currentPage == $totalPages ? 'disabled' : '' ?>">
                    <i class="fas fa-angle-double-right"></i>
                </a>
            </div>
        <?php endif; ?>
    </div>

    <!-- Sale Details Modal -->
    <div id="saleDetailsModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 10000; justify-content: center; align-items: center;">
        <div style="background: white; border-radius: 12px; width: 90%; max-width: 800px; max-height: 90vh; overflow-y: auto; padding: 30px;">
            <h2 style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center;">
                <span>Sale Details #<span id="modalSaleId"></span></span>
                <button onclick="closeModal()" style="background: none; border: none; font-size: 1.5rem; cursor: pointer; color: var(--secondary);">&times;</button>
            </h2>
            <div id="saleDetailsContent">
                <!-- Content will be loaded here via AJAX -->
            </div>
        </div>
    </div>

    <script>
        // Export functionality (simulated)
        document.getElementById('exportBtn').addEventListener('click', function(e) {
            e.preventDefault();
            const params = new URLSearchParams(window.location.search);
            alert('Export functionality would generate CSV with current filters.\nFilter parameters: ' + params.toString());
        });

        // View sale details
        function viewSaleDetails(saleId) {
            const modal = document.getElementById('saleDetailsModal');
            const modalSaleId = document.getElementById('modalSaleId');
            const content = document.getElementById('saleDetailsContent');
            
            modalSaleId.textContent = saleId;
            content.innerHTML = '<div style="text-align: center; padding: 40px;">Loading details...</div>';
            
            modal.style.display = 'flex';
            
            // Simulated sale details (in real app, fetch from server)
            setTimeout(() => {
                content.innerHTML = `
                    <div>
                        <h3>Order Information</h3>
                        <p>Order #${saleId} details would be displayed here.</p>
                        <p>In a real implementation, this would fetch data from the server via AJAX.</p>
                        <button onclick="closeModal()" style="margin-top: 20px; padding: 10px 20px; background: var(--primary); color: white; border: none; border-radius: 6px; cursor: pointer;">
                            Close
                        </button>
                    </div>
                `;
            }, 500);
        }

        // Close modal
        function closeModal() {
            document.getElementById('saleDetailsModal').style.display = 'none';
        }

        // Close modal when clicking outside
        document.getElementById('saleDetailsModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeModal();
            }
        });

        // Set max date for date filters
        document.addEventListener('DOMContentLoaded', function() {
            const today = new Date().toISOString().split('T')[0];
            document.getElementById('date_to').max = today;
            document.getElementById('date_from').max = today;
            
            // Set date_to to today if date_from is set and date_to is empty
            const dateFrom = document.getElementById('date_from');
            const dateTo = document.getElementById('date_to');
            
            dateFrom.addEventListener('change', function() {
                if (!dateTo.value) {
                    dateTo.value = today;
                }
                if (this.value > dateTo.value) {
                    dateTo.value = this.value;
                }
            });
            
            dateTo.addEventListener('change', function() {
                if (dateFrom.value && this.value < dateFrom.value) {
                    dateFrom.value = this.value;
                }
            });
            
            // Auto-dismiss messages after 5 seconds
            setTimeout(() => {
                document.querySelectorAll('.message').forEach(msg => {
                    msg.style.transition = 'opacity 0.5s';
                    msg.style.opacity = '0';
                    setTimeout(() => msg.remove(), 500);
                });
            }, 5000);
        });
    </script>
</body>
</html>