<?php
session_start();
if (!isset($_SESSION['id'])) {
    header("Location: login.html");
    exit;
}

$conn = mysqli_connect('localhost', 'root', '', 'evillage') or die("Connection failed");
$user_id = $_SESSION['id'];
$role = $_SESSION['role'];

// Get user info
$user_query = "SELECT * FROM users WHERE id = ?";
$stmt = $conn->prepare($user_query);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

// If buyer, get orders
if ($role === 'buyer') {
    $orders_query = "SELECT o.*, u.name as farmer_name
                     FROM orders o
                     JOIN users u ON o.farmer_id = u.id
                     WHERE o.buyer_id = ?
                     ORDER BY o.created_at DESC";
    $stmt = $conn->prepare($orders_query);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $orders_result = $stmt->get_result();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $role === 'farmer' ? 'Farmer' : 'Buyer'; ?> Profile | E-Village</title>
    <style>
        :root {
            --primary: #f1641e;
            --bg: #f8f9fa;
            --white: #ffffff;
            --text: #333;
            --farmer-green: #27ae60;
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

        .navbar .logo { font-size: 24px; font-weight: bold; color: var(--primary); text-decoration: none; }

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

        .rating-display {
            font-size: 18px;
            color: var(--farmer-green);
            margin: 10px 0;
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

        /* Reviews Section */
        .reviews-section {
            background: var(--white);
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
        }

        .review-item {
            border-bottom: 1px solid #eee;
            padding: 20px 0;
        }

        .review-item:last-child {
            border-bottom: none;
        }

        .review-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 10px;
        }

        .reviewer-name {
            font-weight: bold;
            color: var(--primary);
        }

        .review-rating {
            color: var(--farmer-green);
            font-weight: bold;
        }

        .review-product {
            color: #777;
            font-size: 14px;
            margin-bottom: 10px;
        }

        .review-comment {
            line-height: 1.5;
        }

        .review-date {
            color: #999;
            font-size: 12px;
            margin-top: 10px;
        }

        @media (max-width: 768px) {
            .container {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>

    <div class="navbar">
        <a href="index.php" class="logo">E-village</a>
        <div>
            <?php if ($role === 'farmer'): ?>
                <a href="admin.php" style="margin-right: 20px;">Dashboard</a>
            <?php endif; ?>
            <a href="logout.php">Logout</a>
        </div>
    </div>

    <div class="container">
        <div class="profile-card">
            <img src="<?php echo $profile['profile_image'] ?? 'default-avatar.jpg'; ?>" alt="Profile Picture">
            <h2><?php echo htmlspecialchars($user['name']); ?></h2>
            <p><?php echo ucfirst($role); ?></p>

            <?php if ($role === 'farmer' && $profile): ?>
                <div class="rating-display">
                    ⭐ <?php echo number_format($profile['rating'], 1); ?> (<?php echo $profile['total_reviews']; ?> reviews)
                </div>
                <div class="earnings-display" style="margin: 10px 0; padding: 10px; background: #e8f5e9; border-radius: 5px;">
                    💰 Total Earnings: ৳<?php echo number_format($profile['total_earnings'] ?? 0, 2); ?><br>
                    📦 Total Orders: <?php echo $profile['total_orders'] ?? 0; ?>
                </div>
                <p style="font-size: 14px; color: #666; margin: 10px 0;">
                    📍 <?php echo htmlspecialchars($profile['location']); ?><br>
                    👨‍🌾 <?php echo $profile['experience_years']; ?> years experience
                </p>
            <?php endif; ?>

            <ul class="profile-menu">
                <li class="active">👤 Profile Information</li>
                <?php if ($role === 'farmer'): ?>
                    <li>⭐ Reviews & Ratings</li>
                <?php elseif ($role === 'buyer'): ?>
                    <li>📦 My Orders</li>
                <?php endif; ?>
                <li>🔒 Account Settings</li>
            </ul>
        </div>

        <div class="main-content">
            <div class="info-section">
                <h3 class="section-title">Profile Information</h3>
                <form method="POST">
                    <div class="form-group">
                        <label>Full Name</label>
                        <input type="text" name="name" value="<?php echo htmlspecialchars($user['name']); ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Email</label>
                        <input type="email" name="email" value="<?php echo htmlspecialchars($user['email']); ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Phone</label>
                        <input type="tel" name="phone" value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>">
                    </div>
                    <div class="form-group">
                        <label>Address</label>
                        <textarea name="address" rows="3"><?php echo htmlspecialchars($user['address'] ?? ''); ?></textarea>
                    </div>

                    <?php if ($role === 'farmer'): ?>
                        <div class="form-group">
                            <label>Farm Name</label>
                            <input type="text" name="farm_name" value="<?php echo htmlspecialchars($profile['farm_name'] ?? ''); ?>">
                        </div>
                        <div class="form-group">
                            <label>Location</label>
                            <input type="text" name="location" value="<?php echo htmlspecialchars($profile['location'] ?? ''); ?>">
                        </div>
                        <div class="form-group">
                            <label>Bio</label>
                            <textarea name="bio" rows="4"><?php echo htmlspecialchars($profile['bio'] ?? ''); ?></textarea>
                        </div>
                        <div class="form-group">
                            <label>Years of Experience</label>
                            <input type="number" name="experience_years" value="<?php echo $profile['experience_years'] ?? ''; ?>">
                        </div>
                    <?php endif; ?>

                    <button type="submit" name="update_profile" class="btn-save">Save Changes</button>
                </form>
            </div>

            <?php if ($role === 'buyer'): ?>
                <div class="orders-section">
                    <h3 class="section-title">My Orders</h3>
                    <?php if ($orders_result->num_rows > 0): ?>
                        <?php while ($order = $orders_result->fetch_assoc()): ?>
                            <div class="order-item" style="border: 1px solid #ddd; padding: 15px; margin-bottom: 10px; border-radius: 5px;">
                                <div style="display: flex; justify-content: space-between; align-items: center;">
                                    <div>
                                        <strong>Order #<?php echo $order['id']; ?></strong><br>
                                        Farmer: <?php echo htmlspecialchars($order['farmer_name']); ?><br>
                                        Amount: ৳<?php echo number_format($order['total_amount'], 2); ?><br>
                                        Status: <span style="color: <?php echo $order['status'] === 'delivered' ? 'green' : ($order['status'] === 'pending' ? 'orange' : 'blue'); ?>;"><?php echo ucfirst($order['status']); ?></span>
                                    </div>
                                    <div>
                                        <?php echo date('M d, Y', strtotime($order['created_at'])); ?>
                                    </div>
                                </div>
                            </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <p style="text-align: center; color: #777; padding: 40px;">No orders yet. Start shopping to see your orders here!</p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

</body>
</html>

<?php
// Handle profile update
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_profile'])) {
    $name = mysqli_real_escape_string($conn, $_POST['name']);
    $email = mysqli_real_escape_string($conn, $_POST['email']);
    $phone = mysqli_real_escape_string($conn, $_POST['phone']);
    $address = mysqli_real_escape_string($conn, $_POST['address']);

    // Update user
    $update_user = "UPDATE users SET name=?, email=?, phone=?, address=? WHERE id=?";
    $stmt = $conn->prepare($update_user);
    $stmt->bind_param("ssssi", $name, $email, $phone, $address, $user_id);
    $stmt->execute();

    if ($role === 'farmer') {
        $farm_name = mysqli_real_escape_string($conn, $_POST['farm_name']);
        $location = mysqli_real_escape_string($conn, $_POST['location']);
        $bio = mysqli_real_escape_string($conn, $_POST['bio']);
        $experience_years = intval($_POST['experience_years']);

        // Check if profile exists
        $check_profile = "SELECT id FROM farmer_profiles WHERE user_id = ?";
        $stmt = $conn->prepare($check_profile);
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $profile_exists = $stmt->get_result()->num_rows > 0;

        if ($profile_exists) {
            $update_profile = "UPDATE farmer_profiles SET farm_name=?, location=?, bio=?, experience_years=? WHERE user_id=?";
            $stmt = $conn->prepare($update_profile);
            $stmt->bind_param("ssssi", $farm_name, $location, $bio, $experience_years, $user_id);
        } else {
            $insert_profile = "INSERT INTO farmer_profiles (user_id, farm_name, location, bio, experience_years) VALUES (?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($insert_profile);
            $stmt->bind_param("isssi", $user_id, $farm_name, $location, $bio, $experience_years);
        }
        $stmt->execute();
    }

    // Redirect to refresh page
    header("Location: farmer_profile.php");
    exit;
}

$conn->close();
?>