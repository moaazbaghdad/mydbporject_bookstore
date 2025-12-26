<?php
// add_to_cart.php
session_start();

// Check if user is logged in as customer
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'customer') {
    header('Location: login.php');
    exit;
}

if (!isset($_GET['isbn'])) {
    header('Location: search_books.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$isbn = $_GET['isbn'];
$quantity = isset($_GET['quantity']) ? (int)$_GET['quantity'] : 1;

if ($quantity < 1) {
    $quantity = 1;
}

// Database connection
$dbHost = '127.0.0.1';
$dbName = 'OnlineBookstore';
$dbUser = 'root';
$dbPass = '';

try {
    $pdo = new PDO("mysql:host=$dbHost;dbname=$dbName;charset=utf8mb4", $dbUser, $dbPass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

// Check if book exists and is in stock
$stmt = $pdo->prepare("SELECT title, stock_quantity, price FROM Books WHERE isbn = ?");
$stmt->execute([$isbn]);
$book = $stmt->fetch();

if (!$book) {
    $_SESSION['error'] = "Book not found.";
    header('Location: search_books.php');
    exit;
}

if ($book['stock_quantity'] < 1) {
    $_SESSION['error'] = "This book is out of stock.";
    header('Location: search_books.php');
    exit;
}

if ($book['stock_quantity'] < $quantity) {
    $_SESSION['error'] = "Only {$book['stock_quantity']} copies available. Added max available.";
    $quantity = $book['stock_quantity'];
}

// Get or create shopping cart for user
$stmt = $pdo->prepare("SELECT cart_id FROM Shopping_Carts WHERE user_id = ?");
$stmt->execute([$user_id]);
$cart = $stmt->fetch();

if (!$cart) {
    // Create new cart
    $stmt = $pdo->prepare("INSERT INTO Shopping_Carts (user_id) VALUES (?)");
    $stmt->execute([$user_id]);
    $cart_id = $pdo->lastInsertId();
} else {
    $cart_id = $cart['cart_id'];
}

// Check if book already in cart
$stmt = $pdo->prepare("SELECT cart_item_id, quantity FROM Cart_Items WHERE cart_id = ? AND isbn = ?");
$stmt->execute([$cart_id, $isbn]);
$existing_item = $stmt->fetch();

if ($existing_item) {
    // Update quantity
    $new_quantity = $existing_item['quantity'] + $quantity;
    
    // Check if new quantity exceeds stock
    $stmt = $pdo->prepare("SELECT stock_quantity FROM Books WHERE isbn = ?");
    $stmt->execute([$isbn]);
    $current_stock = $stmt->fetch()['stock_quantity'];
    
    if ($new_quantity > $current_stock) {
        $new_quantity = $current_stock;
        $_SESSION['warning'] = "Cannot add more than available stock. Updated to max available.";
    }
    
    $stmt = $pdo->prepare("UPDATE Cart_Items SET quantity = ? WHERE cart_item_id = ?");
    $stmt->execute([$new_quantity, $existing_item['cart_item_id']]);
    $_SESSION['success'] = "Updated quantity of '{$book['title']}' in cart.";
} else {
    // Add new item
    $stmt = $pdo->prepare("INSERT INTO Cart_Items (cart_id, isbn, quantity) VALUES (?, ?, ?)");
    $stmt->execute([$cart_id, $isbn, $quantity]);
    $_SESSION['success'] = "'{$book['title']}' added to cart!";
}

// Redirect back to previous page or shopping cart
if (isset($_SERVER['HTTP_REFERER'])) {
    $referer = $_SERVER['HTTP_REFERER'];
    // Remove any existing messages from URL
    if (strpos($referer, '?') !== false) {
        $referer = substr($referer, 0, strpos($referer, '?'));
    }
    header("Location: $referer");
} else {
    header('Location: shopping_cart.php');
}
exit;