<?php
session_start();
if (!isset($_SESSION['id']) || $_SESSION['role'] !== 'buyer') {
    header("Location: login.html");
    exit;
}

$conn = mysqli_connect('localhost', 'root', '', 'evillage') or die("Connection failed");
$user_id = $_SESSION['id'];

// Ensure orders table has delivery_fee column (used for showing breakdown)
$alter_orders = "ALTER TABLE orders ADD COLUMN IF NOT EXISTS delivery_fee DECIMAL(10,2) DEFAULT 0.0";
mysqli_query($conn, $alter_orders);

// Get user info
$user_query = "SELECT * FROM users WHERE id = ?";
$stmt = $conn->prepare($user_query);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

// Get order statistics
$stats_query = "SELECT
    COUNT(o.id) as total_orders,
    COALESCE(SUM(o.total_amount), 0) as total_spent,
    COUNT(CASE WHEN o.status = 'delivered' THEN 1 END) as completed_orders,
    COUNT(CASE WHEN o.status IN ('pending', 'confirmed', 'shipped') THEN 1 END) as active_orders
FROM orders o
WHERE o.buyer_id = ?";
$stmt = $conn->prepare($stats_query);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$stats = $stmt->get_result()->fetch_assoc();

// Get recent orders
$orders_query = "SELECT o.*, u.name as farmer_name, fp.farm_name
                FROM orders o
                JOIN users u ON o.farmer_id = u.id
                LEFT JOIN farmer_profiles fp ON fp.user_id = u.id
                WHERE o.buyer_id = ?
                ORDER BY o.created_at DESC
                LIMIT 10";
$stmt = $conn->prepare($orders_query);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$orders_result = $stmt->get_result();

// Get cart items
$cart_items = [];
$cart_total = 0;
if (isset($_SESSION['cart']) && !empty($_SESSION['cart'])) {
    $product_ids = array_keys($_SESSION['cart']);
    $placeholders = str_repeat('?,', count($product_ids) - 1) . '?';
    $cart_query = "SELECT p.*, u.name as farmer_name, fp.farm_name
                   FROM products p
                   JOIN users u ON p.farmer_id = u.id
                   LEFT JOIN farmer_profiles fp ON fp.user_id = u.id
                   WHERE p.id IN ($placeholders)";
    $stmt = $conn->prepare($cart_query);
    $stmt->bind_param(str_repeat('i', count($product_ids)), ...$product_ids);
    $stmt->execute();
    $cart_result = $stmt->get_result();
    
    while ($item = $cart_result->fetch_assoc()) {
        $quantity = $_SESSION['cart'][$item['id']];
        $item['quantity'] = $quantity;
        $item['subtotal'] = $item['price'] * $quantity;
        $cart_total += $item['subtotal'];
        $cart_items[] = $item;
    }
}

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_profile'])) {
    $name = mysqli_real_escape_string($conn, $_POST['name']);
    $phone = mysqli_real_escape_string($conn, $_POST['phone']);
    $address = mysqli_real_escape_string($conn, $_POST['address']);

    $update_query = "UPDATE users SET name=?, phone=?, address=? WHERE id=?";
    $stmt = $conn->prepare($update_query);
    $stmt->bind_param("sssi", $name, $phone, $address, $user_id);
    $stmt->execute();
    $stmt->close();

    // Refresh user data
    $user_query = "SELECT * FROM users WHERE id = ?";
    $stmt = $conn->prepare($user_query);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();

    $success_message = "Profile updated successfully!";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile | E-Village</title>
    <style>
        :root {
            --primary: #f1641e;
            --bg: #f8f9fa;
            --white: #ffffff;
            --text: #333;
            --success: #27ae60;
            --warning: #f39c12;
            --danger: #e74c3c;
        }

        body {
            font-family: 'Segoe UI', sans-serif;
            background-color: var(--bg);
            margin: 0;
            color: var(--text);
        }

        /* Navbar */
        .navbar {
            background: var(--white);
            padding: 15px 5%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
        }

        .navbar .logo {
            font-size: 24px;
            font-weight: bold;
            color: var(--primary);
            text-decoration: none;
        }

        /* Profile Layout */
        .container {
            max-width: 1100px;
            margin: 40px auto;
            display: grid;
            grid-template-columns: 300px 1fr;
            gap: 30px;
            padding: 0 20px;
        }

        /* Sidebar Card */
        .profile-card {
            background: var(--white);
            padding: 30px;
            border-radius: 15px;
            text-align: center;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
            height: fit-content;
        }

        .profile-card img {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            border: 4px solid var(--bg);
            margin-bottom: 15px;
            object-fit: cover;
        }

        .profile-card h2 { margin: 10px 0; font-size: 22px; }
        .profile-card p { color: #777; margin-bottom: 20px; }

        .stats-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
            margin: 20px 0;
        }

        .stat-item {
            background: var(--bg);
            padding: 15px;
            border-radius: 8px;
            text-align: center;
        }

        .stat-item .number {
            font-size: 20px;
            font-weight: bold;
            color: var(--primary);
        }

        .stat-item .label {
            font-size: 12px;
            color: #666;
            margin-top: 5px;
        }

        .profile-menu {
            text-align: left;
            list-style: none;
            padding: 0;
        }

        .profile-menu li {
            padding: 12px 15px;
            border-radius: 8px;
            cursor: pointer;
            transition: 0.3s;
        }

        .profile-menu li:hover, .profile-menu li.active {
            background: #fff5f0;
            color: var(--primary);
            font-weight: bold;
        }

        .btn-logout {
            display: inline-block;
            margin-top: 20px;
            padding: 10px 20px;
            background: var(--danger);
            color: white;
            text-decoration: none;
            border-radius: 6px;
            font-weight: bold;
        }

        /* Main Content Area */
        .main-content {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }

        .info-section {
            background: var(--white);
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
        }

        .section-title {
            font-size: 18px;
            font-weight: bold;
            margin-bottom: 15px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .form-group {
            margin-bottom: 15px;
        }

        .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: bold;
        }

        .form-group input, .form-group textarea {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 14px;
        }

        .btn-save {
            background: var(--primary);
            color: white;
            border: none;
            padding: 12px 25px;
            border-radius: 6px;
            cursor: pointer;
            font-weight: bold;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 15px;
        }

        th, td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #eee;
        }

        th {
            background: #f8f9fa;
            font-weight: bold;
        }

        .status {
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: bold;
        }

        .delivered { background: #d4edda; color: #155724; }
        .pending { background: #fff3cd; color: #856404; }
        .shipped { background: #d1ecf1; color: #0c5460; }
        .cancelled { background: #f8d7da; color: #721c24; }

        .alert {
            padding: 15px;
            border-radius: 6px;
            margin-bottom: 20px;
        }

        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        @media (max-width: 768px) {
            .container {
                grid-template-columns: 1fr;
            }
            .stats-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>

    <div class="navbar">
        <a href="index.php" class="logo">E-village</a>
        <div>
            <a href="track_orders.php" style="margin-right: 20px;">Track Orders</a>
        </div>
    </div>

    <div class="container">
        <div class="profile-card">
            <img src="https://www.w3schools.com/howto/img_avatar2.png" alt="Profile Picture">
            <h2><?php echo htmlspecialchars($user['name']); ?></h2>
            <p><?php echo htmlspecialchars($user['email']); ?></p>

            <div class="stats-grid">
                <div class="stat-item">
                    <div class="number"><?php echo $stats['total_orders']; ?></div>
                    <div class="label">Total Orders</div>
                </div>
                <div class="stat-item">
                    <div class="number">৳<?php echo number_format($stats['total_spent'], 0); ?></div>
                    <div class="label">Total Spent</div>
                </div>
                <div class="stat-item">
                    <div class="number"><?php echo $stats['completed_orders']; ?></div>
                    <div class="label">Completed</div>
                </div>
                <div class="stat-item">
                    <div class="number"><?php echo $stats['active_orders']; ?></div>
                    <div class="label">Active Orders</div>
                </div>
            </div>

            <ul class="profile-menu">
                <li class="active">👤 Personal Details</li>
                <li onclick="showCart()">🛒 My Cart</li>
                <li onclick="showOrders()">📦 My Orders</li>
                <li onclick="showAddresses()">📍 Addresses</li>
                <li onclick="showSettings()">⚙️ Settings</li>
            </ul>

            <a href="logout.php" class="btn-logout">Sign Out</a>
        </div>

        <div class="main-content">
            <?php if (isset($success_message)): ?>
                <div class="alert alert-success"><?php echo $success_message; ?></div>
            <?php endif; ?>

            <div id="personal-details" class="info-section">
                <div class="section-title">
                    <span>Personal Details</span>
                    <button onclick="toggleEdit()" style="background: var(--primary); color: white; border: none; padding: 8px 16px; border-radius: 4px; cursor: pointer;">Edit</button>
                </div>

                <form id="profile-form" method="POST" style="display: none;">
                    <div class="form-group">
                        <label>Full Name</label>
                        <input type="text" name="name" value="<?php echo htmlspecialchars($user['name']); ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Email (Cannot be changed)</label>
                        <input type="email" value="<?php echo htmlspecialchars($user['email']); ?>" readonly style="background: #f5f5f5;">
                    </div>
                    <div class="form-group">
                        <label>Phone Number</label>
                        <input type="tel" name="phone" value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>">
                    </div>
                    <div class="form-group">
                        <label>Delivery Address</label>
                        <textarea name="address" rows="3"><?php echo htmlspecialchars($user['address'] ?? ''); ?></textarea>
                    </div>
                    <button type="submit" name="update_profile" class="btn-save">Save Changes</button>
                    <button type="button" onclick="toggleEdit()" style="background: #6c757d; color: white; border: none; padding: 12px 25px; border-radius: 6px; cursor: pointer; margin-left: 10px;">Cancel</button>
                </form>

                <div id="profile-display">
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
                        <div>
                            <label style="color: #888; font-size: 13px;">Full Name</label>
                            <p style="margin: 5px 0; font-weight: 500;"><?php echo htmlspecialchars($user['name']); ?></p>
                        </div>
                        <div>
                            <label style="color: #888; font-size: 13px;">Email</label>
                            <p style="margin: 5px 0; font-weight: 500;"><?php echo htmlspecialchars($user['email']); ?></p>
                        </div>
                        <div>
                            <label style="color: #888; font-size: 13px;">Phone Number</label>
                            <p style="margin: 5px 0; font-weight: 500;"><?php echo htmlspecialchars($user['phone'] ?? 'Not provided'); ?></p>
                        </div>
                        <div>
                            <label style="color: #888; font-size: 13px;">Member Since</label>
                            <p style="margin: 5px 0; font-weight: 500;"><?php echo date('M d, Y', strtotime($user['created_at'])); ?></p>
                        </div>
                    </div>
                    <div style="margin-top: 20px;">
                        <label style="color: #888; font-size: 13px;">Delivery Address</label>
                        <p style="margin: 5px 0; font-weight: 500;"><?php echo htmlspecialchars($user['address'] ?? 'Not provided'); ?></p>
                    </div>
                </div>
            </div>

            <div id="cart-section" class="info-section" style="display: none;">
                <div class="section-title">My Cart</div>
                <?php if (!empty($cart_items)): ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th>Farmer</th>
                                <th>Price</th>
                                <th>Quantity</th>
                                <th>Subtotal</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($cart_items as $item): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($item['name']); ?></td>
                                    <td><?php echo htmlspecialchars($item['farmer_name']); ?><?php if ($item['farm_name']): ?> (<?php echo htmlspecialchars($item['farm_name']); ?>)<?php endif; ?></td>
                                    <td>৳<?php echo number_format($item['price'], 2); ?>/<?php echo $item['unit']; ?></td>
                                    <td><?php echo $item['quantity']; ?></td>
                                    <td>৳<?php echo number_format($item['subtotal'], 2); ?></td>
                                    <td><a href="cart.php?remove=<?php echo $item['id']; ?>" style="color: #e74c3c; text-decoration: none;">Remove</a></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <div style="margin-top: 20px; text-align: right; font-weight: bold;">
                        Total: ৳<?php echo number_format($cart_total, 2); ?>
                    </div>
                    <div style="margin-top: 20px; text-align: center;">
                        <a href="cart.php" class="btn-save" style="display: inline-block; text-decoration: none;">View Full Cart & Checkout</a>
                    </div>
                <?php else: ?>
                    <p style="text-align: center; color: #666; padding: 40px;">Your cart is empty. <a href="index.php" style="color: var(--primary);">Start shopping!</a></p>
                <?php endif; ?>
            </div>

            <div id="orders-section" class="info-section" style="display: none;">
                <div class="section-title">My Orders</div>
                <?php if ($orders_result->num_rows > 0): ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Order ID</th>
                                <th>Farmer</th>
                                <th>Date</th>
                                <th>Delivery Fee</th>
                                <th>Total</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while ($order = $orders_result->fetch_assoc()): ?>
                                <tr>
                                    <td>#<?php echo $order['id']; ?></td>
                                    <td><?php echo htmlspecialchars($order['farmer_name']); ?><?php if ($order['farm_name']): ?> (<?php echo htmlspecialchars($order['farm_name']); ?>)<?php endif; ?></td>
                                    <td><?php echo date('M d, Y', strtotime($order['created_at'])); ?></td>
                                    <td>৳<?php echo number_format(floatval($order['delivery_fee'] ?? 0), 2); ?></td>
                                    <td>৳<?php echo number_format($order['total_amount'], 2); ?></td>
                                    <td><span class="status <?php echo strtolower($order['status']); ?>"><?php echo ucfirst($order['status']); ?></span></td>
                                    <td><a href="track_orders.php" style="color: var(--primary); text-decoration: none;">Track</a></td>
                                </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <p style="text-align: center; color: #666; padding: 40px;">You haven't placed any orders yet. <a href="index.php" style="color: var(--primary);">Start shopping!</a></p>
                <?php endif; ?>
            </div>

            <div id="addresses-section" class="info-section" style="display: none;">
                <div class="section-title">Delivery Addresses</div>
                <p style="color: #666;">Your delivery address is managed in your personal details above.</p>
                <p style="color: #666; margin-top: 10px;">For multiple addresses or special delivery instructions, please contact our support team.</p>
            </div>

            <div id="settings-section" class="info-section" style="display: none;">
                <div class="section-title">Account Settings</div>
                <div style="color: #666;">
                    <p><strong>Password:</strong> You can change your password through our secure login system.</p>
                    <p><strong>Notifications:</strong> Email notifications are enabled by default for order updates.</p>
                    <p><strong>Privacy:</strong> Your personal information is kept secure and never shared with third parties.</p>
                </div>
            </div>
        </div>
    </div>

    <script>
        function toggleEdit() {
            const form = document.getElementById('profile-form');
            const display = document.getElementById('profile-display');

            if (form.style.display === 'none') {
                form.style.display = 'block';
                display.style.display = 'none';
            } else {
                form.style.display = 'none';
                display.style.display = 'block';
            }
        }

        function showOrders() {
            hideAllSections();
            document.getElementById('orders-section').style.display = 'block';
            updateActiveMenu('📦 My Orders');
        }

        function showCart() {
            hideAllSections();
            document.getElementById('cart-section').style.display = 'block';
            updateActiveMenu('🛒 My Cart');
        }

        function showAddresses() {
            hideAllSections();
            document.getElementById('addresses-section').style.display = 'block';
            updateActiveMenu('📍 Addresses');
        }

        function showSettings() {
            hideAllSections();
            document.getElementById('settings-section').style.display = 'block';
            updateActiveMenu('⚙️ Settings');
        }

        function hideAllSections() {
            document.getElementById('personal-details').style.display = 'none';
            document.getElementById('cart-section').style.display = 'none';
            document.getElementById('orders-section').style.display = 'none';
            document.getElementById('addresses-section').style.display = 'none';
            document.getElementById('settings-section').style.display = 'none';
        }

        function updateActiveMenu(activeText) {
            const menuItems = document.querySelectorAll('.profile-menu li');
            menuItems.forEach(item => {
                item.classList.remove('active');
                if (item.textContent.includes(activeText.split(' ')[1])) {
                    item.classList.add('active');
                }
            });
        }

        // Show personal details by default
        document.getElementById('personal-details').style.display = 'block';
    </script>

</body>
</html>

<?php
mysqli_close($conn);
?>