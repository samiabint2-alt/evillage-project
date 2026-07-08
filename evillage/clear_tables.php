<?php
$conn = mysqli_connect('localhost', 'root', '', 'evillage', 3306);
mysqli_query($conn, 'DELETE FROM order_items');
mysqli_query($conn, 'DELETE FROM products');
echo 'Cleared order_items and products tables';
mysqli_close($conn);
?>