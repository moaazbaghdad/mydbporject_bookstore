<?php
// manage_books.php
// Admin book management page for OnlineBookstore

session_start();


if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit;
}


// --- Configuration ---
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

// Check if admin is logged in (simple version - in production, use proper authentication)
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit;
}

// Handle actions
$message = '';
$message_type = ''; // success, error, warning

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Add new book
    if (isset($_POST['add_book'])) {
        try {
            $pdo->beginTransaction();
            
            // Extract and validate data
            $isbn = trim($_POST['isbn']);
            $title = trim($_POST['title']);
            $publisher_id = (int)$_POST['publisher_id'];
            $publication_year = $_POST['publication_year'] ?: null;
            $price = (float)$_POST['price'];
            $category = trim($_POST['category']);
            $stock_quantity = (int)$_POST['stock_quantity'];
            $threshold = (int)$_POST['threshold'];
            
            // Validate ISBN (simple check)
            if (!preg_match('/^\d{10}(\d{3})?$/', $isbn)) {
                throw new Exception('Invalid ISBN format. Use 10 or 13 digits.');
            }
            
            // Check if ISBN already exists
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM Books WHERE isbn = ?");
            $stmt->execute([$isbn]);
            if ($stmt->fetchColumn() > 0) {
                throw new Exception('ISBN already exists in the database.');
            }
            
            // Insert book
            $stmt = $pdo->prepare("
                INSERT INTO Books (isbn, title, publisher_id, publication_year, 
                                  price, category, stock_quantity, threshold)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $isbn, $title, $publisher_id, $publication_year,
                $price, $category, $stock_quantity, $threshold
            ]);
            
            // Handle authors
            if (isset($_POST['authors']) && is_array($_POST['authors'])) {
                foreach ($_POST['authors'] as $author_name) {
                    $author_name = trim($author_name);
                    if (empty($author_name)) continue;
                    
                    // Check if author exists
                    $stmt = $pdo->prepare("SELECT author_id FROM Authors WHERE name = ?");
                    $stmt->execute([$author_name]);
                    $author = $stmt->fetch();
                    
                    if (!$author) {
                        // Insert new author
                        $stmt = $pdo->prepare("INSERT INTO Authors (name) VALUES (?)");
                        $stmt->execute([$author_name]);
                        $author_id = $pdo->lastInsertId();
                    } else {
                        $author_id = $author['author_id'];
                    }
                    
                    // Link book to author
                    $stmt = $pdo->prepare("INSERT INTO Book_Authors (isbn, author_id) VALUES (?, ?)");
                    $stmt->execute([$isbn, $author_id]);
                }
            }
            
            $pdo->commit();
            $message = 'Book added successfully!';
            $message_type = 'success';
            
        } catch (Exception $e) {
            $pdo->rollBack();
            $message = 'Error adding book: ' . $e->getMessage();
            $message_type = 'error';
        }
    }
    
    // Update book
    if (isset($_POST['update_book'])) {
        try {
            $pdo->beginTransaction();
            
            $isbn = trim($_POST['isbn']);
            $title = trim($_POST['title']);
            $publisher_id = (int)$_POST['publisher_id'];
            $publication_year = $_POST['publication_year'] ?: null;
            $price = (float)$_POST['price'];
            $category = trim($_POST['category']);
            $stock_quantity = (int)$_POST['stock_quantity'];
            $threshold = (int)$_POST['threshold'];
            
            // Update book
            $stmt = $pdo->prepare("
                UPDATE Books 
                SET title = ?, publisher_id = ?, publication_year = ?, 
                    price = ?, category = ?, stock_quantity = ?, threshold = ?
                WHERE isbn = ?
            ");
            $stmt->execute([
                $title, $publisher_id, $publication_year,
                $price, $category, $stock_quantity, $threshold,
                $isbn
            ]);
            
            // Update authors (delete old, add new)
            $stmt = $pdo->prepare("DELETE FROM Book_Authors WHERE isbn = ?");
            $stmt->execute([$isbn]);
            
            if (isset($_POST['authors']) && is_array($_POST['authors'])) {
                foreach ($_POST['authors'] as $author_name) {
                    $author_name = trim($author_name);
                    if (empty($author_name)) continue;
                    
                    $stmt = $pdo->prepare("SELECT author_id FROM Authors WHERE name = ?");
                    $stmt->execute([$author_name]);
                    $author = $stmt->fetch();
                    
                    if (!$author) {
                        $stmt = $pdo->prepare("INSERT INTO Authors (name) VALUES (?)");
                        $stmt->execute([$author_name]);
                        $author_id = $pdo->lastInsertId();
                    } else {
                        $author_id = $author['author_id'];
                    }
                    
                    $stmt = $pdo->prepare("INSERT INTO Book_Authors (isbn, author_id) VALUES (?, ?)");
                    $stmt->execute([$isbn, $author_id]);
                }
            }
            
            $pdo->commit();
            $message = 'Book updated successfully!';
            $message_type = 'success';
            
        } catch (Exception $e) {
            $pdo->rollBack();
            $message = 'Error updating book: ' . $e->getMessage();
            $message_type = 'error';
        }
    }
    
    // Delete book
    if (isset($_POST['delete_book'])) {
        $isbn = trim($_POST['isbn']);
        
        try {
            // Check if book exists in sales
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM Sale_Items WHERE isbn = ?");
            $stmt->execute([$isbn]);
            $sale_count = $stmt->fetchColumn();
            
            // Check if book exists in replenishment orders
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM Replenishment_Orders WHERE isbn = ?");
            $stmt->execute([$isbn]);
            $order_count = $stmt->fetchColumn();
            
            // Check if book exists in cart items
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM Cart_Items WHERE isbn = ?");
            $stmt->execute([$isbn]);
            $cart_count = $stmt->fetchColumn();
            
            if ($sale_count > 0 || $order_count > 0 || $cart_count > 0) {
                $message = "Cannot delete book with ISBN $isbn because it has associated records in sales, orders, or carts.";
                $message_type = 'error';
            } else {
                // Delete book (cascades to Book_Authors due to ON DELETE CASCADE)
                $stmt = $pdo->prepare("DELETE FROM Books WHERE isbn = ?");
                $stmt->execute([$isbn]);
                
                if ($stmt->rowCount() > 0) {
                    $message = 'Book deleted successfully!';
                    $message_type = 'success';
                } else {
                    $message = 'Book not found.';
                    $message_type = 'error';
                }
            }
            
        } catch (Exception $e) {
            $message = 'Error deleting book: ' . $e->getMessage();
            $message_type = 'error';
        }
    }
}

// Handle search and pagination
$search = $_GET['search'] ?? '';
$category = $_GET['category'] ?? '';
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 20;
$offset = ($page - 1) * $limit;

// Build query for books
$query = "
    SELECT b.*, p.name as publisher_name,
           GROUP_CONCAT(a.name SEPARATOR ', ') as authors
    FROM Books b
    LEFT JOIN Publishers p ON b.publisher_id = p.publisher_id
    LEFT JOIN Book_Authors ba ON b.isbn = ba.isbn
    LEFT JOIN Authors a ON ba.author_id = a.author_id
";

$where = [];
$params = [];

if (!empty($search)) {
    $where[] = "(b.title LIKE ? OR b.isbn LIKE ? OR p.name LIKE ?)";
    $search_param = "%$search%";
    $params = array_merge($params, [$search_param, $search_param, $search_param]);
}

if (!empty($category)) {
    $where[] = "b.category = ?";
    $params[] = $category;
}

if (!empty($where)) {
    $query .= " WHERE " . implode(" AND ", $where);
}

$query .= " GROUP BY b.isbn ORDER BY b.added_date DESC";

// Get total count for pagination
$count_query = "SELECT COUNT(DISTINCT b.isbn) as total FROM Books b 
                LEFT JOIN Publishers p ON b.publisher_id = p.publisher_id";
if (!empty($where)) {
    $count_query .= " WHERE " . implode(" AND ", $where);
}

$stmt = $pdo->prepare($count_query);
$stmt->execute($params);
$total_count = $stmt->fetchColumn();
$total_pages = ceil($total_count / $limit);

// Get books for current page
$query .= " LIMIT ? OFFSET ?";
$params[] = $limit;
$params[] = $offset;

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$books = $stmt->fetchAll();

// Get all publishers for dropdowns
$publishers = $pdo->query("SELECT publisher_id, name FROM Publishers ORDER BY name")->fetchAll();

// Get all categories
$categories = $pdo->query("SELECT DISTINCT category FROM Books ORDER BY category")->fetchAll();

// Check if editing a specific book
$edit_book = null;
if (isset($_GET['edit'])) {
    $isbn = trim($_GET['edit']);
    $stmt = $pdo->prepare("
        SELECT b.*, GROUP_CONCAT(a.name SEPARATOR ', ') as authors
        FROM Books b
        LEFT JOIN Book_Authors ba ON b.isbn = ba.isbn
        LEFT JOIN Authors a ON ba.author_id = a.author_id
        WHERE b.isbn = ?
        GROUP BY b.isbn
    ");
    $stmt->execute([$isbn]);
    $edit_book = $stmt->fetch();
}

// Get stock alert count
$low_stock_count = $pdo->query("SELECT COUNT(*) FROM Books WHERE stock_quantity < threshold")->fetchColumn();

// Helper functions
function money($v) {
    return number_format((float)$v, 2);
}

function getStockColor($stock, $threshold) {
    if ($stock == 0) return 'danger';
    if ($stock < $threshold) return 'warning';
    return 'success';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Books | OnlineBookstore Admin</title>
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Select2 for better dropdowns -->
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    
    <!-- Custom CSS -->
    <style>
        :root {
            --primary: #4361ee;
            --secondary: #6c757d;
            --success: #2ecc71;
            --danger: #e74c3c;
            --warning: #f39c12;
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
        }

        /* Header */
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
            padding: 8px 16px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-weight: 600;
            text-decoration: none;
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
            background: #3a56d4;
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

        .btn-outline {
            background: transparent;
            border: 1px solid var(--primary);
            color: var(--primary);
        }

        /* Main Container */
        .container {
            max-width: 1400px;
            margin: 20px auto;
            padding: 0 20px;
        }

        /* Message Alert */
        .alert {
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            border-left: 4px solid;
        }

        .alert-success {
            background: #d4edda;
            border-color: var(--success);
            color: #155724;
        }

        .alert-error {
            background: #f8d7da;
            border-color: var(--danger);
            color: #721c24;
        }

        .alert-warning {
            background: #fff3cd;
            border-color: var(--warning);
            color: #856404;
        }

        /* Search and Filter */
        .search-section {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            margin-bottom: 20px;
        }

        .search-form {
            display: grid;
            grid-template-columns: 1fr 1fr auto auto;
            gap: 15px;
            align-items: end;
        }

        @media (max-width: 768px) {
            .search-form {
                grid-template-columns: 1fr;
            }
        }

        .form-group {
            display: flex;
            flex-direction: column;
        }

        .form-group label {
            margin-bottom: 5px;
            font-weight: 600;
            color: var(--dark);
            font-size: 0.9rem;
        }

        .form-control {
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 1rem;
            transition: border-color 0.3s;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(67, 97, 238, 0.1);
        }

        /* Book Form Modal */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 1000;
            justify-content: center;
            align-items: center;
        }

        .modal.show {
            display: flex;
        }

        .modal-content {
            background: white;
            width: 90%;
            max-width: 800px;
            max-height: 90vh;
            overflow-y: auto;
            border-radius: 10px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
        }

        .modal-header {
            padding: 20px;
            border-bottom: 1px solid #eee;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .modal-header h2 {
            color: var(--dark);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .modal-body {
            padding: 20px;
        }

        .modal-footer {
            padding: 20px;
            border-top: 1px solid #eee;
            display: flex;
            justify-content: flex-end;
            gap: 10px;
        }

        .close-btn {
            background: none;
            border: none;
            font-size: 1.5rem;
            cursor: pointer;
            color: var(--secondary);
        }

        /* Books Table */
        .table-container {
            background: white;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            margin-bottom: 30px;
        }

        .table-header {
            padding: 15px 20px;
            background: #f8f9fa;
            border-bottom: 1px solid #eee;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .table-header h3 {
            color: var(--dark);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .table-responsive {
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
            border-bottom: 2px solid #eee;
        }

        td {
            padding: 15px;
            border-bottom: 1px solid #eee;
            vertical-align: top;
        }

        tbody tr:hover {
            background: #f8f9fa;
        }

        .stock-badge {
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 0.8rem;
            font-weight: 600;
            display: inline-block;
        }

        .stock-badge.low {
            background: #fff3cd;
            color: #856404;
        }

        .stock-badge.out {
            background: #f8d7da;
            color: #721c24;
        }

        .stock-badge.good {
            background: #d4edda;
            color: #155724;
        }

        .action-buttons {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .action-btn {
            padding: 5px 10px;
            border-radius: 4px;
            text-decoration: none;
            font-size: 0.85rem;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            transition: all 0.2s;
        }

        .action-btn.edit {
            background: #e3f2fd;
            color: #1976d2;
        }

        .action-btn.edit:hover {
            background: #bbdefb;
        }

        .action-btn.delete {
            background: #ffebee;
            color: #d32f2f;
        }

        .action-btn.delete:hover {
            background: #ffcdd2;
        }

        .action-btn.view {
            background: #e8f5e9;
            color: #388e3c;
        }

        .action-btn.view:hover {
            background: #c8e6c9;
        }

        /* Pagination */
        .pagination {
            display: flex;
            justify-content: center;
            gap: 5px;
            margin-top: 20px;
        }

        .page-item {
            list-style: none;
        }

        .page-link {
            padding: 8px 12px;
            border: 1px solid #ddd;
            border-radius: 4px;
            color: var(--primary);
            text-decoration: none;
            transition: all 0.3s;
        }

        .page-link:hover {
            background: #f8f9fa;
        }

        .page-item.active .page-link {
            background: var(--primary);
            color: white;
            border-color: var(--primary);
        }

        .page-item.disabled .page-link {
            color: #6c757d;
            pointer-events: none;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .header {
                flex-direction: column;
                gap: 15px;
                padding: 15px;
            }
            
            .header-actions {
                width: 100%;
                justify-content: space-between;
            }
            
            .container {
                padding: 0 15px;
            }
            
            .action-buttons {
                flex-direction: column;
            }
        }

        /* Authors input */
        .authors-container {
            margin-bottom: 15px;
        }

        .author-tag {
            display: inline-flex;
            align-items: center;
            background: #e3f2fd;
            padding: 5px 10px;
            border-radius: 20px;
            margin: 5px;
            font-size: 0.9rem;
        }

        .author-tag button {
            background: none;
            border: none;
            margin-left: 5px;
            cursor: pointer;
            color: #666;
        }

        /* Stats Cards */
        .stats-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }

        .stat-card {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .stat-card i {
            font-size: 2rem;
            color: var(--primary);
        }

        .stat-info h3 {
            font-size: 1.8rem;
            color: var(--dark);
            margin-bottom: 5px;
        }

        .stat-info p {
            color: var(--secondary);
            font-size: 0.9rem;
        }
    </style>
</head>
<body>
    <!-- Header -->
    <div class="header">
        <h1><i class="fas fa-book"></i> Manage Books</h1>
        <div class="header-actions">
            <a href="admin_dashboard.php" class="btn btn-outline">
                <i class="fas fa-arrow-left"></i> Back to Dashboard
            </a>
            <button class="btn btn-primary" onclick="showAddBookModal()">
                <i class="fas fa-plus"></i> Add New Book
            </button>
        </div>
    </div>

    <!-- Main Container -->
    <div class="container">
        <!-- Stats Cards -->
        <div class="stats-cards">
            <div class="stat-card">
                <i class="fas fa-book-open"></i>
                <div class="stat-info">
                    <h3><?= number_format($total_count) ?></h3>
                    <p>Total Books</p>
                </div>
            </div>
            <div class="stat-card">
                <i class="fas fa-exclamation-triangle"></i>
                <div class="stat-info">
                    <h3><?= $low_stock_count ?></h3>
                    <p>Low Stock Books</p>
                </div>
            </div>
            <div class="stat-card">
                <i class="fas fa-layer-group"></i>
                <div class="stat-info">
                    <h3><?= count($categories) ?></h3>
                    <p>Categories</p>
                </div>
            </div>
        </div>

        <!-- Message Alert -->
        <?php if ($message): ?>
        <div class="alert alert-<?= $message_type ?>">
            <?= htmlspecialchars($message) ?>
        </div>
        <?php endif; ?>

        <!-- Search and Filter -->
        <div class="search-section">
            <form method="GET" class="search-form">
                <div class="form-group">
                    <label for="search"><i class="fas fa-search"></i> Search Books</label>
                    <input type="text" id="search" name="search" class="form-control" 
                           placeholder="Search by title, ISBN, or publisher..." 
                           value="<?= htmlspecialchars($search) ?>">
                </div>
                
                <div class="form-group">
                    <label for="category"><i class="fas fa-filter"></i> Category</label>
                    <select id="category" name="category" class="form-control">
                        <option value="">All Categories</option>
                        <?php foreach ($categories as $cat): ?>
                        <option value="<?= htmlspecialchars($cat['category']) ?>" 
                                <?= $category == $cat['category'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($cat['category']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-filter"></i> Filter
                </button>
                
                <?php if ($search || $category): ?>
                <a href="manage_books.php" class="btn btn-outline">
                    <i class="fas fa-times"></i> Clear
                </a>
                <?php endif; ?>
            </form>
        </div>

        <!-- Books Table -->
        <div class="table-container">
            <div class="table-header">
                <h3><i class="fas fa-list"></i> Book List</h3>
                <div class="table-actions">
                    <span class="small-muted">Showing <?= count($books) ?> of <?= $total_count ?> books</span>
                </div>
            </div>
            
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>ISBN</th>
                            <th>Title</th>
                            <th>Authors</th>
                            <th>Publisher</th>
                            <th>Category</th>
                            <th>Price</th>
                            <th>Stock</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($books)): ?>
                        <tr>
                            <td colspan="9" style="text-align: center; padding: 40px;">
                                <i class="fas fa-book" style="font-size: 3rem; color: #ddd; margin-bottom: 10px; display: block;"></i>
                                <h3 style="color: #666; margin-bottom: 10px;">No books found</h3>
                                <p style="color: #999;"><?= $search || $category ? 'Try a different search or filter.' : 'Add your first book using the button above.' ?></p>
                            </td>
                        </tr>
                        <?php else: ?>
                            <?php foreach ($books as $book): ?>
                            <tr>
                                <td><code><?= htmlspecialchars($book['isbn']) ?></code></td>
                                <td>
                                    <strong><?= htmlspecialchars($book['title']) ?></strong><br>
                                    <small style="color: #666;">Year: <?= $book['publication_year'] ?: 'N/A' ?></small>
                                </td>
                                <td>
                                    <?php if ($book['authors']): ?>
                                        <?= htmlspecialchars($book['authors']) ?>
                                    <?php else: ?>
                                        <span style="color: #999; font-style: italic;">No authors</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars($book['publisher_name'] ?? 'N/A') ?></td>
                                <td>
                                    <span style="background: #e3f2fd; padding: 3px 8px; border-radius: 4px; font-size: 0.85rem;">
                                        <?= htmlspecialchars($book['category']) ?>
                                    </span>
                                </td>
                                <td><strong>$<?= money($book['price']) ?></strong></td>
                                <td>
                                    <div style="display: flex; align-items: center; gap: 10px;">
                                        <span><?= $book['stock_quantity'] ?></span>
                                        <small style="color: #666;">Threshold: <?= $book['threshold'] ?></small>
                                    </div>
                                </td>
                                <td>
                                    <?php
                                    $stock_class = getStockColor($book['stock_quantity'], $book['threshold']);
                                    $stock_text = '';
                                    if ($book['stock_quantity'] == 0) $stock_text = 'Out of Stock';
                                    elseif ($book['stock_quantity'] < $book['threshold']) $stock_text = 'Low Stock';
                                    else $stock_text = 'In Stock';
                                    ?>
                                    <span class="stock-badge <?= $stock_class ?>">
                                        <?= $stock_text ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="action-buttons">
                                        <a href="?edit=<?= urlencode($book['isbn']) ?>#edit-modal" 
                                           class="action-btn edit">
                                            <i class="fas fa-edit"></i> Edit
                                        </a>
                                        <a href="#" onclick="confirmDelete('<?= $book['isbn'] ?>', '<?= addslashes($book['title']) ?>')" 
                                           class="action-btn delete">
                                            <i class="fas fa-trash"></i> Delete
                                        </a>
                                        <a href="book_details.php?isbn=<?= urlencode($book['isbn']) ?>" 
                                           class="action-btn view">
                                            <i class="fas fa-eye"></i> View
                                        </a>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Pagination -->
        <?php if ($total_pages > 1): ?>
        <ul class="pagination">
            <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                <a class="page-link" href="?page=<?= $page-1 ?>&search=<?= urlencode($search) ?>&category=<?= urlencode($category) ?>">
                    &laquo; Previous
                </a>
            </li>
            
            <?php for ($i = 1; $i <= min($total_pages, 10); $i++): ?>
            <li class="page-item <?= $i == $page ? 'active' : '' ?>">
                <a class="page-link" href="?page=<?= $i ?>&search=<?= urlencode($search) ?>&category=<?= urlencode($category) ?>">
                    <?= $i ?>
                </a>
            </li>
            <?php endfor; ?>
            
            <?php if ($total_pages > 10): ?>
            <li class="page-item disabled"><span class="page-link">...</span></li>
            <li class="page-item">
                <a class="page-link" href="?page=<?= $total_pages ?>&search=<?= urlencode($search) ?>&category=<?= urlencode($category) ?>">
                    <?= $total_pages ?>
                </a>
            </li>
            <?php endif; ?>
            
            <li class="page-item <?= $page >= $total_pages ? 'disabled' : '' ?>">
                <a class="page-link" href="?page=<?= $page+1 ?>&search=<?= urlencode($search) ?>&category=<?= urlencode($category) ?>">
                    Next &raquo;
                </a>
            </li>
        </ul>
        <?php endif; ?>
    </div>

    <!-- Add/Edit Book Modal -->
    <div id="bookModal" class="modal <?= $edit_book ? 'show' : '' ?>">
        <div class="modal-content">
            <div class="modal-header">
                <h2>
                    <i class="fas <?= $edit_book ? 'fa-edit' : 'fa-plus' ?>"></i>
                    <?= $edit_book ? 'Edit Book' : 'Add New Book' ?>
                </h2>
                <button class="close-btn" onclick="closeModal()">&times;</button>
            </div>
            
            <form method="POST" id="bookForm">
                <div class="modal-body">
                    <input type="hidden" name="isbn" value="<?= $edit_book ? htmlspecialchars($edit_book['isbn']) : '' ?>">
                    
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px;">
                        <div class="form-group">
                            <label for="isbn_input">ISBN *</label>
                            <input type="text" id="isbn_input" name="isbn_input" class="form-control" 
                                   value="<?= $edit_book ? htmlspecialchars($edit_book['isbn']) : '' ?>"
                                   required <?= $edit_book ? 'readonly' : '' ?>>
                            <small style="color: #666;">10 or 13 digits</small>
                        </div>
                        
                        <div class="form-group">
                            <label for="title">Title *</label>
                            <input type="text" id="title" name="title" class="form-control" 
                                   value="<?= $edit_book ? htmlspecialchars($edit_book['title']) : '' ?>" required>
                        </div>
                    </div>
                    
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px;">
                        <div class="form-group">
                            <label for="publisher_id">Publisher *</label>
                            <select id="publisher_id" name="publisher_id" class="form-control" required>
                                <option value="">Select Publisher</option>
                                <?php foreach ($publishers as $pub): ?>
                                <option value="<?= $pub['publisher_id'] ?>"
                                    <?= ($edit_book && $edit_book['publisher_id'] == $pub['publisher_id']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($pub['name']) ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                            <small><a href="manage_publishers.php">Manage publishers</a></small>
                        </div>
                        
                        <div class="form-group">
                            <label for="publication_year">Publication Year</label>
                            <input type="number" id="publication_year" name="publication_year" 
                                   class="form-control" min="1000" max="<?= date('Y') + 5 ?>"
                                   value="<?= $edit_book ? htmlspecialchars($edit_book['publication_year']) : '' ?>">
                        </div>
                    </div>
                    
                    <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 20px; margin-bottom: 20px;">
                        <div class="form-group">
                            <label for="price">Price ($) *</label>
                            <input type="number" id="price" name="price" class="form-control" 
                                   step="0.01" min="0" required
                                   value="<?= $edit_book ? htmlspecialchars($edit_book['price']) : '0.00' ?>">
                        </div>
                        
                        <div class="form-group">
                            <label for="category">Category *</label>
                            <input type="text" id="category" name="category" class="form-control" 
                                   list="categories" required
                                   value="<?= $edit_book ? htmlspecialchars($edit_book['category']) : '' ?>">
                            <datalist id="categories">
                                <?php foreach ($categories as $cat): ?>
                                <option value="<?= htmlspecialchars($cat['category']) ?>">
                                <?php endforeach; ?>
                            </datalist>
                        </div>
                        
                        <div class="form-group">
                            <label for="stock_quantity">Stock Quantity *</label>
                            <input type="number" id="stock_quantity" name="stock_quantity" 
                                   class="form-control" min="0" required
                                   value="<?= $edit_book ? htmlspecialchars($edit_book['stock_quantity']) : '0' ?>">
                        </div>
                    </div>
                    
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px;">
                        <div class="form-group">
                            <label for="threshold">Reorder Threshold *</label>
                            <input type="number" id="threshold" name="threshold" 
                                   class="form-control" min="0" required
                                   value="<?= $edit_book ? htmlspecialchars($edit_book['threshold']) : '5' ?>">
                            <small style="color: #666;">Alert when stock goes below this number</small>
                        </div>
                        
                        <div class="form-group">
                            <label>Authors (separate with commas)</label>
                            <textarea id="authors_input" name="authors_input" class="form-control" 
                                      rows="3" placeholder="e.g., John Smith, Jane Doe"><?php 
                                if ($edit_book && $edit_book['authors']) {
                                    echo htmlspecialchars($edit_book['authors']);
                                }
                            ?></textarea>
                            <input type="hidden" id="authors" name="authors[]">
                        </div>
                    </div>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="closeModal()">Cancel</button>
                    <?php if ($edit_book): ?>
                    <button type="submit" name="update_book" class="btn btn-success">
                        <i class="fas fa-save"></i> Update Book
                    </button>
                    <?php else: ?>
                    <button type="submit" name="add_book" class="btn btn-primary">
                        <i class="fas fa-plus"></i> Add Book
                    </button>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div id="deleteModal" class="modal">
        <div class="modal-content" style="max-width: 500px;">
            <div class="modal-header">
                <h2><i class="fas fa-exclamation-triangle"></i> Confirm Delete</h2>
                <button class="close-btn" onclick="closeDeleteModal()">&times;</button>
            </div>
            
            <form method="POST" id="deleteForm">
                <div class="modal-body">
                    <input type="hidden" name="isbn" id="delete_isbn">
                    <p>Are you sure you want to delete the book "<strong id="delete_title"></strong>" (ISBN: <code id="delete_isbn_display"></code>)?</p>
                    <p style="color: var(--danger);">
                        <i class="fas fa-exclamation-circle"></i> 
                        Warning: This action cannot be undone. The book will be permanently removed from the database.
                    </p>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="closeDeleteModal()">Cancel</button>
                    <button type="submit" name="delete_book" class="btn btn-danger">
                        <i class="fas fa-trash"></i> Delete Book
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- JavaScript -->
    <script>
        // Modal functions
        function showAddBookModal() {
            document.getElementById('bookModal').classList.add('show');
            document.getElementById('bookForm').reset();
            document.getElementById('isbn_input').readOnly = false;
        }
        
        function closeModal() {
            document.getElementById('bookModal').classList.remove('show');
            // Remove edit parameter from URL
            const url = new URL(window.location);
            url.searchParams.delete('edit');
            window.history.replaceState({}, '', url);
        }
        
        function closeDeleteModal() {
            document.getElementById('deleteModal').classList.remove('show');
        }
        
        // Delete confirmation
        function confirmDelete(isbn, title) {
            document.getElementById('delete_isbn').value = isbn;
            document.getElementById('delete_isbn_display').textContent = isbn;
            document.getElementById('delete_title').textContent = title;
            document.getElementById('deleteModal').classList.add('show');
            return false;
        }
        
        // Process authors input
        function processAuthors() {
            const input = document.getElementById('authors_input');
            const authors = input.value.split(',').map(a => a.trim()).filter(a => a);
            document.getElementById('authors').value = authors.join(',');
        }
        
        // Validate ISBN format
        function validateISBN(isbn) {
            const cleaned = isbn.replace(/[-\s]/g, '');
            return /^\d{10}(\d{3})?$/.test(cleaned);
        }
        
        // Form validation
        document.getElementById('bookForm')?.addEventListener('submit', function(e) {
            const isbnInput = document.getElementById('isbn_input');
            if (!validateISBN(isbnInput.value)) {
                e.preventDefault();
                alert('Please enter a valid ISBN (10 or 13 digits).');
                isbnInput.focus();
                return false;
            }
            
            processAuthors();
            return true;
        });
        
        // Auto-focus search on page load if search is active
        <?php if ($search): ?>
        document.addEventListener('DOMContentLoaded', function() {
            document.getElementById('search').focus();
        });
        <?php endif; ?>
        
        // Auto-open edit modal if editing
        <?php if ($edit_book): ?>
        document.addEventListener('DOMContentLoaded', function() {
            document.getElementById('bookModal').classList.add('show');
        });
        <?php endif; ?>
    </script>
</body>
</html>