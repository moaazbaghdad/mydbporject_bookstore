<?php
session_start();

/* ================== DATABASE CONNECTION ================== */
$conn = new mysqli("localhost", "root", "", "onlinebookstore");
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

/* ================== LOGOUT ================== */
if (isset($_GET['logout'])) {
    session_destroy();
    header("Location: index.php");
    exit;
}

/* ================== REGISTRATION ================== */
if (isset($_POST['register'])) {
    $username = $conn->real_escape_string($_POST['username']);
    $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
    $first_name = $conn->real_escape_string($_POST['first_name']);
    $last_name = $conn->real_escape_string($_POST['last_name']);
    $email = $conn->real_escape_string($_POST['email']);
    $phone = $conn->real_escape_string($_POST['phone']);
    $address = $conn->real_escape_string($_POST['address']);

    $sql = "INSERT INTO Users (username, password, first_name, last_name, email, phone, address, role)
            VALUES ('$username','$password','$first_name','$last_name','$email','$phone','$address','customer')";

    if ($conn->query($sql)) {
        $_SESSION['user_id'] = $conn->insert_id;
        $_SESSION['username'] = $username;
        $conn->query("INSERT INTO Shopping_Carts (user_id) VALUES (" . $_SESSION['user_id'] . ")");
    } else {
        $error = "Registration failed.";
    }
}

/* ================== LOGIN ================== */
if (isset($_POST['login'])) {
    $username = $conn->real_escape_string($_POST['username']);
    $password = $_POST['password'];

    $res = $conn->query("SELECT * FROM Users WHERE username='$username' AND role='customer'");
    if ($res && $res->num_rows > 0) {
        $user = $res->fetch_assoc();
        if (password_verify($password, $user['password'])) {
            $_SESSION['user_id'] = $user['user_id'];
            $_SESSION['username'] = $user['username'];

            $cart = $conn->query("SELECT * FROM Shopping_Carts WHERE user_id=".$_SESSION['user_id']);
            if ($cart->num_rows == 0) {
                $conn->query("INSERT INTO Shopping_Carts (user_id) VALUES (".$_SESSION['user_id'].")");
            }
        } else {
            $error = "Wrong password.";
        }
    } else {
        $error = "User not found.";
    }
}

/* ================== ADD TO CART ================== */
if (isset($_GET['add']) && isset($_SESSION['user_id'])) {
    $isbn = $conn->real_escape_string($_GET['add']);
    $user_id = $_SESSION['user_id'];

    $cart = $conn->query("SELECT cart_id FROM Shopping_Carts WHERE user_id=$user_id LIMIT 1");
    if ($cart->num_rows > 0) {
        $cart_id = $cart->fetch_assoc()['cart_id'];
        $conn->query("
            INSERT INTO Cart_Items (cart_id, isbn, quantity)
            VALUES ($cart_id, '$isbn', 1)
            ON DUPLICATE KEY UPDATE quantity = quantity + 1
        ");
    }
}

/* ================== CHECKOUT ================== */
if (isset($_POST['checkout']) && isset($_SESSION['user_id'])) {
    $user_id = $_SESSION['user_id'];

    $cart = $conn->query("SELECT cart_id FROM Shopping_Carts WHERE user_id=$user_id LIMIT 1");
    if ($cart->num_rows > 0) {
        $cart_id = $cart->fetch_assoc()['cart_id'];

        $total_res = $conn->query("
            SELECT SUM(ci.quantity * b.price) AS total
            FROM Cart_Items ci
            JOIN Books b ON ci.isbn = b.isbn
            WHERE ci.cart_id = $cart_id
        ");
        $total = $total_res->fetch_assoc()['total'];

        if ($total) {
            $conn->begin_transaction();
            try {
                // Insert Sale
                $conn->query("
                    INSERT INTO Sales (user_id, total_amount, credit_card_last4, credit_card_expiry, shipping_address, status)
                    VALUES ($user_id, $total, '1234', '12/2027', 'Default Address', 'completed')
                ");

                // Get sale_id safely
                $sale = $conn->query("
                    SELECT sale_id FROM Sales
                    WHERE user_id = $user_id
                    ORDER BY sale_date DESC, sale_id DESC
                    LIMIT 1
                ");
                $sale_id = $sale->fetch_assoc()['sale_id'];

                // Insert Sale Items (TRIGGER UPDATES STOCK)
                $conn->query("
                    INSERT INTO Sale_Items (sale_id, isbn, quantity, unit_price, subtotal)
                    SELECT
                        $sale_id,
                        ci.isbn,
                        ci.quantity,
                        b.price,
                        ci.quantity * b.price
                    FROM Cart_Items ci
                    JOIN Books b ON ci.isbn = b.isbn
                    WHERE ci.cart_id = $cart_id
                ");

                // Clear cart
                $conn->query("DELETE FROM Cart_Items WHERE cart_id = $cart_id");

                $conn->commit();
                $success = "Checkout completed successfully!";
            } catch (Exception $e) {
                $conn->rollback();
                $error = "Checkout failed.";
            }
        }
    }
}

/* ================== FETCH BOOKS ================== */
$books = $conn->query("SELECT * FROM Books");

/* ================== FETCH CART ================== */
$cart_items = [];
$total_price = 0;
if (isset($_SESSION['user_id'])) {
    $cart = $conn->query("SELECT cart_id FROM Shopping_Carts WHERE user_id=".$_SESSION['user_id']);
    if ($cart->num_rows > 0) {
        $cart_id = $cart->fetch_assoc()['cart_id'];
        $res = $conn->query("
            SELECT ci.quantity, b.title, b.price
            FROM Cart_Items ci
            JOIN Books b ON ci.isbn=b.isbn
            WHERE ci.cart_id=$cart_id
        ");
        while ($row = $res->fetch_assoc()) {
            $cart_items[] = $row;
            $total_price += $row['quantity'] * $row['price'];
        }
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Online Bookstore</title>
    <style>
        body { font-family: Arial; background:#f4f4f4; padding:20px; }
        .container { max-width:1000px; margin:auto; }
        .book, .cart-item { background:#fff; padding:10px; margin:10px; border:1px solid #ccc; }
        .book { display:inline-block; width:200px; }
        button { padding:8px; border:none; cursor:pointer; }
        .add { background:#28a745; color:white; }
        .checkout { background:#007bff; color:white; }
    </style>
</head>
<body>
<div class="container">

<h1>Online Bookstore</h1>

<?php if (isset($error)) echo "<p style='color:red;'>$error</p>"; ?>
<?php if (isset($success)) echo "<p style='color:green;'>$success</p>"; ?>

<?php if (!isset($_SESSION['username'])): ?>

<h2>Login</h2>
<form method="POST">
    <input name="username" placeholder="Username" required>
    <input name="password" type="password" placeholder="Password" required>
    <button name="login">Login</button>
</form>

<h2>Register</h2>
<form method="POST">
    <input name="username" placeholder="Username" required>
    <input name="password" type="password" required>
    <input name="first_name" placeholder="First Name" required>
    <input name="last_name" placeholder="Last Name" required>
    <input name="email" placeholder="Email" required>
    <input name="phone" placeholder="Phone" required>
    <input name="address" placeholder="Address" required>
    <button name="register">Register</button>
</form>

<?php else: ?>

<p>Hello <?= htmlspecialchars($_SESSION['username']) ?> | <a href="?logout=1">Logout</a></p>

<h2>Books</h2>
<?php while ($b = $books->fetch_assoc()): ?>
<div class="book">
    <h4><?= $b['title'] ?></h4>
    <p>Price: ₹<?= $b['price'] ?></p>
    <a href="?add=<?= $b['isbn'] ?>"><button class="add">Add</button></a>
</div>
<?php endwhile; ?>

<h2>Your Cart</h2>
<?php if ($cart_items): ?>
<?php foreach ($cart_items as $item): ?>
<div class="cart-item">
    <?= $item['title'] ?> | Qty: <?= $item['quantity'] ?> | ₹<?= $item['price'] ?>
</div>
<?php endforeach; ?>
<p><strong>Total: ₹<?= $total_price ?></strong></p>

<form method="POST">
    <button class="checkout" name="checkout">Checkout</button>
</form>
<?php else: ?>
<p>Cart is empty</p>
<?php endif; ?>

<?php endif; ?>

</div>
</body>
</html>
