<?php
session_start();
$conn = mysqli_connect('localhost', 'root', '', 'evillage', 3306)
    or die("Can not connect to DB");
$email = $_POST['uname'];
$pass  = $_POST['psw'];
$role  = $_POST['role'];

$sql = "SELECT id, email, role, PASSWORD AS user_password 
        FROM users 
        WHERE email = ? AND role = ?";

$stmt = $conn->prepare($sql);
$stmt->bind_param("ss", $email, $role);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 1) {
    $row = $result->fetch_assoc();

    if (password_verify($pass, $row['user_password'])) {

        $_SESSION['id']    = $row['id'];
        $_SESSION['email'] = $row['email'];
        $_SESSION['role']  = $row['role'];

        // Role-based redirect
        if ($row['role'] === 'admin') {
            header("Location: system_admin.php");
        } elseif ($row['role'] === 'farmer') {
            header("Location: admin.php");
        } else {
            header("Location: profile.php");
        }
        exit;

    } else {
        echo "<script>alert('Incorrect Password');history.back();</script>";
    }
} else {
    echo "<script>alert('Invalid Email or Role');history.back();</script>";
}

$stmt->close();
$conn->close();
?>
