WEB_GIAY - WEBSITE BAN GIAY (PHP + MySQL + Bootstrap 5)

CAI DAT (XAMPP / Laragon)
1. Chep thu muc Web_Giay vao htdocs  (doi ten thu muc thi sua BASE trong config.php).
2. Mo phpMyAdmin > Import file database.sql  (tu tao database web_giay + 24 san pham, 8 hang).
3. Neu MySQL co mat khau thi sua trong config.php.  Thu muc uploads/ can quyen ghi.
4. Khach hang : http://localhost/Web_Giay/
   Quan tri   : http://localhost/Web_Giay/admin/login.php
   Admin: admin@shop.com / password      Khach demo: khach@shop.com / password
   (doi mat khau sau khi dang nhap)

CAC BANG DATABASE (khop yeu cau, co them cot phu)
users        id, name, email, phone, password, role, status, created_at (+ address, reset_token, reset_expire)
categories   id, name, description, status
products     id, category_id, name, slug, description, price, sale_price, quantity, image, status (+ brand_id, created_at)
carts        id, user_id, created_at
cart_items   id, cart_id, product_id, quantity (+ variant_id)
orders       id, user_id, receiver_name, phone, address, total, status, created_at (+ payment_method, payment_status, discount, coupon_code)
order_items  id, order_id, product_id, quantity, price, subtotal (+ variant_id, product_name, color, size)
Bang them: brands, product_images, variants (mau/size/ton kho), coupons, reviews.

LUU Y
- price = gia goc, sale_price = gia khuyen mai (de trong neu khong giam). Gia ban = sale_price neu co.
- products.quantity = tong ton kho, tu cong tu bang variants (cac mau/size).
- Gio hang luu trong database, can dang nhap de them vao gio.
- Thanh toan online la gia lap; quen mat khau hien link tren man hinh (chua gui email).
