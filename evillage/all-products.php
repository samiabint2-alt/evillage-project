<?php 
session_start();
$connect = mysqli_connect('localhost', 'root', '', 'evillage', 3306)
    or die("Can not connect to DB");

	$results = mysqli_query( $connect, "SELECT p.*, u.name as farmer_name, fp.location, fp.rating, fp.total_reviews, fp.farm_name
                                       FROM products p 
                                       JOIN users u ON p.farmer_id = u.id 
                                       LEFT JOIN farmer_profiles fp ON fp.user_id = u.id 
                                       WHERE p.stock_quantity > 0 
                                       ORDER BY p.created_at DESC" )
		or die("Can not execute query");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>All Products | E-Village</title>
    <style>
        :root {
            --primary: #f1641e;
            --dark: #222;
            --light-grey: #f0f2f5;
            --border: #e1e4e8;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            margin: 0;
            background-color: #fff;
            color: var(--dark);
        }

        /* --- Header --- */
        header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 15px 5%;
            border-bottom: 1px solid var(--border);
            position: sticky;
            top: 0;
            background: white;
            z-index: 100;
        }

        .logo { font-size: 24px; font-weight: 800; color: var(--primary); text-decoration: none; }
        
        .cart-counter {
            background: var(--dark);
            color: white;
            padding: 8px 15px;
            border-radius: 20px;
            cursor: pointer;
            font-weight: bold;
        }

        /* --- Main Layout --- */
        .main-content {
            display: grid;
            grid-template-columns: 250px 1fr;
            gap: 30px;
            padding: 30px 5%;
        }

        /* --- Sidebar Filters --- */
        .sidebar h3 { font-size: 18px; margin-bottom: 15px; border-bottom: 2px solid var(--primary); display: inline-block; }
        .filter-group { margin-bottom: 25px; }
        .filter-group label { display: block; margin: 10px 0; cursor: pointer; color: #555; }

        /* --- Grid --- */
        .product-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 20px;
        }

        .card {
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 10px;
            transition: 0.3s;
            text-align: center;
        }

        .card:hover { border-color: var(--primary); box-shadow: 0 5px 15px rgba(0,0,0,0.05); }

        .card img { width: 100%; height: 150px; object-fit: contain; margin-bottom: 10px; }
        .card h4 { font-size: 15px; margin: 10px 0; height: 40px; overflow: hidden; }
        .price { font-weight: 800; color: var(--primary); font-size: 18px; display: block; margin-bottom: 10px; }

        .btn-add {
            width: 100%;
            padding: 10px;
            background: var(--dark);
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-weight: 600;
        }

        .btn-add:hover { background: var(--primary); }

        @media (max-width: 768px) {
            .main-content { grid-template-columns: 1fr; }
            .sidebar { display: none; } /* Hide filters on mobile for simplicity */
        }
    </style>
</head>
<body>

<header>
    <a href="index.php" class="logo">E-village</a>
</header>

<div class="main-content">
    <aside class="sidebar">
        <div class="filter-group">
            <h3>Categories</h3>
            <label><input type="checkbox" checked> Vegetables</label>
            <label><input type="checkbox"> Fruits</label>
            <label><input type="checkbox"> Dairy</label>
            <label><input type="checkbox"> Spices</label>
        </div>

        <div class="filter-group">
            <h3>Price Range</h3>
            <input type="range" min="10" max="1000" style="width: 100%;">
            <p>৳10 - ৳1000</p>
        </div>
    </aside>

    <main>
        <h2 style="margin-bottom: 20px;">All Market Fresh Products</h2>
        <div class="product-grid">
           <?php 
while ($rows = mysqli_fetch_array($results)) {
    extract($rows);

    echo '<div class="card">';
    echo '<img src="' . $image . '" alt="' . htmlspecialchars($name) . '" onerror="this.src=\'https://via.placeholder.com/200?text=Product\'">';
    echo '<h4>' . htmlspecialchars($name) . '</h4>';
    
    // Farmer info and rating
    echo '<div style="font-size: 12px; color: #666; margin: 5px 0;">';
    echo '👨‍🌾 ' . htmlspecialchars($farmer_name);
    if ($farm_name) {
        echo ' (' . htmlspecialchars($farm_name) . ')';
    }
    if ($location) {
        echo '<br>📍 ' . htmlspecialchars($location);
    }
    echo '</div>';
    
    if ($rating > 0) {
        echo '<div style="font-size: 14px; color: #27ae60; margin: 5px 0;">';
        echo '⭐ ' . number_format($rating, 1) . ' (' . $total_reviews . ' reviews)';
        echo '</div>';
    }
    
    echo '<div style="margin: 10px 0; font-size: 12px; color: #666;">';
    echo htmlspecialchars($description);
    echo '</div>';
    
    echo '<span class="price">৳' . number_format($price, 2) . '/' . $unit . '</span>';
    echo '<div style="font-size: 12px; color: #666; margin: 5px 0;">Stock: ' . $stock_quantity . ' ' . $unit . '</div>';
    echo '<button class="btn-add" onclick="addToCart(' . $id . ', \'' . addslashes($name) . '\')">Add to Cart</button>';
    echo '</div>';
}
?>

            
            </div>

            
            </div>
    </main>
</div>

<script>
function addToCart(productId, productName) {
    // Create form data
    const formData = new FormData();
    formData.append('product_id', productId);
    formData.append('quantity', 1);

    // Send AJAX request
    fetch('add_to_cart.php', {
        method: 'POST',
        body: formData
    })
    .then(response => {
        if (response.ok) {
            return response.json().then(data => {
                alert(productName + ' added to cart!');
                // Optionally update cart counter
            });
        } else {
            return response.json().then(data => {
                if (data.error && data.error.includes('buyer')) {
                    alert('Please sign in or login to your buyer account first.');
                    window.location.href = 'login.html';
                } else {
                    alert(data.error || 'Error adding item to cart. Please try again.');
                }
            });
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert('Error adding item to cart. Please try again.');
    });
}
</script>

</body>
</html>