<?php
$conn = mysqli_connect('localhost', 'root', '', 'evillage');
if ($conn) {
    echo 'Sample users in database:<br>';

    $result = mysqli_query($conn, "SELECT id, email, role, password FROM users");
    while ($row = mysqli_fetch_assoc($result)) {
        echo "ID: {$row['id']}, Email: {$row['email']}, Role: {$row['role']}, Password: {$row['password']}<br>";
    }

    mysqli_close($conn);
} else {
    echo 'Database connection failed<br>';
}
?>