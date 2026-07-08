//farmer profile
<?php
session_start();
if (!isset($_SESSION['id']) || $_SESSION['role'] !== 'farmer') {
    header("Location: login.html");
    exit;
}

$conn = mysqli_connect('localhost', 'root', '', 'evillage') or die("Connection failed");
$farmer_id = $_SESSION['id'];

// Ensure farmer_profiles has the necessary columns
$alter_farmer_profiles = "ALTER TABLE farmer_profiles ADD COLUMN IF NOT EXISTS total_earnings DECIMAL(10,2) DEFAULT 0.0, ADD COLUMN IF NOT EXISTS total_orders INT DEFAULT 0";
mysqli_query($conn, $alter_farmer_profiles);

// Ensure farmer has a profile row
$check_profile = "INSERT IGNORE INTO farmer_profiles (user_id, rating, total_reviews, total_earnings, total_orders) VALUES (?, 0.0, 0, 0.0, 0)";
$stmt = $conn->prepare($check_profile);
$stmt->bind_param("i", $farmer_id);
$stmt->execute();
$stmt->close();

// Handle product addition
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_product'])) {
    $name = mysqli_real_escape_string($conn, $_POST['name']);
    $description = mysqli_real_escape_string($conn, $_POST['description']);
    $price = floatval($_POST['price']);
    $category = mysqli_real_escape_string($conn, $_POST['category']);
    $stock = intval($_POST['stock']);
    $unit = mysqli_real_escape_string($conn, $_POST['unit']);
    $image = 'default.jpg'; // Default image

    $sql = "INSERT INTO products (farmer_id, name, description, price, category, stock_quantity, unit, image) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("issdsiss", $farmer_id, $name, $description, $price, $category, $stock, $unit, $image);
    $stmt->execute();
    $stmt->close();
}

// Handle product editing
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['edit_product'])) {
    $product_id = intval($_POST['product_id']);
    $name = mysqli_real_escape_string($conn, $_POST['name']);
    $description = mysqli_real_escape_string($conn, $_POST['description']);
    $price = floatval($_POST['price']);
    $stock = intval($_POST['stock']);

    $sql = "UPDATE products SET name=?, description=?, price=?, stock_quantity=? WHERE id=? AND farmer_id=?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ssdiii", $name, $description, $price, $stock, $product_id, $farmer_id);
    $stmt->execute();
    $stmt->close();
}

// Get system settings for commission calculation
$settings_query = "SELECT setting_key, setting_value FROM system_settings WHERE setting_key IN ('commission_rate', 'platform_fee')";
$settings_result = mysqli_query($conn, $settings_query);
$system_settings = [];
while ($setting = mysqli_fetch_assoc($settings_result)) {
    $system_settings[$setting['setting_key']] = $setting['setting_value'];
}
$commission_rate = floatval($system_settings['commission_rate'] ?? 5.0);
$platform_fee = floatval($system_settings['platform_fee'] ?? 10.0);

// Handle order status update
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_order_status'])) {
    $order_id = intval($_POST['order_id']);
    $new_status = mysqli_real_escape_string($conn, $_POST['status']);
    $delivery_status = mysqli_real_escape_string($conn, $_POST['delivery_status']);
    $tracking_number = mysqli_real_escape_string($conn, $_POST['tracking_number'] ?? '');

    // Get current order status and details before updating
    $order_query = "SELECT total_amount, status as current_status FROM orders WHERE id = ? AND farmer_id = ?";
    $stmt_order = $conn->prepare($order_query);
    $stmt_order->bind_param("ii", $order_id, $farmer_id);
    $stmt_order->execute();
    $order_result = $stmt_order->get_result();
    $order_data = $order_result->fetch_assoc();
    $stmt_order->close();

    // Update order status
    $update_query = "UPDATE orders SET status=?, delivery_status=?, tracking_number=? WHERE id=? AND farmer_id=?";
    $stmt = $conn->prepare($update_query);
    $stmt->bind_param("sssii", $new_status, $delivery_status, $tracking_number, $order_id, $farmer_id);
    $stmt->execute();
    $stmt->close();

    // If status changed to 'delivered' (and wasn't already delivered), calculate and add earnings
    if ($new_status === 'delivered' && $order_data && $order_data['current_status'] !== 'delivered') {
        $total_amount = floatval($order_data['total_amount']);
        
        // Calculate earnings: total - commission - platform_fee
        $commission = $total_amount * ($commission_rate / 100);
        $earnings = $total_amount - $commission - $platform_fee;
        
        // Update farmer's total_earnings
        $update_earnings = "UPDATE farmer_profiles SET total_earnings = total_earnings + ? WHERE user_id = ?";
        $stmt_earnings = $conn->prepare($update_earnings);
        $stmt_earnings->bind_param("di", $earnings, $farmer_id);
        $stmt_earnings->execute();
        $stmt_earnings->close();
    }

    // Refresh page to show updated status
    header("Location: admin.php#orders");
    exit;
}

// Calculate earnings from actual delivered orders (not from farmer_profiles which might be incorrect)
$earnings_query = "SELECT 
    COALESCE(SUM(total_amount), 0) as total_revenue,
    COUNT(*) as delivered_orders
FROM orders 
WHERE farmer_id = ? AND status = 'delivered'";
$stmt = $conn->prepare($earnings_query);
$stmt->bind_param("i", $farmer_id);
$stmt->execute();
$earnings_data = $stmt->get_result()->fetch_assoc();
$total_revenue = floatval($earnings_data['total_revenue'] ?? 0);
$delivered_orders = intval($earnings_data['delivered_orders'] ?? 0);
$total_commission = $total_revenue * ($commission_rate / 100);
$total_platform_fees = $platform_fee * $delivered_orders;
$actual_earnings = $total_revenue - $total_commission - $total_platform_fees;

// Calculate pending earnings (from pending/confirmed/shipped orders)
$pending_earnings_query = "SELECT 
    COALESCE(SUM(total_amount), 0) as pending_revenue,
    COUNT(*) as pending_orders
FROM orders 
WHERE farmer_id = ? AND status IN ('pending', 'confirmed', 'shipped')";
$stmt_pending = $conn->prepare($pending_earnings_query);
$stmt_pending->bind_param("i", $farmer_id);
$stmt_pending->execute();
$pending_data = $stmt_pending->get_result()->fetch_assoc();
$pending_revenue = floatval($pending_data['pending_revenue'] ?? 0);
$pending_orders = intval($pending_data['pending_orders'] ?? 0);
$pending_commission = $pending_revenue * ($commission_rate / 100);
$pending_platform_fees = $platform_fee * $pending_orders;
$pending_earnings = $pending_revenue - $pending_commission - $pending_platform_fees;

// Get farmer stats
$stats_query = "SELECT 
    (SELECT COUNT(*) FROM products WHERE farmer_id = ?) as total_products,
    (SELECT COUNT(*) FROM orders WHERE farmer_id = ?) as total_orders,
    COALESCE(fp.rating, 0) as avg_rating
FROM farmer_profiles fp 
WHERE fp.user_id = ?";
$stmt = $conn->prepare($stats_query);
$stmt->bind_param("iii", $farmer_id, $farmer_id, $farmer_id);
$stmt->execute();
$stats = $stmt->get_result()->fetch_assoc();
if (!$stats) {
    $stats = [
        'total_products' => 0,
        'total_orders' => 0,
        'avg_rating' => 0.0
    ];
}
$stats['total_earnings'] = $actual_earnings;

// Get products
$products_query = "SELECT * FROM products WHERE farmer_id = ? ORDER BY created_at DESC";
$stmt = $conn->prepare($products_query);
$stmt->bind_param("i", $farmer_id);
$stmt->execute();
$products_result = $stmt->get_result();

// Get orders for Orders section
$orders_query = "SELECT o.*, u.name as buyer_name, u.phone as buyer_phone, u.email as buyer_email
                 FROM orders o
                 JOIN users u ON o.buyer_id = u.id
                 WHERE o.farmer_id = ?
                 ORDER BY o.created_at DESC";
$stmt = $conn->prepare($orders_query);
$stmt->bind_param("i", $farmer_id);
$stmt->execute();
$orders_result = $stmt->get_result();

// Get earnings breakdown for Earnings section
$earnings_breakdown_query = "SELECT 
    DATE(created_at) as order_date,
    COUNT(*) as order_count,
    SUM(total_amount) as daily_revenue
FROM orders 
WHERE farmer_id = ? AND status = 'delivered'
GROUP BY DATE(created_at)
ORDER BY order_date DESC
LIMIT 30";
$stmt_earnings = $conn->prepare($earnings_breakdown_query);
$stmt_earnings->bind_param("i", $farmer_id);
$stmt_earnings->execute();
$earnings_breakdown_result = $stmt_earnings->get_result();

// Get farmer profile
$profile_query = "SELECT fp.*, u.name, u.email, u.phone, u.address
                 FROM farmer_profiles fp
                 JOIN users u ON fp.user_id = u.id
                 WHERE fp.user_id = ?";
$stmt = $conn->prepare($profile_query);
$stmt->bind_param("i", $farmer_id);
$stmt->execute();
$profile_result = $stmt->get_result();
$profile = $profile_result->fetch_assoc();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Farmer Dashboard | E-Village</title>
    <style>
        :root {
            --farmer-green: #27ae60;
            --dark: #2c3e50;
            --light-bg: #f4f7f6;
            --white: #ffffff;
        }

        body {
            font-family: 'Segoe UI', sans-serif;
            margin: 0;
            background-color: var(--light-bg);
            display: flex;
        }

        /* --- Sidebar Navigation --- */
        .sidebar {
            width: 240px;
            background: var(--dark);
            height: 100vh;
            color: white;
            position: fixed;
            padding: 20px;
        }

        .sidebar h2 { color: var(--farmer-green); margin-bottom: 30px; font-size: 22px; }
        .sidebar ul { list-style: none; padding: 0; }
        .sidebar ul li {
            padding: 15px;
            cursor: pointer;
            border-radius: 8px;
            transition: 0.3s;
            margin-bottom: 5px;
        }

        .sidebar ul li:hover, .sidebar ul li.active {
            background: var(--farmer-green);
            color: white;
        }

        .sidebar a { color: inherit; text-decoration: none; display: block; }

        /* Section visibility */
        .dashboard-section {
            display: none;
        }

        .dashboard-section.active {
            display: block;
        }

        .status-badge {
            padding: 4px 12px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: bold;
            display: inline-block;
        }

        .status-pending { background: #fff3cd; color: #856404; }
        .status-confirmed { background: #d1ecf1; color: #0c5460; }
        .status-shipped { background: #cfe2ff; color: #084298; }
        .status-delivered { background: #d4edda; color: #155724; }
        .status-cancelled { background: #f8d7da; color: #721c24; }

        .earnings-table {
            margin-top: 20px;
        }

        .earnings-summary {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 30px;
        }

        .earnings-card {
            background: var(--white);
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
            border-left: 4px solid var(--farmer-green);
        }

        .earnings-card h4 {
            margin: 0 0 10px 0;
            color: #666;
            font-size: 14px;
        }

        .earnings-card p {
            margin: 0;
            font-size: 24px;
            font-weight: bold;
            color: var(--dark);
        }

        .profile-form {
            max-width: 600px;
        }

        .profile-form .form-group {
            margin-bottom: 20px;
        }

        .profile-form input, .profile-form textarea {
            width: 100%;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 14px;
        }

        .btn-save {
            background: var(--farmer-green);
            color: white;
            border: none;
            padding: 12px 30px;
            border-radius: 6px;
            cursor: pointer;
            font-weight: bold;
            font-size: 14px;
        }

        /* --- Main Content --- */
        .main-content {
            margin-left: 280px;
            padding: 40px;
            width: 100%;
        }

        .header-flex {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
        }

        /* --- Stats Cards --- */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 40px;
        }

        .stat-card {
            background: var(--white);
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 4px 10px rgba(0,0,0,0.05);
            border-top: 4px solid var(--farmer-green);
        }

        .stat-card h3 { color: #888; font-size: 14px; margin: 0; }
        .stat-card p { font-size: 26px; font-weight: bold; margin: 10px 0 0; color: var(--dark); }

        /* --- Product Table --- */
        .content-card {
            background: var(--white);
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
        }

        .btn-add {
            background: var(--farmer-green);
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 6px;
            cursor: pointer;
            font-weight: bold;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }

        th { text-align: left; padding: 15px; background: #f9f9f9; color: #666; }
        td { padding: 15px; border-bottom: 1px solid #eee; }

        .status-pill {
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
        }

        .in-stock { background: #e8f5e9; color: #2e7d32; }
        .low-stock { background: #fff3e0; color: #ef6c00; }
        .out-stock { background: #ffebee; color: #c62828; }

        /* Modal Styles */
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.5);
        }

        .modal-content {
            background-color: var(--white);
            margin: 10% auto;
            padding: 30px;
            border-radius: 15px;
            width: 90%;
            max-width: 500px;
        }

        .close {
            color: #aaa;
            float: right;
            font-size: 28px;
            font-weight: bold;
            cursor: pointer;
        }

        .form-group {
            margin-bottom: 15px;
        }

        .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: bold;
        }

        .form-group input, .form-group select, .form-group textarea {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 14px;
        }

        @media (max-width: 768px) {
            .sidebar { width: 60px; padding: 10px; }
            .sidebar h2, .sidebar span { display: none; }
            .main-content { margin-left: 80px; }
        }
    </style>
</head>
<body>

    <div class="sidebar">
        <h2>E-Village</h2>
        <ul>
            <li class="active" onclick="showSection('dashboard')">🏠 <span>Dashboard</span></li>
            <li onclick="showSection('orders')">📦 <span>Orders</span></li>
            <li onclick="showSection('earnings')">💳 <span>Earnings</span></li>
            <li onclick="showSection('profile')">👤 <span>Profile</span></li>
            <li style="margin-top: 50px;"><a href="logout.php">🚪 <span>Logout</span></a></li>
        </ul>
    </div>

    <div class="main-content">
        <!-- Dashboard Section -->
        <div id="dashboard" class="dashboard-section active">
            <div class="header-flex">
                <h1>Farmer Dashboard</h1>
                <button class="btn-add" onclick="openAddProductModal()">+ Add New Product</button>
            </div>

            <div class="stats-grid">
                <div class="stat-card">
                    <h3>Total Earnings (Delivered)</h3>
                    <p>৳<?php echo number_format($stats['total_earnings'], 2); ?></p>
                    <?php if ($pending_earnings > 0): ?>
                        <small style="color: #27ae60; font-size: 12px;">+ ৳<?php echo number_format($pending_earnings, 2); ?> pending</small>
                    <?php endif; ?>
                </div>
                <div class="stat-card">
                    <h3>Total Orders</h3>
                    <p><?php echo $stats['total_orders']; ?></p>
                    <?php if ($pending_orders > 0): ?>
                        <small style="color: #f39c12; font-size: 12px;"><?php echo $pending_orders; ?> pending</small>
                    <?php endif; ?>
                </div>
                <div class="stat-card">
                    <h3>Items Listed</h3>
                    <p><?php echo $stats['total_products']; ?></p>
                </div>
                <div class="stat-card">
                    <h3>Store Rating</h3>
                    <p><?php echo number_format($stats['avg_rating'], 1); ?> ★</p>
                </div>
            </div>

            <div class="content-card">
                <div style="display: flex; justify-content: space-between; align-items: center;">
                    <h2>Current Stock</h2>
                    <input type="text" placeholder="Search my crops..." style="padding: 8px; border: 1px solid #ddd; border-radius: 5px;">
                </div>

                <table>
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th>Price </th>
                            <th>Stock Left</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        // Reset result pointer
                        $products_result->data_seek(0);
                        while ($product = $products_result->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($product['name']); ?></td>
                            <td>৳<?php echo number_format($product['price'], 2); ?></td>
                            <td><?php echo $product['stock_quantity'] . ' ' . $product['unit']; ?></td>
                            <td>
                                <?php
                                $status_class = 'in-stock';
                                $status_text = 'In Stock';
                                if ($product['stock_quantity'] == 0) {
                                    $status_class = 'out-stock';
                                    $status_text = 'Out of Stock';
                                } elseif ($product['stock_quantity'] < 20) {
                                    $status_class = 'low-stock';
                                    $status_text = 'Low Stock';
                                }
                                ?>
                                <span class="status-pill <?php echo $status_class; ?>"><?php echo $status_text; ?></span>
                            </td>
                            <td>
                                <a href="#" style="color: var(--farmer-green);" onclick="editProduct(<?php echo $product['id']; ?>, '<?php echo addslashes($product['name']); ?>', '<?php echo addslashes($product['description']); ?>', <?php echo $product['price']; ?>, <?php echo $product['stock_quantity']; ?>)">Edit</a>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Orders Section -->
        <div id="orders" class="dashboard-section">
            <div class="header-flex">
                <h1>My Orders</h1>
            </div>

            <div class="content-card">
                <table>
                    <thead>
                        <tr>
                            <th>Order ID</th>
                            <th>Buyer</th>
                            <th>Amount</th>
                            <th>Order Status</th>
                            <th>Delivery Status</th>
                            <th>Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        // Reset result pointer
                        $orders_result->data_seek(0);
                        if ($orders_result->num_rows > 0): 
                            while ($order = $orders_result->fetch_assoc()): ?>
                            <tr>
                                <td>#<?php echo $order['id']; ?></td>
                                <td>
                                    <?php echo htmlspecialchars($order['buyer_name']); ?><br>
                                    <small style="color: #666;"><?php echo htmlspecialchars($order['buyer_email']); ?></small>
                                </td>
                                <td>৳<?php echo number_format($order['total_amount'], 2); ?></td>
                                <td>
                                    <span class="status-badge status-<?php echo strtolower($order['status']); ?>">
                                        <?php echo ucfirst($order['status']); ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="status-badge status-<?php echo strtolower(str_replace('_', '-', $order['delivery_status'] ?? 'preparing')); ?>">
                                        <?php echo ucfirst(str_replace('_', ' ', $order['delivery_status'] ?? 'preparing')); ?>
                                    </span>
                                </td>
                                <td><?php echo date('M d, Y', strtotime($order['created_at'])); ?></td>
                                <td>
                                    <button class="btn-add" style="padding: 6px 12px; font-size: 12px;" onclick="openOrderStatusModal(<?php echo $order['id']; ?>, '<?php echo $order['status']; ?>', '<?php echo $order['delivery_status'] ?? 'preparing'; ?>', '<?php echo addslashes($order['tracking_number'] ?? ''); ?>')">
                                        Update Status
                                    </button>
                                </td>
                            </tr>
                            <?php endwhile; 
                        else: ?>
                            <tr>
                                <td colspan="7" style="text-align: center; padding: 40px; color: #666;">
                                    No orders yet. Orders will appear here when buyers purchase your products.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Earnings Section -->
        <div id="earnings" class="dashboard-section">
            <div class="header-flex">
                <h1>Earnings</h1>
            </div>

            <div class="earnings-summary">
                <div class="earnings-card">
                    <h4>Total Revenue</h4>
                    <p>৳<?php echo number_format($total_revenue, 2); ?></p>
                </div>
                <div class="earnings-card">
                    <h4>Total Commission (<?php echo $commission_rate; ?>%)</h4>
                    <p>৳<?php echo number_format($total_commission, 2); ?></p>
                </div>
                <div class="earnings-card">
                    <h4>Platform Fees</h4>
                    <p>৳<?php echo number_format($total_platform_fees, 2); ?></p>
                </div>
                <div class="earnings-card">
                    <h4>Net Earnings</h4>
                    <p style="color: var(--farmer-green);">৳<?php echo number_format($actual_earnings, 2); ?></p>
                </div>
            </div>

            <div class="content-card">
                <h2>Earnings Breakdown (Last 30 Days)</h2>
                <table class="earnings-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Orders</th>
                            <th>Revenue</th>
                            <th>Commission</th>
                            <th>Platform Fees</th>
                            <th>Net Earnings</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        // Reset result pointer
                        $earnings_breakdown_result->data_seek(0);
                        if ($earnings_breakdown_result->num_rows > 0): 
                            while ($day = $earnings_breakdown_result->fetch_assoc()): 
                                $daily_commission = $day['daily_revenue'] * ($commission_rate / 100);
                                $daily_platform_fees = $day['order_count'] * $platform_fee;
                                $daily_earnings = $day['daily_revenue'] - $daily_commission - $daily_platform_fees;
                            ?>
                            <tr>
                                <td><?php echo date('M d, Y', strtotime($day['order_date'])); ?></td>
                                <td><?php echo $day['order_count']; ?></td>
                                <td>৳<?php echo number_format($day['daily_revenue'], 2); ?></td>
                                <td>৳<?php echo number_format($daily_commission, 2); ?></td>
                                <td>৳<?php echo number_format($daily_platform_fees, 2); ?></td>
                                <td style="font-weight: bold; color: var(--farmer-green);">৳<?php echo number_format($daily_earnings, 2); ?></td>
                            </tr>
                            <?php endwhile; 
                        else: ?>
                            <tr>
                                <td colspan="6" style="text-align: center; padding: 40px; color: #666;">
                                    No earnings yet. Earnings will appear here when orders are delivered.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Profile Section -->
        <div id="profile" class="dashboard-section">
            <div class="header-flex">
                <h1>My Profile</h1>
            </div>

            <div class="content-card">
                <?php if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_profile'])): 
                    $farm_name = mysqli_real_escape_string($conn, $_POST['farm_name']);
                    $location = mysqli_real_escape_string($conn, $_POST['location']);
                    $bio = mysqli_real_escape_string($conn, $_POST['bio']);
                    $experience_years = intval($_POST['experience_years']);
                    
                    $update_query = "UPDATE farmer_profiles SET farm_name=?, location=?, bio=?, experience_years=? WHERE user_id=?";
                    $stmt = $conn->prepare($update_query);
                    $stmt->bind_param("sssii", $farm_name, $location, $bio, $experience_years, $farmer_id);
                    $stmt->execute();
                    $stmt->close();
                    
                    // Refresh profile data
                    $profile_query = "SELECT fp.*, u.name, u.email, u.phone, u.address
                                     FROM farmer_profiles fp
                                     JOIN users u ON fp.user_id = u.id
                                     WHERE fp.user_id = ?";
                    $stmt = $conn->prepare($profile_query);
                    $stmt->bind_param("i", $farmer_id);
                    $stmt->execute();
                    $profile_result = $stmt->get_result();
                    $profile = $profile_result->fetch_assoc();
                    echo '<div style="background: #d4edda; color: #155724; padding: 15px; border-radius: 5px; margin-bottom: 20px;">Profile updated successfully!</div>';
                endif; ?>

                <form method="POST" class="profile-form">
                    <div class="form-group">
                        <label>Name</label>
                        <input type="text" value="<?php echo htmlspecialchars($profile['name'] ?? ''); ?>" readonly>
                    </div>
                    <div class="form-group">
                        <label>Email</label>
                        <input type="email" value="<?php echo htmlspecialchars($profile['email'] ?? ''); ?>" readonly>
                    </div>
                    <div class="form-group">
                        <label>Phone</label>
                        <input type="text" value="<?php echo htmlspecialchars($profile['phone'] ?? ''); ?>" readonly>
                    </div>
                    <div class="form-group">
                        <label>Farm Name</label>
                        <input type="text" name="farm_name" value="<?php echo htmlspecialchars($profile['farm_name'] ?? ''); ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Location</label>
                        <input type="text" name="location" value="<?php echo htmlspecialchars($profile['location'] ?? ''); ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Bio</label>
                        <textarea name="bio" rows="4"><?php echo htmlspecialchars($profile['bio'] ?? ''); ?></textarea>
                    </div>
                    <div class="form-group">
                        <label>Experience (Years)</label>
                        <input type="number" name="experience_years" value="<?php echo $profile['experience_years'] ?? 0; ?>" min="0" required>
                    </div>
                    <div class="form-group">
                        <label>Rating</label>
                        <input type="text" value="<?php echo number_format($profile['rating'] ?? 0, 1); ?> ⭐ (<?php echo $profile['total_reviews'] ?? 0; ?> reviews)" readonly>
                    </div>
                    <div class="form-group">
                        <label>Total Earnings</label>
                        <input type="text" value="৳<?php echo number_format($stats['total_earnings'], 2); ?>" readonly>
                    </div>
                    <div class="form-group">
                        <label>Total Orders</label>
                        <input type="text" value="<?php echo $stats['total_orders']; ?>" readonly>
                    </div>
                    <button type="submit" name="update_profile" class="btn-save">Update Profile</button>
                </form>
            </div>
        </div>
    </div>

    <!-- Add Product Modal -->
    <div id="addProductModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal()">&times;</span>
            <h2>Add New Product</h2>
            <form method="POST">
                <div class="form-group">
                    <label>Product Name</label>
                    <input type="text" name="name" required>
                </div>
                <div class="form-group">
                    <label>Description</label>
                    <textarea name="description" rows="3"></textarea>
                </div>
                <div class="form-group">
                    <label>Price (৳)</label>
                    <input type="number" name="price" step="0.01" required>
                </div>
                <div class="form-group">
                    <label>Category</label>
                    <select name="category">
                        <option value="Vegetables">Vegetables</option>
                        <option value="Fruits">Fruits</option>
                        <option value="Dairy">Dairy</option>
                        <option value="Spices">Spices</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Stock Quantity</label>
                    <input type="number" name="stock" required>
                </div>
                <div class="form-group">
                    <label>Unit</label>
                    <select name="unit">
                        <option value="kg">kg</option>
                        <option value="piece">piece</option>
                        <option value="dozen">dozen</option>
                    </select>
                </div>
                <button type="submit" name="add_product" class="btn-add" style="width: 100%;">Add Product</button>
            </form>
        </div>
    </div>

    <!-- Edit Product Modal -->
    <div id="editProductModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal()">&times;</span>
            <h2>Edit Product</h2>
            <form method="POST">
                <input type="hidden" name="product_id" id="edit_product_id">
                <div class="form-group">
                    <label>Product Name</label>
                    <input type="text" name="name" id="edit_name" required>
                </div>
                <div class="form-group">
                    <label>Description</label>
                    <textarea name="description" id="edit_description" rows="3"></textarea>
                </div>
                <div class="form-group">
                    <label>Price (৳)</label>
                    <input type="number" name="price" id="edit_price" step="0.01" required>
                </div>
                <div class="form-group">
                    <label>Stock Quantity</label>
                    <input type="number" name="stock" id="edit_stock" required>
                </div>
                <button type="submit" name="edit_product" class="btn-add" style="width: 100%;">Update Product</button>
            </form>
        </div>
    </div>

    <!-- Order Status Update Modal -->
    <div id="orderStatusModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeOrderModal()">&times;</span>
            <h2>Update Order Status</h2>
            <form method="POST">
                <input type="hidden" name="order_id" id="order_status_id">
                <div class="form-group">
                    <label>Order Status</label>
                    <select name="status" id="order_status" required>
                        <option value="pending">Pending</option>
                        <option value="confirmed">Confirmed</option>
                        <option value="shipped">Shipped</option>
                        <option value="delivered">Delivered</option>
                        <option value="cancelled">Cancelled</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Delivery Status</label>
                    <select name="delivery_status" id="order_delivery_status" required>
                        <option value="preparing">Preparing</option>
                        <option value="picked_up">Picked Up</option>
                        <option value="in_transit">In Transit</option>
                        <option value="delivered">Delivered</option>
                    </select>
                    <small style="color: #666; font-size: 12px;">Select the current delivery stage</small>
                </div>
                <div class="form-group">
                    <label>Tracking Number (Optional)</label>
                    <input type="text" name="tracking_number" id="order_tracking_number" placeholder="Enter tracking number if available">
                </div>
                <button type="submit" name="update_order_status" class="btn-add" style="width: 100%;">Update Status</button>
            </form>
        </div>
    </div>

    <script>
        function openAddProductModal() {
            document.getElementById('addProductModal').style.display = 'block';
        }

        function editProduct(id, name, description, price, stock) {
            document.getElementById('edit_product_id').value = id;
            document.getElementById('edit_name').value = name;
            document.getElementById('edit_description').value = description;
            document.getElementById('edit_price').value = price;
            document.getElementById('edit_stock').value = stock;
            document.getElementById('editProductModal').style.display = 'block';
        }

        function closeModal() {
            document.getElementById('addProductModal').style.display = 'none';
            document.getElementById('editProductModal').style.display = 'none';
        }

        function showSection(sectionId) {
            // Hide all sections
            const sections = document.querySelectorAll('.dashboard-section');
            sections.forEach(section => section.classList.remove('active'));
            
            // Show selected section
            document.getElementById(sectionId).classList.add('active');
            
            // Update sidebar active state
            const sidebarItems = document.querySelectorAll('.sidebar ul li');
            sidebarItems.forEach(item => item.classList.remove('active'));
            event.target.classList.add('active');
        }

        function openOrderStatusModal(orderId, status, deliveryStatus, trackingNumber) {
            document.getElementById('order_status_id').value = orderId;
            document.getElementById('order_status').value = status;
            document.getElementById('order_delivery_status').value = deliveryStatus;
            document.getElementById('order_tracking_number').value = trackingNumber || '';
            document.getElementById('orderStatusModal').style.display = 'block';
        }

        function closeOrderModal() {
            document.getElementById('orderStatusModal').style.display = 'none';
        }

        // Close modal when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('orderStatusModal');
            if (event.target == modal) {
                modal.style.display = 'none';
            }
        }

        // Close modal when clicking outside
        window.onclick = function(event) {
            const modals = document.getElementsByClassName('modal');
            for (let modal of modals) {
                if (event.target == modal) {
                    modal.style.display = 'none';
                }
            }
        }
    </script>

</body>
</html>

<?php
// Close all statements
if (isset($stmt)) $stmt->close();
if (isset($stmt_earnings)) $stmt_earnings->close();
$conn->close();
?>