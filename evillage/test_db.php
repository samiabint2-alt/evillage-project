<?php
$conn = mysqli_connect('localhost', 'root', '', 'evillage');
if ($conn) {
    echo 'Database connection successful<br>';

    // Check tables
    $tables = ['users', 'products', 'farmer_profiles', 'orders', 'order_items', 'reviews'];
    foreach ($tables as $table) {
        $result = mysqli_query($conn, "SELECT COUNT(*) as count FROM $table");
        $row = mysqli_fetch_assoc($result);
        echo "$table: " . $row['count'] . " records<br>";
    }

    mysqli_close($conn);
} else {
    echo 'Database connection failed<br>';
}
?>