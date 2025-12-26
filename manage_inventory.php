<?php
// manage_inventory.php
session_start();

// Check if admin is logged in
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: login.php');
    exit;
}

// Database configuration
$dbHost = '127.0.0.1';
$dbName = 'onlinebookstore';
$dbUser = 'root';
$dbPass = '';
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

// Handle form actions
$action = $_POST['action'] ?? '';
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($action === 'update_stock') {
        $isbn = $_POST['isbn'] ?? '';
        $new_stock = $_POST['stock_quantity'] ?? 0;
        $threshold = $_POST['threshold'] ?? 0;
        
        if ($isbn && is_numeric($new_stock) && is_numeric($threshold)) {
            try {
                $stmt = $pdo->prepare("
                    UPDATE Books 
                    SET stock_quantity = ?, 
                        threshold = ? 
                    WHERE isbn = ?
                ");
                
                if ($stmt->execute([$new_stock, $threshold, $isbn])) {
                    $message = "Stock updated successfully for ISBN: $isbn";
                    
                    // Check if stock dropped below threshold and create replenishment order
                    if ($new_stock < $threshold) {
                        $check_stmt = $pdo->prepare("
                            SELECT stock_quantity, threshold 
                            FROM Books 
                            WHERE isbn = ?
                        ");
                        $check_stmt->execute([$isbn]);
                        $book = $check_stmt->fetch();
                        
                        if ($book && $book['stock_quantity'] < $book['threshold']) {
                            // Create automatic replenishment order
                            $order_stmt = $pdo->prepare("
                                INSERT INTO Replenishment_Orders (isbn, quantity, order_date, status)
                                VALUES (?, 10, NOW(), 'pending')
                            ");
                            $order_stmt->execute([$isbn]);
                            $message .= ". Automatic replenishment order created!";
                        }
                    }
                } else {
                    $error = "Error updating stock.";
                }
            } catch (Exception $e) {
                $error = "Error: " . $e->getMessage();
            }
        }
    } elseif ($action === 'delete_book') {
        $isbn = $_POST['isbn'] ?? '';
        
        if ($isbn) {
            try {
                $stmt = $pdo->prepare("DELETE FROM Books WHERE isbn = ?");
                if ($stmt->execute([$isbn])) {
                    $message = "Book deleted successfully.";
                } else {
                    $error = "Error deleting book.";
                }
            } catch (Exception $e) {
                $error = "Cannot delete book: " . $e->getMessage();
            }
        }
    }
}

// Get filter parameters
$search = $_GET['search'] ?? '';
$category_filter = $_GET['category'] ?? '';
$stock_filter = $_GET['stock_filter'] ?? '';

// Build query for fetching books
$query = "
    SELECT 
        b.isbn,
        b.title,
        b.category,
        b.price,
        b.stock_quantity,
        b.threshold,
        b.publication_year,
        p.name as publisher_name,
        GROUP_CONCAT(a.name SEPARATOR ', ') as authors
    FROM Books b
    LEFT JOIN Publishers p ON b.publisher_id = p.publisher_id
    LEFT JOIN Book_Authors ba ON b.isbn = ba.isbn
    LEFT JOIN Authors a ON ba.author_id = a.author_id
    WHERE 1=1
";

$params = [];

// Apply filters
if ($search) {
    $query .= " AND (b.title LIKE ? OR b.isbn LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if ($category_filter) {
    $query .= " AND b.category = ?";
    $params[] = $category_filter;
}

if ($stock_filter === 'low') {
    $query .= " AND b.stock_quantity <= b.threshold";
} elseif ($stock_filter === 'out') {
    $query .= " AND b.stock_quantity = 0";
}

$query .= " GROUP BY b.isbn, b.title, b.category, b.price, b.stock_quantity, b.threshold, b.publication_year, p.name";

// Check if sort parameter exists
$sort = $_GET['sort'] ?? 'title';
$order = $_GET['order'] ?? 'asc';

// Validate sort column
$allowed_sorts = ['title', 'category', 'price', 'stock_quantity', 'publication_year'];
$sort = in_array($sort, $allowed_sorts) ? $sort : 'title';
$order = strtolower($order) === 'desc' ? 'DESC' : 'ASC';

$query .= " ORDER BY $sort $order";

// Execute query
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$books = $stmt->fetchAll();

// Get categories for filter dropdown
$categories = $pdo->query("SELECT DISTINCT category FROM Books ORDER BY category")->fetchAll();

// Get statistics
$total_books = $pdo->query("SELECT COUNT(*) as total FROM Books")->fetch()['total'];
$low_stock = $pdo->query("SELECT COUNT(*) as low FROM Books WHERE stock_quantity <= threshold")->fetch()['low'];
$out_of_stock = $pdo->query("SELECT COUNT(*) as out FROM Books WHERE stock_quantity = 0")->fetch()['out'];
$total_value = $pdo->query("SELECT SUM(price * stock_quantity) as value FROM Books")->fetch()['value'] ?? 0;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Inventory | OnlineBookstore Admin</title>
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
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
            min-height: 100vh;
        }
        
        .header {
            background: white;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            padding: 15px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            z-index: 100;
        }
        
        .header h1 {
            color: var(--dark);
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 1.5rem;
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
            font-weight: 600;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all .3s;
            font-size: 14px;
        }
        
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        }
        
        .btn-primary {
            background: var(--primary);
            color: white;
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
        
        .container {
            max-width: 1400px;
            margin: 30px auto;
            padding: 0 20px;
        }
        
        .card {
            background: white;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 2px 15px rgba(0,0,0,0.08);
            margin-bottom: 30px;
        }
        
        .card-header {
            padding: 20px;
            background: linear-gradient(135deg, var(--primary), #3a56d4);
            color: white;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .card-header h2 {
            font-size: 1.3rem;
            display: flex;
            align-items: center;
            gap: 15px;
        }
        
        .card-body {
            padding: 25px;
        }
        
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
        
        .form-group {
            margin-bottom: 15px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--dark);
            font-size: 0.95rem;
        }
        
        .form-control {
            padding: 10px 15px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 1rem;
            width: 100%;
            transition: all .3s;
        }
        
        .form-control:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(67, 97, 238, 0.1);
        }
        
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
        
        .alert-warning {
            background-color: #fff3cd;
            border: 1px solid #ffeaa7;
            color: #856404;
        }
        
        .inventory-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }
        
        .inventory-table thead {
            background: #f8f9fa;
        }
        
        .inventory-table th {
            padding: 15px;
            text-align: left;
            font-weight: 600;
            color: var(--dark);
            border-bottom: 2px solid #eee;
            cursor: pointer;
            user-select: none;
        }
        
        .inventory-table th:hover {
            background: #e9ecef;
        }
        
        .inventory-table td {
            padding: 15px;
            border-bottom: 1px solid #eee;
            vertical-align: middle;
        }
        
        .inventory-table tbody tr:hover {
            background: #f8f9fa;
        }
        
        .stock-low {
            color: var(--danger);
            font-weight: 600;
        }
        
        .stock-out {
            color: var(--warning);
            font-weight: 600;
        }
        
        .stock-ok {
            color: var(--success);
            font-weight: 600;
        }
        
        .status-badge {
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 600;
            display: inline-block;
        }
        
        .status-success {
            background: #d4edda;
            color: #155724;
        }
        
        .status-warning {
            background: #fff3cd;
            color: #856404;
        }
        
        .status-danger {
            background: #f8d7da;
            color: #721c24;
        }
        
        .book-actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }
        
        .stock-form {
            display: flex;
            gap: 10px;
            align-items: center;
        }
        
        .stock-input {
            width: 80px;
            padding: 8px;
            border: 1px solid #ddd;
            border-radius: 4px;
            text-align: center;
        }
        
        .empty-state {
            text-align: center;
            padding: 50px 20px;
            color: var(--secondary);
        }
        
        .empty-state i {
            font-size: 4rem;
            margin-bottom: 15px;
            color: #ddd;
            display: block;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: linear-gradient(135deg, #f8f9fa, #e9ecef);
            padding: 25px;
            border-radius: 10px;
            text-align: center;
            border-left: 5px solid var(--primary);
        }
        
        .stat-card h3 {
            font-size: 2.2rem;
            color: var(--primary);
            margin-bottom: 8px;
        }
        
        .stat-card p {
            color: var(--secondary);
            font-size: 0.95rem;
            font-weight: 500;
        }
        
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 1000;
            align-items: center;
            justify-content: center;
        }
        
        .modal.active {
            display: flex;
        }
        
        .modal-content {
            background: white;
            border-radius: 10px;
            width: 90%;
            max-width: 500px;
            max-height: 90vh;
            overflow-y: auto;
        }
        
        .modal-header {
            padding: 20px;
            background: var(--primary);
            color: white;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .modal-header h3 {
            font-size: 1.2rem;
        }
        
        .modal-body {
            padding: 20px;
        }
        
        .modal-footer {
            padding: 20px;
            background: #f8f9fa;
            display: flex;
            justify-content: flex-end;
            gap: 10px;
        }
        
        .close-modal {
            background: none;
            border: none;
            color: white;
            font-size: 1.5rem;
            cursor: pointer;
        }
        
        .footer {
            text-align: center;
            margin-top: 40px;
            color: var(--secondary);
            font-size: 0.9rem;
            padding: 20px;
            border-top: 1px solid #eee;
        }
        
        @media (max-width: 768px) {
            .header {
                flex-direction: column;
                gap: 15px;
                padding: 15px;
            }
            
            .header-actions {
                width: 100%;
                justify-content: center;
            }
            
            .filter-row {
                grid-template-columns: 1fr;
            }
            
            .book-actions {
                flex-direction: column;
            }
            
            .inventory-table {
                display: block;
                overflow-x: auto;
            }
            
            .stock-form {
                flex-direction: column;
                align-items: stretch;
            }
            
            .stock-input {
                width: 100%;
            }
        }
    </style>
</head>
<body>
    <!-- Header -->
    <div class="header">
        <h1><i class="fas fa-boxes"></i> Manage Inventory</h1>
        <div class="header-actions">
            <a href="admin_dashboard.php" class="btn btn-outline">
                <i class="fas fa-arrow-left"></i> Dashboard
            </a>
            <a href="add_book.php" class="btn btn-primary">
                <i class="fas fa-plus"></i> Add New Book
            </a>
        </div>
    </div>

    <!-- Main Container -->
    <div class="container">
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

        <!-- Statistics -->
        <div class="stats-grid">
            <div class="stat-card">
                <h3><?= $total_books ?></h3>
                <p>Total Books</p>
            </div>
            <div class="stat-card">
                <h3><?= $low_stock ?></h3>
                <p>Low Stock</p>
            </div>
            <div class="stat-card">
                <h3><?= $out_of_stock ?></h3>
                <p>Out of Stock</p>
            </div>
            <div class="stat-card">
                <h3>$<?= number_format($total_value, 2) ?></h3>
                <p>Total Inventory Value</p>
            </div>
        </div>

        <!-- Filters Card -->
        <div class="card">
            <div class="card-header">
                <h2><i class="fas fa-filter"></i> Filter Books</h2>
            </div>
            <div class="card-body">
                <form method="GET" class="filters">
                    <div class="filter-row">
                        <div class="form-group">
                            <label for="search"><i class="fas fa-search"></i> Search</label>
                            <input type="text" id="search" name="search" class="form-control" 
                                   placeholder="Search by title or ISBN" value="<?= htmlspecialchars($search) ?>">
                        </div>
                        
                        <div class="form-group">
                            <label for="category"><i class="fas fa-tag"></i> Category</label>
                            <select name="category" id="category" class="form-control">
                                <option value="">All Categories</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= $cat['category'] ?>" <?= $category_filter === $cat['category'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($cat['category']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="stock_filter"><i class="fas fa-box"></i> Stock Status</label>
                            <select name="stock_filter" id="stock_filter" class="form-control">
                                <option value="">All</option>
                                <option value="low" <?= $stock_filter === 'low' ? 'selected' : '' ?>>Low Stock</option>
                                <option value="out" <?= $stock_filter === 'out' ? 'selected' : '' ?>>Out of Stock</option>
                            </select>
                        </div>
                    </div>
                    
                    <div style="display: flex; gap: 10px;">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-search"></i> Apply Filters
                        </button>
                        <a href="manage_inventory.php" class="btn btn-outline">
                            <i class="fas fa-times"></i> Clear Filters
                        </a>
                    </div>
                </form>
            </div>
        </div>

        <!-- Inventory Card -->
        <div class="card">
            <div class="card-header">
                <h2><i class="fas fa-list"></i> Book Inventory</h2>
                <span style="font-size: 0.9rem; opacity: 0.9;">
                    <?= count($books) ?> book(s) found
                </span>
            </div>
            <div class="card-body">
                <?php if (empty($books)): ?>
                    <div class="empty-state">
                        <i class="fas fa-book"></i>
                        <h3>No Books Found</h3>
                        <p>No books match your filters.</p>
                        <?php if ($search || $category_filter || $stock_filter): ?>
                            <a href="manage_inventory.php" class="btn btn-primary" style="margin-top: 15px;">
                                Clear Filters
                            </a>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <table class="inventory-table">
                        <thead>
                            <tr>
                                <th onclick="sortTable('title')">Title <i class="fas fa-sort"></i></th>
                                <th onclick="sortTable('category')">Category <i class="fas fa-sort"></i></th>
                                <th onclick="sortTable('price')">Price <i class="fas fa-sort"></i></th>
                                <th onclick="sortTable('stock_quantity')">Stock <i class="fas fa-sort"></i></th>
                                <th>Threshold</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($books as $book): 
                                $stock_status = '';
                                if ($book['stock_quantity'] == 0) {
                                    $stock_status = 'Out of Stock';
                                    $stock_class = 'stock-out';
                                } elseif ($book['stock_quantity'] <= $book['threshold']) {
                                    $stock_status = 'Low Stock';
                                    $stock_class = 'stock-low';
                                } else {
                                    $stock_status = 'In Stock';
                                    $stock_class = 'stock-ok';
                                }
                            ?>
                                <tr>
                                    <td>
                                        <div><strong><?= htmlspecialchars($book['title']) ?></strong></div>
                                        <div style="font-size: 0.85rem; color: var(--secondary);">
                                            <strong>ISBN:</strong> <?= htmlspecialchars($book['isbn']) ?><br>
                                            <strong>Authors:</strong> <?= htmlspecialchars($book['authors'] ?? 'N/A') ?>
                                        </div>
                                    </td>
                                    <td>
                                        <span style="background:#e3f2fd; padding:3px 8px; border-radius:4px; font-size:0.85rem;">
                                            <?= htmlspecialchars($book['category']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <strong>$<?= number_format($book['price'], 2) ?></strong>
                                    </td>
                                    <td>
                                        <form method="POST" class="stock-form">
                                            <input type="hidden" name="action" value="update_stock">
                                            <input type="hidden" name="isbn" value="<?= $book['isbn'] ?>">
                                            <input type="number" name="stock_quantity" class="stock-input" 
                                                   value="<?= $book['stock_quantity'] ?>" min="0" required>
                                            <button type="submit" class="btn btn-success" style="padding: 8px 12px;">
                                                <i class="fas fa-save"></i>
                                            </button>
                                        </form>
                                    </td>
                                    <td>
                                        <input type="number" name="threshold" class="stock-input" 
                                               value="<?= $book['threshold'] ?>" min="0" 
                                               form="form_<?= $book['isbn'] ?>" required>
                                    </td>
                                    <td>
                                        <span class="<?= $stock_class ?>"><?= $stock_status ?></span>
                                    </td>
                                    <td>
                                        <div class="book-actions">
                                            <a href="edit_book.php?isbn=<?= urlencode($book['isbn']) ?>" 
                                               class="btn btn-outline" style="padding: 8px 12px;">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <form method="POST" style="display: inline;">
                                                <input type="hidden" name="action" value="delete_book">
                                                <input type="hidden" name="isbn" value="<?= $book['isbn'] ?>">
                                                <button type="submit" class="btn btn-danger" style="padding: 8px 12px;"
                                                        onclick="return confirm('Delete book: <?= addslashes($book['title']) ?>?')">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                                <tr>
                                    <td colspan="7" style="background: #f8f9fa; font-size: 0.9rem;">
                                        <div style="display: flex; justify-content: space-between;">
                                            <div>
                                                <strong>Publisher:</strong> <?= htmlspecialchars($book['publisher_name'] ?? 'N/A') ?>
                                            </div>
                                            <div>
                                                <strong>Year:</strong> <?= htmlspecialchars($book['publication_year'] ?? 'N/A') ?>
                                            </div>
                                            <div>
                                                <strong>Value:</strong> $<?= number_format($book['price'] * $book['stock_quantity'], 2) ?>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>

        <!-- Footer -->
        <div class="footer">
            <p>OnlineBookstore Inventory Management &copy; <?= date('Y') ?></p>
            <p><i class="fas fa-info-circle"></i> Low stock books will trigger automatic replenishment orders.</p>
        </div>
    </div>

    <script>
        // Auto-close alerts after 5 seconds
        setTimeout(() => {
            document.querySelectorAll('.alert').forEach(alert => {
                alert.style.transition = 'opacity 0.5s';
                alert.style.opacity = '0';
                setTimeout(() => alert.remove(), 500);
            });
        }, 5000);

        // Sort table function
        function sortTable(column) {
            const url = new URL(window.location.href);
            const currentSort = url.searchParams.get('sort');
            const currentOrder = url.searchParams.get('order');
            
            let newOrder = 'asc';
            if (currentSort === column && currentOrder === 'asc') {
                newOrder = 'desc';
            }
            
            url.searchParams.set('sort', column);
            url.searchParams.set('order', newOrder);
            window.location.href = url.toString();
        }

        // Update threshold when changed
        document.querySelectorAll('.stock-input[name="threshold"]').forEach(input => {
            input.addEventListener('change', function() {
                const form = this.closest('tr').querySelector('form');
                if (form) {
                    const isbn = form.querySelector('input[name="isbn"]').value;
                    const threshold = this.value;
                    
                    // Update the hidden threshold input in the form
                    const thresholdInput = document.createElement('input');
                    thresholdInput.type = 'hidden';
                    thresholdInput.name = 'threshold';
                    thresholdInput.value = threshold;
                    form.appendChild(thresholdInput);
                }
            });
        });
    </script>
</body>
</html>