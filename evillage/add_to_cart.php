<?php
session_start();

// Check if user is logged in as a buyer
if (!isset($_SESSION['id']) || $_SESSION['role'] !== 'buyer') {
    http_response_code(401);
    echo json_encode(['error' => 'Please log in as a buyer to add items to cart']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['product_id'])) {
    $product_id = intval($_POST['product_id']);
    $quantity = isset($_POST['quantity']) ? intval($_POST['quantity']) : 1;

    // Validate product exists and has stock
    $conn = mysqli_connect('localhost', 'root', '', 'evillage') or die("Connection failed");
    $query = "SELECT stock_quantity FROM products WHERE id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $product_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $product = $result->fetch_assoc();
        if ($product['stock_quantity'] > 0) {
            if (!isset($_SESSION['cart'])) {
                $_SESSION['cart'] = [];
            }

            if (isset($_SESSION['cart'][$product_id])) {
                $_SESSION['cart'][$product_id] += $quantity;
            } else {
                $_SESSION['cart'][$product_id] = $quantity;
            }

            echo json_encode(['success' => true, 'cart_count' => count($_SESSION['cart'])]);
        } else {
            http_response_code(400);
            echo json_encode(['error' => 'Product out of stock']);
        }
    } else {
        http_response_code(404);
        echo json_encode(['error' => 'Product not found']);
    }

    $stmt->close();
    $conn->close();
} else {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid request']);
}
?>