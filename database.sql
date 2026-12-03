CREATE DATABASE IF NOT EXISTS web_giay CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE web_giay;

CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(150) UNIQUE NOT NULL,
  phone VARCHAR(20),
  password VARCHAR(255) NOT NULL,
  role ENUM('customer','admin') DEFAULT 'customer',
  status TINYINT DEFAULT 1,
  address VARCHAR(255),
  reset_token VARCHAR(64),
  reset_expire DATETIME,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE categories (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  description TEXT NULL,
  status TINYINT DEFAULT 1
);

CREATE TABLE brands (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL
);

CREATE TABLE products (
  id INT AUTO_INCREMENT PRIMARY KEY,
  category_id INT NULL,
  brand_id INT NULL,
  name VARCHAR(200) NOT NULL,
  slug VARCHAR(220) UNIQUE NOT NULL,
  description TEXT,
  price INT NOT NULL,
  sale_price INT NULL,
  quantity INT DEFAULT 0,
  image VARCHAR(255),
  status TINYINT DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL,
  FOREIGN KEY (brand_id) REFERENCES brands(id) ON DELETE SET NULL
);

CREATE TABLE product_images (
  id INT AUTO_INCREMENT PRIMARY KEY,
  product_id INT NOT NULL,
  image VARCHAR(255) NOT NULL,
  color VARCHAR(50) NULL,
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
);

CREATE TABLE variants (
  id INT AUTO_INCREMENT PRIMARY KEY,
  product_id INT NOT NULL,
  color VARCHAR(50) NOT NULL,
  size VARCHAR(10) NOT NULL,
  stock INT DEFAULT 0,
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
);

CREATE TABLE carts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL UNIQUE,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE cart_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  cart_id INT NOT NULL,
  product_id INT NOT NULL,
  variant_id INT NULL,
  quantity INT NOT NULL DEFAULT 1,
  FOREIGN KEY (cart_id) REFERENCES carts(id) ON DELETE CASCADE,
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  FOREIGN KEY (variant_id) REFERENCES variants(id) ON DELETE CASCADE
);

CREATE TABLE coupons (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(30) UNIQUE NOT NULL,
  discount_percent INT NOT NULL,
  min_order INT DEFAULT 0,
  expires DATE NULL,
  active TINYINT DEFAULT 1
);

CREATE TABLE orders (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  receiver_name VARCHAR(100),
  phone VARCHAR(20),
  address VARCHAR(255),
  payment_method ENUM('cod','bank','online') DEFAULT 'cod',
  payment_status ENUM('unpaid','paid') DEFAULT 'unpaid',
  status ENUM('pending','confirmed','shipping','delivered','cancelled') DEFAULT 'pending',
  discount INT DEFAULT 0,
  total INT NOT NULL,
  coupon_code VARCHAR(30),
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id)
);

CREATE TABLE order_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_id INT NOT NULL,
  product_id INT NULL,
  variant_id INT NULL,
  product_name VARCHAR(200),
  color VARCHAR(50),
  size VARCHAR(10),
  price INT NOT NULL,
  quantity INT NOT NULL,
  subtotal INT NOT NULL,
  FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
);

CREATE TABLE reviews (
  id INT AUTO_INCREMENT PRIMARY KEY,
  product_id INT NOT NULL,
  user_id INT NOT NULL,
  rating TINYINT NOT NULL,
  comment TEXT,
  approved TINYINT DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- ===== DỮ LIỆU MẪU =====
-- Admin: admin@shop.com / password   |   Khách demo: khach@shop.com / password  (hãy đổi mật khẩu sau khi đăng nhập)
INSERT INTO users(name,email,phone,password,role) VALUES('Quản trị viên','admin@shop.com','0900000000','$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi','admin');
INSERT INTO users(name,email,phone,password,address) VALUES('Nguyễn Văn A','khach@shop.com','0901234567','$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi','12 Láng Hạ, Hà Nội');

INSERT INTO categories(name,description,status) VALUES ('Giày thể thao','Giày dùng hằng ngày và tập luyện',1),('Giày chạy bộ','Đệm êm, nhẹ, bám tốt',1),('Giày da','Lịch sự cho đi làm, dự tiệc',1),('Giày cao cổ','Phong cách streetwear',1);
INSERT INTO brands(name) VALUES ('Nike'),('Adidas'),('Puma'),('New Balance'),('Converse'),('Vans'),('Biti''s'),('Clarks');
INSERT INTO products(category_id,brand_id,name,slug,description,price,sale_price,quantity,image,status) VALUES(2,1,'Air Zoom Pegasus','air-zoom-pegasus','Air Zoom Pegasus - thiết kế hiện đại, chất liệu bền đẹp, đế êm ái phù hợp mang hằng ngày. Bảo hành keo chỉ 6 tháng, đổi size trong 7 ngày.',3800000,3200000,0,'p1_0.svg',1);
INSERT INTO product_images(product_id,image,color) VALUES (1,'p1_0.svg','Đen'),(1,'p1_1.svg','Trắng'),(1,'p1_2.svg','Xanh lá');
INSERT INTO variants(product_id,color,size,stock) VALUES (1,'Đen','40',0),(1,'Đen','39',0),(1,'Đen','41',12),(1,'Đen','43',0),(1,'Trắng','40',2),(1,'Trắng','42',0),(1,'Trắng','38',0),(1,'Trắng','43',8),(1,'Xanh lá','41',12),(1,'Xanh lá','38',8),(1,'Xanh lá','39',0),(1,'Xanh lá','42',12);
INSERT INTO products(category_id,brand_id,name,slug,description,price,sale_price,quantity,image,status) VALUES(1,1,'Air Force Low','air-force-low','Air Force Low - thiết kế hiện đại, chất liệu bền đẹp, đế êm ái phù hợp mang hằng ngày. Bảo hành keo chỉ 6 tháng, đổi size trong 7 ngày.',2900000,NULL,0,'p2_0.svg',1);
INSERT INTO product_images(product_id,image,color) VALUES (2,'p2_0.svg','Trắng'),(2,'p2_1.svg','Đen');
INSERT INTO variants(product_id,color,size,stock) VALUES (2,'Trắng','38',12),(2,'Trắng','39',8),(2,'Trắng','43',0),(2,'Trắng','40',2),(2,'Đen','38',8),(2,'Đen','42',2),(2,'Đen','39',12),(2,'Đen','41',0);
INSERT INTO products(category_id,brand_id,name,slug,description,price,sale_price,quantity,image,status) VALUES(4,1,'Dunk High Retro','dunk-high-retro','Dunk High Retro - thiết kế hiện đại, chất liệu bền đẹp, đế êm ái phù hợp mang hằng ngày. Bảo hành keo chỉ 6 tháng, đổi size trong 7 ngày.',3900000,3400000,0,'p3_0.svg',1);
INSERT INTO product_images(product_id,image,color) VALUES (3,'p3_0.svg','Đỏ trắng'),(3,'p3_1.svg','Xanh navy');
INSERT INTO variants(product_id,color,size,stock) VALUES (3,'Đỏ trắng','42',12),(3,'Đỏ trắng','40',12),(3,'Đỏ trắng','39',15),(3,'Đỏ trắng','38',2),(3,'Xanh navy','40',0),(3,'Xanh navy','38',12),(3,'Xanh navy','42',2),(3,'Xanh navy','43',8);
INSERT INTO products(category_id,brand_id,name,slug,description,price,sale_price,quantity,image,status) VALUES(2,2,'Ultraboost Light','ultraboost-light','Ultraboost Light - thiết kế hiện đại, chất liệu bền đẹp, đế êm ái phù hợp mang hằng ngày. Bảo hành keo chỉ 6 tháng, đổi size trong 7 ngày.',4100000,NULL,0,'p4_0.svg',1);
INSERT INTO product_images(product_id,image,color) VALUES (4,'p4_0.svg','Đen'),(4,'p4_1.svg','Xám'),(4,'p4_2.svg','Cam');
INSERT INTO variants(product_id,color,size,stock) VALUES (4,'Đen','43',8),(4,'Đen','42',12),(4,'Đen','41',8),(4,'Đen','39',5),(4,'Xám','40',2),(4,'Xám','39',0),(4,'Xám','42',12),(4,'Xám','43',5),(4,'Cam','42',8),(4,'Cam','41',5),(4,'Cam','40',12),(4,'Cam','43',0);
INSERT INTO products(category_id,brand_id,name,slug,description,price,sale_price,quantity,image,status) VALUES(1,2,'Superstar Classic','superstar-classic','Superstar Classic - thiết kế hiện đại, chất liệu bền đẹp, đế êm ái phù hợp mang hằng ngày. Bảo hành keo chỉ 6 tháng, đổi size trong 7 ngày.',2500000,NULL,0,'p5_0.svg',1);
INSERT INTO product_images(product_id,image,color) VALUES (5,'p5_0.svg','Trắng'),(5,'p5_1.svg','Đen');
INSERT INTO variants(product_id,color,size,stock) VALUES (5,'Trắng','38',5),(5,'Trắng','42',2),(5,'Trắng','41',8),(5,'Trắng','43',8),(5,'Đen','38',15),(5,'Đen','43',5),(5,'Đen','40',12),(5,'Đen','39',8);
INSERT INTO products(category_id,brand_id,name,slug,description,price,sale_price,quantity,image,status) VALUES(1,2,'Samba OG','samba-og','Samba OG - thiết kế hiện đại, chất liệu bền đẹp, đế êm ái phù hợp mang hằng ngày. Bảo hành keo chỉ 6 tháng, đổi size trong 7 ngày.',3100000,2700000,0,'p6_0.svg',1);
INSERT INTO product_images(product_id,image,color) VALUES (6,'p6_0.svg','Nâu'),(6,'p6_1.svg','Xanh');
INSERT INTO variants(product_id,color,size,stock) VALUES (6,'Nâu','42',5),(6,'Nâu','41',8),(6,'Nâu','38',15),(6,'Nâu','43',15),(6,'Xanh','38',12),(6,'Xanh','43',15),(6,'Xanh','40',8),(6,'Xanh','41',5);
INSERT INTO products(category_id,brand_id,name,slug,description,price,sale_price,quantity,image,status) VALUES(1,3,'Puma RS-X Efekt','puma-rs-x-efekt','Puma RS-X Efekt - thiết kế hiện đại, chất liệu bền đẹp, đế êm ái phù hợp mang hằng ngày. Bảo hành keo chỉ 6 tháng, đổi size trong 7 ngày.',2600000,NULL,0,'p7_0.svg',1);
INSERT INTO product_images(product_id,image,color) VALUES (7,'p7_0.svg','Tím'),(7,'p7_1.svg','Trắng');
INSERT INTO variants(product_id,color,size,stock) VALUES (7,'Tím','43',8),(7,'Tím','41',5),(7,'Tím','40',2),(7,'Tím','38',12),(7,'Trắng','38',5),(7,'Trắng','41',2),(7,'Trắng','43',15),(7,'Trắng','42',2);
INSERT INTO products(category_id,brand_id,name,slug,description,price,sale_price,quantity,image,status) VALUES(1,3,'Puma Suede Classic XXI','puma-suede-classic-xxi','Puma Suede Classic XXI - thiết kế hiện đại, chất liệu bền đẹp, đế êm ái phù hợp mang hằng ngày. Bảo hành keo chỉ 6 tháng, đổi size trong 7 ngày.',2600000,2200000,0,'p8_0.svg',1);
INSERT INTO product_images(product_id,image,color) VALUES (8,'p8_0.svg','Đỏ'),(8,'p8_1.svg','Xanh'),(8,'p8_2.svg','Xám');
INSERT INTO variants(product_id,color,size,stock) VALUES (8,'Đỏ','41',2),(8,'Đỏ','43',8),(8,'Đỏ','42',8),(8,'Đỏ','38',12),(8,'Xanh','40',5),(8,'Xanh','39',15),(8,'Xanh','41',8),(8,'Xanh','43',5),(8,'Xám','43',0),(8,'Xám','41',2),(8,'Xám','39',2),(8,'Xám','38',2);
INSERT INTO products(category_id,brand_id,name,slug,description,price,sale_price,quantity,image,status) VALUES(2,3,'Puma Velocity Nitro 3','puma-velocity-nitro-3','Puma Velocity Nitro 3 - thiết kế hiện đại, chất liệu bền đẹp, đế êm ái phù hợp mang hằng ngày. Bảo hành keo chỉ 6 tháng, đổi size trong 7 ngày.',3300000,NULL,0,'p9_0.svg',1);
INSERT INTO product_images(product_id,image,color) VALUES (9,'p9_0.svg','Vàng'),(9,'p9_1.svg','Hồng');
INSERT INTO variants(product_id,color,size,stock) VALUES (9,'Vàng','43',12),(9,'Vàng','39',2),(9,'Vàng','38',5),(9,'Vàng','42',5),(9,'Hồng','38',5),(9,'Hồng','39',12),(9,'Hồng','41',12),(9,'Hồng','40',5);
INSERT INTO products(category_id,brand_id,name,slug,description,price,sale_price,quantity,image,status) VALUES(1,4,'New Balance 574 Core','new-balance-574-core','New Balance 574 Core - thiết kế hiện đại, chất liệu bền đẹp, đế êm ái phù hợp mang hằng ngày. Bảo hành keo chỉ 6 tháng, đổi size trong 7 ngày.',2400000,NULL,0,'p10_0.svg',1);
INSERT INTO product_images(product_id,image,color) VALUES (10,'p10_0.svg','Xám'),(10,'p10_1.svg','Xanh rêu');
INSERT INTO variants(product_id,color,size,stock) VALUES (10,'Xám','39',15),(10,'Xám','42',12),(10,'Xám','38',8),(10,'Xám','43',8),(10,'Xanh rêu','41',15),(10,'Xanh rêu','43',8),(10,'Xanh rêu','38',0),(10,'Xanh rêu','39',2);
INSERT INTO products(category_id,brand_id,name,slug,description,price,sale_price,quantity,image,status) VALUES(2,4,'New Balance Fresh Foam 880','new-balance-fresh-foam-880','New Balance Fresh Foam 880 - thiết kế hiện đại, chất liệu bền đẹp, đế êm ái phù hợp mang hằng ngày. Bảo hành keo chỉ 6 tháng, đổi size trong 7 ngày.',4000000,3500000,0,'p11_0.svg',1);
INSERT INTO product_images(product_id,image,color) VALUES (11,'p11_0.svg','Xanh dương'),(11,'p11_1.svg','Đen');
INSERT INTO variants(product_id,color,size,stock) VALUES (11,'Xanh dương','38',0),(11,'Xanh dương','39',5),(11,'Xanh dương','41',12),(11,'Xanh dương','43',0),(11,'Đen','38',0),(11,'Đen','43',5),(11,'Đen','39',12),(11,'Đen','40',0);
INSERT INTO products(category_id,brand_id,name,slug,description,price,sale_price,quantity,image,status) VALUES(1,4,'New Balance 550 White Green','new-balance-550-white-green','New Balance 550 White Green - thiết kế hiện đại, chất liệu bền đẹp, đế êm ái phù hợp mang hằng ngày. Bảo hành keo chỉ 6 tháng, đổi size trong 7 ngày.',3100000,NULL,0,'p12_0.svg',1);
INSERT INTO product_images(product_id,image,color) VALUES (12,'p12_0.svg','Trắng xanh'),(12,'p12_1.svg','Trắng đỏ');
INSERT INTO variants(product_id,color,size,stock) VALUES (12,'Trắng xanh','38',15),(12,'Trắng xanh','39',5),(12,'Trắng xanh','41',5),(12,'Trắng xanh','43',12),(12,'Trắng đỏ','40',8),(12,'Trắng đỏ','41',8),(12,'Trắng đỏ','38',8),(12,'Trắng đỏ','42',8);
INSERT INTO products(category_id,brand_id,name,slug,description,price,sale_price,quantity,image,status) VALUES(4,5,'Converse Chuck Taylor All Star','converse-chuck-taylor-all-star','Converse Chuck Taylor All Star - thiết kế hiện đại, chất liệu bền đẹp, đế êm ái phù hợp mang hằng ngày. Bảo hành keo chỉ 6 tháng, đổi size trong 7 ngày.',1500000,NULL,0,'p13_0.svg',1);
INSERT INTO product_images(product_id,image,color) VALUES (13,'p13_0.svg','Đen'),(13,'p13_1.svg','Trắng'),(13,'p13_2.svg','Đỏ');
INSERT INTO variants(product_id,color,size,stock) VALUES (13,'Đen','40',15),(13,'Đen','38',5),(13,'Đen','39',15),(13,'Đen','42',5),(13,'Trắng','41',12),(13,'Trắng','39',5),(13,'Trắng','38',2),(13,'Trắng','43',15),(13,'Đỏ','42',0),(13,'Đỏ','38',15),(13,'Đỏ','40',5),(13,'Đỏ','41',12);
INSERT INTO products(category_id,brand_id,name,slug,description,price,sale_price,quantity,image,status) VALUES(4,5,'Converse Chuck 70 High','converse-chuck-70-high','Converse Chuck 70 High - thiết kế hiện đại, chất liệu bền đẹp, đế êm ái phù hợp mang hằng ngày. Bảo hành keo chỉ 6 tháng, đổi size trong 7 ngày.',2300000,NULL,0,'p14_0.svg',1);
INSERT INTO product_images(product_id,image,color) VALUES (14,'p14_0.svg','Be'),(14,'p14_1.svg','Xanh navy');
INSERT INTO variants(product_id,color,size,stock) VALUES (14,'Be','40',12),(14,'Be','39',12),(14,'Be','43',12),(14,'Be','38',5),(14,'Xanh navy','43',8),(14,'Xanh navy','39',15),(14,'Xanh navy','42',2),(14,'Xanh navy','38',2);
INSERT INTO products(category_id,brand_id,name,slug,description,price,sale_price,quantity,image,status) VALUES(1,5,'Converse One Star Pro','converse-one-star-pro','Converse One Star Pro - thiết kế hiện đại, chất liệu bền đẹp, đế êm ái phù hợp mang hằng ngày. Bảo hành keo chỉ 6 tháng, đổi size trong 7 ngày.',2200000,1900000,0,'p15_0.svg',1);
INSERT INTO product_images(product_id,image,color) VALUES (15,'p15_0.svg','Xanh'),(15,'p15_1.svg','Đen');
INSERT INTO variants(product_id,color,size,stock) VALUES (15,'Xanh','42',0),(15,'Xanh','41',0),(15,'Xanh','40',5),(15,'Xanh','43',8),(15,'Đen','40',15),(15,'Đen','39',5),(15,'Đen','43',5),(15,'Đen','42',0);
INSERT INTO products(category_id,brand_id,name,slug,description,price,sale_price,quantity,image,status) VALUES(1,6,'Vans Old Skool','vans-old-skool','Vans Old Skool - thiết kế hiện đại, chất liệu bền đẹp, đế êm ái phù hợp mang hằng ngày. Bảo hành keo chỉ 6 tháng, đổi size trong 7 ngày.',1800000,NULL,0,'p16_0.svg',1);
INSERT INTO product_images(product_id,image,color) VALUES (16,'p16_0.svg','Đen trắng'),(16,'p16_1.svg','Xanh navy');
INSERT INTO variants(product_id,color,size,stock) VALUES (16,'Đen trắng','39',2),(16,'Đen trắng','38',5),(16,'Đen trắng','43',2),(16,'Đen trắng','41',8),(16,'Xanh navy','42',15),(16,'Xanh navy','43',5),(16,'Xanh navy','38',15),(16,'Xanh navy','39',0);
INSERT INTO products(category_id,brand_id,name,slug,description,price,sale_price,quantity,image,status) VALUES(4,6,'Vans Sk8-Hi','vans-sk8-hi','Vans Sk8-Hi - thiết kế hiện đại, chất liệu bền đẹp, đế êm ái phù hợp mang hằng ngày. Bảo hành keo chỉ 6 tháng, đổi size trong 7 ngày.',2100000,NULL,0,'p17_0.svg',1);
INSERT INTO product_images(product_id,image,color) VALUES (17,'p17_0.svg','Đen'),(17,'p17_1.svg','Caro');
INSERT INTO variants(product_id,color,size,stock) VALUES (17,'Đen','43',2),(17,'Đen','38',8),(17,'Đen','41',2),(17,'Đen','40',8),(17,'Caro','43',8),(17,'Caro','40',8),(17,'Caro','38',8),(17,'Caro','42',15);
INSERT INTO products(category_id,brand_id,name,slug,description,price,sale_price,quantity,image,status) VALUES(1,6,'Vans Authentic','vans-authentic','Vans Authentic - thiết kế hiện đại, chất liệu bền đẹp, đế êm ái phù hợp mang hằng ngày. Bảo hành keo chỉ 6 tháng, đổi size trong 7 ngày.',1700000,1400000,0,'p18_0.svg',1);
INSERT INTO product_images(product_id,image,color) VALUES (18,'p18_0.svg','Đỏ'),(18,'p18_1.svg','Xanh lá');
INSERT INTO variants(product_id,color,size,stock) VALUES (18,'Đỏ','38',0),(18,'Đỏ','39',2),(18,'Đỏ','42',12),(18,'Đỏ','43',8),(18,'Xanh lá','43',5),(18,'Xanh lá','39',2),(18,'Xanh lá','41',12),(18,'Xanh lá','40',12);
INSERT INTO products(category_id,brand_id,name,slug,description,price,sale_price,quantity,image,status) VALUES(1,7,'Biti''s Hunter Street','bitis-hunter-street','Biti''s Hunter Street - thiết kế hiện đại, chất liệu bền đẹp, đế êm ái phù hợp mang hằng ngày. Bảo hành keo chỉ 6 tháng, đổi size trong 7 ngày.',850000,NULL,0,'p19_0.svg',1);
INSERT INTO product_images(product_id,image,color) VALUES (19,'p19_0.svg','Cam'),(19,'p19_1.svg','Trắng'),(19,'p19_2.svg','Đen');
INSERT INTO variants(product_id,color,size,stock) VALUES (19,'Cam','39',15),(19,'Cam','38',0),(19,'Cam','42',12),(19,'Cam','40',15),(19,'Trắng','39',0),(19,'Trắng','41',5),(19,'Trắng','43',2),(19,'Trắng','38',5),(19,'Đen','42',12),(19,'Đen','39',8),(19,'Đen','40',2),(19,'Đen','43',0);
INSERT INTO products(category_id,brand_id,name,slug,description,price,sale_price,quantity,image,status) VALUES(2,7,'Biti''s Hunter Core','bitis-hunter-core','Biti''s Hunter Core - thiết kế hiện đại, chất liệu bền đẹp, đế êm ái phù hợp mang hằng ngày. Bảo hành keo chỉ 6 tháng, đổi size trong 7 ngày.',890000,760000,0,'p20_0.svg',1);
INSERT INTO product_images(product_id,image,color) VALUES (20,'p20_0.svg','Xanh dương'),(20,'p20_1.svg','Xám');
INSERT INTO variants(product_id,color,size,stock) VALUES (20,'Xanh dương','43',12),(20,'Xanh dương','40',12),(20,'Xanh dương','41',8),(20,'Xanh dương','42',12),(20,'Xám','39',12),(20,'Xám','42',0),(20,'Xám','43',8),(20,'Xám','40',2);
INSERT INTO products(category_id,brand_id,name,slug,description,price,sale_price,quantity,image,status) VALUES(1,7,'Biti''s Hunter X Z','bitis-hunter-x-z','Biti''s Hunter X Z - thiết kế hiện đại, chất liệu bền đẹp, đế êm ái phù hợp mang hằng ngày. Bảo hành keo chỉ 6 tháng, đổi size trong 7 ngày.',1100000,NULL,0,'p21_0.svg',1);
INSERT INTO product_images(product_id,image,color) VALUES (21,'p21_0.svg','Vàng'),(21,'p21_1.svg','Đen');
INSERT INTO variants(product_id,color,size,stock) VALUES (21,'Vàng','42',2),(21,'Vàng','38',8),(21,'Vàng','39',12),(21,'Vàng','43',15),(21,'Đen','38',15),(21,'Đen','42',12),(21,'Đen','43',12),(21,'Đen','39',12);
INSERT INTO products(category_id,brand_id,name,slug,description,price,sale_price,quantity,image,status) VALUES(3,8,'Clarks Oxford Leather','clarks-oxford-leather','Clarks Oxford Leather - thiết kế hiện đại, chất liệu bền đẹp, đế êm ái phù hợp mang hằng ngày. Bảo hành keo chỉ 6 tháng, đổi size trong 7 ngày.',2800000,NULL,0,'p22_0.svg',1);
INSERT INTO product_images(product_id,image,color) VALUES (22,'p22_0.svg','Nâu'),(22,'p22_1.svg','Đen');
INSERT INTO variants(product_id,color,size,stock) VALUES (22,'Nâu','41',2),(22,'Nâu','38',5),(22,'Nâu','42',0),(22,'Nâu','43',0),(22,'Đen','42',8),(22,'Đen','41',5),(22,'Đen','38',12),(22,'Đen','43',12);
INSERT INTO products(category_id,brand_id,name,slug,description,price,sale_price,quantity,image,status) VALUES(3,8,'Clarks Penny Loafer','clarks-penny-loafer','Clarks Penny Loafer - thiết kế hiện đại, chất liệu bền đẹp, đế êm ái phù hợp mang hằng ngày. Bảo hành keo chỉ 6 tháng, đổi size trong 7 ngày.',2900000,2500000,0,'p23_0.svg',1);
INSERT INTO product_images(product_id,image,color) VALUES (23,'p23_0.svg','Nâu đậm'),(23,'p23_1.svg','Đen');
INSERT INTO variants(product_id,color,size,stock) VALUES (23,'Nâu đậm','42',5),(23,'Nâu đậm','43',8),(23,'Nâu đậm','39',12),(23,'Nâu đậm','40',12),(23,'Đen','41',12),(23,'Đen','42',5),(23,'Đen','39',12),(23,'Đen','40',2);
INSERT INTO products(category_id,brand_id,name,slug,description,price,sale_price,quantity,image,status) VALUES(3,8,'Clarks Derby Classic','clarks-derby-classic','Clarks Derby Classic - thiết kế hiện đại, chất liệu bền đẹp, đế êm ái phù hợp mang hằng ngày. Bảo hành keo chỉ 6 tháng, đổi size trong 7 ngày.',3000000,NULL,0,'p24_0.svg',1);
INSERT INTO product_images(product_id,image,color) VALUES (24,'p24_0.svg','Nâu sáng'),(24,'p24_1.svg','Đen');
INSERT INTO variants(product_id,color,size,stock) VALUES (24,'Nâu sáng','41',8),(24,'Nâu sáng','39',8),(24,'Nâu sáng','43',5),(24,'Nâu sáng','38',0),(24,'Đen','43',2),(24,'Đen','39',15),(24,'Đen','41',5),(24,'Đen','38',0);
UPDATE products p SET quantity=(SELECT COALESCE(SUM(stock),0) FROM variants v WHERE v.product_id=p.id);
INSERT INTO reviews(product_id,user_id,rating,comment) VALUES (1,2,5,'Chạy rất êm, form chuẩn, giao hàng nhanh.'),(4,2,5,'Đệm êm, mang cả ngày không mỏi.'),(5,2,4,'Đẹp, dễ phối đồ.'),(13,2,5,'Classic, đáng tiền.'),(19,2,4,'Giá rẻ mà bền, rất ưng.'),(22,2,5,'Da mềm, đi làm rất lịch sự.');
INSERT INTO coupons(code,discount_percent,min_order,expires) VALUES('SALE10',10,500000,'2030-12-31'),('FREESHIP5',5,0,'2030-12-31');
