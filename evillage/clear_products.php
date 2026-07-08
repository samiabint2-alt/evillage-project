<?php
$conn = mysqli_connect('localhost', 'root', '', 'evillage');
if ($conn) {
    mysqli_query($conn, 'TRUNCATE TABLE products');
    echo 'Cleared products table<br>';
    mysqli_close($conn);
}
?>