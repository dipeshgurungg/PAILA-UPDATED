<?php
require_once __DIR__ . '/includes/core.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function rider_reply(array $body, int $code = 200): never {
    http_response_code($code);
    echo json_encode($body, JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function rider_extras(int $uid, array $in): void {
    $keep = function (string $key, array $new): void {
        $now = json_decode((string)db_val('SELECT setting_value FROM app_settings WHERE setting_key=?', [$key]), true) ?: [];
        db_exec('INSERT INTO app_settings (setting_key,setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)', [$key, json_encode($new + $now)]);
    };
    $keep("rider_profile_$uid", ['dob' => mb_substr((string)($in['dob'] ?? ''), 0, 10), 'addr' => mb_substr((string)($in['address'] ?? ''), 0, 150), 'model' => mb_substr((string)($in['model'] ?? ''), 0, 150)]);
    if (isset($in['avail'])) $keep("rider_prefs_$uid", ['online' => $in['avail'] !== 'offline']);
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
$id = (int)($in['id'] ?? 0); // set when editing an existing rider
$photo = $in['photo'] ?? '';

if ($bad = email_problem($email)) rider_reply(['ok' => false, 'error' => $bad], 422);
if (mb_strlen($name) < 2 || mb_strlen($name) > 100 || preg_match('/[<>]/', $name . $plate . $vehicle) || mb_strlen($email) > 150 || !$area || mb_strlen($phone) > 30 || mb_strlen($vehicle) > 50 || mb_strlen($plate) > 50) {
    rider_reply(['ok' => false, 'error' => 'Enter a valid name, email, phone and delivery location.'], 422);
}
if ($bad = name_problem($name)) rider_reply(['ok' => false, 'error' => $bad], 422);
if (!preg_match('/^9[78][0-9]{8}$/D', $phone)) rider_reply(['ok' => false, 'error' => 'Enter a valid mobile number, e.g. 98XXXXXXXX.'], 422);
$old = null;
if ($id) {
    $old = db_row("SELECT r.user_id, r.service_area_id, u.profile_image, u.status FROM riders r JOIN users u ON u.user_id=r.user_id AND u.role='rider' WHERE r.rider_id=?", [$id]);
    if (!$old) rider_reply(['ok' => false, 'error' => 'Rider not found.'], 404);
}
$self = (int)($old['user_id'] ?? 0);
if (db_val('SELECT 1 FROM users WHERE email=? AND user_id<>?', [$email, $self])) rider_reply(['ok' => false, 'error' => 'That email is already used by another account.'], 409);
if ($phone !== '' && db_val('SELECT 1 FROM users WHERE phone=? AND user_id<>?', [$phone, $self])) rider_reply(['ok' => false, 'error' => 'That phone number is already used by another account.'], 409);
if ((!$id || $password !== '') && (strlen($password) < 8 || preg_match_all('/[A-Z]|\d|[^A-Za-z0-9]/', $password) === 0 || (int)preg_match('/[A-Z]/', $password) + (int)preg_match('/\d/', $password) + (int)preg_match('/[^A-Za-z0-9]/', $password) < 2)) rider_reply(['ok' => false, 'error' => 'This password is too weak. Use 8+ characters with at least two of: an uppercase letter, a number, a special character.'], 422);
if (!db_row("SELECT service_area_id FROM service_areas WHERE service_area_id=? AND status='active'", [$area])) rider_reply(['ok' => false, 'error' => 'Choose an active delivery location.'], 422);

$photoPath = is_string($photo) && $photo !== '' ? ($old['profile_image'] ?? null) : null; // unchanged unless a new image is sent
if (is_string($photo) && $photo !== '' && $photo !== $photoPath) {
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
    if ($id) {
        $status = ($in['account'] ?? 'active') === 'active' ? 'active' : 'inactive';
        if (($status === 'inactive' || $area !== (int)$old['service_area_id']) && rider_active_orders($id)) { getDB()->rollback(); rider_reply(['ok' => false, 'error' => 'This rider has active orders. Reassign or finish them first.'], 409); }
        if ($status === 'active' && $old['status'] !== 'active' && !rider_docs_ok($self)) { getDB()->rollback(); rider_reply(['ok' => false, 'error' => 'All 4 documents (ID, license, registration, insurance) must be verified before this rider can be active.'], 422); }
        db_exec('UPDATE users SET full_name=?,email=?,phone=?,status=?,profile_image=? WHERE user_id=?', [$name, $email, $phone ?: null, $status, $photoPath, $self]);
        db_exec('UPDATE riders SET service_area_id=?,phone=?,vehicle_type=?,vehicle_number=? WHERE rider_id=?', [$area, $phone ?: null, $vehicle, $plate ?: null, $id]);
        if ($password !== '') db_exec('UPDATE users SET password_hash=?, remember_token=NULL, remember_token_expires=NULL WHERE user_id=?', [password_hash($password, PASSWORD_DEFAULT), $self]);
        rider_extras($self, $in);
        getDB()->commit();
        admin_log((int)$admin['user_id'], 'updated', 'rider', $id, $name);
        rider_reply(['ok' => true, 'id' => $id]);
    }
    db_exec("INSERT INTO users(full_name,email,phone,password_hash,role,status,profile_image) VALUES(?,?,?,?, 'rider','inactive',?)", [$name, $email, $phone ?: null, password_hash($password, PASSWORD_DEFAULT), $photoPath]);
    $userId = db_insert_id();
    db_exec('INSERT INTO riders(user_id,service_area_id,phone,vehicle_type,vehicle_number,rider_status) VALUES(?,?,?,?,?,\'available\')', [$userId, $area, $phone ?: null, $vehicle, $plate ?: null]);
    $riderId = db_insert_id();
    rider_extras($userId, $in);
    getDB()->commit();
    admin_log((int)$admin['user_id'], 'created', 'rider', $riderId, $name);
    rider_reply(['ok' => true, 'id' => $riderId]);
} catch (Throwable $e) {
    getDB()->rollback();
    error_log('PAILA rider create: ' . $e->getMessage());
    rider_reply(['ok' => false, 'error' => 'Could not save rider. Check that the email and phone are not already in use.'], 409);
}
