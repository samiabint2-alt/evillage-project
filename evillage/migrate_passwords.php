<?php
// Password hashing migration script
// Run this once to hash any existing plain text passwords

$conn = mysqli_connect('localhost', 'root', '', 'evillage', 3306)
    or die("Connection failed: " . mysqli_connect_error());

// Get all users
$result = mysqli_query($conn, "SELECT id, password FROM users");

if ($result) {
    while ($row = mysqli_fetch_assoc($result)) {
        $user_id = $row['id'];
        $current_password = $row['password'];

        // Check if password is already hashed (hashed passwords start with $2y$)
        if (!password_get_info($current_password)['algo']) {
            // Password is plain text, hash it
            $hashed_password = password_hash($current_password, PASSWORD_DEFAULT);

            // Update the password in database
            $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
            $stmt->bind_param("si", $hashed_password, $user_id);
            $stmt->execute();
            $stmt->close();

            echo "Hashed password for user ID: $user_id<br>";
        } else {
            echo "Password already hashed for user ID: $user_id<br>";
        }
    }
} else {
    echo "Error retrieving users: " . mysqli_error($conn);
}

echo "<br>Password migration completed!";
mysqli_close($conn);
?>