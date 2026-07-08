<?php
session_start();
if (!isset($_SESSION['id']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.html');
    exit;
}
$conn = mysqli_connect('localhost', 'root', '', 'evillage') or die('Connection failed');
?>
<!DOCTYPE html>
<html>
<head>
    <title>Test</title>
</head>
<body>
    <h1>Test</h1>
</body>
</html>
<?php mysqli_close($conn); ?>
