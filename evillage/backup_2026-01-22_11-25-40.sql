-- MariaDB dump 10.19  Distrib 10.4.32-MariaDB, for Win64 (AMD64)
--
-- Host: localhost    Database: evillage
-- ------------------------------------------------------
-- Server version	10.4.32-MariaDB

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Table structure for table `farmer_profiles`
--

DROP TABLE IF EXISTS `farmer_profiles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `farmer_profiles` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `farm_name` varchar(255) DEFAULT NULL,
  `location` varchar(255) DEFAULT NULL,
  `bio` text DEFAULT NULL,
  `experience_years` int(11) DEFAULT NULL,
  `rating` decimal(3,2) DEFAULT 0.00,
  `total_reviews` int(11) DEFAULT 0,
  `profile_image` varchar(255) DEFAULT NULL,
  `total_earnings` decimal(10,2) DEFAULT 0.00,
  `total_orders` int(11) DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_id` (`user_id`),
  CONSTRAINT `farmer_profiles_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=46 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `farmer_profiles`
--

LOCK TABLES `farmer_profiles` WRITE;
/*!40000 ALTER TABLE `farmer_profiles` DISABLE KEYS */;
INSERT INTO `farmer_profiles` VALUES (1,2,'Rahim Organic Farm','Chittagong, Bangladesh','Specializing in organic vegetables for 15 years',15,3.00,0,NULL,348.55,6),(2,3,'Karim Fresh Produce','Comilla, Bangladesh','Growing traditional Bangladeshi vegetables',10,3.00,0,NULL,258.75,2);
/*!40000 ALTER TABLE `farmer_profiles` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `order_items`
--

DROP TABLE IF EXISTS `order_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `order_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `quantity` int(11) NOT NULL,
  `price` decimal(10,2) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `order_id` (`order_id`),
  KEY `product_id` (`product_id`),
  CONSTRAINT `order_items_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`),
  CONSTRAINT `order_items_ibfk_2` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=26 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `order_items`
--

LOCK TABLES `order_items` WRITE;
/*!40000 ALTER TABLE `order_items` DISABLE KEYS */;
INSERT INTO `order_items` VALUES (7,7,102,2,80.00),(8,8,96,1,40.00),(9,9,92,1,32.00),(10,10,93,2,80.00),(11,11,94,1,45.00),(12,12,97,2,55.00),(13,13,93,1,80.00),(14,14,98,1,45.00),(15,15,93,1,80.00),(16,16,92,1,32.00),(17,16,93,2,80.00),(18,17,94,1,45.00),(19,18,93,1,80.00),(20,19,97,1,55.00),(21,20,92,1,32.00),(22,20,97,1,55.00),(23,21,100,1,70.00),(24,21,102,1,80.00),(25,22,92,1,32.00);
/*!40000 ALTER TABLE `order_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `orders`
--

DROP TABLE IF EXISTS `orders`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `orders` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `buyer_id` int(11) NOT NULL,
  `farmer_id` int(11) NOT NULL,
  `total_amount` decimal(10,2) NOT NULL,
  `status` enum('pending','confirmed','shipped','delivered','cancelled') DEFAULT 'pending',
  `delivery_address` text DEFAULT NULL,
  `delivery_status` enum('preparing','picked_up','in_transit','delivered') DEFAULT 'preparing',
  `tracking_number` varchar(100) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `delivery_fee` decimal(10,2) DEFAULT 0.00,
  PRIMARY KEY (`id`),
  KEY `buyer_id` (`buyer_id`),
  KEY `farmer_id` (`farmer_id`),
  CONSTRAINT `orders_ibfk_1` FOREIGN KEY (`buyer_id`) REFERENCES `users` (`id`),
  CONSTRAINT `orders_ibfk_2` FOREIGN KEY (`farmer_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=23 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `orders`
--

LOCK TABLES `orders` WRITE;
/*!40000 ALTER TABLE `orders` DISABLE KEYS */;
INSERT INTO `orders` VALUES (1,4,2,80.00,'cancelled','','preparing','','2026-01-18 17:46:07','2026-01-22 09:33:12',0.00),(2,4,3,45.00,'pending','','preparing',NULL,'2026-01-18 17:46:07','2026-01-18 17:46:07',0.00),(3,4,3,135.00,'pending','khulna','preparing',NULL,'2026-01-18 18:53:59','2026-01-18 18:53:59',0.00),(4,4,3,45.00,'pending','khulna','preparing',NULL,'2026-01-18 18:54:51','2026-01-18 18:54:51',0.00),(5,4,2,120.00,'pending','khulna','preparing',NULL,'2026-01-18 18:54:51','2026-01-18 18:54:51',0.00),(6,4,3,40.00,'pending','khulna','preparing',NULL,'2026-01-18 19:04:06','2026-01-18 19:04:06',0.00),(7,4,3,160.00,'pending','khulna','preparing',NULL,'2026-01-18 19:40:08','2026-01-18 19:40:08',0.00),(8,4,3,40.00,'delivered','khulna','delivered','','2026-01-19 05:27:14','2026-01-22 06:17:18',0.00),(9,4,2,32.00,'pending','khulna','preparing',NULL,'2026-01-19 05:28:39','2026-01-19 05:28:39',0.00),(10,4,2,160.00,'pending','khulna','preparing',NULL,'2026-01-19 05:29:51','2026-01-19 05:29:51',0.00),(11,4,3,45.00,'delivered','khulna','delivered','234','2026-01-19 05:29:51','2026-01-22 06:18:46',0.00),(12,4,2,110.00,'pending','khulna','preparing',NULL,'2026-01-20 11:07:51','2026-01-20 11:07:51',0.00),(13,4,2,80.00,'pending','khulna','preparing',NULL,'2026-01-21 05:58:57','2026-01-21 05:58:57',0.00),(14,4,3,45.00,'pending','khulna','preparing',NULL,'2026-01-21 05:58:57','2026-01-21 05:58:57',0.00),(15,4,2,80.00,'pending','khulna','preparing',NULL,'2026-01-21 18:29:55','2026-01-21 18:29:55',0.00),(16,4,2,192.00,'pending','khulna','preparing',NULL,'2026-01-21 18:32:59','2026-01-21 18:32:59',0.00),(17,4,3,45.00,'delivered','khulna','delivered','123','2026-01-21 18:47:41','2026-01-22 06:16:03',0.00),(18,4,2,80.00,'pending','khulna','preparing',NULL,'2026-01-21 18:48:50','2026-01-21 18:48:50',0.00),(19,4,2,55.00,'pending','khulna','preparing',NULL,'2026-01-21 18:51:09','2026-01-21 18:51:09',0.00),(20,4,2,87.00,'cancelled','khulna','preparing','','2026-01-22 05:54:39','2026-01-22 09:34:42',0.00),(21,4,3,150.00,'delivered','khulna','delivered','','2026-01-22 06:02:48','2026-01-22 06:16:37',0.00),(22,4,2,82.00,'delivered','khulna','delivered','','2026-01-22 09:30:40','2026-01-22 09:31:36',50.00);
/*!40000 ALTER TABLE `orders` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `products`
--

DROP TABLE IF EXISTS `products`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `products` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `farmer_id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `price` decimal(10,2) NOT NULL,
  `image` varchar(255) DEFAULT NULL,
  `category` varchar(100) DEFAULT NULL,
  `stock_quantity` int(11) DEFAULT 0,
  `unit` varchar(50) DEFAULT 'kg',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `farmer_id` (`farmer_id`),
  CONSTRAINT `products_ibfk_1` FOREIGN KEY (`farmer_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=103 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `products`
--

LOCK TABLES `products` WRITE;
/*!40000 ALTER TABLE `products` DISABLE KEYS */;
INSERT INTO `products` VALUES (92,2,'Green Papaya','Fresh organic papayas grown without chemicals',32.00,'images/65fa9759d61902ef2307bfe1_Green-Papaya_1.png','Vegetables',116,'kg','2026-01-18 19:37:04'),(93,2,'Brinjal','Long purple brinjals, locally grown',80.00,'images/Brinjal (Begun).jpg','Vegetables',8,'kg','2026-01-18 19:37:04'),(94,3,'Local Potato','Fresh potatoes from local farms',45.00,'images/Local Potato.png','Vegetables',498,'kg','2026-01-18 19:37:04'),(95,2,'Fresh Tomato','Juicy red tomatoes, perfect for cooking',60.00,'images/Fresh Tomato.png','Vegetables',200,'kg','2026-01-18 19:37:04'),(96,3,'Onion','Fresh red onions, essential for cooking',40.00,'images/Onion (Peyaj).png','Vegetables',299,'kg','2026-01-18 19:37:04'),(97,2,'Mishti Kumra','Sweet and nutritious pumpkin, great for desserts',55.00,'images/65fa975bd61902ef2307c18e_Mishti-Kumra_1.png','Vegetables',76,'kg','2026-01-18 19:37:04'),(98,3,'Lettuce Salad','Fresh green lettuce leaves for salads',45.00,'images/65fa975fd61902ef2307c57f_Lettuce-Salad-Pata-Local_1.png','Vegetables',49,'kg','2026-01-18 19:37:04'),(99,2,'Capsicum Red','Sweet red capsicum, perfect for stir-fries',120.00,'images/65fa9761d61902ef2307c6ea_Capsicum-Red_1_415.png','Vegetables',30,'kg','2026-01-18 19:37:04'),(100,3,'Dhundul','Fresh sponge gourd, great for curries',70.00,'images/668d1a2a6465c458a3e0fba8_Dhundul-Sponge-Gourd_1_415.png','Vegetables',39,'kg','2026-01-18 19:37:04'),(101,2,'Jhinga','Fresh ridge gourd, healthy and delicious',65.00,'images/668d1a2b6465c458a3e0fbb3_Jhinga-Ridge-Gourd_1_415.png','Vegetables',35,'kg','2026-01-18 19:37:04'),(102,3,'Lemon Long','Fresh lemons, perfect for cooking and drinks',80.00,'images/Lemon-Long-Lomba-Lebu_1.png','Fruits',97,'kg','2026-01-18 19:37:04');
/*!40000 ALTER TABLE `products` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `reviews`
--

DROP TABLE IF EXISTS `reviews`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `reviews` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `reviewer_id` int(11) NOT NULL,
  `farmer_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `rating` int(11) DEFAULT NULL CHECK (`rating` >= 1 and `rating` <= 5),
  `comment` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `status` enum('pending','approved','rejected') DEFAULT 'pending',
  PRIMARY KEY (`id`),
  KEY `order_id` (`order_id`),
  KEY `reviewer_id` (`reviewer_id`),
  KEY `farmer_id` (`farmer_id`),
  KEY `product_id` (`product_id`),
  CONSTRAINT `reviews_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`),
  CONSTRAINT `reviews_ibfk_2` FOREIGN KEY (`reviewer_id`) REFERENCES `users` (`id`),
  CONSTRAINT `reviews_ibfk_3` FOREIGN KEY (`farmer_id`) REFERENCES `users` (`id`),
  CONSTRAINT `reviews_ibfk_4` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `reviews`
--

LOCK TABLES `reviews` WRITE;
/*!40000 ALTER TABLE `reviews` DISABLE KEYS */;
/*!40000 ALTER TABLE `reviews` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `system_settings`
--

DROP TABLE IF EXISTS `system_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `system_settings` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `setting_key` varchar(50) NOT NULL,
  `setting_value` varchar(100) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `setting_key` (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `system_settings`
--

LOCK TABLES `system_settings` WRITE;
/*!40000 ALTER TABLE `system_settings` DISABLE KEYS */;
/*!40000 ALTER TABLE `system_settings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `email` varchar(255) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('buyer','farmer','admin') NOT NULL,
  `name` varchar(255) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `status` enum('active','suspended') DEFAULT 'active',
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
INSERT INTO `users` VALUES (1,'admin@evillage.com','$2y$10$DG8eMcFMfMpQThvi2wMbUO5q7vt9xfjBTXY.Fcu9ryfaugqSABNYW','admin','System Admin',NULL,NULL,'2026-01-18 16:46:16','active'),(2,'farmer1@evillage.com','$2y$10$ZkaIVpSTkq8CJmBnx0zy0u8CaTOjuBZAuGpV1L639bhQMoPeuXa1O','farmer','Rahim Farmer','01885369569','bogura','2026-01-18 16:46:16','active'),(3,'farmer2@evillage.com','$2y$10$PofyuA3tqUAozK0XkdHyluVXwpZEM84AQxd58KpRVmCdFNRc3TWdy','farmer','Karim Farmer',NULL,NULL,'2026-01-18 16:46:16','active'),(4,'buyer1@evillage.com','$2y$10$zyOdHR/jRp9lZcqYNLyur.i7N/oeqBdO.EQq5hfboDsIml7PUWujW','buyer','Ahmed Buyer','01885369000','khulna','2026-01-18 16:46:16','active');
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-01-22 16:25:41
