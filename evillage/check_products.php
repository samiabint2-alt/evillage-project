<?php
$conn = mysqli_connect('localhost', 'root', '', 'evillage', 3306);
$result = mysqli_query($conn, 'SELECT name FROM products ORDER BY name');
echo "Current products in database:\n";
while ($row = mysqli_fetch_assoc($result)) {
    echo "- " . $row['name'] . "\n";
}
mysqli_close($conn);
?>