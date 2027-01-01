<?php
/** PAILA — submit a product review (one per customer per product). */
require_once __DIR__ . '/api-guard.php';
require_once __DIR__ . '/../config/reviews.php';

// JSON-only: a cross-site <form> cannot send this content type without a CORS preflight, so this also blocks CSRF.
if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') === false) {
    http_response_code(415); echo json_encode(['ok' => false, 'error' => 'Unsupported request.']); exit;
}
$b = json_body();
$productId = (int) ($b['product_id'] ?? 0);
$rating    = (int) ($b['rating'] ?? 0);
$title     = trim((string) ($b['title'] ?? ''));
$body      = trim((string) ($b['body'] ?? ''));

$fail = function (int $code, string $msg) { http_response_code($code); echo json_encode(['ok' => false, 'error' => $msg]); exit; };
if ($rating < 1 || $rating > 5)                          $fail(422, 'Please choose a rating from 1 to 5.');
if ($title === '' || mb_strlen($title) > 100)            $fail(422, 'Please add a title (up to 100 characters).');
if (mb_strlen($body) < 10 || mb_strlen($body) > 1000)    $fail(422, 'Your review should be between 10 and 1000 characters.');
if (!db_row('SELECT product_id FROM products WHERE product_id = ? AND is_active = 1', [$productId])) $fail(404, 'Product not found.');

if (!paila_has_purchased((int) $userId, $productId)) $fail(403, 'Only customers who bought this product can review it.');

$moderation = paila_review_settings();
if (!$moderation['enabled']) $fail(403, 'Reviews are currently disabled.');
$reviewText = mb_strtolower($title . "\n" . $body);
foreach ($moderation['blocked'] as $word) {
    if ($word !== '' && mb_strpos($reviewText, $word) !== false) $fail(422, 'Your review contains a blocked word. Please edit it and try again.');
}

try {
    paila_ensure_review_tables();
    if (db_row('SELECT review_id FROM reviews WHERE product_id = ? AND user_id = ?', [$productId, $userId])) {
        $fail(409, 'You have already reviewed this product.');
    }
    $status = $moderation['autoApprove'] ? 'published' : 'hidden';
    db_exec('INSERT INTO reviews (product_id, user_id, rating, title, body, status) VALUES (?, ?, ?, ?, ?, ?)', [$productId, $userId, $rating, $title, $body, $status]);
    echo json_encode(['ok' => true, 'review_id' => db_insert_id()]);
} catch (Throwable $e) {
    db_log('review-submit', $e);
    $fail(500, 'Could not save your review. Please try again.');
}
