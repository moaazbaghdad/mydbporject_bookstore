<?php
// search_books.php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'customer') {
    header('Location: login.php');
    exit;
}

// Database connection
$dbHost = '127.0.0.1';
$dbName = 'OnlineBookstore';
$dbUser = 'root';
$dbPass = '';

try {
    $pdo = new PDO("mysql:host=$dbHost;dbname=$dbName;charset=utf8mb4", $dbUser, $dbPass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
    ]);
} catch (PDOException $e) {
    die("Connection failed: " . $e->getMessage());
}

// Get search parameters
$search = $_GET['search'] ?? '';
$category = $_GET['category'] ?? '';
$author = $_GET['author'] ?? '';
$publisher = $_GET['publisher'] ?? '';
$page = (int)($_GET['page'] ?? 1);
$limit = 12;
$offset = ($page - 1) * $limit;

// Build query
$where = "WHERE b.stock_quantity > 0";
$params = [];

if ($search) {
    $where .= " AND (b.title LIKE ? OR b.isbn LIKE ?)";
    $searchParam = "%$search%";
    $params[] = $searchParam;
    $params[] = $searchParam;
}

if ($category) {
    $where .= " AND b.category = ?";
    $params[] = $category;
}

if ($author) {
    $where .= " AND a.name LIKE ?";
    $params[] = "%$author%";
}

if ($publisher) {
    $where .= " AND p.name LIKE ?";
    $params[] = "%$publisher%";
}

// Get total count
$countQuery = "
    SELECT COUNT(DISTINCT b.isbn) as total 
    FROM Books b
    LEFT JOIN Book_Authors ba ON b.isbn = ba.isbn
    LEFT JOIN Authors a ON ba.author_id = a.author_id
    LEFT JOIN Publishers p ON b.publisher_id = p.publisher_id
    $where
";

$stmt = $pdo->prepare($countQuery);
$stmt->execute($params);
$total = $stmt->fetch()['total'];
$totalPages = ceil($total / $limit);

// Get books - FIXED: Don't add LIMIT/OFFSET to $params array
$query = "
    SELECT DISTINCT b.*, p.name as publisher_name,
           GROUP_CONCAT(DISTINCT a.name SEPARATOR ', ') as authors
    FROM Books b
    LEFT JOIN Book_Authors ba ON b.isbn = ba.isbn
    LEFT JOIN Authors a ON ba.author_id = a.author_id
    LEFT JOIN Publishers p ON b.publisher_id = p.publisher_id
    $where
    GROUP BY b.isbn
    ORDER BY b.title
    LIMIT :limit OFFSET :offset
";

$stmt = $pdo->prepare($query);

// Bind all search parameters
$paramIndex = 1;
foreach ($params as $param) {
    $stmt->bindValue($paramIndex, $param);
    $paramIndex++;
}

// Bind LIMIT and OFFSET as integers
$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

$stmt->execute();
$books = $stmt->fetchAll();

// Alternative approach if named parameters don't work:
if (empty($books)) {
    // Try with positional parameters
    $query = "
        SELECT DISTINCT b.*, p.name as publisher_name,
               GROUP_CONCAT(DISTINCT a.name SEPARATOR ', ') as authors
        FROM Books b
        LEFT JOIN Book_Authors ba ON b.isbn = ba.isbn
        LEFT JOIN Authors a ON ba.author_id = a.author_id
        LEFT JOIN Publishers p ON b.publisher_id = p.publisher_id
        $where
        GROUP BY b.isbn
        ORDER BY b.title
        LIMIT ? OFFSET ?
    ";
    
    $stmt = $pdo->prepare($query);
    
    // Combine all parameters
    $allParams = $params;
    $allParams[] = $limit;
    $allParams[] = $offset;
    
    // Execute with all parameters (this might still fail with MariaDB)
    $stmt->execute($allParams);
    $books = $stmt->fetchAll();
}

// Get categories for filter
$categories = $pdo->query("SELECT DISTINCT category FROM Books ORDER BY category")->fetchAll();

function money($v) {
    return number_format((float)$v, 2);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Search Books | OnlineBookstore</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: #4361ee;
            --secondary: #6c757d;
            --light: #f8f9fa;
            --dark: #2c3e50;
        }
        
        body {
            background-color: #f5f7fb;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        .header {
            background: white;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            padding: 15px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .logo {
            font-size: 1.5rem;
            font-weight: bold;
            color: var(--primary);
            text-decoration: none;
        }
        
        .nav-links {
            display: flex;
            gap: 20px;
            align-items: center;
        }
        
        .nav-links a {
            text-decoration: none;
            color: var(--dark);
            padding: 8px 15px;
            border-radius: 5px;
            transition: all 0.3s;
        }
        
        .nav-links a:hover, .nav-links a.active {
            background: var(--primary);
            color: white;
        }
        
        .container {
            max-width: 1400px;
            margin: 30px auto;
            padding: 0 20px;
        }
        
        .search-container {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
            margin-bottom: 30px;
        }
        
        .search-form {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            align-items: end;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--dark);
        }
        
        .form-group input, .form-group select {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 1rem;
        }
        
        .btn {
            background: var(--primary);
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 5px;
            cursor: pointer;
            font-size: 1rem;
        }
        
        .btn:hover {
            background: #3a56d4;
        }
        
        .book-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
            gap: 25px;
            margin-top: 20px;
        }
        
        .book-card {
            background: white;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
            transition: transform 0.3s;
        }
        
        .book-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 20px rgba(0,0,0,0.1);
        }
        
        .book-image {
            height: 200px;
            background: linear-gradient(135deg, #6a11cb 0%, #2575fc 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
        }
        
        .book-info {
            padding: 20px;
        }
        
        .book-title {
            font-weight: 600;
            font-size: 1.1rem;
            margin-bottom: 10px;
            height: 50px;
            overflow: hidden;
        }
        
        .book-authors {
            color: var(--secondary);
            font-size: 0.9rem;
            margin-bottom: 5px;
            height: 40px;
            overflow: hidden;
        }
        
        .book-details {
            display: flex;
            justify-content: space-between;
            margin-bottom: 15px;
            font-size: 0.9rem;
        }
        
        .book-category {
            background: #e9ecef;
            padding: 3px 8px;
            border-radius: 10px;
        }
        
        .book-price {
            color: var(--primary);
            font-weight: bold;
            font-size: 1.2rem;
        }
        
        .book-stock {
            font-size: 0.9rem;
            margin-bottom: 15px;
        }
        
        .in-stock { color: #28a745; }
        .low-stock { color: #ffc107; }
        .out-stock { color: #dc3545; }
        
        .pagination {
            display: flex;
            justify-content: center;
            gap: 10px;
            margin-top: 40px;
        }
        
        .page-link {
            padding: 8px 15px;
            border: 1px solid #ddd;
            border-radius: 5px;
            text-decoration: none;
            color: var(--dark);
        }
        
        .page-link.active {
            background: var(--primary);
            color: white;
            border-color: var(--primary);
        }
        
        .results-count {
            color: var(--secondary);
            margin-bottom: 20px;
        }
        
        .footer {
            text-align: center;
            padding: 20px;
            color: var(--secondary);
            border-top: 1px solid #eee;
            margin-top: 40px;
        }
    </style>
</head>
<body>
    <!-- Header -->
    <div class="header">
        <a href="customer_dashboard.php" class="logo">OnlineBookstore</a>
        
        <div class="nav-links">
            <a href="customer_dashboard.php"><i class="fas fa-home"></i> Dashboard</a>
            <a href="search_books.php" class="active"><i class="fas fa-search"></i> Search Books</a>
            <a href="shopping_cart.php"><i class="fas fa-shopping-cart"></i> Cart</a>
            <a href="past_orders.php"><i class="fas fa-history"></i> Orders</a>
            <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
        </div>
    </div>
    
    <!-- Main Content -->
    <div class="container">
        <h1 style="margin-bottom: 20px; color: var(--dark);">
            <i class="fas fa-search"></i> Search Books
        </h1>
        
        <!-- Search Form -->
        <div class="search-container">
            <form method="GET" action="search_books.php" class="search-form">
                <div class="form-group">
                    <label for="search"><i class="fas fa-search"></i> Search</label>
                    <input type="text" id="search" name="search" 
                           value="<?= htmlspecialchars($search) ?>" 
                           placeholder="Title or ISBN">
                </div>
                
                <div class="form-group">
                    <label for="category"><i class="fas fa-tag"></i> Category</label>
                    <select id="category" name="category">
                        <option value="">All Categories</option>
                        <?php foreach($categories as $cat): ?>
                        <option value="<?= $cat['category'] ?>" <?= $category == $cat['category'] ? 'selected' : '' ?>>
                            <?= $cat['category'] ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="author"><i class="fas fa-user-pen"></i> Author</label>
                    <input type="text" id="author" name="author" 
                           value="<?= htmlspecialchars($author) ?>" 
                           placeholder="Author name">
                </div>
                
                <div class="form-group">
                    <label for="publisher"><i class="fas fa-building"></i> Publisher</label>
                    <input type="text" id="publisher" name="publisher" 
                           value="<?= htmlspecialchars($publisher) ?>" 
                           placeholder="Publisher name">
                </div>
                
                <div class="form-group">
                    <button type="submit" class="btn">
                        <i class="fas fa-search"></i> Search
                    </button>
                    <a href="search_books.php" class="btn" style="background: var(--secondary); margin-left: 10px;">
                        <i class="fas fa-undo"></i> Clear
                    </a>
                </div>
            </form>
        </div>
        
        <!-- Results -->
        <div class="results-count">
            Found <?= $total ?> book(s)
        </div>
        
        <div class="book-grid">
            <?php foreach($books as $book): ?>
            <div class="book-card">
                <div class="book-image">
                    <i class="fas fa-book-open fa-4x"></i>
                </div>
                <div class="book-info">
                    <div class="book-title"><?= htmlspecialchars($book['title']) ?></div>
                    <div class="book-authors">By: <?= htmlspecialchars($book['authors'] ?? 'Unknown') ?></div>
                    
                    <div class="book-details">
                        <span class="book-category"><?= $book['category'] ?></span>
                        <span>ISBN: <?= $book['isbn'] ?></span>
                    </div>
                    
                    <div class="book-stock <?= $book['stock_quantity'] == 0 ? 'out-stock' : ($book['stock_quantity'] < 10 ? 'low-stock' : 'in-stock') ?>">
                        <i class="fas fa-box"></i> 
                        <?= $book['stock_quantity'] ?> in stock
                    </div>
                    
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 15px;">
                        <div class="book-price">$<?= money($book['price']) ?></div>
                        <?php if($book['stock_quantity'] > 0): ?>
                        <a href="add_to_cart.php?isbn=<?= $book['isbn'] ?>" class="btn">
                            <i class="fas fa-cart-plus"></i> Add to Cart
                        </a>
                        <?php else: ?>
                        <span style="color: #dc3545; font-size: 0.9rem;">Out of Stock</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
            
            <?php if(empty($books)): ?>
            <div style="grid-column: 1 / -1; text-align: center; padding: 50px;">
                <i class="fas fa-book fa-4x" style="color: #ddd; margin-bottom: 20px;"></i>
                <h3 style="color: var(--secondary);">No books found</h3>
                <p>Try adjusting your search criteria</p>
            </div>
            <?php endif; ?>
        </div>
        
        <!-- Pagination -->
        <?php if($totalPages > 1): ?>
        <div class="pagination">
            <?php if($page > 1): ?>
            <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>" class="page-link">
                <i class="fas fa-chevron-left"></i> Previous
            </a>
            <?php endif; ?>
            
            <?php for($i = 1; $i <= $totalPages; $i++): ?>
            <a href="?<?= http_build_query(array_merge($_GET, ['page' => $i])) ?>" 
               class="page-link <?= $i == $page ? 'active' : '' ?>">
                <?= $i ?>
            </a>
            <?php endfor; ?>
            
            <?php if($page < $totalPages): ?>
            <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>" class="page-link">
                Next <i class="fas fa-chevron-right"></i>
            </a>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
    
    <!-- Footer -->
    <div class="footer">
        OnlineBookstore &copy; <?= date('Y') ?>
    </div>
</body>
</html>