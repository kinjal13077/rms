-- ============================================================
-- Restaurant Management System - Full Database Export
-- Database (MySQL / MariaDB - XAMPP / phpMyAdmin)
-- Import this file into a blank database to restore all data:
-- schema + categories + menu items + tables + admin user.
--
-- Default Admin Login:
--   Email:    admin@gmail.com
--   Password: 123456
-- ============================================================

SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT;
SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS;
SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION;
SET NAMES utf8mb4;
SET @OLD_TIME_ZONE=@@TIME_ZONE;
SET TIME_ZONE='+00:00';
SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0;
SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0;
SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO';
SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0;

CREATE DATABASE IF NOT EXISTS `restaurant_db` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE `restaurant_db`;

-- ----------------------------
-- Table: categories
-- ----------------------------
DROP TABLE IF EXISTS `categories`;
CREATE TABLE `categories` (
  `category_id` int(11) NOT NULL AUTO_INCREMENT,
  `category_name` varchar(100) NOT NULL,
  PRIMARY KEY (`category_id`)
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `categories` VALUES (1,'Starters'),(2,'Main Course'),(3,'Desserts'),(4,'Beverages'),(5,'Soups'),(6,'Breads'),(7,'South Indian'),(8,'Pizza & Pasta');

-- ----------------------------
-- Table: menu_items
-- ----------------------------
DROP TABLE IF EXISTS `menu_items`;
CREATE TABLE `menu_items` (
  `item_id` int(11) NOT NULL AUTO_INCREMENT,
  `category_id` int(11) NOT NULL,
  `item_name` varchar(100) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `price` decimal(10,2) NOT NULL,
  `image` varchar(255) DEFAULT 'default.jpg',
  `availability` enum('available','unavailable') DEFAULT 'available',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`item_id`),
  KEY `category_id` (`category_id`),
  CONSTRAINT `menu_items_ibfk_1` FOREIGN KEY (`category_id`) REFERENCES `categories` (`category_id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=41 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `menu_items` VALUES (1,1,'Paneer Tikka','Grilled cottage cheese with spices',180.00,'https://commons.wikimedia.org/wiki/Special:FilePath/Paneer%20tikka.jpg','available','2026-10-26 16:57:21'),(2,1,'Veg Spring Roll','Crispy fried rolls with veggies',150.00,'https://commons.wikimedia.org/wiki/Special:FilePath/Vegetable%20spring%20rolls.jpg','available','2026-10-26 16:57:21'),(3,1,'Chicken 65','Spicy deep fried chicken starter',220.00,'https://commons.wikimedia.org/wiki/Special:FilePath/Chicken%2065.jpg','available','2026-10-26 16:57:21'),(4,1,'Hara Bhara Kebab','Spinach and green pea kebabs',160.00,'https://commons.wikimedia.org/wiki/Special:FilePath/Hara%20bhara%20kebab.jpg','available','2026-10-26 16:57:21'),(5,2,'Butter Chicken','Creamy tomato based chicken curry',280.00,'https://commons.wikimedia.org/wiki/Special:FilePath/Butter%20chicken.jpg','available','2026-10-26 16:57:21'),(6,2,'Veg Biryani','Fragrant rice with mixed vegetables',220.00,'https://commons.wikimedia.org/wiki/Special:FilePath/Vegetable%20biryani.jpg','available','2026-10-26 16:57:21'),(7,2,'Paneer Butter Masala','Cottage cheese in rich tomato gravy',240.00,'https://commons.wikimedia.org/wiki/Special:FilePath/Paneer%20butter%20masala.jpg','available','2026-10-26 16:57:21'),(8,2,'Chicken Biryani','Aromatic basmati rice with chicken',260.00,'https://commons.wikimedia.org/wiki/Special:FilePath/Chicken%20biryani.jpg','available','2026-10-26 16:57:21'),(9,2,'Dal Makhani','Slow cooked creamy black lentils',190.00,'https://commons.wikimedia.org/wiki/Special:FilePath/Dal%20makhani.jpg','available','2026-10-26 16:57:21'),(10,3,'Gulab Jamun','Sweet milk solids dessert',80.00,'https://commons.wikimedia.org/wiki/Special:FilePath/Gulab%20jamun.jpg','available','2026-10-26 16:57:21'),(11,3,'Chocolate Brownie','Warm brownie with chocolate sauce',120.00,'https://commons.wikimedia.org/wiki/Special:FilePath/Chocolate%20brownie.jpg','available','2026-10-26 16:57:21'),(12,3,'Rasmalai','Soft cheese dumplings in sweet milk',100.00,'https://commons.wikimedia.org/wiki/Special:FilePath/Rasmalai.jpg','available','2026-10-26 16:57:21'),(13,4,'Masala Soda','Refreshing spiced soda drink',60.00,'https://commons.wikimedia.org/wiki/Special:FilePath/Masala%20soda.jpg','available','2026-10-26 16:57:21'),(14,4,'Fresh Lime Soda','Sweet and salty lime refresher',50.00,'https://commons.wikimedia.org/wiki/Special:FilePath/Nimbu%20pani.jpg','available','2026-10-26 16:57:21'),(15,4,'Mango Lassi','Chilled yogurt mango smoothie',90.00,'https://commons.wikimedia.org/wiki/Special:FilePath/Mango%20lassi.jpg','available','2026-10-26 16:57:21'),(16,4,'Cold Coffee','Iced coffee blended with milk',110.00,'https://commons.wikimedia.org/wiki/Special:FilePath/Iced%20coffee.jpg','available','2026-10-26 16:57:21'),(17,1,'Chilli Paneer','Indo-Chinese style spicy paneer tossed with peppers',210.00,'https://commons.wikimedia.org/wiki/Special:FilePath/Chilli%20paneer.jpg','available','2026-10-26 16:57:21'),(18,1,'Fish Fingers','Crispy fried fish strips served with tartar sauce',250.00,'https://commons.wikimedia.org/wiki/Special:FilePath/Fish%20fingers.jpg','available','2026-10-26 16:57:21'),(19,1,'Tandoori Chicken','Char-grilled chicken marinated in yogurt and spices',320.00,'https://commons.wikimedia.org/wiki/Special:FilePath/Tandoori%20chicken.jpg','available','2026-10-26 16:57:21'),(20,2,'Palak Paneer','Cottage cheese cubes in creamy spinach gravy',230.00,'https://commons.wikimedia.org/wiki/Special:FilePath/Palak%20paneer.jpg','available','2026-10-26 16:57:21'),(21,2,'Rogan Josh','Aromatic Kashmiri style mutton curry',320.00,'https://commons.wikimedia.org/wiki/Special:FilePath/Rogan%20josh.jpg','available','2026-10-26 16:57:21'),(22,2,'Chana Masala','Spiced chickpea curry cooked in tomato gravy',170.00,'https://commons.wikimedia.org/wiki/Special:FilePath/Chana%20masala.jpg','available','2026-10-26 16:57:21'),(23,2,'Fish Curry','Tangy coastal style fish curry in coconut gravy',280.00,'https://commons.wikimedia.org/wiki/Special:FilePath/Fish%20curry.jpg','available','2026-10-26 16:57:21'),(24,3,'Kheer','Traditional Indian rice pudding with nuts',90.00,'https://commons.wikimedia.org/wiki/Special:FilePath/Kheer.jpg','available','2026-10-26 16:57:21'),(25,3,'Ice Cream Sundae','Vanilla ice cream topped with chocolate syrup and nuts',130.00,'https://commons.wikimedia.org/wiki/Special:FilePath/Ice%20cream%20sundae.jpg','available','2026-10-26 16:57:21'),(26,4,'Masala Chai','Classic spiced Indian tea',40.00,'https://commons.wikimedia.org/wiki/Special:FilePath/Masala%20chai.jpg','available','2026-10-26 16:57:21'),(27,4,'Fresh Orange Juice','Freshly squeezed orange juice',80.00,'https://commons.wikimedia.org/wiki/Special:FilePath/Orange%20juice.jpg','available','2026-10-26 16:57:21'),(28,5,'Tomato Soup','Classic creamy tomato soup with herbs',90.00,'https://commons.wikimedia.org/wiki/Special:FilePath/Tomato%20soup.jpg','available','2026-10-26 16:57:21'),(29,5,'Sweet Corn Soup','Mild sweet corn soup, veg or chicken style',100.00,'https://commons.wikimedia.org/wiki/Special:FilePath/Sweet%20corn%20soup.jpg','available','2026-10-26 16:57:21'),(30,5,'Hot & Sour Soup','Spicy and tangy Indo-Chinese soup',110.00,'https://commons.wikimedia.org/wiki/Special:FilePath/Hot%20and%20sour%20soup.jpg','available','2026-10-26 16:57:21'),(31,6,'Butter Naan','Soft tandoor baked bread brushed with butter',50.00,'https://commons.wikimedia.org/wiki/Special:FilePath/Butter%20naan.jpg','available','2026-10-26 16:57:21'),(32,6,'Garlic Naan','Tandoor bread topped with garlic and coriander',60.00,'https://commons.wikimedia.org/wiki/Special:FilePath/Garlic%20naan.jpg','available','2026-10-26 16:57:21'),(33,6,'Tandoori Roti','Whole wheat bread baked in a clay oven',35.00,'https://commons.wikimedia.org/wiki/Special:FilePath/Tandoori%20roti.jpg','available','2026-10-26 16:57:21'),(34,7,'Masala Dosa','Crispy rice crepe filled with spiced potato masala',140.00,'https://commons.wikimedia.org/wiki/Special:FilePath/Masala%20dosa.jpg','available','2026-10-26 16:57:21'),(35,7,'Idli Sambar','Steamed rice cakes served with lentil sambar',110.00,'https://commons.wikimedia.org/wiki/Special:FilePath/Idli%20sambar.jpg','available','2026-10-26 16:57:21'),(36,7,'Medu Vada','Crispy fried lentil doughnuts served with chutney',100.00,'https://commons.wikimedia.org/wiki/Special:FilePath/Medu%20vada.jpg','available','2026-10-26 16:57:21'),(37,8,'Margherita Pizza','Classic pizza with tomato, mozzarella and basil',250.00,'https://commons.wikimedia.org/wiki/Special:FilePath/Margherita%20pizza.jpg','available','2026-10-26 16:57:21'),(38,8,'Farmhouse Pizza','Loaded with onion, capsicum, tomato and mushroom',280.00,'https://commons.wikimedia.org/wiki/Special:FilePath/Farmhouse%20pizza.jpg','available','2026-10-26 16:57:21'),(39,8,'Alfredo Pasta','Penne pasta tossed in creamy white sauce',240.00,'https://commons.wikimedia.org/wiki/Special:FilePath/Alfredo%20pasta.jpg','available','2026-10-26 16:57:21'),(40,8,'Arrabbiata Pasta','Pasta in spicy tomato and chilli sauce',230.00,'https://commons.wikimedia.org/wiki/Special:FilePath/Arrabbiata.jpg','available','2026-10-26 16:57:21');

-- ----------------------------
-- Table: order_items
-- ----------------------------
DROP TABLE IF EXISTS `order_items`;
CREATE TABLE `order_items` (
  `order_item_id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `item_id` int(11) NOT NULL,
  `quantity` int(11) NOT NULL,
  `price` decimal(10,2) NOT NULL,
  PRIMARY KEY (`order_item_id`),
  KEY `order_id` (`order_id`),
  KEY `item_id` (`item_id`),
  CONSTRAINT `order_items_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`order_id`) ON DELETE CASCADE,
  CONSTRAINT `order_items_ibfk_2` FOREIGN KEY (`item_id`) REFERENCES `menu_items` (`item_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ----------------------------
-- Table: orders
-- ----------------------------
DROP TABLE IF EXISTS `orders`;
CREATE TABLE `orders` (
  `order_id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `order_date` timestamp NOT NULL DEFAULT current_timestamp(),
  `total_amount` decimal(10,2) NOT NULL,
  `order_status` enum('pending','preparing','ready','delivered','cancelled') DEFAULT 'pending',
  `payment_status` enum('unpaid','paid') DEFAULT 'unpaid',
  `payment_method` enum('cash','card','online') DEFAULT 'cash',
  PRIMARY KEY (`order_id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `orders_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ----------------------------
-- Table: reservations
-- ----------------------------
DROP TABLE IF EXISTS `reservations`;
CREATE TABLE `reservations` (
  `reservation_id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `table_id` int(11) NOT NULL,
  `reservation_date` date NOT NULL,
  `reservation_time` time NOT NULL,
  `guests` int(11) NOT NULL,
  `status` enum('pending','confirmed','cancelled') DEFAULT 'pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`reservation_id`),
  KEY `user_id` (`user_id`),
  KEY `table_id` (`table_id`),
  CONSTRAINT `reservations_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  CONSTRAINT `reservations_ibfk_2` FOREIGN KEY (`table_id`) REFERENCES `restaurant_tables` (`table_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ----------------------------
-- Table: restaurant_tables
-- ----------------------------
DROP TABLE IF EXISTS `restaurant_tables`;
CREATE TABLE `restaurant_tables` (
  `table_id` int(11) NOT NULL AUTO_INCREMENT,
  `table_number` int(11) NOT NULL,
  `capacity` int(11) NOT NULL,
  `status` enum('available','reserved','occupied') DEFAULT 'available',
  PRIMARY KEY (`table_id`)
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `restaurant_tables` VALUES (1,1,2,'available'),(2,2,4,'available'),(3,3,4,'available'),(4,4,6,'available'),(5,5,2,'available'),(6,6,8,'available'),(7,7,2,'available'),(8,8,4,'available');

-- ----------------------------
-- Table: reviews
-- ----------------------------
DROP TABLE IF EXISTS `reviews`;
CREATE TABLE `reviews` (
  `review_id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `order_id` int(11) NOT NULL,
  `rating` tinyint(4) NOT NULL,
  `comment` varchar(500) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`review_id`),
  UNIQUE KEY `unique_order_review` (`order_id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `reviews_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  CONSTRAINT `reviews_ibfk_2` FOREIGN KEY (`order_id`) REFERENCES `orders` (`order_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ----------------------------
-- Table: users (customers + admin)
-- ----------------------------
DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
  `user_id` int(11) NOT NULL AUTO_INCREMENT,
  `full_name` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `phone` varchar(15) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('admin','customer') DEFAULT 'customer',
  `address` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Default Admin User (email: admin@gmail.com / password: 123456)
INSERT INTO `users` VALUES (1,'Admin User','admin@gmail.com','9999999999','$2y$10$fSujxUfSWWrsR17WfGWHA.PUmdd6u9ZRecA5PR7ImqsRhG5mS9Z7q','admin',NULL,'2026-10-26 16:57:21');

SET TIME_ZONE=@OLD_TIME_ZONE;
SET SQL_MODE=@OLD_SQL_MODE;
SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS;
SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS;
SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT;
SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS;
SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION;
SET SQL_NOTES=@OLD_SQL_NOTES;
