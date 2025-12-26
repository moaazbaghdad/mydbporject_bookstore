<?php
// checkout.php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'customer') {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];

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

// Get cart items
$stmt = $pdo->prepare("
    SELECT ci.*, b.title, b.price, b.stock_quantity 
    FROM Shopping_Carts sc
    JOIN Cart_Items ci ON sc.cart_id = ci.cart_id
    JOIN Books b ON ci.isbn = b.isbn
    WHERE sc.user_id = ?
");
$stmt->execute([$user_id]);
$cart_items = $stmt->fetchAll();

// Check if cart is empty
if (empty($cart_items)) {
    header('Location: shopping_cart.php');
    exit;
}

// Check stock availability
$stock_issues = [];
foreach ($cart_items as $item) {
    if ($item['stock_quantity'] < $item['quantity']) {
        $stock_issues[] = $item['title'];
    }
}

// Handle checkout
$error = '';
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!empty($stock_issues)) {
        $error = "Some items in your cart are out of stock or have insufficient quantity.";
    } else {
        $credit_card = $_POST['credit_card'] ?? '';
        $expiry = $_POST['expiry'] ?? '';
        $shipping_address = $_POST['shipping_address'] ?? '';
        
        // Simple validation (in real app, use proper validation and payment processing)
        if (empty($credit_card) || empty($expiry) || empty($shipping_address)) {
            $error = "Please fill in all required fields.";
        } elseif (!preg_match('/^\d{16}$/', str_replace(' ', '', $credit_card))) {
            $error = "Please enter a valid 16-digit credit card number.";
        } elseif (!preg_match('/^\d{2}\/\d{2}$/', $expiry)) {
            $error = "Please enter expiry date in MM/YY format.";
        } else {
            // Calculate total
            $subtotal = 0;
            foreach ($cart_items as $item) {
                $subtotal += $item['price'] * $item['quantity'];
            }
            $tax = $subtotal * 0.08;
            $shipping = 5.00;
            $total = $subtotal + $tax + $shipping;
            
            // Start transaction
            $pdo->beginTransaction();
            
            try {
                // Create sale record
                $stmt = $pdo->prepare("
                    INSERT INTO Sales (user_id, total_amount, credit_card_last4, 
                                      credit_card_expiry, shipping_address, status)
                    VALUES (?, ?, ?, ?, ?, 'completed')
                ");
                $last4 = substr(str_replace(' ', '', $credit_card), -4);
                $stmt->execute([$user_id, $total, $last4, $expiry, $shipping_address]);
                $sale_id = $pdo->lastInsertId();
                
                // Create sale items and update stock
                foreach ($cart_items as $item) {
                    $subtotal_item = $item['price'] * $item['quantity'];
                    
                    // Insert sale item
                    $stmt = $pdo->prepare("
                        INSERT INTO Sale_Items (sale_id, isbn, quantity, unit_price, subtotal)
                        VALUES (?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([$sale_id, $item['isbn'], $item['quantity'], $item['price'], $subtotal_item]);
                    
                    // Update book stock (using trigger for validation)
                    $stmt = $pdo->prepare("
                        UPDATE Books 
                        SET stock_quantity = stock_quantity - ? 
                        WHERE isbn = ? AND stock_quantity >= ?
                    ");
                    $stmt->execute([$item['quantity'], $item['isbn'], $item['quantity']]);
                    
                    if ($stmt->rowCount() === 0) {
                        throw new Exception("Insufficient stock for: " . $item['title']);
                    }
                }
                
                // Clear cart
                $stmt = $pdo->prepare("
                    DELETE ci FROM Cart_Items ci
                    JOIN Shopping_Carts sc ON ci.cart_id = sc.cart_id
                    WHERE sc.user_id = ?
                ");
                $stmt->execute([$user_id]);
                
                $pdo->commit();
                $success = true;
                $_SESSION['last_order_id'] = $sale_id;
                
            } catch (Exception $e) {
                $pdo->rollBack();
                $error = "Checkout failed: " . $e->getMessage();
            }
        }
    }
}

// Get user info
$stmt = $pdo->prepare("SELECT * FROM Users WHERE user_id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

// Calculate totals
$subtotal = 0;
foreach ($cart_items as $item) {
    $subtotal += $item['price'] * $item['quantity'];
}
$tax = $subtotal * 0.08;
$shipping = 5.00;
$total = $subtotal + $tax + $shipping;

function money($v) {
    return number_format((float)$v, 2);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Checkout | OnlineBookstore</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: #4361ee;
            --secondary: #6c757d;
            --success: #2ecc71;
            --danger: #e74c3c;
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
        
        .container {
            max-width: 1000px;
            margin: 30px auto;
            padding: 0 20px;
        }
        
        .checkout-container {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 30px;
        }
        
        @media (max-width: 768px) {
            .checkout-container {
                grid-template-columns: 1fr;
            }
        }
        
        .checkout-form, .order-summary {
            background: white;
            border-radius: 10px;
            padding: 30px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
        }
        
        .page-title {
            color: var(--dark);
            margin-bottom: 30px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--dark);
        }
        
        .form-group input, .form-group textarea {
            width: 100%;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 1rem;
        }
        
        .form-group textarea {
            height: 100px;
            resize: vertical;
        }
        
        .card-input-container {
            display: flex;
            gap: 10px;
        }
        
        .card-input-container input {
            flex: 1;
        }
        
        .btn {
            background: var(--primary);
            color: white;
            border: none;
            padding: 12px 25px;
            border-radius: 5px;
            cursor: pointer;
            font-size: 1rem;
            width: 100%;
        }
        
        .btn-success {
            background: var(--success);
        }
        
        .btn:hover {
            opacity: 0.9;
        }
        
        .order-item {
            display: flex;
            justify-content: space-between;
            margin-bottom: 15px;
            padding-bottom: 15px;
            border-bottom: 1px solid #eee;
        }
        
        .order-item-title {
            flex: 1;
        }
        
        .order-item-qty {
            margin: 0 10px;
        }
        
        .order-item-price {
            font-weight: bold;
        }
        
        .summary-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 15px;
            padding-bottom: 15px;
            border-bottom: 1px solid #eee;
        }
        
        .summary-total {
            font-size: 1.2rem;
            font-weight: bold;
            color: var(--dark);
        }
        
        .alert {
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
        }
        
        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .alert-danger {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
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
            <span>Secure Checkout</span>
        </div>
    </div>
    
    <!-- Main Content -->
    <div class="container">
        <h1 class="page-title">
            <i class="fas fa-lock"></i> Checkout
        </h1>
        
        <?php if(!empty($stock_issues)): ?>
        <div class="alert alert-danger">
            <i class="fas fa-exclamation-triangle"></i>
            <strong>Stock Issues:</strong> The following items have insufficient stock:
            <?= implode(', ', array_map('htmlspecialchars', $stock_issues)) ?>.
            Please update your cart.
        </div>
        <?php endif; ?>
        
        <?php if($error): ?>
        <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?>
        </div>
        <?php endif; ?>
        
        <?php if($success): ?>
        <div class="alert alert-success">
            <i class="fas fa-check-circle"></i>
            <strong>Order Placed Successfully!</strong><br>
            Your order #<?= $_SESSION['last_order_id'] ?> has been placed.<br>
            <a href="past_orders.php" style="color: #155724; font-weight: bold;">View Order Details</a>
        </div>
        <?php else: ?>
        
        <div class="checkout-container">
            <!-- Checkout Form -->
            <div class="checkout-form">
                <h2 style="margin-bottom: 25px; color: var(--dark);">Payment Information</h2>
                
                <form method="POST" action="checkout.php">
                    <div class="form-group">
                        <label for="name">Name on Card</label>
                        <input type="text" id="name" name="name" 
                               value="<?= htmlspecialchars($user['first_name'] . ' ' . $user['last_name']) ?>" 
                               required>
                    </div>
                    
                    <div class="form-group">
                        <label for="credit_card">Credit Card Number</label>
                        <input type="text" id="credit_card" name="credit_card" 
                               placeholder="1234 5678 9012 3456" required
                               pattern="\d{16}|(?:\d{4} ){3}\d{4}">
                    </div>
                    
                    <div class="card-input-container">
                        <div class="form-group" style="flex: 1;">
                            <label for="expiry">Expiry Date</label>
                            <input type="text" id="expiry" name="expiry" 
                                   placeholder="MM/YY" required pattern="\d{2}/\d{2}">
                        </div>
                        
                        <div class="form-group" style="width: 100px;">
                            <label for="cvv">CVV</label>
                            <input type="text" id="cvv" name="cvv" 
                                   placeholder="123" required pattern="\d{3}">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="shipping_address">Shipping Address</label>
                        <textarea id="shipping_address" name="shipping_address" required><?= 
                            htmlspecialchars($user['address'] ?? '') 
                        ?></textarea>
                    </div>
                    
                    <button type="submit" class="btn btn-success">
                        <i class="fas fa-lock"></i> Complete Purchase
                    </button>
                    
                    <p style="font-size: 0.9rem; color: var(--secondary); margin-top: 15px; text-align: center;">
                        <i class="fas fa-shield-alt"></i> Your payment is secure and encrypted
                    </p>
                </form>
            </div>
            
            <!-- Order Summary -->
            <div class="order-summary">
                <h2 style="margin-bottom: 25px; color: var(--dark);">Order Summary</h2>
                
                <?php foreach($cart_items as $item): ?>
                <div class="order-item">
                    <div class="order-item-title">
                        <?= htmlspecialchars(substr($item['title'], 0, 40)) ?>
                        <?= strlen($item['title']) > 40 ? '...' : '' ?>
                    </div>
                    <div class="order-item-qty">x<?= $item['quantity'] ?></div>
                    <div class="order-item-price">$<?= money($item['price'] * $item['quantity']) ?></div>
                </div>
                <?php endforeach; ?>
                
                <div class="summary-row">
                    <span>Subtotal</span>
                    <span>$<?= money($subtotal) ?></span>
                </div>
                
                <div class="summary-row">
                    <span>Shipping</span>
                    <span>$<?= money($shipping) ?></span>
                </div>
                
                <div class="summary-row">
                    <span>Tax (8%)</span>
                    <span>$<?= money($tax) ?></span>
                </div>
                
                <div class="summary-row summary-total">
                    <span>Total</span>
                    <span>$<?= money($total) ?></span>
                </div>
                
                <a href="shopping_cart.php" class="btn" style="background: var(--secondary); margin-top: 20px;">
                    <i class="fas fa-arrow-left"></i> Back to Cart
                </a>
            </div>
        </div>
        <?php endif; ?>
    </div>
    
    <!-- Footer -->
    <div class="footer">
        OnlineBookstore &copy; <?= date('Y') ?> | <i class="fas fa-lock"></i> Secure Checkout
    </div>
</body>
</html>