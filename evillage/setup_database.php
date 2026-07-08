<?php
// Database setup script for E-Village Market Platform
$conn = mysqli_connect('localhost', 'root', '') or die("Connection failed: " . mysqli_connect_error());

// Create database if it doesn't exist
$sql = "CREATE DATABASE IF NOT EXISTS evillage";
mysqli_query($conn, $sql);

// Select the database
mysqli_select_db($conn, 'evillage');

// Create tables if they don't exist

// Enhanced users table
$sql = "CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(255) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    role ENUM('buyer', 'farmer', 'admin') NOT NULL,
    name VARCHAR(255),
    phone VARCHAR(20),
    address TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)";
mysqli_query($conn, $sql);

// Enhanced products table
$sql = "CREATE TABLE IF NOT EXISTS products (
    id INT AUTO_INCREMENT PRIMARY KEY,
    farmer_id INT NOT NULL,
    name VARCHAR(255) NOT NULL,
    description TEXT,
    price DECIMAL(10,2) NOT NULL,
    image VARCHAR(255),
    category VARCHAR(100),
    stock_quantity INT DEFAULT 0,
    unit VARCHAR(50) DEFAULT 'kg',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (farmer_id) REFERENCES users(id)
)";
mysqli_query($conn, $sql);

// Farmers profile table
$sql = "CREATE TABLE IF NOT EXISTS farmer_profiles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNIQUE NOT NULL,
    farm_name VARCHAR(255),
    location VARCHAR(255),
    bio TEXT,
    experience_years INT,
    rating DECIMAL(3,2) DEFAULT 0.00,
    total_reviews INT DEFAULT 0,
    profile_image VARCHAR(255),
    FOREIGN KEY (user_id) REFERENCES users(id)
)";
mysqli_query($conn, $sql);

// Orders table
$sql = "CREATE TABLE IF NOT EXISTS orders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    buyer_id INT NOT NULL,
    farmer_id INT NOT NULL,
    total_amount DECIMAL(10,2) NOT NULL,
    status ENUM('pending', 'confirmed', 'shipped', 'delivered', 'cancelled') DEFAULT 'pending',
    delivery_address TEXT,
    delivery_status ENUM('preparing', 'picked_up', 'in_transit', 'delivered') DEFAULT 'preparing',
    tracking_number VARCHAR(100),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (buyer_id) REFERENCES users(id),
    FOREIGN KEY (farmer_id) REFERENCES users(id)
)";
mysqli_query($conn, $sql);

// Order items table
$sql = "CREATE TABLE IF NOT EXISTS order_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL,
    product_id INT NOT NULL,
    quantity INT NOT NULL,
    price DECIMAL(10,2) NOT NULL,
    FOREIGN KEY (order_id) REFERENCES orders(id),
    FOREIGN KEY (product_id) REFERENCES products(id)
)";
mysqli_query($conn, $sql);

// Reviews table
$sql = "CREATE TABLE IF NOT EXISTS reviews (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL,
    reviewer_id INT NOT NULL,
    farmer_id INT NOT NULL,
    product_id INT NOT NULL,
    rating INT CHECK (rating >= 1 AND rating <= 5),
    comment TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES orders(id),
    FOREIGN KEY (reviewer_id) REFERENCES users(id),
    FOREIGN KEY (farmer_id) REFERENCES users(id),
    FOREIGN KEY (product_id) REFERENCES products(id)
)";
mysqli_query($conn, $sql);

// Insert sample data if tables are empty
$result = mysqli_query($conn, "SELECT COUNT(*) as count FROM users");
$row = mysqli_fetch_assoc($result);
if ($row['count'] == 0) {
    // Sample users
    $users = [
        ['admin@evillage.com', password_hash('admin123', PASSWORD_DEFAULT), 'admin', 'System Admin'],
        ['farmer1@evillage.com', password_hash('farmer123', PASSWORD_DEFAULT), 'farmer', 'Rahim Farmer'],
        ['farmer2@evillage.com', password_hash('farmer123', PASSWORD_DEFAULT), 'farmer', 'Karim Farmer'],
        ['buyer1@evillage.com', password_hash('buyer123', PASSWORD_DEFAULT), 'buyer', 'Ahmed Buyer']
    ];

    foreach ($users as $user) {
        $stmt = $conn->prepare("INSERT INTO users (email, password, role, name) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("ssss", $user[0], $user[1], $user[2], $user[3]);
        $stmt->execute();
        $stmt->close();
    }

    // Get farmer IDs
    $result = mysqli_query($conn, "SELECT id, name FROM users WHERE role = 'farmer'");
    $farmers = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $farmers[$row['name']] = $row['id'];
    }

    // Sample farmer profiles
    $profiles = [
        [$farmers['Rahim Farmer'], 'Rahim Organic Farm', 'Bogura, Bangladesh', 'Specializing in organic vegetables for 15 years', 15],
        [$farmers['Karim Farmer'], 'Karim Fresh Produce', 'Comilla, Bangladesh', 'Growing traditional Bangladeshi vegetables', 10]
    ];

    foreach ($profiles as $profile) {
        $stmt = $conn->prepare("INSERT INTO farmer_profiles (user_id, farm_name, location, bio, experience_years) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("isssi", $profile[0], $profile[1], $profile[2], $profile[3], $profile[4]);
        $stmt->execute();
        $stmt->close();
    }
}

// Clear existing products and insert new ones
mysqli_query($conn, "DELETE FROM products");

// Get farmer IDs
$result = mysqli_query($conn, "SELECT id, name FROM users WHERE role = 'farmer'");
$farmers = [];
while ($row = mysqli_fetch_assoc($result)) {
    $farmers[$row['name']] = $row['id'];
}

// Sample products
$products = [
    [$farmers['Rahim Farmer'], 'Green Papaya', 'Fresh organic papayas grown without chemicals', 35.00, 'images/65fa9759d61902ef2307bfe1_Green-Papaya_1.png', 'Vegetables', 120, 'kg'],
    [$farmers['Rahim Farmer'], 'Brinjal', 'Long purple brinjals, locally grown', 80.00, 'images/Brinjal (Begun).jpg', 'Vegetables', 15, 'kg'],
    [$farmers['Karim Farmer'], 'Local Potato', 'Fresh potatoes from local farms', 45.00, 'images/Local Potato.png', 'Vegetables', 500, 'kg'],
    [$farmers['Rahim Farmer'], 'Fresh Tomato', 'Juicy red tomatoes, perfect for cooking', 60.00, 'images/Fresh Tomato.png', 'Vegetables', 200, 'kg'],
    [$farmers['Karim Farmer'], 'Onion', 'Fresh red onions, essential for cooking', 40.00, 'images/Onion (Peyaj).png', 'Vegetables', 300, 'kg'],
    [$farmers['Rahim Farmer'], 'Mishti Kumra', 'Sweet and nutritious pumpkin, great for desserts', 55.00, 'images/65fa975bd61902ef2307c18e_Mishti-Kumra_1.png', 'Vegetables', 80, 'kg'],
    [$farmers['Karim Farmer'], 'Lettuce Salad', 'Fresh green lettuce leaves for salads', 45.00, 'images/65fa975fd61902ef2307c57f_Lettuce-Salad-Pata-Local_1.png', 'Vegetables', 50, 'kg'],
    [$farmers['Rahim Farmer'], 'Capsicum Red', 'Sweet red capsicum, perfect for stir-fries', 120.00, 'images/65fa9761d61902ef2307c6ea_Capsicum-Red_1_415.png', 'Vegetables', 30, 'kg'],
    [$farmers['Karim Farmer'], 'Dhundul', 'Fresh sponge gourd, great for curries', 70.00, 'images/668d1a2a6465c458a3e0fba8_Dhundul-Sponge-Gourd_1_415.png', 'Vegetables', 40, 'kg'],
    [$farmers['Rahim Farmer'], 'Jhinga', 'Fresh ridge gourd, healthy and delicious', 65.00, 'images/668d1a2b6465c458a3e0fbb3_Jhinga-Ridge-Gourd_1_415.png', 'Vegetables', 35, 'kg'],
    [$farmers['Karim Farmer'], 'Lemon Long', 'Fresh lemons, perfect for cooking and drinks', 80.00, 'images/Lemon-Long-Lomba-Lebu_1.png', 'Fruits', 100, 'kg']
];

foreach ($products as $product) {
    $stmt = $conn->prepare("INSERT INTO products (farmer_id, name, description, price, image, category, stock_quantity, unit) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("issdssis", $product[0], $product[1], $product[2], $product[3], $product[4], $product[5], $product[6], $product[7]);
    $stmt->execute();
    $stmt->close();
}

echo "Database setup completed successfully!";
mysqli_close($conn);
?></content>
<parameter name="filePath">c:\xampp\htdocs\evillage (4)\evillage\setup_database.php