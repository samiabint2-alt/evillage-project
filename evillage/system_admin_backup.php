<?php
session_start();
if (!isset($_SESSION['id']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.html");
    exit;
}

$conn = mysqli_connect('localhost', 'root', '', 'evillage') or die("Connection failed");

// Create system_settings table if not exists
$create_settings_table = "CREATE TABLE IF NOT EXISTS system_settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    setting_key VARCHAR(50) UNIQUE NOT NULL,
    setting_value VARCHAR(100) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)";
mysqli_query($conn, $create_settings_table);

// Get system settings
$settings_query = "SELECT setting_key, setting_value FROM system_settings";
$settings_result = mysqli_query($conn, $settings_query);
$system_settings = [];
while ($setting = mysqli_fetch_assoc($settings_result)) {
    $system_settings[$setting['setting_key']] = $setting['setting_value'];
}

// Set default values if not set
$commission_rate = $system_settings['commission_rate'] ?? 5.0;
$platform_fee = $system_settings['platform_fee'] ?? 10.0;

// Handle success/error messages
$message = '';
$message_type = '';
if (isset($_GET['msg'])) {
    switch ($_GET['msg']) {
        case 'farmer_approved':
            $message = 'Farmer approved successfully!';
            $message_type = 'success';
            break;
        case 'farmer_rejected':
            $message = 'Farmer application rejected!';
            $message_type = 'success';
            break;
        case 'user_suspended':
            $message = 'User suspended successfully!';
            $message_type = 'success';
            break;
        case 'user_activated':
            $message = 'User activated successfully!';
            $message_type = 'success';
            break;
        case 'user_deleted':
            $message = 'User deleted successfully!';
            $message_type = 'success';
            break;
        case 'order_updated':
            $message = 'Order status updated successfully!';
            $message_type = 'success';
            break;
        case 'settings_updated':
            $message = 'System settings updated successfully!';
            $message_type = 'success';
            break;
    }
}

// Get dashboard statistics
$stats_query = "SELECT
    (SELECT COUNT(*) FROM users WHERE role = 'farmer') as total_farmers,
    (SELECT COUNT(*) FROM users WHERE role = 'buyer') as total_buyers,
    (SELECT COUNT(*) FROM products) as total_products,
    (SELECT COUNT(*) FROM orders) as total_orders,
    (SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE status = 'delivered') as total_revenue,
    (SELECT COUNT(*) FROM farmer_profiles WHERE rating = 0 OR rating IS NULL) as pending_verifications,
    (SELECT COUNT(*) FROM orders WHERE status = 'pending') as pending_orders,
    (SELECT COUNT(*) FROM orders WHERE DATE(created_at) = CURDATE()) as today_orders,
    (SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE DATE(created_at) = CURDATE() AND status = 'delivered') as today_revenue
";
$stats = mysqli_fetch_assoc(mysqli_query($conn, $stats_query));

// Get recent users with status
$users_query = "SELECT u.*, fp.farm_name, fp.location,
                CASE WHEN u.status IS NULL THEN 'active' ELSE u.status END as user_status
                FROM users u
                LEFT JOIN farmer_profiles fp ON fp.user_id = u.id
                ORDER BY u.created_at DESC
                LIMIT 20";
$users_result = mysqli_query($conn, $users_query);

// Get recent orders with more details
$orders_query = "SELECT o.*, u.name as buyer_name, f.name as farmer_name,
                (SELECT COUNT(*) FROM order_items WHERE order_id = o.id) as item_count
                FROM orders o
                JOIN users u ON o.buyer_id = u.id
                JOIN users f ON o.farmer_id = f.id
                ORDER BY o.created_at DESC
                LIMIT 20";
$orders_result = mysqli_query($conn, $orders_query);

// Get monthly revenue data for charts
$monthly_revenue_query = "SELECT
    DATE_FORMAT(created_at, '%Y-%m') as month,
    SUM(total_amount) as revenue,
    COUNT(*) as order_count
    FROM orders
    WHERE status = 'delivered' AND created_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
    GROUP BY DATE_FORMAT(created_at, '%Y-%m')
    ORDER BY month DESC";
$monthly_revenue_result = mysqli_query($conn, $monthly_revenue_query);

// Handle user management actions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['approve_farmer'])) {
        $user_id = intval($_POST['user_id']);
        $update_query = "UPDATE farmer_profiles SET rating = 3.0, total_reviews = 0 WHERE user_id = ?";
        $stmt = $conn->prepare($update_query);
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $stmt->close();
        header("Location: system_admin.php?msg=farmer_approved");
        exit;
    }

    if (isset($_POST['reject_farmer'])) {
        $user_id = intval($_POST['user_id']);
        // Delete farmer profile and set role to buyer
        $delete_query = "DELETE FROM farmer_profiles WHERE user_id = ?";
        $stmt = $conn->prepare($delete_query);
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $stmt->close();

        $update_query = "UPDATE users SET role = 'buyer' WHERE id = ?";
        $stmt = $conn->prepare($update_query);
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $stmt->close();
        header("Location: system_admin.php?msg=farmer_rejected");
        exit;
    }

    if (isset($_POST['suspend_user'])) {
        $user_id = intval($_POST['user_id']);
        // Add status field to users table if not exists
        $alter_query = "ALTER TABLE users ADD COLUMN IF NOT EXISTS status ENUM('active', 'suspended') DEFAULT 'active'";
        mysqli_query($conn, $alter_query);

        $update_query = "UPDATE users SET status = 'suspended' WHERE id = ?";
        $stmt = $conn->prepare($update_query);
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $stmt->close();
        header("Location: system_admin.php?msg=user_suspended");
        exit;
    }

    if (isset($_POST['activate_user'])) {
        $user_id = intval($_POST['user_id']);
        $alter_query = "ALTER TABLE users ADD COLUMN IF NOT EXISTS status ENUM('active', 'suspended') DEFAULT 'active'";
        mysqli_query($conn, $alter_query);

        $update_query = "UPDATE users SET status = 'active' WHERE id = ?";
        $stmt = $conn->prepare($update_query);
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $stmt->close();
        header("Location: system_admin.php?msg=user_activated");
        exit;
    }

    if (isset($_POST['delete_user'])) {
        $user_id = intval($_POST['user_id']);
        // Delete related records first
        mysqli_query($conn, "DELETE FROM farmer_profiles WHERE user_id = $user_id");
        mysqli_query($conn, "DELETE FROM orders WHERE buyer_id = $user_id OR farmer_id = $user_id");
        mysqli_query($conn, "DELETE FROM order_items WHERE order_id IN (SELECT id FROM orders WHERE buyer_id = $user_id OR farmer_id = $user_id)");
        mysqli_query($conn, "DELETE FROM reviews WHERE user_id = $user_id");

        $delete_query = "DELETE FROM users WHERE id = ?";
        $stmt = $conn->prepare($delete_query);
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $stmt->close();
        header("Location: system_admin.php?msg=user_deleted");
        exit;
    }

    if (isset($_POST['update_order_status'])) {
        $order_id = intval($_POST['order_id']);
        $new_status = $_POST['status'];

        $update_query = "UPDATE orders SET status = ? WHERE id = ?";
        $stmt = $conn->prepare($update_query);
        $stmt->bind_param("si", $new_status, $order_id);
        $stmt->execute();
        $stmt->close();
        header("Location: system_admin.php?msg=order_updated");
        exit;
    }

    if (isset($_POST['update_settings'])) {
        $commission_rate = floatval($_POST['commission_rate']);
        $platform_fee = floatval($_POST['platform_fee']);

        // Store settings in a settings table or config file
        $settings_query = "INSERT INTO system_settings (setting_key, setting_value) VALUES
                          ('commission_rate', ?), ('platform_fee', ?)
                          ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)";
        $stmt = $conn->prepare($settings_query);
        $stmt->bind_param("dd", $commission_rate, $platform_fee);
        $stmt->execute();
        $stmt->close();
        header("Location: system_admin.php?msg=settings_updated");
        exit;
    }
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

        /* --- Sidebar Navigation --- */
        .sidebar {
            width: 260px;
            background: var(--admin-blue);
            height: 100vh;
            color: white;
            padding: 25px;
            position: fixed;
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

        /* --- Main Content --- */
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

        /* --- Stats Cards --- */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 40px;
        }

        .stat-card {
            background: var(--white);
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
            border-top: 4px solid var(--accent);
            transition: 0.3s;
        }

        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(0,0,0,0.1);
        }

        .stat-card h3 {
            color: #7f8c8d;
            font-size: 14px;
            text-transform: uppercase;
            margin-bottom: 10px;
        }

        .stat-card p {
            font-size: 28px;
            font-weight: bold;
            margin: 0;
            color: var(--admin-blue);
        }

        .stat-card.warning p { color: var(--warning); }
        .stat-card.danger p { color: var(--danger); }

        /* --- Data Tables --- */
        .data-container {
            background: var(--white);
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
            margin-bottom: 30px;
        }

        .data-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }

        .data-header h2 {
            color: var(--admin-blue);
            margin: 0;
        }

        .btn-export {
            padding: 10px 20px;
            background: var(--accent);
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-weight: bold;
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
            font-size: 14px;
        }

        th {
            background: #f8f9fa;
            font-weight: bold;
            color: var(--admin-blue);
        }

        .role-badge {
            padding: 4px 10px;
            border-radius: 15px;
            font-size: 12px;
            font-weight: bold;
            text-transform: uppercase;
        }

        .role-farmer {
            background: #e8f5e9;
            color: #2e7d32;
        }
        .role-buyer {
            background: #fff3e0;
            color: #ef6c00;
        }
        .role-admin {
            background: #e3f2fd;
            color: #1976d2;
        }

        .status-badge {
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: bold;
        }

        .status-active {
            background: #d4edda;
            color: #155724;
        }
        .status-pending {
            background: #fff3cd;
            color: #856404;
        }
        .status-suspended {
            background: #f8d7da;
            color: #721c24;
        }

        .btn-action {
            padding: 6px 12px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12px;
            margin-right: 5px;
            font-weight: bold;
        }

        .btn-approve {
            background: var(--success);
            color: white;
        }
        .btn-reject {
            background: var(--danger);
            color: white;
        }

        /* Switch Toggle */
        .switch {
            position: relative;
            display: inline-block;
            width: 50px;
            height: 24px;
        }

        .switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }

        .slider {
            position: absolute;
            cursor: pointer;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: #ccc;
            transition: .4s;
            border-radius: 24px;
        }

        .slider:before {
            position: absolute;
            content: "";
            height: 18px;
            width: 18px;
            left: 3px;
            bottom: 3px;
            background-color: white;
            transition: .4s;
            border-radius: 50%;
        }

        input:checked + .slider {
            background-color: var(--accent);
        }

        input:checked + .slider:before {
            transform: translateX(26px);
        }

        /* Form styling */
        input[type="number"], input[type="text"], select, textarea {
            width: 100%;
            padding: 8px 12px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 14px;
            margin-bottom: 5px;
        }

        textarea {
            resize: vertical;
            min-height: 80px;
        }

        /* Warning stat card */
        .stat-card.warning {
            border-left: 4px solid var(--warning);
        }

        /* Enhanced table styling */
        table tr:hover {
            background-color: #f8f9fa;
        }

        .status-update-dropdown select {
            font-size: 12px;
            padding: 4px 8px;
        }
        .btn-reject {
            background: var(--danger);
            color: white;
        }
        .btn-manage {
            background: #eee;
            color: #333;
        }
        .btn-suspend {
            background: var(--warning);
            color: white;
        }

        .order-status {
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: bold;
        }

        .status-delivered { background: #d4edda; color: #155724; }
        .status-pending { background: #fff3cd; color: #856404; }
        .status-shipped { background: #d1ecf1; color: #0c5460; }
        .status-cancelled { background: #f8d7da; color: #721c24; }

        @media (max-width: 900px) {
            .sidebar {
                width: 70px;
                padding: 10px;
            }
            .sidebar h2, .sidebar span {
                display: none;
            }
            .main-content {
                margin-left: 70px;
                width: calc(100% - 70px);
            }
            .stats-grid {
                grid-template-columns: 1fr;
            }
            .data-header {
                flex-direction: column;
                gap: 15px;
                align-items: flex-start;
            }
        }
    </style>
</head>
<body>

    <div class="sidebar">
        <h2>E-VILLAGE ADMIN</h2>
        <ul class="nav-links">
            <li class="active" onclick="showOverview()">📊 <span>Overview</span></li>
            <li onclick="showUsers()">👥 <span>User Management</span></li>
            <li onclick="showOrders()">🚜 <span>Platform Orders</span></li>
            <li onclick="showReports()">📈 <span>Financial Reports</span></li>
            <li onclick="showSettings()">⚙️ <span>System Settings</span></li>
            <li style="margin-top: 50px; color: #ff7675;"><a href="logout.php" style="color: inherit; text-decoration: none; display: block;">🚪 <span>Logout</span></a></li>
        </ul>
    </div>

    <div class="main-content">
        <?php if ($message): ?>
        <div class="message <?php echo $message_type; ?>" style="padding: 15px; margin-bottom: 20px; border-radius: 5px; background: <?php echo $message_type === 'success' ? '#d4edda' : '#f8d7da'; ?>; color: <?php echo $message_type === 'success' ? '#155724' : '#721c24'; ?>; border: 1px solid <?php echo $message_type === 'success' ? '#c3e6cb' : '#f5c6cb'; ?>;">
            <?php echo $message; ?>
        </div>
        <?php endif; ?>

        <div class="top-bar">
            <h1>System Overview</h1>
            <div class="user-info">January 19, 2026 | Logged in as: Admin</div>
        </div>

        <div class="stats-grid">
            <div class="stat-card">
                <h3>Total Revenue</h3>
                <p>৳<?php echo number_format($stats['total_revenue'], 0); ?></p>
            </div>
            <div class="stat-card">
                <h3>Today's Revenue</h3>
                <p>৳<?php echo number_format($stats['today_revenue'], 0); ?></p>
            </div>
            <div class="stat-card">
                <h3>Total Farmers</h3>
                <p><?php echo $stats['total_farmers']; ?></p>
            </div>
            <div class="stat-card">
                <h3>Active Customers</h3>
                <p><?php echo $stats['total_buyers']; ?></p>
            </div>
            <div class="stat-card <?php echo $stats['pending_verifications'] > 0 ? 'warning' : ''; ?>">
                <h3>Pending Verifications</h3>
                <p><?php echo $stats['pending_verifications']; ?></p>
            </div>
            <div class="stat-card">
                <h3>Pending Orders</h3>
                <p><?php echo $stats['pending_orders']; ?></p>
            </div>
            <div class="stat-card">
                <h3>Total Products</h3>
                <p><?php echo $stats['total_products']; ?></p>
            </div>
            <div class="stat-card">
                <h3>Today's Orders</h3>
                <p><?php echo $stats['today_orders']; ?></p>
            </div>
        </div>

        <!-- Overview Content -->
        <div id="overview-content">
            <div class="data-container">
                <div class="data-header">
                    <h2>Recent User Registrations</h2>
                    <button class="btn-export">Export Report</button>
                </div>

                <table>
                    <thead>
                        <tr>
                            <th>User ID</th>
                            <th>Name</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th>Location</th>
                            <th>Joined Date</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($user = mysqli_fetch_assoc($users_result)): ?>
                            <tr>
                                <td>#<?php echo $user['id']; ?></td>
                                <td><?php echo htmlspecialchars($user['name']); ?></td>
                                <td>
                                    <span class="role-badge role-<?php echo $user['role']; ?>">
                                        <?php echo ucfirst($user['role']); ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="status-badge status-active">Active</span>
                                </td>
                                <td><?php echo htmlspecialchars($user['location'] ?? 'N/A'); ?></td>
                                <td><?php echo date('M d, Y', strtotime($user['created_at'])); ?></td>
                                <td>
                                    <?php if ($user['role'] === 'farmer'): ?>
                                        <form method="POST" style="display: inline;">
                                            <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                            <button type="submit" name="approve_farmer" class="btn-action btn-approve">Approve</button>
                                        </form>
                                        <button class="btn-action btn-reject">Reject</button>
                                    <?php else: ?>
                                        <button class="btn-action btn-manage">Manage</button>
                                        <form method="POST" style="display: inline;">
                                            <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                            <button type="submit" name="suspend_user" class="btn-action btn-suspend">Suspend</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>

            <div class="data-container">
                <div class="data-header">
                    <h2>Recent Orders</h2>
                    <button class="btn-export">View All Orders</button>
                </div>

                <table>
                    <thead>
                        <tr>
                            <th>Order ID</th>
                            <th>Customer</th>
                            <th>Farmer</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($order = mysqli_fetch_assoc($orders_result)): ?>
                            <tr>
                                <td>#<?php echo $order['id']; ?></td>
                                <td><?php echo htmlspecialchars($order['buyer_name']); ?></td>
                                <td><?php echo htmlspecialchars($order['farmer_name']); ?></td>
                                <td>৳<?php echo number_format($order['total_amount'], 2); ?></td>
                                <td>
                                    <span class="order-status status-<?php echo strtolower($order['status']); ?>">
                                        <?php echo ucfirst($order['status']); ?>
                                    </span>
                                </td>
                                <td><?php echo date('M d, Y', strtotime($order['created_at'])); ?></td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- User Management Content (Hidden by default) -->
        <div id="users-content" style="display: none;">
            <div class="data-container">
                <div class="data-header">
                    <h2>User Management</h2>
                    <div>
                        <input type="text" id="userSearch" placeholder="Search users..." style="padding: 8px; border: 1px solid #ddd; border-radius: 4px; margin-right: 10px;" onkeyup="filterUsers()">
                        <select id="roleFilter" style="padding: 8px; border: 1px solid #ddd; border-radius: 4px; margin-right: 10px;" onchange="filterUsers()">
                            <option value="">All Roles</option>
                            <option value="farmer">Farmers</option>
                            <option value="buyer">Buyers</option>
                            <option value="admin">Admins</option>
                        </select>
                        <button class="btn-export" onclick="exportUsers()">Export Users</button>
                    </div>
                </div>

                <table id="usersTable">
                    <thead>
                        <tr>
                            <th>User ID</th>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th>Farm/Location</th>
                            <th>Joined Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        mysqli_data_seek($users_result, 0); // Reset result pointer
                        while ($user = mysqli_fetch_assoc($users_result)):
                            $user_status = $user['user_status'] ?? 'active';
                            $is_pending_farmer = ($user['role'] === 'farmer' && ($user['farm_name'] == '' || $user['farm_name'] == null));
                        ?>
                            <tr data-role="<?php echo $user['role']; ?>" data-status="<?php echo $user_status; ?>">
                                <td>#<?php echo $user['id']; ?></td>
                                <td><?php echo htmlspecialchars($user['name']); ?></td>
                                <td><?php echo htmlspecialchars($user['email']); ?></td>
                                <td>
                                    <span class="role-badge role-<?php echo $user['role']; ?>">
                                        <?php echo ucfirst($user['role']); ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="status-badge status-<?php echo $user_status; ?>">
                                        <?php echo ucfirst($user_status); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($user['role'] === 'farmer' && $user['farm_name']): ?>
                                        <?php echo htmlspecialchars($user['farm_name']); ?><br>
                                        <small style="color: #666;"><?php echo htmlspecialchars($user['location'] ?? 'N/A'); ?></small>
                                    <?php else: ?>
                                        N/A
                                    <?php endif; ?>
                                </td>
                                <td><?php echo date('M d, Y', strtotime($user['created_at'])); ?></td>
                                <td>
                                    <?php if ($is_pending_farmer): ?>
                                        <form method="POST" style="display: inline;">
                                            <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                            <button type="submit" name="approve_farmer" class="btn-action btn-approve">Approve</button>
                                        </form>
                                        <form method="POST" style="display: inline;">
                                            <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                            <button type="submit" name="reject_farmer" class="btn-action btn-reject">Reject</button>
                                        </form>
                                    <?php else: ?>
                                        <?php if ($user_status === 'active'): ?>
                                            <form method="POST" style="display: inline;">
                                                <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                                <button type="submit" name="suspend_user" class="btn-action btn-suspend">Suspend</button>
                                            </form>
                                        <?php else: ?>
                                            <form method="POST" style="display: inline;">
                                                <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                                <button type="submit" name="activate_user" class="btn-action btn-approve">Activate</button>
                                            </form>
                                        <?php endif; ?>
                                        <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete this user?')">
                                            <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                            <button type="submit" name="delete_user" class="btn-action btn-reject">Delete</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Orders Content (Hidden by default) -->
        <div id="orders-content" style="display: none;">
            <div class="data-container">
                <div class="data-header">
                    <h2>All Platform Orders</h2>
                    <div>
                        <select id="orderStatusFilter" style="padding: 8px; border: 1px solid #ddd; border-radius: 4px; margin-right: 10px;" onchange="filterOrders()">
                            <option value="">All Status</option>
                            <option value="pending">Pending</option>
                            <option value="confirmed">Confirmed</option>
                            <option value="shipped">Shipped</option>
                            <option value="delivered">Delivered</option>
                            <option value="cancelled">Cancelled</option>
                        </select>
                        <button class="btn-export" onclick="exportOrders()">Export Orders</button>
                    </div>
                </div>

                <table id="ordersTable">
                    <thead>
                        <tr>
                            <th>Order ID</th>
                            <th>Customer</th>
                            <th>Farmer</th>
                            <th>Items</th>
                            <th>Total</th>
                            <th>Status</th>
                            <th>Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        mysqli_data_seek($orders_result, 0); // Reset result pointer
                        while ($order = mysqli_fetch_assoc($orders_result)):
                        ?>
                            <tr data-status="<?php echo $order['status']; ?>">
                                <td>#<?php echo $order['id']; ?></td>
                                <td><?php echo htmlspecialchars($order['buyer_name']); ?></td>
                                <td><?php echo htmlspecialchars($order['farmer_name']); ?></td>
                                <td><?php echo $order['item_count']; ?> item(s)</td>
                                <td>৳<?php echo number_format($order['total_amount'], 2); ?></td>
                                <td>
                                    <span class="order-status status-<?php echo strtolower($order['status']); ?>">
                                        <?php echo ucfirst($order['status']); ?>
                                    </span>
                                </td>
                                <td><?php echo date('M d, Y', strtotime($order['created_at'])); ?></td>
                                <td>
                                    <button class="btn-action btn-manage" onclick="viewOrderDetails(<?php echo $order['id']; ?>)">View</button>
                                    <div class="status-update-dropdown" style="display: inline-block; margin-left: 5px;">
                                        <select onchange="updateOrderStatus(<?php echo $order['id']; ?>, this.value, this)" style="padding: 4px 8px; border: 1px solid #ddd; border-radius: 4px; font-size: 12px;">
                                            <option value="">Update Status</option>
                                            <option value="pending" <?php echo $order['status'] === 'pending' ? 'selected' : ''; ?>>Pending</option>
                                            <option value="confirmed" <?php echo $order['status'] === 'confirmed' ? 'selected' : ''; ?>>Confirmed</option>
                                            <option value="shipped" <?php echo $order['status'] === 'shipped' ? 'selected' : ''; ?>>Shipped</option>
                                            <option value="delivered" <?php echo $order['status'] === 'delivered' ? 'selected' : ''; ?>>Delivered</option>
                                            <option value="cancelled" <?php echo $order['status'] === 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                                        </select>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Reports Content (Hidden by default) -->
        <div id="reports-content" style="display: none;">
            <div class="data-container">
                <div class="data-header">
                    <h2>Financial Reports & Analytics</h2>
                    <div>
                        <select id="reportPeriod" style="padding: 8px; border: 1px solid #ddd; border-radius: 4px; margin-right: 10px;">
                            <option value="30">Last 30 Days</option>
                            <option value="90">Last 3 Months</option>
                            <option value="365">Last Year</option>
                        </select>
                        <button class="btn-export" onclick="exportReport()">Export Report</button>
                    </div>
                </div>

                <!-- Revenue Chart Placeholder -->
                <div style="background: #f8f9fa; padding: 30px; border-radius: 8px; margin-bottom: 30px; text-align: center;">
                    <h3 style="margin: 0 0 10px 0; color: var(--admin-blue);">Revenue Trend</h3>
                    <div style="height: 200px; display: flex; align-items: end; justify-content: space-around; background: white; border-radius: 8px; padding: 20px;">
                        <?php
                        mysqli_data_seek($monthly_revenue_result, 0);
                        $chart_data = [];
                        while ($row = mysqli_fetch_assoc($monthly_revenue_result)) {
                            $chart_data[] = $row;
                        }
                        $max_revenue = max(array_column($chart_data, 'revenue'));
                        foreach (array_slice($chart_data, -6) as $data):
                            $height = $max_revenue > 0 ? ($data['revenue'] / $max_revenue) * 100 : 0;
                        ?>
                            <div style="display: flex; flex-direction: column; align-items: center; flex: 1;">
                                <div style="background: var(--accent); width: 30px; height: <?php echo max($height, 5); ?>%; border-radius: 4px 4px 0 0; margin-bottom: 8px;"></div>
                                <small style="font-size: 11px; color: #666;"><?php echo date('M', strtotime($data['month'] . '-01')); ?></small>
                                <small style="font-size: 10px; color: #999;">৳<?php echo number_format($data['revenue'], 0); ?></small>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px;">
                    <div style="background: #f8f9fa; padding: 20px; border-radius: 8px;">
                        <h3 style="margin: 0 0 15px 0; color: var(--admin-blue);">Revenue Breakdown</h3>
                        <div style="display: flex; justify-content: space-between; margin-bottom: 10px;">
                            <span>Total Revenue:</span>
                            <strong>৳<?php echo number_format($stats['total_revenue'], 0); ?></strong>
                        </div>
                        <div style="display: flex; justify-content: space-between; margin-bottom: 10px;">
                            <span>Today's Revenue:</span>
                            <strong>৳<?php echo number_format($stats['today_revenue'], 0); ?></strong>
                        </div>
                        <div style="display: flex; justify-content: space-between; margin-bottom: 10px;">
                            <span>Commission Rate:</span>
                            <strong><?php echo $commission_rate; ?>%</strong>
                        </div>
                        <div style="display: flex; justify-content: space-between;">
                            <span>Platform Fee:</span>
                            <strong>৳<?php echo $platform_fee; ?></strong>
                        </div>
                    </div>

                    <div style="background: #f8f9fa; padding: 20px; border-radius: 8px;">
                        <h3 style="margin: 0 0 15px 0; color: var(--admin-blue);">Farmer Payouts</h3>
                        <?php
                        $farmer_payouts_query = "SELECT u.name, SUM(o.total_amount) as total_sales,
                                                SUM(o.total_amount * $commission_rate / 100) as commission,
                                                SUM(o.total_amount - (o.total_amount * $commission_rate / 100)) as payout
                                                FROM orders o
                                                JOIN users u ON o.farmer_id = u.id
                                                WHERE o.status = 'delivered'
                                                GROUP BY u.id, u.name
                                                ORDER BY total_sales DESC
                                                LIMIT 5";
                        $payouts_result = mysqli_query($conn, $farmer_payouts_query);
                        ?>
                        <?php while ($payout = mysqli_fetch_assoc($payouts_result)): ?>
                            <div style="display: flex; justify-content: space-between; margin-bottom: 8px; padding-bottom: 8px; border-bottom: 1px solid #eee;">
                                <span style="font-size: 14px;"><?php echo htmlspecialchars($payout['name']); ?></span>
                                <span style="font-weight: bold; color: var(--success);">৳<?php echo number_format($payout['payout'], 0); ?></span>
                            </div>
                        <?php endwhile; ?>
                    </div>

                    <div style="background: #f8f9fa; padding: 20px; border-radius: 8px;">
                        <h3 style="margin: 0 0 15px 0; color: var(--admin-blue);">Platform Growth</h3>
                        <div style="display: flex; justify-content: space-between; margin-bottom: 10px;">
                            <span>Total Users:</span>
                            <strong><?php echo $stats['total_farmers'] + $stats['total_buyers']; ?></strong>
                        </div>
                        <div style="display: flex; justify-content: space-between; margin-bottom: 10px;">
                            <span>Total Orders:</span>
                            <strong><?php echo $stats['total_orders']; ?></strong>
                        </div>
                        <div style="display: flex; justify-content: space-between; margin-bottom: 10px;">
                            <span>Today's Orders:</span>
                            <strong><?php echo $stats['today_orders']; ?></strong>
                        </div>
                        <div style="display: flex; justify-content: space-between;">
                            <span>Avg Order Value:</span>
                            <strong>৳<?php echo $stats['total_orders'] > 0 ? number_format($stats['total_revenue'] / $stats['total_orders'], 0) : '0'; ?></strong>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Settings Content (Hidden by default) -->
        <div id="settings-content" style="display: none;">
            <div class="data-container">
                <div class="data-header">
                    <h2>System Settings & Configuration</h2>
                    <button class="btn-export" onclick="backupDatabase()">Backup Database</button>
                </div>

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(400px, 1fr)); gap: 30px;">
                    <div style="background: #f8f9fa; padding: 25px; border-radius: 8px;">
                        <h3 style="margin: 0 0 20px 0; color: var(--admin-blue);">Platform Settings</h3>
                        <form method="POST">
                            <div style="margin-bottom: 15px;">
                                <label style="display: block; margin-bottom: 5px; font-weight: bold;">Commission Rate (%)</label>
                                <input type="number" name="commission_rate" value="<?php echo $commission_rate; ?>" step="0.1" min="0" max="50" style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;" required>
                                <small style="color: #666;">Percentage charged from each transaction</small>
                            </div>
                            <div style="margin-bottom: 15px;">
                                <label style="display: block; margin-bottom: 5px; font-weight: bold;">Platform Fee (৳)</label>
                                <input type="number" name="platform_fee" value="<?php echo $platform_fee; ?>" step="1" min="0" style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;" required>
                                <small style="color: #666;">Fixed fee per transaction</small>
                            </div>
                            <button type="submit" name="update_settings" style="background: var(--accent); color: white; border: none; padding: 10px 20px; border-radius: 5px; cursor: pointer; font-weight: bold;">Update Settings</button>
                        </form>
                    </div>

                    <div style="background: #f8f9fa; padding: 25px; border-radius: 8px;">
                        <h3 style="margin: 0 0 20px 0; color: var(--admin-blue);">Email Templates</h3>
                        <div style="margin-bottom: 15px;">
                            <label style="display: block; margin-bottom: 5px; font-weight: bold;">Order Confirmation Email</label>
                            <textarea style="width: 100%; height: 80px; padding: 8px; border: 1px solid #ddd; border-radius: 4px; resize: vertical;" placeholder="Email template for order confirmations...">Dear {customer_name},

Your order #{order_id} has been confirmed and is being processed.

Order Details:
- Total Amount: ৳{total_amount}
- Farmer: {farmer_name}

Thank you for shopping with E-Village!</textarea>
                        </div>
                        <div style="margin-bottom: 15px;">
                            <label style="display: block; margin-bottom: 5px; font-weight: bold;">Farmer Notification Email</label>
                            <textarea style="width: 100%; height: 80px; padding: 8px; border: 1px solid #ddd; border-radius: 4px; resize: vertical;" placeholder="Email template for farmer notifications...">Dear {farmer_name},

You have received a new order #{order_id}.

Order Details:
- Customer: {customer_name}
- Total Amount: ৳{total_amount}

Please prepare the items for shipping.</textarea>
                        </div>
                        <button style="background: var(--accent); color: white; border: none; padding: 10px 20px; border-radius: 5px; cursor: pointer; font-weight: bold;">Save Templates</button>
                    </div>

                    <div style="background: #f8f9fa; padding: 25px; border-radius: 8px;">
                        <h3 style="margin: 0 0 20px 0; color: var(--admin-blue);">Backup & Security</h3>
                        <div style="margin-bottom: 15px;">
                            <h4 style="margin: 0 0 10px 0; color: var(--admin-blue);">Database Backup</h4>
                            <p style="color: #666; margin: 0 0 15px 0;">Create a backup of all platform data</p>
                            <button onclick="backupDatabase()" style="background: var(--success); color: white; border: none; padding: 10px 20px; border-radius: 5px; cursor: pointer; font-weight: bold;">Create Backup</button>
                        </div>
                        <div style="margin-bottom: 15px;">
                            <h4 style="margin: 0 0 10px 0; color: var(--admin-blue);">Security Settings</h4>
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;">
                                <span>Two-Factor Authentication</span>
                                <label class="switch">
                                    <input type="checkbox" checked>
                                    <span class="slider"></span>
                                </label>
                            </div>
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;">
                                <span>Session Timeout (minutes)</span>
                                <input type="number" value="30" style="width: 60px; padding: 4px; border: 1px solid #ddd; border-radius: 4px;">
                            </div>
                        </div>
                        <button style="background: var(--warning); color: white; border: none; padding: 10px 20px; border-radius: 5px; cursor: pointer; font-weight: bold;">Update Security</button>
                    </div>

                    <div style="background: #f8f9fa; padding: 25px; border-radius: 8px;">
                        <h3 style="margin: 0 0 20px 0; color: var(--admin-blue);">System Maintenance</h3>
                        <div style="margin-bottom: 15px;">
                            <h4 style="margin: 0 0 10px 0; color: var(--admin-blue);">Cache Management</h4>
                            <button style="background: var(--accent); color: white; border: none; padding: 8px 16px; border-radius: 4px; cursor: pointer; margin-right: 10px;">Clear Cache</button>
                            <button style="background: var(--accent); color: white; border: none; padding: 8px 16px; border-radius: 4px; cursor: pointer;">Refresh Indexes</button>
                        </div>
                        <div style="margin-bottom: 15px;">
                            <h4 style="margin: 0 0 10px 0; color: var(--admin-blue);">Log Files</h4>
                            <button style="background: var(--accent); color: white; border: none; padding: 8px 16px; border-radius: 4px; cursor: pointer; margin-right: 10px;">View Error Logs</button>
                            <button style="background: var(--accent); color: white; border: none; padding: 8px 16px; border-radius: 4px; cursor: pointer;">Download Logs</button>
                        </div>
                        <div style="margin-bottom: 15px;">
                            <h4 style="margin: 0 0 10px 0; color: var(--admin-blue);">Database Optimization</h4>
                            <button style="background: var(--success); color: white; border: none; padding: 8px 16px; border-radius: 4px; cursor: pointer;">Optimize Tables</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        function showOverview() {
            hideAllContent();
            document.getElementById('overview-content').style.display = 'block';
            updateActiveMenu('📊 Overview');
        }

        function showUsers() {
            hideAllContent();
            document.getElementById('users-content').style.display = 'block';
            updateActiveMenu('👥 User Management');
        }

        function showOrders() {
            hideAllContent();
            document.getElementById('orders-content').style.display = 'block';
            updateActiveMenu('🚜 Platform Orders');
        }

        function showReports() {
            hideAllContent();
            document.getElementById('reports-content').style.display = 'block';
            updateActiveMenu('📈 Financial Reports');
        }

        function showSettings() {
            hideAllContent();
            document.getElementById('settings-content').style.display = 'block';
            updateActiveMenu('⚙️ System Settings');
        }

        function hideAllContent() {
            document.getElementById('overview-content').style.display = 'none';
            document.getElementById('users-content').style.display = 'none';
            document.getElementById('orders-content').style.display = 'none';
            document.getElementById('reports-content').style.display = 'none';
            document.getElementById('settings-content').style.display = 'none';
        }

        function updateActiveMenu(activeText) {
            const menuItems = document.querySelectorAll('.nav-links li');
            menuItems.forEach(item => {
                item.classList.remove('active');
                if (item.textContent.includes(activeText.split(' ')[1])) {
                    item.classList.add('active');
                }
            });
        }

        // User management functions
        function filterUsers() {
            const searchTerm = document.getElementById('userSearch').value.toLowerCase();
            const roleFilter = document.getElementById('roleFilter').value;
            const rows = document.querySelectorAll('#usersTable tbody tr');

            rows.forEach(row => {
                const name = row.cells[1].textContent.toLowerCase();
                const email = row.cells[2].textContent.toLowerCase();
                const role = row.getAttribute('data-role');
                const status = row.getAttribute('data-status');

                const matchesSearch = name.includes(searchTerm) || email.includes(searchTerm);
                const matchesRole = !roleFilter || role === roleFilter;

                if (matchesSearch && matchesRole) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            });
        }

        function filterOrders() {
            const statusFilter = document.getElementById('orderStatusFilter').value;
            const rows = document.querySelectorAll('#ordersTable tbody tr');

            rows.forEach(row => {
                const status = row.getAttribute('data-status');

                if (!statusFilter || status === statusFilter) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            });
        }

        function updateOrderStatus(orderId, newStatus, selectElement) {
            if (!newStatus) return;

            if (confirm('Are you sure you want to update this order status?')) {
                // Create form and submit
                const form = document.createElement('form');
                form.method = 'POST';
                form.style.display = 'none';

                const orderInput = document.createElement('input');
                orderInput.type = 'hidden';
                orderInput.name = 'order_id';
                orderInput.value = orderId;

                const statusInput = document.createElement('input');
                statusInput.type = 'hidden';
                statusInput.name = 'status';
                statusInput.value = newStatus;

                const submitInput = document.createElement('input');
                submitInput.type = 'hidden';
                submitInput.name = 'update_order_status';

                form.appendChild(orderInput);
                form.appendChild(statusInput);
                form.appendChild(submitInput);
                document.body.appendChild(form);
                form.submit();
            } else {
                // Reset select
                selectElement.value = '';
            }
        }

        function viewOrderDetails(orderId) {
            // Open order details in a modal or new window
            window.open('order_details.php?id=' + orderId, '_blank', 'width=800,height=600');
        }

        function exportUsers() {
            const table = document.getElementById('usersTable');
            let csv = 'User ID,Name,Email,Role,Status,Farm/Location,Joined Date\n';

            const rows = table.querySelectorAll('tbody tr');
            rows.forEach(row => {
                if (row.style.display !== 'none') {
                    const cells = row.querySelectorAll('td');
                    const rowData = [];
                    cells.forEach(cell => {
                        rowData.push('"' + cell.textContent.replace(/"/g, '""') + '"');
                    });
                    csv += rowData.join(',') + '\n';
                }
            });

            downloadCSV(csv, 'users_export.csv');
        }

        function exportOrders() {
            const table = document.getElementById('ordersTable');
            let csv = 'Order ID,Customer,Farmer,Items,Total,Status,Date\n';

            const rows = table.querySelectorAll('tbody tr');
            rows.forEach(row => {
                if (row.style.display !== 'none') {
                    const cells = row.querySelectorAll('td');
                    const rowData = [];
                    for (let i = 0; i < cells.length - 1; i++) { // Exclude actions column
                        rowData.push('"' + cells[i].textContent.replace(/"/g, '""') + '"');
                    }
                    csv += rowData.join(',') + '\n';
                }
            });

            downloadCSV(csv, 'orders_export.csv');
        }

        function exportReport() {
            // Export current report data
            alert('Report export functionality will be implemented with server-side processing.');
        }

        function backupDatabase() {
            if (confirm('Create a database backup? This may take a few moments.')) {
                alert('Database backup initiated. You will be notified when complete.');
                // In a real implementation, this would trigger a server-side backup
            }
        }

        function downloadCSV(csv, filename) {
            const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
            const link = document.createElement('a');
            const url = URL.createObjectURL(blob);
            link.setAttribute('href', url);
            link.setAttribute('download', filename);
            link.style.visibility = 'hidden';
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
        }

        // Show overview by default
        document.getElementById('overview-content').style.display = 'block';
    </script>

</body>
</html>

<?php
mysqli_close($conn);
?>