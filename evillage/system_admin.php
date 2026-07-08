<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Start session and check admin access
session_start();
if (!isset($_SESSION['id']) || $_SESSION['role'] !== 'admin') {
    echo "Not logged in as admin. Session: " . print_r($_SESSION, true) . "<br>";
    header("Location: login.html");
    exit;
}

// Database connection
$conn = mysqli_connect('localhost', 'root', '', 'evillage', 3306);
if (!$conn) {
    die("Database connection failed: " . mysqli_connect_error());
}

// Create necessary tables if they don't exist
$create_system_settings = "CREATE TABLE IF NOT EXISTS system_settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    setting_key VARCHAR(50) UNIQUE NOT NULL,
    setting_value VARCHAR(100) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)";
if (!mysqli_query($conn, $create_system_settings)) {
    echo "Error creating system_settings table: " . mysqli_error($conn) . "<br>";
}

$create_reviews = "CREATE TABLE IF NOT EXISTS reviews (
    id INT AUTO_INCREMENT PRIMARY KEY,
    buyer_id INT NOT NULL,
    farmer_id INT NOT NULL,
    rating INT NOT NULL,
    comment TEXT,
    status ENUM('pending','approved','rejected') DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (buyer_id) REFERENCES users(id),
    FOREIGN KEY (farmer_id) REFERENCES users(id)
)";
if (!mysqli_query($conn, $create_reviews)) {
    echo "Error creating reviews table: " . mysqli_error($conn) . "<br>";
}

// Alter tables to add missing columns
$alter_users = "ALTER TABLE users ADD COLUMN IF NOT EXISTS status ENUM('active','suspended') DEFAULT 'active'";
if (!mysqli_query($conn, $alter_users)) {
    echo "Error altering users table: " . mysqli_error($conn) . "<br>";
}

$alter_farmer_profiles = "ALTER TABLE farmer_profiles ADD COLUMN IF NOT EXISTS rating DECIMAL(3,1) DEFAULT 0.0, ADD COLUMN IF NOT EXISTS total_reviews INT DEFAULT 0, ADD COLUMN IF NOT EXISTS total_earnings DECIMAL(10,2) DEFAULT 0.0, ADD COLUMN IF NOT EXISTS total_orders INT DEFAULT 0";
if (!mysqli_query($conn, $alter_farmer_profiles)) {
    echo "Error altering farmer_profiles table: " . mysqli_error($conn) . "<br>";
}

$alter_orders = "ALTER TABLE orders ADD COLUMN IF NOT EXISTS status ENUM('pending','confirmed','shipped','delivered','cancelled') DEFAULT 'pending'";
if (!mysqli_query($conn, $alter_orders)) {
    echo "Error altering orders table: " . mysqli_error($conn) . "<br>";
}

// Handle POST requests for all admin actions
$message = '';
$message_type = 'success';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 1. User Management Actions
    if (isset($_POST['approve_farmer'])) {
        $user_id = intval($_POST['user_id']);
        $stmt = $conn->prepare("UPDATE farmer_profiles SET rating = 3.0, total_reviews = 0 WHERE user_id = ?");
        $stmt->bind_param("i", $user_id);
        if ($stmt->execute()) {
            // Also activate the user if suspended
            $stmt2 = $conn->prepare("UPDATE users SET status = 'active' WHERE id = ?");
            $stmt2->bind_param("i", $user_id);
            $stmt2->execute();
            $stmt2->close();
            $message = 'Farmer approved/activated successfully!';
        } else {
            $message = 'Error approving farmer: ' . $stmt->error;
            $message_type = 'error';
        }
        $stmt->close();
    }

    if (isset($_POST['suspend_farmer'])) {
        $user_id = intval($_POST['user_id']);
        $stmt = $conn->prepare("UPDATE users SET status = 'suspended' WHERE id = ?");
        $stmt->bind_param("i", $user_id);
        if ($stmt->execute()) {
            $message = 'Farmer suspended successfully!';
        } else {
            $message = 'Error suspending farmer: ' . $stmt->error;
            $message_type = 'error';
        }
        $stmt->close();
    }

    if (isset($_POST['suspend_buyer'])) {
        $user_id = intval($_POST['user_id']);
        $stmt = $conn->prepare("UPDATE users SET status = 'suspended' WHERE id = ?");
        $stmt->bind_param("i", $user_id);
        if ($stmt->execute()) {
            $message = 'Buyer suspended successfully!';
        } else {
            $message = 'Error suspending buyer: ' . $stmt->error;
            $message_type = 'error';
        }
        $stmt->close();
    }

    if (isset($_POST['activate_buyer'])) {
        $user_id = intval($_POST['user_id']);
        $stmt = $conn->prepare("UPDATE users SET status = 'active' WHERE id = ?");
        $stmt->bind_param("i", $user_id);
        if ($stmt->execute()) {
            $message = 'Buyer activated successfully!';
        } else {
            $message = 'Error activating buyer: ' . $stmt->error;
            $message_type = 'error';
        }
        $stmt->close();
    }

    if (isset($_POST['delete_user'])) {
        $user_id = intval($_POST['user_id']);
        $user_role = mysqli_real_escape_string($conn, $_POST['user_role']);
        
        // Start transaction
        mysqli_begin_transaction($conn);
        
        try {
            // Delete related data first
            if ($user_role === 'farmer') {
                // Delete farmer products
                $stmt = $conn->prepare("DELETE FROM products WHERE farmer_id = ?");
                $stmt->bind_param("i", $user_id);
                $stmt->execute();
                $stmt->close();
                
                // Delete farmer profile
                $stmt = $conn->prepare("DELETE FROM farmer_profiles WHERE user_id = ?");
                $stmt->bind_param("i", $user_id);
                $stmt->execute();
                $stmt->close();
            }
            
            // Delete orders (cascade will handle order_items)
            $stmt = $conn->prepare("DELETE FROM orders WHERE buyer_id = ? OR farmer_id = ?");
            $stmt->bind_param("ii", $user_id, $user_id);
            $stmt->execute();
            $stmt->close();
            
            // Delete reviews
            $stmt = $conn->prepare("DELETE FROM reviews WHERE buyer_id = ? OR farmer_id = ?");
            $stmt->bind_param("ii", $user_id, $user_id);
            $stmt->execute();
            $stmt->close();
            
            // Finally delete user
            $stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $stmt->close();
            
            mysqli_commit($conn);
            $message = ucfirst($user_role) . ' deleted successfully!';
        } catch (Exception $e) {
            mysqli_rollback($conn);
            $message = 'Error deleting user: ' . $e->getMessage();
            $message_type = 'error';
        }
    }

    // 2. Database & System Oversight Actions
    if (isset($_POST['create_backup'])) {
        $backup_file = 'backup_' . date('Y-m-d_H-i-s') . '.sql';
        $command = "C:\\xampp\\mysql\\bin\\mysqldump.exe -u root evillage > \"$backup_file\"";
        exec($command, $output, $return_var);
        if ($return_var === 0) {
            $message = 'Database backup created successfully! File: ' . $backup_file;
        } else {
            $message = 'Database backup failed! Output: ' . implode(' ', $output);
            $message_type = 'error';
        }
    }

    // 3. Quality & Transparency Control Actions
    if (isset($_POST['moderate_review'])) {
        $review_id = intval($_POST['review_id']);
        $action = $_POST['action'];
        $status = ($action === 'approve') ? 'approved' : 'rejected';
        $stmt = $conn->prepare("UPDATE reviews SET status = ? WHERE id = ?");
        $stmt->bind_param("si", $status, $review_id);
        if ($stmt->execute()) {
            // If approved, update farmer rating
            if ($status === 'approved') {
                $review_query = "SELECT farmer_id FROM reviews WHERE id = ?";
                $stmt_review = $conn->prepare($review_query);
                $stmt_review->bind_param("i", $review_id);
                $stmt_review->execute();
                $review_result = $stmt_review->get_result();
                $review_data = $review_result->fetch_assoc();
                $stmt_review->close();
                
                if ($review_data) {
                    $farmer_id = $review_data['farmer_id'];
                    // Update farmer rating
                    $update_rating = "UPDATE farmer_profiles SET 
                                    rating = (SELECT AVG(rating) FROM reviews WHERE farmer_id = ? AND status = 'approved'),
                                    total_reviews = (SELECT COUNT(*) FROM reviews WHERE farmer_id = ? AND status = 'approved')
                                    WHERE user_id = ?";
                    $stmt_rating = $conn->prepare($update_rating);
                    $stmt_rating->bind_param("iii", $farmer_id, $farmer_id, $farmer_id);
                    $stmt_rating->execute();
                    $stmt_rating->close();
                }
            }
            $message = 'Review ' . $action . 'd successfully!';
        } else {
            $message = 'Error moderating review: ' . $stmt->error;
            $message_type = 'error';
        }
        $stmt->close();
    }

    // 4. Logistics Coordination Support Actions
    if (isset($_POST['update_order_status'])) {
        $order_id = intval($_POST['order_id']);
        $status = $_POST['status'];
        
        // Get order details for earnings calculation (including current status)
        $order_query = "SELECT total_amount, farmer_id, status as current_status FROM orders WHERE id = ?";
        $stmt_order = $conn->prepare($order_query);
        $stmt_order->bind_param("i", $order_id);
        $stmt_order->execute();
        $order_result = $stmt_order->get_result();
        $order_data = $order_result->fetch_assoc();
        $stmt_order->close();
        
        $stmt = $conn->prepare("UPDATE orders SET status = ? WHERE id = ?");
        $stmt->bind_param("si", $status, $order_id);
        if ($stmt->execute()) {
            // Only add earnings if status is changing TO 'delivered' (not already delivered)
            if ($status === 'delivered' && $order_data && $order_data['current_status'] !== 'delivered') {
                $total_amount = $order_data['total_amount'];
                $farmer_id = $order_data['farmer_id'];
                
                // Get commission rate and platform fee from settings
                $settings_query = "SELECT setting_key, setting_value FROM system_settings WHERE setting_key IN ('commission_rate', 'platform_fee')";
                $settings_result = mysqli_query($conn, $settings_query);
                $settings = [];
                while ($setting = mysqli_fetch_assoc($settings_result)) {
                    $settings[$setting['setting_key']] = $setting['setting_value'];
                }
                $commission_rate = floatval($settings['commission_rate'] ?? 5.0);
                $platform_fee = floatval($settings['platform_fee'] ?? 10.0);
                
                // Calculate earnings: total - commission - platform_fee
                $commission = $total_amount * ($commission_rate / 100);
                $earnings = $total_amount - $commission - $platform_fee;
                
                $update_earnings = "UPDATE farmer_profiles SET total_earnings = total_earnings + ? WHERE user_id = ?";
                $stmt_earnings = $conn->prepare($update_earnings);
                $stmt_earnings->bind_param("di", $earnings, $farmer_id);
                $stmt_earnings->execute();
                $stmt_earnings->close();
            }
            $message = 'Order status updated successfully!';
        } else {
            $message = 'Error updating order status: ' . $stmt->error;
            $message_type = 'error';
        }
        $stmt->close();
    }

    // 5. Platform Maintenance Actions
    if (isset($_POST['update_settings'])) {
        $commission_rate = floatval($_POST['commission_rate']);
        $platform_fee = floatval($_POST['platform_fee']);
        $stmt = $conn->prepare("INSERT INTO system_settings (setting_key, setting_value) VALUES ('commission_rate', ?), ('platform_fee', ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
        $stmt->bind_param("dd", $commission_rate, $platform_fee);
        if ($stmt->execute()) {
            $message = 'Platform settings updated successfully!';
        } else {
            $message = 'Error updating settings: ' . $stmt->error;
            $message_type = 'error';
        }
        $stmt->close();
    }

    // 6. Product Management Actions
    if (isset($_POST['add_product'])) {
        $farmer_id = intval($_POST['farmer_id']);
        $name = mysqli_real_escape_string($conn, $_POST['name']);
        $description = mysqli_real_escape_string($conn, $_POST['description']);
        $price = floatval($_POST['price']);
        $category = mysqli_real_escape_string($conn, $_POST['category']);
        $stock = intval($_POST['stock']);
        $unit = mysqli_real_escape_string($conn, $_POST['unit']);
        $image = mysqli_real_escape_string($conn, $_POST['image'] ?? 'default.jpg');

        $sql = "INSERT INTO products (farmer_id, name, description, price, category, stock_quantity, unit, image) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("issdsiss", $farmer_id, $name, $description, $price, $category, $stock, $unit, $image);
        if ($stmt->execute()) {
            $message = 'Product added successfully!';
        } else {
            $message = 'Error adding product: ' . $stmt->error;
            $message_type = 'error';
        }
        $stmt->close();
    }

    if (isset($_POST['edit_product'])) {
        $product_id = intval($_POST['product_id']);
        $name = mysqli_real_escape_string($conn, $_POST['name']);
        $description = mysqli_real_escape_string($conn, $_POST['description']);
        $price = floatval($_POST['price']);
        $category = mysqli_real_escape_string($conn, $_POST['category']);
        $stock = intval($_POST['stock']);
        $unit = mysqli_real_escape_string($conn, $_POST['unit']);
        $image = mysqli_real_escape_string($conn, $_POST['image'] ?? '');

        $sql = "UPDATE products SET name=?, description=?, price=?, category=?, stock_quantity=?, unit=?, image=? WHERE id=?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ssdsissi", $name, $description, $price, $category, $stock, $unit, $image, $product_id);
        if ($stmt->execute()) {
            $message = 'Product updated successfully!';
        } else {
            $message = 'Error updating product: ' . $stmt->error;
            $message_type = 'error';
        }
        $stmt->close();
    }

    if (isset($_POST['delete_product'])) {
        $product_id = intval($_POST['product_id']);
        $stmt = $conn->prepare("DELETE FROM products WHERE id = ?");
        $stmt->bind_param("i", $product_id);
        if ($stmt->execute()) {
            $message = 'Product deleted successfully!';
        } else {
            $message = 'Error deleting product: ' . $stmt->error;
            $message_type = 'error';
        }
        $stmt->close();
    }
}

// Fetch data for each section
// 1. User Management Data - Enhanced with farmer and buyer statistics
$users_query = "SELECT u.*, fp.farm_name, fp.location, fp.total_earnings, fp.total_orders as farmer_orders, fp.rating,
                CASE WHEN u.status IS NULL THEN 'active' ELSE u.status END as user_status,
                (SELECT COUNT(*) FROM orders WHERE buyer_id = u.id) as buyer_orders,
                (SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE buyer_id = u.id) as buyer_total_spent
                FROM users u
                LEFT JOIN farmer_profiles fp ON fp.user_id = u.id
                ORDER BY u.created_at DESC";
$users_result = mysqli_query($conn, $users_query);
if (!$users_result) {
    $users_result = [];
}

// 2. Database & System Oversight Data - Enhanced statistics
$stats_query = "SELECT
    (SELECT COUNT(*) FROM users WHERE role = 'farmer') as total_farmers,
    (SELECT COUNT(*) FROM users WHERE role = 'buyer') as total_buyers,
    (SELECT COUNT(*) FROM users) as total_users,
    (SELECT COUNT(*) FROM products) as total_products,
    (SELECT COUNT(*) FROM orders) as total_orders,
    (SELECT COUNT(*) FROM reviews WHERE status = 'pending') as pending_reviews,
    (SELECT COUNT(*) FROM orders WHERE status = 'pending') as pending_orders,
    (SELECT COUNT(*) FROM orders WHERE status = 'delivered') as delivered_orders,
    (SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE status = 'delivered') as total_revenue,
    (SELECT COALESCE(SUM(total_earnings), 0) FROM farmer_profiles) as total_farmer_earnings
";
$stats_result = mysqli_query($conn, $stats_query);
if (!$stats_result) {
    $stats = [
        'total_farmers' => 0,
        'total_buyers' => 0,
        'total_users' => 0,
        'total_products' => 0,
        'total_orders' => 0,
        'pending_reviews' => 0,
        'pending_orders' => 0,
        'delivered_orders' => 0,
        'total_revenue' => 0,
        'total_farmer_earnings' => 0
    ];
} else {
    $stats = mysqli_fetch_assoc($stats_result);
}

// 3. Quality & Transparency Control Data
$reviews_query = "SELECT r.*, u.name as reviewer_name, f.name as farmer_name
                  FROM reviews r
                  JOIN users u ON r.buyer_id = u.id
                  JOIN users f ON r.farmer_id = f.id
                  WHERE r.status = 'pending'
                  ORDER BY r.created_at DESC";
$reviews_result = mysqli_query($conn, $reviews_query);
if (!$reviews_result) {
    // Create empty result set if query fails
    $reviews_result = mysqli_query($conn, "SELECT 1 WHERE 1=0");
}

// 4. Logistics Coordination Support Data
$orders_query = "SELECT o.*, u.name as buyer_name, f.name as farmer_name
                 FROM orders o
                 JOIN users u ON o.buyer_id = u.id
                 JOIN users f ON o.farmer_id = f.id
                 ORDER BY o.created_at DESC LIMIT 20";
$orders_result = mysqli_query($conn, $orders_query);
if (!$orders_result) {
    // Create empty result set if query fails
    $orders_result = mysqli_query($conn, "SELECT 1 WHERE 1=0");
}

// 5. Platform Maintenance Data
$settings_query = "SELECT setting_key, setting_value FROM system_settings";
$settings_result = mysqli_query($conn, $settings_query);
if (!$settings_result) {
    // Create empty result set if query fails
    $settings_result = mysqli_query($conn, "SELECT 1 WHERE 1=0");
}
$system_settings = [];
while ($setting = mysqli_fetch_assoc($settings_result)) {
    $system_settings[$setting['setting_key']] = $setting['setting_value'];
}
$commission_rate = $system_settings['commission_rate'] ?? 5.0;
$platform_fee = $system_settings['platform_fee'] ?? 10.0;

// 6. Product Management Data
$products_query = "SELECT p.*, u.name as farmer_name, u.email as farmer_email
                   FROM products p
                   JOIN users u ON p.farmer_id = u.id
                   ORDER BY p.created_at DESC";
$products_result = mysqli_query($conn, $products_query);
if (!$products_result) {
    $products_result = mysqli_query($conn, "SELECT 1 WHERE 1=0");
}

// Get all farmers for product assignment
$farmers_query = "SELECT u.id, u.name, u.email, fp.farm_name 
                  FROM users u 
                  LEFT JOIN farmer_profiles fp ON fp.user_id = u.id 
                  WHERE u.role = 'farmer' 
                  ORDER BY u.name";
$farmers_result = mysqli_query($conn, $farmers_query);
if (!$farmers_result) {
    $farmers_result = mysqli_query($conn, "SELECT 1 WHERE 1=0");
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Admin | E-Village Control Panel</title>
    <style>
        :root {
            --admin-blue: #1f2a55;
            --accent: #3498db;
            --danger: #e74c3c;
            --success: #27ae60;
            --warning: #f39c12;
            --bg: #f0f2f5;
            --white: #ffffff;
        }

        body {
            font-family: 'Segoe UI', sans-serif;
            background-color: var(--bg);
            margin: 0;
            display: flex;
        }

        .sidebar {
            width: 260px;
            background: var(--admin-blue);
            height: 100vh;
            color: white;
            padding: 25px;
            position: fixed;
            overflow-y: auto;
        }

        .sidebar h2 {
            color: #fff;
            margin-bottom: 40px;
            font-size: 22px;
            letter-spacing: 1px;
        }

        .nav-links {
            list-style: none;
            padding: 0;
        }

        .nav-links li {
            padding: 15px;
            margin-bottom: 8px;
            border-radius: 8px;
            cursor: pointer;
            transition: 0.3s;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .nav-links li:hover, .nav-links li.active {
            background: rgba(255,255,255,0.15);
            color: var(--accent);
        }

        .main-content {
            margin-left: 260px;
            padding: 30px;
            width: calc(100% - 260px);
        }

        .top-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 1px solid #eee;
        }

        .top-bar h1 {
            color: var(--admin-blue);
            margin: 0;
        }

        .user-info {
            font-weight: bold;
            color: #666;
        }

        .section {
            background: var(--white);
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
            margin-bottom: 30px;
            display: none;
        }

        .section h2 {
            color: var(--admin-blue);
            margin-bottom: 20px;
        }

        .section p {
            color: #666;
            margin-bottom: 20px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }

        th, td {
            padding: 15px;
            text-align: left;
            border-bottom: 1px solid #eee;
        }

        th {
            background: #f8f9fa;
            font-weight: bold;
            color: var(--admin-blue);
        }

        .btn {
            padding: 8px 16px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 14px;
            margin-right: 5px;
            text-decoration: none;
            display: inline-block;
        }

        .btn-success { background: var(--success); color: white; }
        .btn-danger { background: var(--danger); color: white; }
        .btn-warning { background: var(--warning); color: white; }
        .btn-primary { background: var(--accent); color: white; }

        .status-badge {
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: bold;
        }

        .status-active { background: #d4edda; color: #155724; }
        .status-suspended { background: #f8d7da; color: #721c24; }
        .status-pending { background: #fff3cd; color: #856404; }
        .status-delivered { background: #d4edda; color: #155724; }
        .status-shipped { background: #d1ecf1; color: #0c5460; }
        .status-confirmed { background: #d1ecf1; color: #0c5460; }
        .status-cancelled { background: #f8d7da; color: #721c24; }

        .form-group {
            margin-bottom: 15px;
        }

        .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: bold;
        }

        .form-group input, .form-group select {
            width: 100%;
            padding: 8px;
            border: 1px solid #ddd;
            border-radius: 4px;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 20px;
        }

        .stat-card {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 8px;
            text-align: center;
        }

        .stat-card h3 {
            margin: 0 0 10px 0;
            color: var(--admin-blue);
        }

        .stat-card p {
            font-size: 24px;
            font-weight: bold;
            margin: 0;
            color: var(--admin-blue);
        }

        .message {
            padding: 15px;
            margin-bottom: 20px;
            border-radius: 5px;
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .message.error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.5);
            overflow: auto;
        }

        .modal-content {
            background-color: white;
            margin: 5% auto;
            padding: 30px;
            border-radius: 15px;
            width: 90%;
            max-width: 600px;
            box-shadow: 0 10px 25px rgba(0,0,0,0.2);
            position: relative;
        }

        .modal .close {
            color: #aaa;
            float: right;
            font-size: 28px;
            font-weight: bold;
            cursor: pointer;
            position: absolute;
            right: 20px;
            top: 20px;
        }

        .modal .close:hover {
            color: #000;
        }

        @media (max-width: 768px) {
            .sidebar {
                width: 100%;
                height: auto;
                position: static;
            }
            .main-content {
                margin-left: 0;
                width: 100%;
            }
            .stats-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>

    <div class="sidebar">
        <h2>E-VILLAGE ADMIN</h2>
        <ul class="nav-links">
            <li class="active" onclick="showSection('user-management', this);">👥 User Management</li>
            <li onclick="showSection('database-oversight', this);">🗄️ Database Oversight</li>
            <li onclick="showSection('quality-control', this);">⭐ Quality Control</li>
            <li onclick="showSection('logistics-support', this);">🚚 Logistics Support</li>
            <li onclick="showSection('product-management', this);">📦 Product Management</li>
            <li onclick="showSection('platform-maintenance', this);">⚙️ Platform Maintenance</li>
            <li style="margin-top: 50px;"><a href="logout.php" class="btn" style="color: white;">🚪 Logout</a></li>
        </ul>
    </div>

    <div class="main-content">
        <?php if ($message): ?>
        <div class="message <?php echo $message_type === 'error' ? 'error' : ''; ?>">
            <?php echo $message; ?>
        </div>
        <?php endif; ?>

        <div class="top-bar">
            <h1>System Administration Panel</h1>
            <div class="user-info"><?php echo date('F d, Y'); ?> | Logged in as Admin</div>
        </div>

        <!-- 1. User Management -->
        <div id="user-management" class="section" style="display: block;">
            <h2>1. User Management</h2>
            <p>Register, verify, and manage farmer accounts. Approve or suspend farmer profiles. Handle buyer accounts.</p>
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th>Farm/Location</th>
                        <th>Statistics</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($user = mysqli_fetch_assoc($users_result)): ?>
                    <tr>
                        <td><?php echo $user['id']; ?></td>
                        <td><?php echo htmlspecialchars($user['name']); ?></td>
                        <td><?php echo htmlspecialchars($user['email']); ?></td>
                        <td><?php echo ucfirst($user['role']); ?></td>
                        <td><span class="status-badge status-<?php echo $user['user_status']; ?>"><?php echo ucfirst($user['user_status']); ?></span></td>
                        <td><?php echo htmlspecialchars($user['farm_name'] ?? 'N/A'); ?> / <?php echo htmlspecialchars($user['location'] ?? 'N/A'); ?></td>
                        <td>
                            <?php if ($user['role'] === 'farmer'): ?>
                                <small>
                                    Earnings: ৳<?php echo number_format($user['total_earnings'] ?? 0, 2); ?><br>
                                    Orders: <?php echo $user['farmer_orders'] ?? 0; ?><br>
                                    Rating: <?php echo number_format($user['rating'] ?? 0, 1); ?> ⭐
                                </small>
                            <?php else: ?>
                                <small>
                                    Orders: <?php echo $user['buyer_orders'] ?? 0; ?><br>
                                    Spent: ৳<?php echo number_format($user['buyer_total_spent'] ?? 0, 2); ?>
                                </small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($user['role'] === 'farmer'): ?>
                                <div style="display: flex; gap: 5px; flex-wrap: wrap;">
                                    <?php if ($user['user_status'] === 'suspended'): ?>
                                        <form method="POST" style="display: inline;">
                                            <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                            <button type="submit" name="approve_farmer" class="btn btn-success">Activate</button>
                                        </form>
                                    <?php else: ?>
                                        <form method="POST" style="display: inline;">
                                            <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                            <button type="submit" name="approve_farmer" class="btn btn-success">Approve</button>
                                        </form>
                                        <form method="POST" style="display: inline;">
                                            <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                            <button type="submit" name="suspend_farmer" class="btn btn-warning">Suspend</button>
                                        </form>
                                    <?php endif; ?>
                                    <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete this farmer? This will delete all their products, orders, and reviews!');">
                                        <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                        <input type="hidden" name="user_role" value="farmer">
                                        <button type="submit" name="delete_user" class="btn btn-danger">Delete</button>
                                    </form>
                                    <a href="admin.php?farmer_id=<?php echo $user['id']; ?>" target="_blank" class="btn btn-primary" style="text-decoration: none;">View Dashboard</a>
                                </div>
                            <?php else: ?>
                                <div style="display: flex; gap: 5px; flex-wrap: wrap;">
                                    <?php if ($user['user_status'] === 'suspended'): ?>
                                        <form method="POST" style="display: inline;">
                                            <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                            <button type="submit" name="activate_buyer" class="btn btn-success">Activate</button>
                                        </form>
                                    <?php else: ?>
                                        <form method="POST" style="display: inline;">
                                            <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                            <button type="submit" name="suspend_buyer" class="btn btn-warning">Suspend</button>
                                        </form>
                                    <?php endif; ?>
                                    <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete this buyer? This will delete all their orders and reviews!');">
                                        <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                        <input type="hidden" name="user_role" value="buyer">
                                        <button type="submit" name="delete_user" class="btn btn-danger">Delete</button>
                                    </form>
                                    <a href="profile.php?buyer_id=<?php echo $user['id']; ?>" target="_blank" class="btn btn-primary" style="text-decoration: none;">View Profile</a>
                                </div>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>

        <!-- 2. Database & System Oversight -->
        <div id="database-oversight" class="section">
            <h2>2. Database & System Oversight</h2>
            <p>Maintain the centralized database, ensure integrity, backups, security. Monitor system performance and troubleshoot errors.</p>
            <div class="stats-grid">
                <div class="stat-card">
                    <h3>Total Farmers</h3>
                    <p><?php echo $stats['total_farmers'] ?? 0; ?></p>
                </div>
                <div class="stat-card">
                    <h3>Total Buyers</h3>
                    <p><?php echo $stats['total_buyers'] ?? 0; ?></p>
                </div>
                <div class="stat-card">
                    <h3>Total Products</h3>
                    <p><?php echo $stats['total_products'] ?? 0; ?></p>
                </div>
                <div class="stat-card">
                    <h3>Total Orders</h3>
                    <p><?php echo $stats['total_orders'] ?? 0; ?></p>
                </div>
                <div class="stat-card">
                    <h3>Delivered Orders</h3>
                    <p><?php echo $stats['delivered_orders'] ?? 0; ?></p>
                </div>
                <div class="stat-card">
                    <h3>Pending Orders</h3>
                    <p><?php echo $stats['pending_orders'] ?? 0; ?></p>
                </div>
                <div class="stat-card">
                    <h3>Total Revenue</h3>
                    <p>৳<?php echo number_format($stats['total_revenue'] ?? 0, 2); ?></p>
                </div>
                <div class="stat-card">
                    <h3>Farmer Earnings</h3>
                    <p>৳<?php echo number_format($stats['total_farmer_earnings'] ?? 0, 2); ?></p>
                </div>
                <div class="stat-card">
                    <h3>Pending Reviews</h3>
                    <p><?php echo $stats['pending_reviews'] ?? 0; ?></p>
                </div>
            </div>
            <form method="POST">
                <button type="submit" name="create_backup" class="btn btn-primary">Create Database Backup</button>
            </form>
        </div>

        <!-- 3. Quality & Transparency Control -->
        <div id="quality-control" class="section">
            <h2>3. Quality & Transparency Control</h2>
            <p>Ensure price transparency rules are enforced. Moderate or validate buyer reviews on farmer profiles. Prevent fake listings or price manipulation.</p>
            <table>
                <thead>
                    <tr>
                        <th>Review ID</th>
                        <th>Reviewer</th>
                        <th>Farmer</th>
                        <th>Rating</th>
                        <th>Comment</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    // Reset pointer and check if there are reviews
                    mysqli_data_seek($reviews_result, 0);
                    if (mysqli_num_rows($reviews_result) > 0):
                        while ($review = mysqli_fetch_assoc($reviews_result)): ?>
                        <tr>
                            <td><?php echo $review['id']; ?></td>
                            <td><?php echo htmlspecialchars($review['reviewer_name']); ?></td>
                            <td><?php echo htmlspecialchars($review['farmer_name']); ?></td>
                            <td><?php echo $review['rating']; ?>/5 ⭐</td>
                            <td><?php echo htmlspecialchars($review['comment'] ?? 'No comment'); ?></td>
                            <td>
                                <form method="POST" style="display: inline;">
                                    <input type="hidden" name="review_id" value="<?php echo $review['id']; ?>">
                                    <input type="hidden" name="action" value="approve">
                                    <button type="submit" name="moderate_review" class="btn btn-success">Approve</button>
                                </form>
                                <form method="POST" style="display: inline;">
                                    <input type="hidden" name="review_id" value="<?php echo $review['id']; ?>">
                                    <input type="hidden" name="action" value="reject">
                                    <button type="submit" name="moderate_review" class="btn btn-danger">Reject</button>
                                </form>
                            </td>
                        </tr>
                        <?php endwhile; 
                    else: ?>
                        <tr>
                            <td colspan="6" style="text-align: center; padding: 40px; color: #666;">
                                No pending reviews to moderate.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- 4. Logistics Coordination Support -->
        <div id="logistics-support" class="section">
            <h2>4. Logistics Coordination Support</h2>
            <p>Oversee integration of delivery tracking data. Resolve disputes between farmers and buyers.</p>
            <table>
                <thead>
                    <tr>
                        <th>Order ID</th>
                        <th>Buyer</th>
                        <th>Farmer</th>
                        <th>Total Amount</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    // Reset pointer for orders result
                    mysqli_data_seek($orders_result, 0);
                    if (mysqli_num_rows($orders_result) > 0):
                        while ($order = mysqli_fetch_assoc($orders_result)): ?>
                        <tr>
                            <td>#<?php echo $order['id']; ?></td>
                            <td>
                                <?php echo htmlspecialchars($order['buyer_name']); ?><br>
                                <small style="color: #666;">ID: <?php echo $order['buyer_id']; ?></small>
                            </td>
                            <td>
                                <?php echo htmlspecialchars($order['farmer_name']); ?><br>
                                <small style="color: #666;">ID: <?php echo $order['farmer_id']; ?></small>
                            </td>
                            <td>৳<?php echo number_format($order['total_amount'], 2); ?></td>
                            <td><span class="status-badge status-<?php echo strtolower($order['status']); ?>"><?php echo ucfirst($order['status']); ?></span></td>
                            <td>
                                <form method="POST" style="display: inline-block;">
                                    <input type="hidden" name="order_id" value="<?php echo $order['id']; ?>">
                                    <select name="status" style="padding: 5px; margin-right: 5px;">
                                        <option value="pending" <?php echo $order['status'] == 'pending' ? 'selected' : ''; ?>>Pending</option>
                                        <option value="confirmed" <?php echo $order['status'] == 'confirmed' ? 'selected' : ''; ?>>Confirmed</option>
                                        <option value="shipped" <?php echo $order['status'] == 'shipped' ? 'selected' : ''; ?>>Shipped</option>
                                        <option value="delivered" <?php echo $order['status'] == 'delivered' ? 'selected' : ''; ?>>Delivered</option>
                                        <option value="cancelled" <?php echo $order['status'] == 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                                    </select>
                                    <button type="submit" name="update_order_status" class="btn btn-primary">Update</button>
                                </form>
                            </td>
                        </tr>
                        <?php endwhile; 
                    else: ?>
                        <tr>
                            <td colspan="6" style="text-align: center; padding: 40px; color: #666;">
                                No orders found.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- 6. Product Management -->
        <div id="product-management" class="section">
            <h2>6. Product Management</h2>
            <p>Add, edit, and manage products for all farmers. Monitor product listings and stock levels.</p>
            
            <div style="margin-bottom: 30px;">
                <button onclick="openAddProductModal()" class="btn btn-primary" style="margin-bottom: 20px;">+ Add New Product</button>
            </div>

            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Product Name</th>
                        <th>Farmer</th>
                        <th>Category</th>
                        <th>Price</th>
                        <th>Stock</th>
                        <th>Unit</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    mysqli_data_seek($products_result, 0);
                    if (mysqli_num_rows($products_result) > 0):
                        while ($product = mysqli_fetch_assoc($products_result)): ?>
                        <tr>
                            <td><?php echo $product['id']; ?></td>
                            <td>
                                <strong><?php echo htmlspecialchars($product['name']); ?></strong><br>
                                <small style="color: #666;"><?php echo htmlspecialchars(substr($product['description'], 0, 50)); ?>...</small>
                            </td>
                            <td>
                                <?php echo htmlspecialchars($product['farmer_name']); ?><br>
                                <small style="color: #666;">ID: <?php echo $product['farmer_id']; ?></small>
                            </td>
                            <td><?php echo htmlspecialchars($product['category']); ?></td>
                            <td>৳<?php echo number_format($product['price'], 2); ?></td>
                            <td>
                                <span style="color: <?php echo $product['stock_quantity'] > 0 ? '#27ae60' : '#e74c3c'; ?>; font-weight: bold;">
                                    <?php echo $product['stock_quantity']; ?>
                                </span>
                            </td>
                            <td><?php echo htmlspecialchars($product['unit']); ?></td>
                            <td>
                                <button onclick="editProduct(<?php echo $product['id']; ?>, '<?php echo addslashes($product['name']); ?>', '<?php echo addslashes($product['description']); ?>', <?php echo $product['price']; ?>, '<?php echo addslashes($product['category']); ?>', <?php echo $product['stock_quantity']; ?>, '<?php echo addslashes($product['unit']); ?>', '<?php echo addslashes($product['image']); ?>', <?php echo $product['farmer_id']; ?>)" class="btn btn-primary" style="margin-bottom: 5px;">Edit</button>
                                <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete this product?');">
                                    <input type="hidden" name="product_id" value="<?php echo $product['id']; ?>">
                                    <button type="submit" name="delete_product" class="btn btn-danger">Delete</button>
                                </form>
                            </td>
                        </tr>
                        <?php endwhile; 
                    else: ?>
                        <tr>
                            <td colspan="8" style="text-align: center; padding: 40px; color: #666;">
                                No products found.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- 5. Platform Maintenance -->
        <div id="platform-maintenance" class="section">
            <h2>5. Platform Maintenance</h2>
            <p>Update UI/UX, manage server-side logic, ensure secure authentication and role-based access.</p>
            <form method="POST">
                <div class="form-group">
                    <label>Commission Rate (%)</label>
                    <input type="number" name="commission_rate" value="<?php echo $commission_rate; ?>" step="0.1" min="0" max="100" required>
                </div>
                <div class="form-group">
                    <label>Platform Fee (৳)</label>
                    <input type="number" name="platform_fee" value="<?php echo $platform_fee; ?>" step="1" min="0" required>
                </div>
                <button type="submit" name="update_settings" class="btn btn-primary">Update Settings</button>
            </form>
        </div>
    </div>

    <!-- Add Product Modal -->
    <div id="addProductModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeAddProductModal()">&times;</span>
            <h2 style="margin-bottom: 20px;">Add New Product</h2>
            <form method="POST">
                <div class="form-group">
                    <label>Select Farmer *</label>
                    <select name="farmer_id" required>
                        <option value="">-- Select Farmer --</option>
                        <?php 
                        mysqli_data_seek($farmers_result, 0);
                        while ($farmer = mysqli_fetch_assoc($farmers_result)): ?>
                            <option value="<?php echo $farmer['id']; ?>">
                                <?php echo htmlspecialchars($farmer['name']); ?> 
                                (<?php echo htmlspecialchars($farmer['farm_name'] ?? 'No Farm Name'); ?>)
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Product Name *</label>
                    <input type="text" name="name" required>
                </div>
                <div class="form-group">
                    <label>Description</label>
                    <textarea name="description" rows="3" style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;"></textarea>
                </div>
                <div class="form-group">
                    <label>Price (৳) *</label>
                    <input type="number" name="price" step="0.01" min="0" required>
                </div>
                <div class="form-group">
                    <label>Category *</label>
                    <select name="category" required>
                        <option value="Vegetables">Vegetables</option>
                        <option value="Fruits">Fruits</option>
                        <option value="Dairy">Dairy</option>
                        <option value="Spices">Spices</option>
                        <option value="Grains">Grains</option>
                        <option value="Other">Other</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Stock Quantity *</label>
                    <input type="number" name="stock" min="0" required>
                </div>
                <div class="form-group">
                    <label>Unit *</label>
                    <select name="unit" required>
                        <option value="kg">kg</option>
                        <option value="piece">piece</option>
                        <option value="dozen">dozen</option>
                        <option value="liter">liter</option>
                        <option value="pack">pack</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Image URL</label>
                    <input type="text" name="image" placeholder="Enter image URL or leave blank for default">
                </div>
                <button type="submit" name="add_product" class="btn btn-primary" style="width: 100%;">Add Product</button>
            </form>
        </div>
    </div>

    <!-- Edit Product Modal -->
    <div id="editProductModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeEditProductModal()">&times;</span>
            <h2 style="margin-bottom: 20px;">Edit Product</h2>
            <form method="POST">
                <input type="hidden" name="product_id" id="edit_product_id">
                <div class="form-group">
                    <label>Product Name *</label>
                    <input type="text" name="name" id="edit_name" required>
                </div>
                <div class="form-group">
                    <label>Description</label>
                    <textarea name="description" id="edit_description" rows="3" style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;"></textarea>
                </div>
                <div class="form-group">
                    <label>Price (৳) *</label>
                    <input type="number" name="price" id="edit_price" step="0.01" min="0" required>
                </div>
                <div class="form-group">
                    <label>Category *</label>
                    <select name="category" id="edit_category" required>
                        <option value="Vegetables">Vegetables</option>
                        <option value="Fruits">Fruits</option>
                        <option value="Dairy">Dairy</option>
                        <option value="Spices">Spices</option>
                        <option value="Grains">Grains</option>
                        <option value="Other">Other</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Stock Quantity *</label>
                    <input type="number" name="stock" id="edit_stock" min="0" required>
                </div>
                <div class="form-group">
                    <label>Unit *</label>
                    <select name="unit" id="edit_unit" required>
                        <option value="kg">kg</option>
                        <option value="piece">piece</option>
                        <option value="dozen">dozen</option>
                        <option value="liter">liter</option>
                        <option value="pack">pack</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Image URL</label>
                    <input type="text" name="image" id="edit_image" placeholder="Enter image URL">
                </div>
                <button type="submit" name="edit_product" class="btn btn-primary" style="width: 100%;">Update Product</button>
            </form>
        </div>
    </div>

    <script>
        function showSection(sectionId, clickedElement) {
            // Hide all sections
            const sections = document.querySelectorAll('.section');
            sections.forEach(section => section.style.display = 'none');
            
            // Show selected section
            const targetSection = document.getElementById(sectionId);
            if (targetSection) {
                targetSection.style.display = 'block';
            }

            // Update active state of navigation links
            const links = document.querySelectorAll('.nav-links li');
            links.forEach(link => link.classList.remove('active'));
            
            // Add active class to clicked element
            if (clickedElement) {
                clickedElement.classList.add('active');
            }
        }

        // Make sure user-management is shown by default on page load
        document.addEventListener('DOMContentLoaded', function() {
            const defaultLink = document.querySelector('.nav-links li.active');
            if (defaultLink) {
                showSection('user-management', defaultLink);
            }
        });

        function openAddProductModal() {
            document.getElementById('addProductModal').style.display = 'block';
        }

        function closeAddProductModal() {
            document.getElementById('addProductModal').style.display = 'none';
        }

        function editProduct(id, name, description, price, category, stock, unit, image, farmerId) {
            document.getElementById('edit_product_id').value = id;
            document.getElementById('edit_name').value = name;
            document.getElementById('edit_description').value = description;
            document.getElementById('edit_price').value = price;
            document.getElementById('edit_category').value = category;
            document.getElementById('edit_stock').value = stock;
            document.getElementById('edit_unit').value = unit;
            document.getElementById('edit_image').value = image;
            document.getElementById('editProductModal').style.display = 'block';
        }

        function closeEditProductModal() {
            document.getElementById('editProductModal').style.display = 'none';
        }

        // Close modals when clicking outside
        window.onclick = function(event) {
            const addModal = document.getElementById('addProductModal');
            const editModal = document.getElementById('editProductModal');
            if (event.target == addModal) {
                closeAddProductModal();
            }
            if (event.target == editModal) {
                closeEditProductModal();
            }
        }
    </script>

</body>
</html>

<?php
mysqli_close($conn);
?>