<?php
// add_publisher.php
// Page for adding new publishers to the OnlineBookstore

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
$message = '';
$messageType = ''; // success, error, warning
$formData = [
    'name' => '',
    'address' => '',
    'phone' => '',
    'email' => ''
];

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Sanitize input
    $name = trim($_POST['name'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    
    // Store form data for re-filling
    $formData = [
        'name' => $name,
        'address' => $address,
        'phone' => $phone,
        'email' => $email
    ];
    
    // Validation
    $errors = [];
    
    if (empty($name)) {
        $errors[] = 'Publisher name is required';
    } elseif (strlen($name) > 100) {
        $errors[] = 'Publisher name must be 100 characters or less';
    }
    
    if (strlen($address) > 65535) {
        $errors[] = 'Address is too long';
    }
    
    if (!empty($phone) && strlen($phone) > 20) {
        $errors[] = 'Phone number must be 20 characters or less';
    }
    
    if (!empty($email)) {
        if (strlen($email) > 100) {
            $errors[] = 'Email must be 100 characters or less';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Invalid email format';
        }
    }
    
    // Check if publisher name already exists
    if (empty($errors)) {
        $checkStmt = $pdo->prepare("SELECT COUNT(*) FROM Publishers WHERE name = ?");
        $checkStmt->execute([$name]);
        if ($checkStmt->fetchColumn() > 0) {
            $errors[] = 'A publisher with this name already exists';
        }
    }
    
    // If no errors, insert into database
    if (empty($errors)) {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO Publishers (name, address, phone, email) 
                VALUES (?, ?, ?, ?)
            ");
            
            $stmt->execute([
                $name,
                empty($address) ? null : $address,
                empty($phone) ? null : $phone,
                empty($email) ? null : $email
            ]);
            
            $message = 'Publisher added successfully!';
            $messageType = 'success';
            
            // Clear form data after successful submission
            $formData = [
                'name' => '',
                'address' => '',
                'phone' => '',
                'email' => ''
            ];
            
        } catch (PDOException $e) {
            $message = 'Error adding publisher: ' . $e->getMessage();
            $messageType = 'error';
        }
    } else {
        $message = implode('<br>', $errors);
        $messageType = 'error';
    }
}

// Fetch existing publishers for reference
$publishersStmt = $pdo->query("
    SELECT publisher_id, name, email, phone 
    FROM Publishers 
    ORDER BY name 
    LIMIT 10
");
$existingPublishers = $publishersStmt->fetchAll();

// Count total publishers
$countStmt = $pdo->query("SELECT COUNT(*) FROM Publishers");
$totalPublishers = $countStmt->fetchColumn();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Publisher | OnlineBookstore Admin</title>
    
    <!-- Font Awesome Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Custom CSS (copied from admin_dashboard.php with modifications) -->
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

        .back-button {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 16px;
            background: var(--primary);
            color: white;
            text-decoration: none;
            border-radius: 6px;
            font-size: 0.9rem;
            transition: background 0.3s;
        }

        .back-button:hover {
            background: #2a4bd7;
        }

        /* Content Wrapper */
        .content-wrapper {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 30px;
        }

        @media (max-width: 992px) {
            .content-wrapper {
                grid-template-columns: 1fr;
            }
        }

        /* Form Container */
        .form-container {
            background: white;
            border-radius: 12px;
            padding: 25px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
        }

        .form-container h2 {
            margin-bottom: 20px;
            color: var(--dark);
            display: flex;
            align-items: center;
            gap: 10px;
            padding-bottom: 15px;
            border-bottom: 1px solid #e0e6ef;
        }

        /* Messages */
        .message {
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .message.success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .message.error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        /* Form Styles */
        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--dark);
        }

        .form-group .required {
            color: var(--danger);
        }

        .form-control {
            width: 100%;
            padding: 12px 15px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 1rem;
            transition: border 0.3s;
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
            margin-top: 30px;
            padding-top: 20px;
            border-top: 1px solid #e0e6ef;
        }

        .btn {
            padding: 12px 24px;
            border: none;
            border-radius: 6px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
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

        .btn-reset {
            background: #e9ecef;
            color: var(--dark);
        }

        .btn-reset:hover {
            background: #dde1e6;
        }

        /* Info Box */
        .info-box {
            background: #e7f3ff;
            border-left: 4px solid var(--primary);
            padding: 15px;
            border-radius: 6px;
            margin-bottom: 20px;
        }

        .info-box h4 {
            margin-bottom: 10px;
            color: var(--dark);
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .info-box ul {
            padding-left: 20px;
            margin-bottom: 0;
        }

        .info-box li {
            margin-bottom: 5px;
        }

        /* Publishers List */
        .publishers-list {
            background: white;
            border-radius: 12px;
            padding: 25px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
        }

        .publishers-list h2 {
            margin-bottom: 20px;
            color: var(--dark);
            display: flex;
            align-items: center;
            gap: 10px;
            padding-bottom: 15px;
            border-bottom: 1px solid #e0e6ef;
        }

        .stats-card {
            background: linear-gradient(135deg, var(--primary) 0%, #2a4bd7 100%);
            color: white;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            text-align: center;
        }

        .stats-card .number {
            font-size: 2.5rem;
            font-weight: 700;
            line-height: 1;
        }

        .stats-card .label {
            font-size: 1rem;
            opacity: 0.9;
        }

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
        }

        td {
            padding: 12px 15px;
            border-bottom: 1px solid #e0e6ef;
        }

        tbody tr:hover {
            background: #f8f9fa;
        }

        .publisher-name {
            font-weight: 600;
            color: var(--dark);
        }

        .publisher-contact {
            font-size: 0.9rem;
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
        }

        @media (max-width: 768px) {
            .header {
                flex-direction: column;
                gap: 15px;
                align-items: flex-start;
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
            <div class="subtitle">Publisher Management</div>
        </div>
        
        <ul class="nav-links">
            <li><a href="admin_dashboard.php"><i class="fas fa-tachometer-alt"></i> <span>Dashboard</span></a></li>
            <li><a href="manage_books.php"><i class="fas fa-book"></i> <span>Manage Books</span></a></li>
            <li><a href="add_publisher.php" class="active"><i class="fas fa-building"></i> <span>Add Publisher</span></a></li>
            <li><a href="replenishment_orders.php"><i class="fas fa-truck-loading"></i> <span>Replenishment</span></a></li>
            <li><a href="manage_users.php"><i class="fas fa-users"></i> <span>Manage Users</span></a></li>
            <li><a href="sales.php"><i class="fas fa-shopping-cart"></i> <span>Sales</span></a></li>
            <li><a href="reports.php"><i class="fas fa-chart-bar"></i> <span>Reports</span></a></li>
            <li><a href="logout.php"><i class="fas fa-sign-out-alt"></i> <span>Logout</span></a></li>
        </ul>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Header -->
        <div class="header">
            <h1><i class="fas fa-plus-circle"></i> Add New Publisher</h1>
            <a href="admin_dashboard.php" class="back-button">
                <i class="fas fa-arrow-left"></i> Back to Dashboard
            </a>
        </div>

        <!-- Content Wrapper -->
        <div class="content-wrapper">
            <!-- Left Column: Form -->
            <div>
                <?php if ($message): ?>
                    <div class="message <?php echo $messageType; ?>">
                        <i class="fas fa-<?php echo $messageType === 'success' ? 'check-circle' : 'exclamation-circle'; ?>"></i>
                        <?php echo $message; ?>
                    </div>
                <?php endif; ?>

                <div class="form-container">
                    <h2><i class="fas fa-building"></i> Publisher Information</h2>
                    
                    <div class="info-box">
                        <h4><i class="fas fa-info-circle"></i> Important Notes</h4>
                        <ul>
                            <li>Publisher name must be unique</li>
                            <li>All fields except name can be left empty</li>
                            <li>Publisher information can be edited later</li>
                            <li>Email should be valid if provided</li>
                        </ul>
                    </div>

                    <form method="POST" action="">
                        <div class="form-group">
                            <label for="name">Publisher Name <span class="required">*</span></label>
                            <input 
                                type="text" 
                                id="name" 
                                name="name" 
                                class="form-control" 
                                value="<?php echo htmlspecialchars($formData['name']); ?>"
                                placeholder="Enter publisher name"
                                required
                                maxlength="100"
                            >
                        </div>

                        <div class="form-group">
                            <label for="address">Address</label>
                            <textarea 
                                id="address" 
                                name="address" 
                                class="form-control textarea" 
                                placeholder="Enter publisher address"
                                rows="4"
                            ><?php echo htmlspecialchars($formData['address']); ?></textarea>
                        </div>

                        <div class="form-group">
                            <label for="phone">Phone Number</label>
                            <input 
                                type="tel" 
                                id="phone" 
                                name="phone" 
                                class="form-control" 
                                value="<?php echo htmlspecialchars($formData['phone']); ?>"
                                placeholder="Enter phone number"
                                maxlength="20"
                            >
                        </div>

                        <div class="form-group">
                            <label for="email">Email Address</label>
                            <input 
                                type="email" 
                                id="email" 
                                name="email" 
                                class="form-control" 
                                value="<?php echo htmlspecialchars($formData['email']); ?>"
                                placeholder="Enter email address"
                                maxlength="100"
                            >
                        </div>

                        <div class="form-actions">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save"></i> Add Publisher
                            </button>
                            <button type="reset" class="btn btn-reset">
                                <i class="fas fa-redo"></i> Reset Form
                            </button>
                            <a href="admin_dashboard.php" class="btn btn-secondary">
                                <i class="fas fa-times"></i> Cancel
                            </a>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Right Column: Existing Publishers -->
            <div>
                <div class="publishers-list">
                    <h2><i class="fas fa-list"></i> Existing Publishers</h2>
                    
                    <div class="stats-card">
                        <div class="number"><?php echo $totalPublishers; ?></div>
                        <div class="label">Total Publishers</div>
                    </div>

                    <?php if ($existingPublishers): ?>
                        <div class="table-container">
                            <table>
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Publisher</th>
                                        <th>Contact</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($existingPublishers as $publisher): ?>
                                        <tr>
                                            <td>#<?php echo $publisher['publisher_id']; ?></td>
                                            <td>
                                                <div class="publisher-name">
                                                    <?php echo htmlspecialchars($publisher['name']); ?>
                                                </div>
                                            </td>
                                            <td>
                                                <div class="publisher-contact">
                                                    <?php if ($publisher['email']): ?>
                                                        <div><i class="fas fa-envelope"></i> <?php echo htmlspecialchars($publisher['email']); ?></div>
                                                    <?php endif; ?>
                                                    <?php if ($publisher['phone']): ?>
                                                        <div><i class="fas fa-phone"></i> <?php echo htmlspecialchars($publisher['phone']); ?></div>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        
                        <div style="text-align: center; margin-top: 15px;">
                            <small>Showing 10 of <?php echo $totalPublishers; ?> publishers</small>
                        </div>
                    <?php else: ?>
                        <div style="text-align: center; padding: 40px; color: var(--secondary);">
                            <i class="fas fa-building" style="font-size: 3rem; margin-bottom: 15px; opacity: 0.5;"></i>
                            <h3>No Publishers Found</h3>
                            <p>Start by adding your first publisher using the form</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Form validation and enhancements
        document.addEventListener('DOMContentLoaded', function() {
            const form = document.querySelector('form');
            const resetButton = document.querySelector('button[type="reset"]');
            
            // Clear form button
            resetButton.addEventListener('click', function(e) {
                if (!confirm('Are you sure you want to reset the form? All entered data will be lost.')) {
                    e.preventDefault();
                }
            });
            
            // Phone number formatting
            const phoneInput = document.getElementById('phone');
            phoneInput.addEventListener('input', function(e) {
                // Remove non-numeric characters except plus sign
                let value = e.target.value.replace(/[^\d+]/g, '');
                
                // Limit to 20 characters
                if (value.length > 20) {
                    value = value.substring(0, 20);
                }
                
                e.target.value = value;
            });
            
            // Auto-capitalize publisher name
            const nameInput = document.getElementById('name');
            nameInput.addEventListener('blur', function() {
                this.value = this.value.trim().replace(/\b\w/g, function(l) {
                    return l.toUpperCase();
                });
            });
        });
    </script>
</body>
</html>