<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order Confirmed | E-Village</title>
    <style>
        :root {
            --primary: #f1641e;
            --success: #27ae60;
            --dark: #222;
        }

        body {
            font-family: 'Segoe UI', sans-serif;
            background-color: #f8f9fa;
            margin: 0;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
        }

        .confirmation-container {
            background: white;
            padding: 60px;
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
            text-align: center;
            max-width: 500px;
            width: 90%;
        }

        .success-icon {
            font-size: 80px;
            color: var(--success);
            margin-bottom: 20px;
        }

        h1 {
            color: var(--success);
            margin-bottom: 15px;
        }

        p {
            color: #666;
            margin-bottom: 30px;
            line-height: 1.6;
        }

        .order-details {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 8px;
            margin: 30px 0;
            text-align: left;
        }

        .order-details h3 {
            margin-top: 0;
            color: var(--primary);
        }

        .track-btn {
            background: var(--primary);
            color: white;
            padding: 12px 30px;
            border: none;
            border-radius: 6px;
            font-weight: bold;
            cursor: pointer;
            margin: 10px;
            text-decoration: none;
            display: inline-block;
        }

        .continue-btn {
            background: var(--success);
            color: white;
            padding: 12px 30px;
            border: none;
            border-radius: 6px;
            font-weight: bold;
            cursor: pointer;
            margin: 10px;
            text-decoration: none;
            display: inline-block;
        }
    </style>
</head>
<body>

<div class="confirmation-container">
    <div class="success-icon">✅</div>
    <h1>Order Confirmed!</h1>
    <p>Thank you for shopping with E-Village. Your fresh produce order has been successfully placed and is being prepared by our trusted farmers.</p>

    <div class="order-details">
        <h3>What happens next?</h3>
        <ul style="color: #555; line-height: 1.8;">
            <li>📦 Your order is being prepared by the farmer</li>
            <li>🚚 We'll update you on delivery status</li>
            <li>⭐ Rate your experience after delivery</li>
            <li>💚 Support local farmers directly</li>
        </ul>
    </div>

    <p style="margin-top: 30px;">
        <a href="track_orders.php" class="track-btn">Track My Orders</a>
        <a href="index.php" class="continue-btn">Continue Shopping</a>
    </p>
</div>

</body>
</html>