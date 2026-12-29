<?php
require_once __DIR__ . '/includes/core.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function rider_reply(array $body, int $code = 200): never {
    http_response_code($code);
    echo json_encode($body, JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

$admin = admin_user();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') rider_reply(['ok' => false, 'error' => 'Use POST.'], 405);
admin_require_csrf();
$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in)) rider_reply(['ok' => false, 'error' => 'Invalid rider details.'], 400);

$name = trim((string)($in['name'] ?? ''));
$email = strtolower(trim((string)($in['email'] ?? '')));
$phone = preg_replace('/[^0-9+]/', '', (string)($in['phone'] ?? ''));
$area = (int)($in['service_area_id'] ?? 0);
$vehicle = trim((string)($in['vehicle_type'] ?? 'Bike'));
$plate = trim((string)($in['vehicle_number'] ?? ''));
$password = (string)($in['password'] ?? '');
$photo = $in['photo'] ?? '';

if (mb_strlen($name) < 2 || mb_strlen($name) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL) || !$area || mb_strlen($phone) > 30 || mb_strlen($vehicle) > 50 || mb_strlen($plate) > 50) {
    rider_reply(['ok' => false, 'error' => 'Enter a valid name, email, phone and delivery location.'], 422);
}
if (strlen($password) < 8) rider_reply(['ok' => false, 'error' => 'Use a password with at least 8 characters.'], 422);
if (!db_row("SELECT service_area_id FROM service_areas WHERE service_area_id=? AND status='active'", [$area])) rider_reply(['ok' => false, 'error' => 'Choose an active delivery location.'], 422);

$photoPath = null;
if (is_string($photo) && $photo !== '') {
    if (strlen($photo) > 1500000 || !preg_match('#^data:image/(jpeg|png|webp);base64,#', $photo)) rider_reply(['ok' => false, 'error' => 'Upload a JPG, PNG or WEBP image under 1 MB.'], 422);
    $bytes = base64_decode(substr($photo, strpos($photo, ',') + 1), true);
    $info = $bytes === false ? false : @getimagesizefromstring($bytes);
    $extensions = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    $ext = $info ? ($extensions[$info[2]] ?? null) : null;
    if (!$ext) rider_reply(['ok' => false, 'error' => 'That file is not a valid image.'], 422);
    $dir = dirname(__DIR__) . '/uploads/riders';
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) rider_reply(['ok' => false, 'error' => 'Could not create the rider photo folder.'], 500);
    $file = bin2hex(random_bytes(16)) . '.' . $ext;
    if (file_put_contents($dir . '/' . $file, $bytes, LOCK_EX) === false) rider_reply(['ok' => false, 'error' => 'Could not save the rider photo.'], 500);
    $photoPath = '../uploads/riders/' . $file;
}

try {
    getDB()->begin_transaction();
    db_exec("INSERT INTO users(full_name,email,phone,password_hash,role,status,profile_image) VALUES(?,?,?,?, 'rider','active',?)", [$name, $email, $phone ?: null, password_hash($password, PASSWORD_DEFAULT), $photoPath]);
    $userId = db_insert_id();
    db_exec('INSERT INTO riders(user_id,service_area_id,phone,vehicle_type,vehicle_number,rider_status) VALUES(?,?,?,?,?,\'available\')', [$userId, $area, $phone ?: null, $vehicle, $plate ?: null]);
    $riderId = db_insert_id();
    getDB()->commit();
    admin_log((int)$admin['user_id'], 'created', 'rider', $riderId, $name);
    rider_reply(['ok' => true, 'id' => $riderId]);
} catch (Throwable $e) {
    getDB()->rollback();
    error_log('PAILA rider create: ' . $e->getMessage());
    rider_reply(['ok' => false, 'error' => 'Could not save rider. Check that the email and phone are not already in use.'], 409);
}
