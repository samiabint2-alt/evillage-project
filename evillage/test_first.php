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
