<?php 
session_start();
$connect = mysqli_connect('localhost', 'root', '', 'evillage', 3306)
    or die("Can not connect to DB");;

	$results = mysqli_query( $connect, "SELECT p.*, u.name as farmer_name, fp.location, fp.rating 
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
    <title>E-Village | Fresh Market</title>
    <style>
        :root {
            --primary: #f1641e;
            --primary-dark: #d45214;
            --dark: #222;
            --light-bg: #f8f8f8;
            --white: #ffffff;
            --shadow: 0 4px 12px rgba(0,0,0,0.08);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
        }

        body {
            background-color: var(--light-bg);
            color: var(--dark);
            line-height: 1.6;
        }

        /* --- Header & Nav --- */
        header {
            background: var(--white);
            padding: 15px 5%;
            display: flex;
            align-items: center;
            gap: 30px;
            box-shadow: 0 1px 5px rgba(0,0,0,0.05);
            position: sticky;
            top: 0;
            z-index: 1000;
        }

        .logo {
            font-size: 30px;
            font-weight: 800;
            color: var(--primary);
            text-decoration: none;
            letter-spacing: -1px;
        }

        .search-box {
            flex: 1;
            display: flex;
            position: relative;
        }

        .search-box input {
            width: 100%;
            padding: 12px 25px;
            border: 2px solid #eee;
            border-radius: 99px;
            outline: none;
            background: #fdfdfd;
            transition: 0.3s;
        }

        .search-box input:focus {
            border-color: var(--primary);
            background: var(--white);
        }

        .search-box button {
            position: absolute;
            right: 6px;
            top: 50%;
            transform: translateY(-50%);
            padding: 8px 18px;
            border: none;
            background: var(--primary);
            color: var(--white);
            border-radius: 99px;
            cursor: pointer;
        }

        .nav-icons {
            display: flex;
            gap: 25px;
            align-items: center;
        }

        .nav-icons a {
            text-decoration: none;
            color: var(--dark);
            font-weight: 600;
            font-size: 15px;
            transition: 0.2s;
        }

        .nav-icons a:hover { color: var(--primary); }

        /* --- Hero Section --- */
        .hero {
            display: grid;
            grid-template-columns: 1.8fr 1.2fr;
            gap: 20px;
            padding: 30px 5%;
            max-width: 1440px;
            margin: 0 auto;
        }

        .hero-left {
            background: linear-gradient(rgba(0,0,0,0.4), rgba(0,0,0,0.4)), url('https://images.unsplash.com/photo-1485217988980-11786ced9454?auto=format&fit=crop&w=1350&q=80');
            background-size: cover;
            background-position: center;
            color: white;
            padding: 60px;
            border-radius: 20px;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }

        .hero-left h1 {
            font-size: 45px;
            margin-bottom: 20px;
            font-weight: 800;
        }

        .hero-left button {
            width: fit-content;
            padding: 15px 35px;
            border: none;
            border-radius: 30px;
            background: var(--primary);
            color: white;
            font-weight: bold;
            cursor: pointer;
            transition: 0.3s;
        }

        .hero-left button:hover { background: var(--primary-dark); }

        .hero-right {
            background: var(--white);
            border-radius: 20px;
            padding: 20px;
            text-align: center;
            border: 1px solid #eee;
            transition: 0.3s;
        }

        .hero-right:hover { transform: translateY(-5px); box-shadow: var(--shadow); }

        .hero-right img {
            width: 100%;
            height: 200px;
            object-fit: cover;
            border-radius: 15px;
        }

        /* --- Product Grid --- */
        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 20px 5% 0;
            max-width: 1440px;
            margin: 0 auto;
        }

        .product-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
            gap: 25px;
            padding: 30px 5%;
            max-width: 1440px;
            margin: 0 auto;
        }

        .card {
            background: var(--white);
            border-radius: 12px;
            border: 1px solid #eee;
            overflow: hidden;
            transition: 0.3s;
            position: relative;
        }

        .card:hover {
            box-shadow: var(--shadow);
            transform: translateY(-5px);
        }

        .card-img-container {
            height: 200px;
            overflow: hidden;
            background: #f9f9f9;
        }

        .card-img-container img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            padding: 10px;
            transition: 0.5s;
        }

        .card:hover .card-img-container img {
            transform: scale(1.1);
        }

        .badge {
            position: absolute;
            top: 10px;
            left: 10px;
            background: #27ae60;
            color: white;
            padding: 4px 10px;
            border-radius: 4px;
            font-size: 11px;
            font-weight: bold;
            z-index: 10;
        }

        .heart-icon {
            position: absolute;
            top: 10px;
            right: 10px;
            background: rgba(255,255,255,0.9);
            border-radius: 50%;
            width: 35px;
            height: 35px;
            display: grid;
            place-items: center;
            cursor: pointer;
            z-index: 10;
        }

        .card-body {
            padding: 18px;
        }

        .card-title {
            font-size: 16px;
            font-weight: 700;
            margin-bottom: 8px;
            height: 44px;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }

        .rating {
            font-size: 13px;
            color: #f1c40f;
            margin-bottom: 12px;
        }

        .rating span { color: #888; margin-left: 5px; }

        .price-container {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .price {
            font-size: 20px;
            font-weight: 800;
            color: var(--dark);
        }

        .btn-buy {
            padding: 10px 20px;
            background: var(--dark);
            color: white;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 600;
            transition: 0.3s;
        }

        .btn-buy:hover { background: var(--primary); }

        /* --- Footer --- */
        footer {
            background: var(--white);
            margin-top: 60px;
            border-top: 1px solid #eee;
        }

        .footer-container {
            max-width: 1440px;
            margin: auto;
            padding: 60px 5%;
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 40px;
        }

        .footer-box h4 {
            margin-bottom: 20px;
            font-size: 18px;
        }

        .footer-box ul { list-style: none; }
        .footer-box li { margin-bottom: 12px; color: #666; cursor: pointer; }
        .footer-box li:hover { color: var(--primary); }

        .payment { display: flex; gap: 10px; margin-top: 15px; flex-wrap: wrap; }
        .payment img { height: 30px; filter: grayscale(1); transition: 0.3s; }
        .payment img:hover { filter: grayscale(0); }

        /* Modal Styles */
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.5);
            overflow: auto;
        }

        .modal-content {
            background-color: white;
            margin: 5% auto;
            padding: 30px;
            border-radius: 15px;
            width: 90%;
            max-width: 900px;
            box-shadow: 0 10px 25px rgba(0,0,0,0.2);
            position: relative;
        }

        .close {
            color: #aaa;
            float: right;
            font-size: 28px;
            font-weight: bold;
            cursor: pointer;
            position: absolute;
            right: 20px;
            top: 20px;
        }

        .close:hover { color: #000; }

        @media (max-width: 992px) {
            .hero { grid-template-columns: 1fr; }
            header { flex-wrap: wrap; }
            .search-box { order: 3; width: 100%; }
        }
    </style>
</head>
<body>

<header>
    <a href="#" class="logo">E-village</a>

    <div class="search-box">
        <input type="text" placeholder="Search for fresh vegetables, fruits...">
        <button>Search</button>
    </div>

    <nav class="nav-icons">
        <?php if (isset($_SESSION['id'])): ?>
            <?php if ($_SESSION['role'] === 'farmer'): ?>
                <a href="admin.php">Dashboard</a>
            <?php else: ?>
                <a href="profile.php">Profile</a>
            <?php endif; ?>
            <a href="track_orders.php">Orders</a>
            <a href="logout.php">Logout</a>
        <?php else: ?>
            <a href="login.html">Sign In</a>
        <?php endif; ?>
    </nav>
</header>

<section class="hero">
    <div class="hero-left">
        <h1>Freshness Delivered<br>To Your Doorstep</h1>
        <p style="margin-bottom: 25px; font-size: 18px;">Get the best 2026 farm-fresh produce today.</p>
        <button onclick="showMarketFavorites()">Shop Market Favorites</button>
    </div>

    <div class="hero-right" onclick="showSchedule()" style="cursor: pointer;">
        <img src="https://images.unsplash.com/photo-1506784983877-45594efa4cbe?auto=format&fit=crop&w=500&q=60" alt="Calendar">
        <h3 style="margin: 15px 0 5px;">2026 Fresh Planner</h3>
        <p style="color: var(--primary); font-weight: bold;">View Schedule &rarr;</p>
    </div>
</section>

<div class="section-header">
    <h2 class="section-title">Fresh from the market</h2>
    <a href="all-products.php" class="view-all-btn">View All</a>
</div>

<section class="product-grid">
<?php

$count = 0;

while ($row = mysqli_fetch_assoc($results)) {
    if ($count == 3) {
        break;
    }
    $count++;
?>
    <div class="card">
        <div class="card-img-container">
            <div class="heart-icon">♡</div>
            <img src="<?php echo $row['image']; ?>"
                 alt="<?php echo $row['name']; ?>"
                 onerror="this.src='https://via.placeholder.com/200?text=Product'">
        </div>

        <div class="card-body">
            <h2 class="card-title"><?php echo htmlspecialchars($row['name']); ?></h2>
            <div class="farmer-info" style="font-size: 12px; color: #666; margin-bottom: 5px;">
                👨‍🌾 <?php echo htmlspecialchars($row['farmer_name']); ?>
                <?php if ($row['rating']): ?>
                    <span style="color: #27ae60;">⭐ <?php echo number_format($row['rating'], 1); ?></span>
                <?php endif; ?>
            </div>
            <div class="price-container">
                <span class="price">৳ <?php echo number_format($row['price'], 2); ?>/<?php echo $row['unit']; ?></span>
                <button class="btn-buy" onclick="addToCart(<?php echo $row['id']; ?>, '<?php echo addslashes($row['name']); ?>')">Add to Cart</button>
            </div>
        </div>
    </div>
<?php
}
?>

</section>

<footer>
    <div class="footer-container">
        <div class="footer-box">
            <h2 class="logo">E-village</h2>
            <p style="margin: 15px 0;">Premium quality village fresh produce delivered to your city home.</p>
            <p><strong>Support:</strong> 16469 (8am–10pm)</p>
        </div>
        <div class="footer-box">
            <h4>Information</h4>
            <ul>
                <li>About Us</li>
                <li>Shipping & Returns</li>
                <li>Terms & Conditions</li>
                <li>Privacy Policy</li>
            </ul>
        </div>
        <div class="footer-box">
            <h4>Payment Methods</h4>
            <div class="payment">
                <img src="https://upload.wikimedia.org/wikipedia/commons/5/5e/Visa_Inc._logo.svg" alt="Visa">
                <img src="https://upload.wikimedia.org/wikipedia/commons/2/2a/Mastercard-logo.svg" alt="Mastercard">
                <img src="https://upload.wikimedia.org/wikipedia/commons/b/b5/PayPal.svg" alt="Paypal">
            </div>
        </div>
    </div>
</footer>

<!-- Schedule Modal -->
<div id="scheduleModal" class="modal">
    <div class="modal-content">
        <span class="close" onclick="closeScheduleModal()">&times;</span>
        <h2 style="color: var(--primary); margin-bottom: 20px;">2026 Fresh Produce Schedule</h2>
        <div style="margin-bottom: 20px;">
            <p style="color: #666; line-height: 1.8;">Plan your fresh produce shopping with our seasonal availability calendar. Know when your favorite vegetables and fruits are at their peak!</p>
        </div>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-top: 30px;">
            <div style="background: #f8f9fa; padding: 20px; border-radius: 10px; border-left: 4px solid #27ae60;">
                <h3 style="margin: 0 0 10px 0; color: #27ae60;">🌱 Spring (Mar-May)</h3>
                <ul style="margin: 0; padding-left: 20px; color: #666;">
                    <li>Tomatoes</li>
                    <li>Cucumbers</li>
                    <li>Bell Peppers</li>
                    <li>Spinach</li>
                    <li>Lettuce</li>
                </ul>
            </div>
            <div style="background: #f8f9fa; padding: 20px; border-radius: 10px; border-left: 4px solid #f39c12;">
                <h3 style="margin: 0 0 10px 0; color: #f39c12;">☀️ Summer (Jun-Aug)</h3>
                <ul style="margin: 0; padding-left: 20px; color: #666;">
                    <li>Mangoes</li>
                    <li>Watermelons</li>
                    <li>Okra</li>
                    <li>Eggplant</li>
                    <li>Green Beans</li>
                </ul>
            </div>
            <div style="background: #f8f9fa; padding: 20px; border-radius: 10px; border-left: 4px solid #e67e22;">
                <h3 style="margin: 0 0 10px 0; color: #e67e22;">🍂 Autumn (Sep-Nov)</h3>
                <ul style="margin: 0; padding-left: 20px; color: #666;">
                    <li>Pumpkins</li>
                    <li>Carrots</li>
                    <li>Cauliflower</li>
                    <li>Cabbage</li>
                    <li>Radish</li>
                </ul>
            </div>
            <div style="background: #f8f9fa; padding: 20px; border-radius: 10px; border-left: 4px solid #3498db;">
                <h3 style="margin: 0 0 10px 0; color: #3498db;">❄️ Winter (Dec-Feb)</h3>
                <ul style="margin: 0; padding-left: 20px; color: #666;">
                    <li>Potatoes</li>
                    <li>Onions</li>
                    <li>Garlic</li>
                    <li>Mustard Greens</li>
                    <li>Turnips</li>
                </ul>
            </div>
        </div>
        <div style="margin-top: 30px; padding: 20px; background: #e8f5e9; border-radius: 10px;">
            <p style="margin: 0; color: #2e7d32; font-weight: bold;">💡 Tip: Order in advance during peak seasons to ensure availability!</p>
        </div>
    </div>
</div>

<!-- Market Favorites Modal -->
<div id="favoritesModal" class="modal">
    <div class="modal-content">
        <span class="close" onclick="closeFavoritesModal()">&times;</span>
        <h2 style="color: var(--primary); margin-bottom: 20px;">🌟 Market Favorites</h2>
        <p style="color: #666; margin-bottom: 30px;">Discover our most popular and highly-rated products from trusted local farmers!</p>
        
        <div class="product-grid" style="grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 20px; padding: 0;">
            <?php
            // Get top-rated products (market favorites)
            $favorites_query = "SELECT p.*, u.name as farmer_name, fp.location, fp.rating, fp.farm_name
                               FROM products p 
                               JOIN users u ON p.farmer_id = u.id 
                               LEFT JOIN farmer_profiles fp ON fp.user_id = u.id 
                               WHERE p.stock_quantity > 0 
                               ORDER BY fp.rating DESC, p.created_at DESC 
                               LIMIT 6";
            $favorites_result = mysqli_query($connect, $favorites_query);
            
            if ($favorites_result && mysqli_num_rows($favorites_result) > 0):
                while ($fav = mysqli_fetch_assoc($favorites_result)):
            ?>
            <div class="card" style="margin: 0;">
                <div class="card-img-container">
                    <div class="heart-icon">❤️</div>
                    <img src="<?php echo $fav['image']; ?>" alt="<?php echo $fav['name']; ?>" onerror="this.src='https://via.placeholder.com/200?text=Product'">
                </div>
                <div class="card-body">
                    <h2 class="card-title"><?php echo htmlspecialchars($fav['name']); ?></h2>
                    <div class="farmer-info" style="font-size: 12px; color: #666; margin-bottom: 5px;">
                        👨‍🌾 <?php echo htmlspecialchars($fav['farm_name'] ?? $fav['farmer_name']); ?>
                        <?php if ($fav['rating']): ?>
                            <span style="color: #27ae60;">⭐ <?php echo number_format($fav['rating'], 1); ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="price-container">
                        <span class="price">৳ <?php echo number_format($fav['price'], 2); ?>/<?php echo $fav['unit']; ?></span>
                        <button class="btn-buy" onclick="addToCart(<?php echo $fav['id']; ?>, '<?php echo addslashes($fav['name']); ?>'); closeFavoritesModal();">Add to Cart</button>
                    </div>
                </div>
            </div>
            <?php
                endwhile;
            else:
            ?>
            <p style="text-align: center; padding: 40px; color: #666; grid-column: 1 / -1;">No favorites available at the moment.</p>
            <?php endif; ?>
        </div>
    </div>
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

function showSchedule() {
    document.getElementById('scheduleModal').style.display = 'block';
}

function closeScheduleModal() {
    document.getElementById('scheduleModal').style.display = 'none';
}

function showMarketFavorites() {
    document.getElementById('favoritesModal').style.display = 'block';
}

function closeFavoritesModal() {
    document.getElementById('favoritesModal').style.display = 'none';
}

// Close modals when clicking outside
window.onclick = function(event) {
    const scheduleModal = document.getElementById('scheduleModal');
    const favoritesModal = document.getElementById('favoritesModal');
    if (event.target == scheduleModal) {
        closeScheduleModal();
    }
    if (event.target == favoritesModal) {
        closeFavoritesModal();
    }
}

</script>

</body>
</html>