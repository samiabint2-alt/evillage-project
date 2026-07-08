<?php
session_start();
$conn = mysqli_connect('localhost', 'root', '', 'evillage') or die("Connection failed");

$message = '';
$message_type = 'error';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $name = mysqli_real_escape_string($conn, $_POST['name']);
    $email = mysqli_real_escape_string($conn, $_POST['email']);
    $phone = mysqli_real_escape_string($conn, $_POST['phone'] ?? '');
    $address = mysqli_real_escape_string($conn, $_POST['address'] ?? '');
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    $role = $_POST['role'];

    // Validate password match
    if ($password !== $confirm_password) {
        $message = 'Passwords do not match!';
    } elseif (strlen($password) < 6) {
        $message = 'Password must be at least 6 characters long!';
    } else {
        // Check if email already exists
        $check_email = "SELECT id FROM users WHERE email = ?";
        $stmt = $conn->prepare($check_email);
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $message = 'Email already registered! Please use a different email or login.';
        } else {
            // Hash password
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            
            // Insert user
            $insert_user = "INSERT INTO users (email, password, role, name, phone, address) VALUES (?, ?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($insert_user);
            $stmt->bind_param("ssssss", $email, $hashed_password, $role, $name, $phone, $address);
            
            if ($stmt->execute()) {
                $user_id = $conn->insert_id;
                
                // If farmer, create farmer profile
                if ($role === 'farmer') {
                    $farm_name = mysqli_real_escape_string($conn, $_POST['farm_name'] ?? '');
                    $location = mysqli_real_escape_string($conn, $_POST['location'] ?? '');
                    $bio = mysqli_real_escape_string($conn, $_POST['bio'] ?? '');
                    $experience_years = intval($_POST['experience_years'] ?? 0);
                    
                    // Try to insert profile (columns should already exist in the table)
                    $insert_profile = "INSERT INTO farmer_profiles (user_id, farm_name, location, bio, experience_years, rating, total_reviews, total_earnings, total_orders) VALUES (?, ?, ?, ?, ?, 0.0, 0, 0.0, 0)";
                    $stmt_profile = $conn->prepare($insert_profile);
                    if ($stmt_profile) {
                        $stmt_profile->bind_param("isssi", $user_id, $farm_name, $location, $bio, $experience_years);
                        if (!$stmt_profile->execute()) {
                            // If columns don't exist, try without them
                            $insert_profile_simple = "INSERT INTO farmer_profiles (user_id, farm_name, location, bio, experience_years) VALUES (?, ?, ?, ?, ?)";
                            $stmt_profile_simple = $conn->prepare($insert_profile_simple);
                            if ($stmt_profile_simple) {
                                $stmt_profile_simple->bind_param("isssi", $user_id, $farm_name, $location, $bio, $experience_years);
                                $stmt_profile_simple->execute();
                                $stmt_profile_simple->close();
                            }
                        }
                        $stmt_profile->close();
                    }
                }
                
                $message = 'Account created successfully! You can now login.';
                $message_type = 'success';
            } else {
                $message = 'Error creating account: ' . $stmt->error;
            }
        }
        $stmt->close();
    }
}

// Redirect back to login with message in URL (since login.html is HTML, not PHP)
$message_encoded = urlencode($message);
header("Location: login.html?message=" . $message_encoded . "&type=" . $message_type);
exit;
?>
