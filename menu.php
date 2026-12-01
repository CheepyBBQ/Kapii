<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require("config.php");

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    session_write_close();
    header('Location: login.php');
    exit;
}

$session_id = session_id();
$is_admin   = ($_SESSION['role'] ?? '') === 'admin';
$user_role  =$_SESSION['role'] ?? 'guest';
$username   =$_SESSION['username'] ?? 'User';

// Release session lock early once we have what we need
session_write_close();

// ── ADMIN: Delete product ────────────────────────────────────────────────────
if ($is_admin && isset($_POST['delete_product'])) {
    $del_code =$_POST['product_code'] ?? '';
    if ($del_code !== '') {
        $stmt =$mysqli->prepare("DELETE FROM products WHERE code = ?");
        $stmt->bind_param("s", $del_code);
        $stmt->execute();$stmt->close();
    }
    header('Location: menu.php?deleted=1');
    exit;
}

// ── ADMIN: Add product ───────────────────────────────────────────────────────
$add_error = '';
if ($is_admin && isset($_POST['add_product'])) {
    $new_code  = trim($_POST['new_code'] ?? '');
    $new_name  = trim($_POST['new_name'] ?? '');
    $new_price = floatval($_POST['new_price'] ?? 0);
    $new_cat   = intval($_POST['new_category_id'] ?? 0);
    $new_desc  = trim($_POST['new_description'] ?? '');

    if (!$new_code || !$new_name || $new_price <= 0 || !$new_cat) {$add_error = 'Please fill in all required fields.';
    } else {
        $chk =$mysqli->prepare("SELECT id FROM products WHERE code = ? LIMIT 1");
        $chk->bind_param("s", $new_code);
        $chk->execute();$chk->store_result();
        if ($chk->num_rows > 0) {$add_error = 'Product code already exists.';
        }
        $chk->close();

        $image_path = null;
        if (!$add_error && isset($_FILES['new_image']) && $_FILES['new_image']['error'] === UPLOAD_ERR_OK) {$allowed = ['image/jpeg','image/png','image/gif','image/webp'];
            $ftype   = mime_content_type($_FILES['new_image']['tmp_name']);
            if (!in_array($ftype, $allowed)) {$add_error = 'Image must be JPG, PNG, GIF, or WEBP.';
            } elseif ($_FILES['new_image']['size'] > 5 * 1024 * 1024) {$add_error = 'Image must be under 5 MB.';
            } else {
                $upload_dir = 'imgs/products/';
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0775, true);
                }
                $ext      = pathinfo($_FILES['new_image']['name'], PATHINFO_EXTENSION);
                $filename = preg_replace('/[^a-zA-Z0-9_-]/', '',$new_code) . '.' . strtolower($ext);$dest     = $upload_dir .$filename;
                if (move_uploaded_file($_FILES['new_image']['tmp_name'],$dest)) {
                    $image_path =$dest;
                } else {
                    $add_error = 'Failed to save image. Check folder permissions.';
                }
            }
        }

        if (!$add_error) {
            $ins =$mysqli->prepare("INSERT INTO products (code, name, price, category_id, description, image) VALUES (?, ?, ?, ?, ?, ?)");
            $ins->bind_param("ssdiss", $new_code,$new_name, $new_price,$new_cat, $new_desc,$image_path);
            if ($ins->execute()) {$ins->close();
                header('Location: menu.php?added_product=1');
                exit;
            } else {
                $add_error =$ins->error;
                $ins->close();
            }
        }
    }
}

// ── Add to cart ───────────────────────────────────────────────────────────────
if (isset($_POST['add_to_cart'])) {
    $product_code =$_POST['product_code'] ?? '';
    $size_name    =$_POST['size_name'] ?? '';
    $milk_name    =$_POST['milk_name'] ?? '';
    $sugar_name   =$_POST['sugar_name'] ?? '';
    $temperature  =$_POST['temperature'] ?? 'Hot';
    $notes        = $_POST['notes'] ?? '';
    $quantity     = max(1, intval($_POST['quantity'] ?? 1));

    $addons_arr = $_POST['addons'] ?? [];$addons_str = is_array($addons_arr) ? implode(', ', $addons_arr) : '';

    $stmt =$mysqli->prepare("SELECT code, name, price FROM products WHERE code = ? LIMIT 1");
    $stmt->bind_param("s", $product_code);
    $stmt->execute();$product = $stmt->get_result()->fetch_assoc();$stmt->close();

    if ($product) {
        $size_prices = ['Medium' => 20, 'Large' => 40, 'XL' => 60];$size_mod    = $size_prices[$size_name] ?? 0;

        $milk_prices = ['Oat Milk' => 25, 'Almond Milk' => 25, 'Coconut Milk' => 25, 'Soy Milk' => 20];$milk_mod    = $milk_prices[$milk_name] ?? 0;

        $addon_prices = [ 'Extra Shot' => 20, 'Vanilla Syrup' => 20, 'Caramel Syrup' => 20, 'Hazelnut Syrup' => 20, 'Brown Sugar Syrup' => 20, 'Whipped Cream' => 15, 'Caramel Drizzle' => 15, 'Chocolate Drizzle' => 15, 'Cinnamon Powder' => 10, 'Boba Pearls' => 30, 'Cheese Foam' => 35 ];$addon_price = 0;
        if (is_array($addons_arr)) {
            foreach ($addons_arr as $a) {$addon_price += $addon_prices[$a] ?? 0;
            }
        }

        $unit_price = $product['price'] +$size_mod + $milk_mod +$addon_price;

        $check =$mysqli->prepare("SELECT id, quantity FROM cart WHERE session_id = ? AND product_code = ? AND size_name = ? AND milk_name = ? AND sugar_name = ? AND temperature = ? AND addons = ? LIMIT 1");
        $check->bind_param("sssssss", $session_id, $product_code,$size_name, $milk_name,$sugar_name, $temperature,$addons_str);
        $check->execute();$existing = $check->get_result()->fetch_assoc();$check->close();

        if ($existing) {$new_qty = $existing['quantity'] +$quantity;
            $upd =$mysqli->prepare("UPDATE cart SET quantity = ? WHERE id = ?");
            $upd->bind_param("ii", $new_qty,$existing['id']);
            $upd->execute();$upd->close();
        } else {
            $ins =$mysqli->prepare("INSERT INTO cart (session_id, product_code, product_name, product_price, size_name, milk_name, sugar_name, temperature, addons, quantity, unit_price, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $ins->bind_param("sssdsssssdds", $session_id, $product['code'],$product['name'], $product['price'],$size_name, $milk_name,$sugar_name, $temperature,$addons_str, $quantity,$unit_price, $notes);
            $ins->execute();$ins->close();
        }
    }

    header('Location: menu.php?added=1');
    exit;
}

// ── Cart count ────────────────────────────────────────────────────────────────
$cart_stmt =$mysqli->prepare("SELECT COALESCE(SUM(quantity), 0) AS total FROM cart WHERE session_id = ?");
$cart_stmt->bind_param("s", $session_id);
$cart_stmt->execute();$cart_count = (int)($cart_stmt->get_result()->fetch_assoc()['total'] ?? 0);$cart_stmt->close();

// ── Categories (for add-product dropdown) ────────────────────────────────────
$cats_query =$mysqli->query("SELECT id, name FROM categories ORDER BY display_order");
$categories = [];
if ($cats_query) {
    while ($c =$cats_query->fetch_assoc()) {
        $categories[] =$c;
    }
}

// ── Load products grouped by category ────────────────────────────────────────
$prods_query =$mysqli->query("
    SELECT p.code, p.name, p.price, p.description, p.image, COALESCE(c.name, 'Uncategorized') AS cat_name
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.id
    WHERE p.is_available = 1
    ORDER BY p.category_id, p.name");