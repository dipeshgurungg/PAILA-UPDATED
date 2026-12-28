<?php
/** PAILA — report a review (spam / inappropriate / misleading / other). One report per customer per review. */
require_once __DIR__ . '/api-guard.php';
require_once __DIR__ . '/../config/reviews.php';

if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') === false) {
    http_response_code(415); echo json_encode(['ok' => false, 'error' => 'Unsupported request.']); exit;
}
$b = json_body();
$reviewId = (int) ($b['review_id'] ?? 0);
$reason   = (string) ($b['reason'] ?? '');
$details  = trim((string) ($b['details'] ?? ''));
$fail = function (int $code, string $msg) { http_response_code($code); echo json_encode(['ok' => false, 'error' => $msg]); exit; };

if (!in_array($reason, ['spam', 'inappropriate', 'misleading', 'other'], true)) $fail(422, 'Please choose a reason.');
if (mb_strlen($details) > 300) $details = mb_substr($details, 0, 300);

try {
    paila_ensure_review_tables();
    $rev = db_row("SELECT review_id, user_id FROM reviews WHERE review_id = ? AND status = 'published'", [$reviewId]);
    if (!$rev) $fail(404, 'Review not found.');
    if ((int) $rev['user_id'] === $userId) $fail(403, 'You cannot report your own review.');
    if (db_row('SELECT report_id FROM review_reports WHERE review_id = ? AND user_id = ?', [$reviewId, $userId])) $fail(409, 'You have already reported this review.');
    db_exec('INSERT INTO review_reports (review_id, user_id, reason, details) VALUES (?, ?, ?, ?)', [$reviewId, $userId, $reason, $details !== '' ? $details : null]);
    echo json_encode(['ok' => true]);
} catch (Throwable $e) {
    db_log('review-report', $e);
    $fail(500, 'Could not send your report. Please try again.');
}
