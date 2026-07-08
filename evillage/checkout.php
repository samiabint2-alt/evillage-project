<?php
session_start();
if (!isset($_SESSION['id'])) {
    header("Location: login.html");
    exit;
}

$conn = mysqli_connect('localhost', 'root', '', 'evillage') or die("Connection failed");
$user_id = $_SESSION['id'];

// Get user info
$user_query = "SELECT * FROM users WHERE id = ?";
$stmt = $conn->prepare($user_query);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

// Get cart items
$cart_items = [];
$total = 0;
$delivery_fee = 50;
if (isset($_SESSION['cart']) && !empty($_SESSION['cart'])) {
    $product_ids = array_keys($_SESSION['cart']);
    $ids_string = implode(',', $product_ids);

    $query = "SELECT p.*, u.name as farmer_name
              FROM products p
              JOIN users u ON p.farmer_id = u.id
              WHERE p.id IN ($ids_string)";

    $result = mysqli_query($conn, $query);
    while ($product = mysqli_fetch_assoc($result)) {
        $product_id = $product['id'];
        $quantity = $_SESSION['cart'][$product_id];
        $subtotal = $product['price'] * $quantity;
        $total += $subtotal;

        $cart_items[] = [
            'product' => $product,
            'quantity' => $quantity,
            'subtotal' => $subtotal
        ];
    }
}

// Ensure orders table has delivery_fee column (used to store delivery fee per order)
$alter_orders = "ALTER TABLE orders ADD COLUMN IF NOT EXISTS delivery_fee DECIMAL(10,2) DEFAULT 0.0";
mysqli_query($conn, $alter_orders);

// Handle order placement
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['place_order'])) {
    $delivery_address = mysqli_real_escape_string($conn, $_POST['delivery_address']);
    $payment_method = mysqli_real_escape_string($conn, $_POST['payment_method']);

    // Group items by farmer
    $orders_by_farmer = [];
    foreach ($cart_items as $item) {
        $farmer_id = $item['product']['farmer_id'];
        if (!isset($orders_by_farmer[$farmer_id])) {
            $orders_by_farmer[$farmer_id] = [];
        }
        $orders_by_farmer[$farmer_id][] = $item;
    }

    // Split delivery fee across farmers (because we create one order per farmer)
    $farmer_count = max(1, count($orders_by_farmer));
    $delivery_fee_per_order = round($delivery_fee / $farmer_count, 2);

    // Create orders for each farmer
    foreach ($orders_by_farmer as $farmer_id => $items) {
        $farmer_total = 0;
        foreach ($items as $item) {
            $farmer_total += $item['subtotal'];
        }

        // Insert order
        $order_total_with_delivery = $farmer_total + $delivery_fee_per_order;
        $order_query = "INSERT INTO orders (buyer_id, farmer_id, total_amount, delivery_fee, delivery_address, status, delivery_status)
                       VALUES (?, ?, ?, ?, ?, 'pending', 'preparing')";
        $stmt = $conn->prepare($order_query);
        $stmt->bind_param("iidds", $user_id, $farmer_id, $order_total_with_delivery, $delivery_fee_per_order, $delivery_address);
        $stmt->execute();
        $order_id = $conn->insert_id;

        // Update farmer's total_orders count (earnings will be added when order is delivered)
        $update_farmer = "UPDATE farmer_profiles SET total_orders = total_orders + 1 WHERE user_id = ?";
        $stmt_farmer = $conn->prepare($update_farmer);
        $stmt_farmer->bind_param("i", $farmer_id);
        $stmt_farmer->execute();
        $stmt_farmer->close();

        // Note: Earnings will be calculated and added when order status changes to 'delivered'
        // This prevents double counting of earnings

        // Insert order items
        foreach ($items as $item) {
            $item_query = "INSERT INTO order_items (order_id, product_id, quantity, price)
                          VALUES (?, ?, ?, ?)";
            $stmt = $conn->prepare($item_query);
            $stmt->bind_param("iiid", $order_id, $item['product']['id'], $item['quantity'], $item['product']['price']);
            $stmt->execute();

            // Update product stock
            $update_stock = "UPDATE products SET stock_quantity = stock_quantity - ? WHERE id = ?";
            $stmt = $conn->prepare($update_stock);
            $stmt->bind_param("ii", $item['quantity'], $item['product']['id']);
            $stmt->execute();
        }

        $stmt->close();
    }

    // Clear cart
    unset($_SESSION['cart']);

    // Redirect to order confirmation
    header("Location: order_confirmation.php");
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Checkout | E-Village</title>
    <style>
        :root {
            --primary: #f1641e;
            --dark: #222;
            --light-grey: #f0f2f5;
            --border: #e1e4e8;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            margin: 0;
            background-color: var(--light-grey);
            color: var(--dark);
        }

        .container {
            max-width: 1200px;
            margin: 40px auto;
            padding: 0 20px;
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 40px;
        }

        .checkout-form {
            background: white;
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }

        .form-section {
            margin-bottom: 30px;
        }

        .form-section h3 {
            margin-bottom: 20px;
            color: var(--primary);
        }

        .form-group {
            margin-bottom: 15px;
        }

        .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: bold;
        }

        .form-group input, .form-group textarea, .form-group select {
            width: 100%;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 14px;
        }

        .order-summary {
            background: white;
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            height: fit-content;
        }

        .summary-item {
            display: flex;
            justify-content: space-between;
            margin-bottom: 10px;
            padding-bottom: 10px;
            border-bottom: 1px solid #eee;
        }

        .summary-item:last-child {
            border-bottom: none;
            font-weight: bold;
            font-size: 18px;
        }

        .place-order-btn {
            width: 100%;
            background: var(--primary);
            color: white;
            border: none;
            padding: 15px;
            border-radius: 6px;
            font-weight: bold;
            cursor: pointer;
            margin-top: 20px;
        }

        .place-order-btn:hover {
            background: #d45214;
        }

        .cart-item {
            display: flex;
            margin-bottom: 15px;
            padding-bottom: 15px;
            border-bottom: 1px solid #eee;
        }

        .cart-item img {
            width: 60px;
            height: 60px;
            object-fit: cover;
            border-radius: 5px;
            margin-right: 15px;
        }

        .cart-item-details {
            flex: 1;
        }

        .cart-item-title {
            font-weight: bold;
            margin-bottom: 5px;
        }

        .cart-item-meta {
            color: #666;
            font-size: 14px;
        }

        @media (max-width: 768px) {
            .container {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>

<div class="container">
    <div class="checkout-form">
        <h2>Checkout</h2>

        <form method="POST">
            <div class="form-section">
                <h3>Delivery Information</h3>
                <div class="form-group">
                    <label>Full Name</label>
                    <input type="text" value="<?php echo htmlspecialchars($user['name']); ?>" readonly>
                </div>
                <div class="form-group">
                    <label>Email</label>
                    <input type="email" value="<?php echo htmlspecialchars($user['email']); ?>" readonly>
                </div>
                <div class="form-group">
                    <label>Phone</label>
                    <input type="tel" value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>" readonly>
                </div>
                <div class="form-group">
                    <label>Delivery Address</label>
                    <textarea name="delivery_address" rows="3" required><?php echo htmlspecialchars($user['address'] ?? ''); ?></textarea>
                </div>
            </div>

            <div class="form-section">
                <h3>Payment Method</h3>
                <div class="form-group">
                    <select name="payment_method" required>
                        <option value="cash_on_delivery">Cash on Delivery</option>
                        <option value="bkash">bKash</option>
                        <option value="nagad">Nagad</option>
                        <option value="card">Credit/Debit Card</option>
                    </select>
                </div>
            </div>

            <div class="form-section">
                <h3>Order Items</h3>
                <?php foreach ($cart_items as $item): ?>
                    <div class="cart-item">
                        <img src="<?php echo $item['product']['image']; ?>" alt="<?php echo $item['product']['name']; ?>" onerror="this.src='https://via.placeholder.com/60?text=Product'">
                        <div class="cart-item-details">
                            <div class="cart-item-title"><?php echo htmlspecialchars($item['product']['name']); ?></div>
                            <div class="cart-item-meta">
                                👨‍🌾 <?php echo htmlspecialchars($item['product']['farmer_name']); ?> •
                                Quantity: <?php echo $item['quantity']; ?> •
                                ৳<?php echo number_format($item['subtotal'], 2); ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </form>
    </div>

    <div class="order-summary">
        <h3>Order Summary</h3>
        <?php foreach ($cart_items as $item): ?>
            <div class="summary-item">
                <span><?php echo htmlspecialchars($item['product']['name']); ?> x<?php echo $item['quantity']; ?></span>
                <span>৳<?php echo number_format($item['subtotal'], 2); ?></span>
            </div>
        <?php endforeach; ?>
        <div class="summary-item">
            <span>Delivery Fee</span>
            <span>৳<?php echo number_format($delivery_fee, 2); ?></span>
        </div>
        <div class="summary-item">
            <span>Total</span>
            <span>৳<?php echo number_format($total + $delivery_fee, 2); ?></span>
        </div>

        <form method="POST">
            <input type="hidden" name="delivery_address" value="<?php echo htmlspecialchars($_POST['delivery_address'] ?? $user['address'] ?? ''); ?>">
            <input type="hidden" name="payment_method" value="<?php echo htmlspecialchars($_POST['payment_method'] ?? 'cash_on_delivery'); ?>">
            <button type="submit" name="place_order" class="place-order-btn">Place Order</button>
        </form>
    </div>
</div>

</body>
</html>

<?php
mysqli_close($conn);
?>