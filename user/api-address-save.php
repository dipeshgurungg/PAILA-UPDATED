<?php
require_once __DIR__ . '/api-guard.php';
require_once __DIR__ . '/../config/order.php';
$b = json_body();
// A list or object where text belongs would crash trim().
foreach (['label','recipient_name','recipient_phone','street_address','city','zip'] as $k) if (isset($b[$k]) && !is_scalar($b[$k])) $b[$k] = '';

$addressId = isset($b['address_id']) && $b['address_id'] !== '' ? (int) $b['address_id'] : null;
$label     = trim($b['label']          ?? 'Home');
$recipient = trim($b['recipient_name'] ?? '');
$phone     = trim($b['recipient_phone']?? '');
$street    = trim($b['street_address'] ?? '');
$city      = trim($b['city']           ?? '');
$zip       = trim($b['zip']            ?? '');
$lat       = isset($b['latitude'])  && is_numeric($b['latitude'])  ? round((float) $b['latitude'], 7)  : null;
$lng       = isset($b['longitude']) && is_numeric($b['longitude']) ? round((float) $b['longitude'], 7) : null;

if ($street === '' || $city === '' || $recipient === '') {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Name, address and city are required.']);
    exit;
}

require_once __DIR__ . '/../config/account_rules.php';
$bad = name_problem($recipient);
if (!$bad && (mb_strlen($street) > 255 || mb_strlen($city) > 100 || mb_strlen($label) > 50 || mb_strlen($zip) > 20 || preg_match('/[<>]/', $street . $city . $label . $zip))) $bad = 'Enter a shorter, plain address.';
if ($bad) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => $bad]);
    exit;
}

if (!preg_match('/^9[78][0-9]{8}$/D', $phone)) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Enter a valid phone number: 10 digits, starting with 98 or 97.']);
    exit;
}

if ($addressId) {
    // Verify ownership before editing
    if (!db_row('SELECT address_id FROM addresses WHERE address_id = ? AND user_id = ?', [$addressId, $userId])) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'Address not found.']);
        exit;
    }
    db_exec(
        'UPDATE addresses SET label=?, recipient_name=?, recipient_phone=?,
                street_address=?, city=?, zip=?,
                latitude=COALESCE(?, latitude), longitude=COALESCE(?, longitude)
         WHERE address_id=? AND user_id=?',
        [$label, $recipient, $phone, $street, $city, $zip, $lat, $lng, $addressId, $userId]
    );
} else {
    db_exec(
        'INSERT INTO addresses (user_id, label, recipient_name, recipient_phone, street_address, city, zip, latitude, longitude, is_default)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?,
                 (SELECT IF(COUNT(*)=0,1,0) FROM (SELECT address_id FROM addresses WHERE user_id=?) t))',
        [$userId, $label, $recipient, $phone, $street, $city, $zip, $lat, $lng, $userId]
    );
    $addressId = db_insert_id();
}

paila_save_address_extras($addressId, $userId, $b);
echo json_encode(['ok' => true, 'address_id' => $addressId]);
