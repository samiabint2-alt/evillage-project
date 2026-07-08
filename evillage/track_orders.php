<?php
session_start();
if (!isset($_SESSION['id'])) {
    header("Location: login.html");
    exit;
}

$conn = mysqli_connect('localhost', 'root', '', 'evillage') or die("Connection failed");
$user_id = $_SESSION['id'];
$role = $_SESSION['role'];

// Ensure orders table has delivery_fee column (used for showing breakdown)
$alter_orders = "ALTER TABLE orders ADD COLUMN IF NOT EXISTS delivery_fee DECIMAL(10,2) DEFAULT 0.0";
mysqli_query($conn, $alter_orders);

// Get orders based on role
if ($role === 'farmer') {
    $orders_query = "SELECT o.*, u.name as buyer_name, u.email as buyer_email,
                            COUNT(oi.id) as item_count
                     FROM orders o
                     JOIN users u ON o.buyer_id = u.id
                     LEFT JOIN order_items oi ON o.id = oi.order_id
                     WHERE o.farmer_id = ?
                     GROUP BY o.id
                     ORDER BY o.created_at DESC";
} else {
    $orders_query = "SELECT o.*, u.name as farmer_name, fp.farm_name,
                            COUNT(oi.id) as item_count
                     FROM orders o
                     JOIN users u ON o.farmer_id = u.id
                     LEFT JOIN farmer_profiles fp ON fp.user_id = u.id
                     LEFT JOIN order_items oi ON o.id = oi.order_id
                     WHERE o.buyer_id = ?
                     GROUP BY o.id
                     ORDER BY o.created_at DESC";
}

$stmt = $conn->prepare($orders_query);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$orders_result = $stmt->get_result();

// Handle status updates (for farmers)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_status']) && $role === 'farmer') {
    $order_id = intval($_POST['order_id']);
    $new_status = mysqli_real_escape_string($conn, $_POST['status']);
    $delivery_status = mysqli_real_escape_string($conn, $_POST['delivery_status']);
    $tracking_number = mysqli_real_escape_string($conn, $_POST['tracking_number']);

    // Get current order status and details before updating
    $order_query = "SELECT total_amount, status as current_status FROM orders WHERE id = ? AND farmer_id = ?";
    $stmt_order = $conn->prepare($order_query);
    $stmt_order->bind_param("ii", $order_id, $user_id);
    $stmt_order->execute();
    $order_result = $stmt_order->get_result();
    $order_data = $order_result->fetch_assoc();
    $stmt_order->close();

    // Update order status
    $update_query = "UPDATE orders SET status=?, delivery_status=?, tracking_number=? WHERE id=? AND farmer_id=?";
    $stmt = $conn->prepare($update_query);
    $stmt->bind_param("sssii", $new_status, $delivery_status, $tracking_number, $order_id, $user_id);
    $stmt->execute();
    $stmt->close();

    // If status changed to 'delivered' (and wasn't already delivered), calculate and add earnings
    if ($new_status === 'delivered' && $order_data && $order_data['current_status'] !== 'delivered') {
        $total_amount = floatval($order_data['total_amount']);
        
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
        
        // Update farmer's total_earnings
        $update_earnings = "UPDATE farmer_profiles SET total_earnings = total_earnings + ? WHERE user_id = ?";
        $stmt_earnings = $conn->prepare($update_earnings);
        $stmt_earnings->bind_param("di", $earnings, $user_id);
        $stmt_earnings->execute();
        $stmt_earnings->close();
    }

    header("Location: track_orders.php");
    exit;
}

// Handle review submission (for buyers)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['submit_review']) && $role === 'buyer') {
    $order_id = intval($_POST['order_id']);
    $product_id = intval($_POST['product_id']);
    $rating = intval($_POST['rating']);
    $comment = mysqli_real_escape_string($conn, $_POST['comment']);

    // Get farmer_id from order
    $farmer_query = "SELECT farmer_id FROM orders WHERE id = ? AND buyer_id = ?";
    $stmt = $conn->prepare($farmer_query);
    $stmt->bind_param("ii", $order_id, $user_id);
    $stmt->execute();
    $farmer_result = $stmt->get_result();
    $farmer_data = $farmer_result->fetch_assoc();
    $farmer_id = $farmer_data['farmer_id'];

    // Insert review
    $review_query = "INSERT INTO reviews (order_id, reviewer_id, farmer_id, product_id, rating, comment)
                    VALUES (?, ?, ?, ?, ?, ?)";
    $stmt = $conn->prepare($review_query);
    $stmt->bind_param("iiiiis", $order_id, $user_id, $farmer_id, $product_id, $rating, $comment);
    $stmt->execute();

    // Update farmer rating
    $update_rating_query = "UPDATE farmer_profiles fp
                           SET rating = (
                               SELECT AVG(r.rating) FROM reviews r WHERE r.farmer_id = fp.user_id
                           ),
                           total_reviews = (
                               SELECT COUNT(*) FROM reviews r WHERE r.farmer_id = fp.user_id
                           )
                           WHERE fp.user_id = ?";
    $stmt = $conn->prepare($update_rating_query);
    $stmt->bind_param("i", $farmer_id);
    $stmt->execute();

    $stmt->close();
    header("Location: track_orders.php");
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $role === 'farmer' ? 'Manage Orders' : 'Track Orders'; ?> | E-Village</title>
    <style>
        :root {
            --primary: #f1641e;
            --success: #27ae60;
            --warning: #f39c12;
            --danger: #e74c3c;
            --dark: #2c3e50;
            --light-bg: #f8f9fa;
        }

        body {
            font-family: 'Segoe UI', sans-serif;
            background-color: var(--light-bg);
            margin: 0;
            color: var(--dark);
        }

        .container {
            max-width: 1200px;
            margin: 40px auto;
            padding: 0 20px;
        }

        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
        }

        .header h1 {
            color: var(--primary);
        }

        .back-btn {
            background: var(--primary);
            color: white;
            padding: 10px 20px;
            text-decoration: none;
            border-radius: 6px;
        }

        .orders-grid {
            display: grid;
            gap: 20px;
        }

        .order-card {
            background: white;
            border-radius: 10px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
            padding: 25px;
        }

        .order-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
            padding-bottom: 15px;
            border-bottom: 1px solid #eee;
        }

        .order-id {
            font-weight: bold;
            color: var(--primary);
        }

        .order-date {
            color: #666;
            font-size: 14px;
        }

        .status-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            text-transform: uppercase;
        }

        .status-pending { background: #fff3cd; color: #856404; }
        .status-confirmed { background: #d1ecf1; color: #0c5460; }
        .status-shipped { background: #d4edda; color: #155724; }
        .status-delivered { background: #d1ecf1; color: #0c5460; }
        .status-cancelled { background: #f8d7da; color: #721c24; }

        .delivery-status {
            margin: 15px 0;
            padding: 10px;
            background: #f8f9fa;
            border-radius: 5px;
        }

        .delivery-steps {
            display: flex;
            justify-content: space-between;
            margin-top: 10px;
        }

        .step {
            text-align: center;
            flex: 1;
            position: relative;
        }

        .step:not(:last-child)::after {
            content: '→';
            position: absolute;
            right: -10px;
            top: 50%;
            transform: translateY(-50%);
            color: #ccc;
        }

        .step.active {
            color: var(--primary);
            font-weight: bold;
        }

        .step.completed {
            color: var(--success);
        }

        .order-items {
            margin: 20px 0;
        }

        .order-item {
            display: flex;
            justify-content: space-between;
            padding: 10px 0;
            border-bottom: 1px solid #f0f0f0;
        }

        .order-total {
            text-align: right;
            font-weight: bold;
            font-size: 18px;
            color: var(--primary);
            margin-top: 15px;
        }

        .action-buttons {
            margin-top: 20px;
            display: flex;
            gap: 10px;
        }

        .btn {
            padding: 8px 16px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-weight: bold;
            text-decoration: none;
            display: inline-block;
        }

        .btn-primary { background: var(--primary); color: white; }
        .btn-success { background: var(--success); color: white; }
        .btn-warning { background: var(--warning); color: white; }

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
            background-color: white;
            margin: 10% auto;
            padding: 30px;
            border-radius: 10px;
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

        .form-group select, .form-group input {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 5px;
        }

        .rating-stars {
            display: flex;
            gap: 5px;
        }

        .star {
            font-size: 24px;
            color: #ddd;
            cursor: pointer;
        }

        .star.active {
            color: #f39c12;
        }

        @media (max-width: 768px) {
            .order-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 10px;
            }

            .delivery-steps {
                flex-direction: column;
                gap: 10px;
            }

            .step:not(:last-child)::after {
                content: '↓';
                right: 50%;
                top: 100%;
                transform: translateX(50%);
            }
        }
    </style>
</head>
<body>

<div class="container">
    <div class="header">
        <h1><?php echo $role === 'farmer' ? 'Manage Orders' : 'Track My Orders'; ?></h1>
        <a href="<?php echo $role === 'farmer' ? 'admin.php' : 'profile.php'; ?>" class="back-btn">← Back</a>
    </div>

    <div class="orders-grid">
        <?php if ($orders_result->num_rows > 0): ?>
            <?php while ($order = $orders_result->fetch_assoc()): ?>
                <div class="order-card">
                    <div class="order-header">
                        <div>
                            <div class="order-id">Order #<?php echo $order['id']; ?></div>
                            <div class="order-date"><?php echo date('M d, Y H:i', strtotime($order['created_at'])); ?></div>
                        </div>
                        <div>
                            <span class="status-badge status-<?php echo $order['status']; ?>">
                                <?php echo ucfirst($order['status']); ?>
                            </span>
                        </div>
                    </div>

                    <div style="margin-bottom: 15px;">
                        <?php if ($role === 'farmer'): ?>
                            <strong>Buyer:</strong> <?php echo htmlspecialchars($order['buyer_name']); ?> (<?php echo htmlspecialchars($order['buyer_email']); ?>)
                        <?php else: ?>
                            <strong>Farmer:</strong> <?php echo htmlspecialchars($order['farmer_name']); ?>
                            <?php if ($order['farm_name']): ?>
                                (<?php echo htmlspecialchars($order['farm_name']); ?>)
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>

                    <?php if ($order['tracking_number']): ?>
                        <div style="margin-bottom: 15px;">
                            <strong>Tracking Number:</strong> <?php echo htmlspecialchars($order['tracking_number']); ?>
                        </div>
                    <?php endif; ?>

                    <div class="delivery-status">
                        <strong>Delivery Status:</strong> <?php echo ucfirst(str_replace('_', ' ', $order['delivery_status'])); ?>

                        <div class="delivery-steps">
                            <div class="step <?php echo in_array($order['delivery_status'], ['preparing', 'picked_up', 'in_transit', 'delivered']) ? 'completed' : ''; ?>">
                                📦 Preparing
                            </div>
                            <div class="step <?php echo in_array($order['delivery_status'], ['picked_up', 'in_transit', 'delivered']) ? 'completed' : ''; ?>">
                                🚚 Picked Up
                            </div>
                            <div class="step <?php echo in_array($order['delivery_status'], ['in_transit', 'delivered']) ? 'completed' : ''; ?>">
                                🚛 In Transit
                            </div>
                            <div class="step <?php echo $order['delivery_status'] === 'delivered' ? 'completed' : ''; ?>">
                                ✅ Delivered
                            </div>
                        </div>
                    </div>

                    <div class="order-items">
                        <?php
                        // Get order items
                        $items_query = "SELECT oi.*, p.name as product_name, p.image
                                       FROM order_items oi
                                       JOIN products p ON oi.product_id = p.id
                                       WHERE oi.order_id = ?";
                        $stmt = $conn->prepare($items_query);
                        $stmt->bind_param("i", $order['id']);
                        $stmt->execute();
                        $items_result = $stmt->get_result();
                        ?>

                        <?php while ($item = $items_result->fetch_assoc()): ?>
                            <div class="order-item">
                                <div>
                                    <img src="<?php echo $item['image']; ?>" alt="<?php echo $item['product_name']; ?>" style="width: 50px; height: 50px; object-fit: cover; border-radius: 5px; margin-right: 10px; vertical-align: middle;" onerror="this.src='https://via.placeholder.com/50?text=Product'">
                                    <strong><?php echo htmlspecialchars($item['product_name']); ?></strong>
                                    <span style="color: #666;">x<?php echo $item['quantity']; ?></span>
                                </div>
                                <div>৳<?php echo number_format($item['price'] * $item['quantity'], 2); ?></div>
                            </div>
                        <?php endwhile; ?>
                    </div>

                    <div class="order-total" style="margin-top: 10px; font-size: 14px; color: #666;">
                        Delivery Fee: ৳<?php echo number_format(floatval($order['delivery_fee'] ?? 0), 2); ?>
                    </div>
                    <div class="order-total">
                        Total: ৳<?php echo number_format($order['total_amount'], 2); ?>
                    </div>

                    <div class="action-buttons">
                        <?php if ($role === 'farmer'): ?>
                            <button class="btn btn-primary" onclick="openStatusModal(<?php echo $order['id']; ?>, '<?php echo $order['status']; ?>', '<?php echo $order['delivery_status']; ?>', '<?php echo $order['tracking_number'] ?? ''; ?>')">Update Status</button>
                        <?php elseif ($order['status'] === 'delivered'): ?>
                            <?php
                            // Check if review already submitted
                            $review_check = "SELECT id FROM reviews WHERE order_id = ? AND reviewer_id = ?";
                            $stmt = $conn->prepare($review_check);
                            $stmt->bind_param("ii", $order['id'], $user_id);
                            $stmt->execute();
                            $has_review = $stmt->get_result()->num_rows > 0;
                            ?>
                            <?php if (!$has_review): ?>
                                <button class="btn btn-warning" onclick="openReviewModal(<?php echo $order['id']; ?>)">Leave Review</button>
                            <?php else: ?>
                                <span style="color: var(--success);">✓ Review Submitted</span>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endwhile; ?>
        <?php else: ?>
            <div style="text-align: center; padding: 60px; background: white; border-radius: 10px; box-shadow: 0 4px 12px rgba(0,0,0,0.05);">
                <h3 style="color: #666;">No orders found</h3>
                <p><?php echo $role === 'farmer' ? 'Customers haven\'t placed orders yet.' : 'You haven\'t placed any orders yet.'; ?></p>
                <a href="index.php" class="btn btn-primary" style="margin-top: 20px;">Start Shopping</a>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Status Update Modal -->
<div id="statusModal" class="modal">
    <div class="modal-content">
        <span class="close" onclick="closeModal()">&times;</span>
        <h3>Update Order Status</h3>
        <form method="POST">
            <input type="hidden" name="order_id" id="status_order_id">
            <div class="form-group">
                <label>Order Status</label>
                <select name="status" id="status_status">
                    <option value="pending">Pending</option>
                    <option value="confirmed">Confirmed</option>
                    <option value="shipped">Shipped</option>
                    <option value="delivered">Delivered</option>
                    <option value="cancelled">Cancelled</option>
                </select>
            </div>
            <div class="form-group">
                <label>Delivery Status</label>
                <select name="delivery_status" id="status_delivery_status">
                    <option value="preparing">Preparing</option>
                    <option value="picked_up">Picked Up</option>
                    <option value="in_transit">In Transit</option>
                    <option value="delivered">Delivered</option>
                </select>
            </div>
            <div class="form-group">
                <label>Tracking Number (Optional)</label>
                <input type="text" name="tracking_number" id="status_tracking_number">
            </div>
            <button type="submit" name="update_status" class="btn btn-success">Update Status</button>
        </form>
    </div>
</div>

<!-- Review Modal -->
<div id="reviewModal" class="modal">
    <div class="modal-content">
        <span class="close" onclick="closeModal()">&times;</span>
        <h3>Leave a Review</h3>
        <form method="POST">
            <input type="hidden" name="order_id" id="review_order_id">
            <input type="hidden" name="product_id" id="review_product_id" value="1"> <!-- Simplified for demo -->

            <div class="form-group">
                <label>Rating</label>
                <div class="rating-stars" id="rating-stars">
                    <span class="star" data-rating="1">★</span>
                    <span class="star" data-rating="2">★</span>
                    <span class="star" data-rating="3">★</span>
                    <span class="star" data-rating="4">★</span>
                    <span class="star" data-rating="5">★</span>
                </div>
                <input type="hidden" name="rating" id="rating-input" required>
            </div>

            <div class="form-group">
                <label>Comment</label>
                <textarea name="comment" rows="4" placeholder="Share your experience with this farmer..."></textarea>
            </div>

            <button type="submit" name="submit_review" class="btn btn-primary">Submit Review</button>
        </form>
    </div>
</div>

<script>
function openStatusModal(orderId, status, deliveryStatus, trackingNumber) {
    document.getElementById('status_order_id').value = orderId;
    document.getElementById('status_status').value = status;
    document.getElementById('status_delivery_status').value = deliveryStatus;
    document.getElementById('status_tracking_number').value = trackingNumber;
    document.getElementById('statusModal').style.display = 'block';
}

function openReviewModal(orderId) {
    document.getElementById('review_order_id').value = orderId;
    document.getElementById('reviewModal').style.display = 'block';
}

function closeModal() {
    document.getElementById('statusModal').style.display = 'none';
    document.getElementById('reviewModal').style.display = 'none';
}

// Rating stars functionality
document.addEventListener('DOMContentLoaded', function() {
    const stars = document.querySelectorAll('#rating-stars .star');
    const ratingInput = document.getElementById('rating-input');

    stars.forEach(star => {
        star.addEventListener('click', function() {
            const rating = this.getAttribute('data-rating');
            ratingInput.value = rating;

            stars.forEach(s => {
                if (s.getAttribute('data-rating') <= rating) {
                    s.classList.add('active');
                } else {
                    s.classList.remove('active');
                }
            });
        });
    });
});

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
mysqli_close($conn);
?>