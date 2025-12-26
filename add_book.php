<?php
// add_book.php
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

// Fetch data for dropdowns
$publishers = $pdo->query("SELECT publisher_id, name FROM Publishers ORDER BY name")->fetchAll();
$authors = $pdo->query("SELECT author_id, name FROM Authors ORDER BY name")->fetchAll();

// Handle form submission
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $pdo->beginTransaction();
        
        // Get form data
        $isbn = trim($_POST['isbn'] ?? '');
        $title = trim($_POST['title'] ?? '');
        $publisher_id = $_POST['publisher_id'] ?? '';
        $publication_year = $_POST['publication_year'] ?? '';
        $price = $_POST['price'] ?? 0;
        $category = $_POST['category'] ?? '';
        $stock_quantity = $_POST['stock_quantity'] ?? 0;
        $threshold = $_POST['threshold'] ?? 5;
        $author_ids = $_POST['author_ids'] ?? [];
        
        // Validate required fields
        if (empty($isbn) || empty($title) || empty($publisher_id) || empty($category)) {
            throw new Exception("Please fill in all required fields.");
        }
        
        // Validate ISBN format (13 digits)
        if (!preg_match('/^\d{13}$/', $isbn)) {
            throw new Exception("ISBN must be exactly 13 digits.");
        }
        
        // Check if ISBN already exists
        $check_stmt = $pdo->prepare("SELECT COUNT(*) as count FROM Books WHERE isbn = ?");
        $check_stmt->execute([$isbn]);
        if ($check_stmt->fetch()['count'] > 0) {
            throw new Exception("A book with this ISBN already exists.");
        }
        
        // Insert the book
        $stmt = $pdo->prepare("
            INSERT INTO Books (
                isbn, title, publisher_id, publication_year, 
                price, category, stock_quantity, threshold
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        
        $stmt->execute([
            $isbn, $title, $publisher_id, $publication_year,
            $price, $category, $stock_quantity, $threshold
        ]);
        
        // Handle authors
        if (!empty($author_ids)) {
            foreach ($author_ids as $author_id) {
                $stmt = $pdo->prepare("
                    INSERT INTO Book_Authors (isbn, author_id) 
                    VALUES (?, ?)
                ");
                $stmt->execute([$isbn, $author_id]);
            }
        }
        
        $pdo->commit();
        $message = "Book '$title' added successfully!";
        
        // Reset form (optional)
        $_POST = [];
        
    } catch (Exception $e) {
        $pdo->rollBack();
        $error = "Error adding book: " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add New Book | OnlineBookstore Admin</title>
    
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
            max-width: 800px;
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
        
        .form-group label.required:after {
            content: " *";
            color: var(--danger);
        }
        
        .form-control {
            padding: 12px 15px;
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
        
        .form-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 20px;
        }
        
        .form-hint {
            font-size: 0.85rem;
            color: var(--secondary);
            margin-top: 5px;
            display: block;
        }
        
        .checkbox-group {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
            gap: 10px;
            margin-top: 10px;
        }
        
        .checkbox-item {
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .checkbox-item input[type="checkbox"] {
            width: 18px;
            height: 18px;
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
            
            .form-row {
                grid-template-columns: 1fr;
            }
            
            .checkbox-group {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <!-- Header -->
    <div class="header">
        <h1><i class="fas fa-book-medical"></i> Add New Book</h1>
        <div class="header-actions">
            <a href="manage_inventory.php" class="btn btn-outline">
                <i class="fas fa-arrow-left"></i> Back to Inventory
            </a>
            <a href="admin_dashboard.php" class="btn btn-outline">
                <i class="fas fa-home"></i> Dashboard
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

        <!-- Add Book Form -->
        <div class="card">
            <div class="card-header">
                <h2><i class="fas fa-edit"></i> Book Information</h2>
            </div>
            <div class="card-body">
                <form method="POST" id="addBookForm">
                    <div class="form-row">
                        <div class="form-group">
                            <label for="isbn" class="required">ISBN (13 digits)</label>
                            <input type="text" id="isbn" name="isbn" class="form-control" 
                                   value="<?= htmlspecialchars($_POST['isbn'] ?? '') ?>" 
                                   placeholder="Enter 13-digit ISBN" required 
                                   pattern="\d{13}" maxlength="13">
                            <span class="form-hint">Must be exactly 13 digits</span>
                        </div>
                        
                        <div class="form-group">
                            <label for="title" class="required">Book Title</label>
                            <input type="text" id="title" name="title" class="form-control" 
                                   value="<?= htmlspecialchars($_POST['title'] ?? '') ?>" 
                                   placeholder="Enter book title" required>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="publisher_id" class="required">Publisher</label>
                            <select id="publisher_id" name="publisher_id" class="form-control" required>
                                <option value="">Select Publisher</option>
                                <?php foreach ($publishers as $publisher): ?>
                                    <option value="<?= $publisher['publisher_id'] ?>" 
                                        <?= ($_POST['publisher_id'] ?? '') == $publisher['publisher_id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($publisher['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <span class="form-hint">
                                <a href="add_publisher.php" style="color: var(--primary); text-decoration: none;">
                                    <i class="fas fa-plus"></i> Add new publisher
                                </a>
                            </span>
                        </div>
                        
                        <div class="form-group">
                            <label for="publication_year">Publication Year</label>
                            <input type="number" id="publication_year" name="publication_year" class="form-control" 
                                   value="<?= htmlspecialchars($_POST['publication_year'] ?? '') ?>" 
                                   min="1000" max="<?= date('Y') + 1 ?>" 
                                   placeholder="YYYY">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="price" class="required">Price ($)</label>
                            <input type="number" id="price" name="price" class="form-control" 
                                   value="<?= htmlspecialchars($_POST['price'] ?? '0.00') ?>" 
                                   step="0.01" min="0" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="category" class="required">Category</label>
                            <select id="category" name="category" class="form-control" required>
                                <option value="">Select Category</option>
                                <option value="Science" <?= ($_POST['category'] ?? '') == 'Science' ? 'selected' : '' ?>>Science</option>
                                <option value="Art" <?= ($_POST['category'] ?? '') == 'Art' ? 'selected' : '' ?>>Art</option>
                                <option value="Religion" <?= ($_POST['category'] ?? '') == 'Religion' ? 'selected' : '' ?>>Religion</option>
                                <option value="History" <?= ($_POST['category'] ?? '') == 'History' ? 'selected' : '' ?>>History</option>
                                <option value="Geography" <?= ($_POST['category'] ?? '') == 'Geography' ? 'selected' : '' ?>>Geography</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="stock_quantity" class="required">Initial Stock</label>
                            <input type="number" id="stock_quantity" name="stock_quantity" class="form-control" 
                                   value="<?= htmlspecialchars($_POST['stock_quantity'] ?? '0') ?>" 
                                   min="0" required>
                            <span class="form-hint">Initial quantity in stock</span>
                        </div>
                        
                        <div class="form-group">
                            <label for="threshold" class="required">Reorder Threshold</label>
                            <input type="number" id="threshold" name="threshold" class="form-control" 
                                   value="<?= htmlspecialchars($_POST['threshold'] ?? '5') ?>" 
                                   min="0" required>
                            <span class="form-hint">Minimum stock level before reorder</span>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="author_ids">Authors</label>
                        <div class="checkbox-group">
                            <?php foreach ($authors as $author): ?>
                                <div class="checkbox-item">
                                    <input type="checkbox" id="author_<?= $author['author_id'] ?>" 
                                           name="author_ids[]" value="<?= $author['author_id'] ?>"
                                           <?= in_array($author['author_id'], $_POST['author_ids'] ?? []) ? 'checked' : '' ?>>
                                    <label for="author_<?= $author['author_id'] ?>">
                                        <?= htmlspecialchars($author['name']) ?>
                                    </label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <span class="form-hint">
                            <a href="add_author.php" style="color: var(--primary); text-decoration: none;">
                                <i class="fas fa-plus"></i> Add new author
                            </a>
                        </span>
                    </div>
                    
                    <div style="display: flex; gap: 15px; margin-top: 30px;">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> Add Book
                        </button>
                        <button type="reset" class="btn btn-outline">
                            <i class="fas fa-redo"></i> Reset Form
                        </button>
                        <a href="manage_inventory.php" class="btn btn-outline">
                            <i class="fas fa-times"></i> Cancel
                        </a>
                    </div>
                </form>
            </div>
        </div>

        <!-- Quick Help Card -->
        <div class="card">
            <div class="card-header">
                <h2><i class="fas fa-info-circle"></i> Quick Help</h2>
            </div>
            <div class="card-body">
                <div style="color: var(--secondary);">
                    <p><strong>📚 About ISBN:</strong> Must be exactly 13 digits. You can find ISBN on the back cover or copyright page.</p>
                    <p><strong>💰 Price:</strong> Enter the selling price in dollars (e.g., 29.99).</p>
                    <p><strong>📦 Threshold:</strong> When stock drops below this number, automatic replenishment orders are created.</p>
                    <p><strong>👥 Authors:</strong> A book can have multiple authors. Select all that apply.</p>
                    <p><strong>⚠️ Required Fields:</strong> All fields marked with * are required.</p>
                </div>
            </div>
        </div>

        <!-- Footer -->
        <div class="footer">
            <p>OnlineBookstore Book Management &copy; <?= date('Y') ?></p>
            <p><i class="fas fa-book"></i> Add books to expand your inventory</p>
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

        // Form validation
        document.getElementById('addBookForm').addEventListener('submit', function(e) {
            const isbn = document.getElementById('isbn').value;
            const price = document.getElementById('price').value;
            const stock = document.getElementById('stock_quantity').value;
            const threshold = document.getElementById('threshold').value;
            
            // Validate ISBN
            if (!/^\d{13}$/.test(isbn)) {
                alert('ISBN must be exactly 13 digits.');
                e.preventDefault();
                return false;
            }
            
            // Validate price
            if (parseFloat(price) < 0) {
                alert('Price cannot be negative.');
                e.preventDefault();
                return false;
            }
            
            // Validate stock and threshold
            if (parseInt(stock) < 0 || parseInt(threshold) < 0) {
                alert('Stock and threshold must be positive numbers.');
                e.preventDefault();
                return false;
            }
            
            return true;
        });
    </script>
</body>
</html>