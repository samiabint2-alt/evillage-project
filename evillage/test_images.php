<!DOCTYPE html>
<html>
<head>
    <title>Image Test</title>
</head>
<body>
    <h1>Testing Image Display</h1>

    <h2>Direct image access:</h2>
    <img src="images/Brinjal (Begun).jpg" alt="Brinjal" style="max-width: 200px;"><br>
    <img src="images/Local Potato.png" alt="Potato" style="max-width: 200px;"><br>
    <img src="images/65fa9759d61902ef2307bfe1_Green-Papaya_1.png" alt="Papaya" style="max-width: 200px;"><br>;"><br>

    <h2>With onerror fallback:</h2>
    <img src="Brinjal (Begun).jpg" alt="Brinjal" style="max-width: 200px;" onerror="this.src='https://via.placeholder.com/200?text=Brinjal'"><br>
    <img src="Local Potato.png" alt="Potato" style="max-width: 200px;" onerror="this.src='https://via.placeholder.com/200?text=Potato'"><br>
    <img src="65fa9759d61902ef2307bfe1_Green-Papaya_1.png" alt="Papaya" style="max-width: 200px;" onerror="this.src='https://via.placeholder.com/200?text=Papaya'"><br>

    <h2>Database values (what the PHP code uses):</h2>
    <?php
    $conn = mysqli_connect('localhost', 'root', '', 'evillage');
    if ($conn) {
        $result = mysqli_query($conn, 'SELECT id, name, image FROM products LIMIT 3');
        while ($row = mysqli_fetch_assoc($result)) {
            echo '<p>Product: ' . $row['name'] . '<br>';
            echo 'Image path: ' . $row['image'] . '<br>';
            echo '<img src="' . $row['image'] . '" alt="' . $row['name'] . '" style="max-width: 200px;" onerror="this.src=\'https://via.placeholder.com/200?text=' . urlencode($row['name']) . '\'">
            <br><br>';
        }
        mysqli_close($conn);
    }
    ?>
</body>
</html>