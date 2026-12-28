<?php
/** Server-only eSewa ePay v2 configuration and verification helpers. */

function esewa_config(): array {
    $sandbox = getenv('ESEWA_MODE') !== 'production';
    return [
        'form_url' => getenv('ESEWA_FORM_URL') ?: ($sandbox
            ? 'https://rc-epay.esewa.com.np/api/epay/main/v2/form'
            : 'https://epay.esewa.com.np/api/epay/main/v2/form'),
        'status_url' => getenv('ESEWA_STATUS_URL') ?: ($sandbox
            ? 'https://rc.esewa.com.np/api/epay/transaction/status/'
            : 'https://esewa.com.np/api/epay/transaction/status/'),
        'product_code' => getenv('ESEWA_PRODUCT_CODE') ?: 'EPAYTEST',
        // The fallback is eSewa's public UAT credential. Set ESEWA_SECRET_KEY in production.
        'secret_key' => getenv('ESEWA_SECRET_KEY') ?: '8gBm/:&EnhH.1/q',
        // A public HTTPS URL is required for a production callback (for example https://shop.example.com/Paila).
        'base_url' => rtrim(getenv('ESEWA_BASE_URL') ?: '', '/'),
    ];
}

function esewa_signature(array $data, string $fields, string $secret): string {
    $parts = [];
    foreach (explode(',', $fields) as $field) {
        $field = trim($field);
        if ($field === '' || !array_key_exists($field, $data)) throw new InvalidArgumentException('Missing signed eSewa field.');
        $parts[] = $field . '=' . $data[$field];
    }
    return base64_encode(hash_hmac('sha256', implode(',', $parts), $secret, true));
}

function esewa_public_url(string $path): string {
    $cfg = esewa_config();
    if ($cfg['base_url'] !== '') return $cfg['base_url'] . $path;
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    return $https . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . '/Paila' . $path;
}

function esewa_status(array $payment, float $amount): array {
    $cfg = esewa_config();
    $query = http_build_query([
        'product_code' => $cfg['product_code'],
        'total_amount' => number_format($amount, 2, '.', ''),
        'transaction_uuid' => $payment['transaction_id'],
    ]);
    $ch = curl_init($cfg['status_url'] . '?' . $query);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 8]);
    $body = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); $error = curl_error($ch); curl_close($ch);
    if ($body === false || $code < 200 || $code >= 300) throw new RuntimeException('eSewa status verification is unavailable' . ($error ? ': ' . $error : '.'));
    $result = json_decode($body, true);
    if (!is_array($result)) throw new RuntimeException('Invalid eSewa status response.');
    return $result;
}

function esewa_decode_return(string $encoded): array {
    $json = base64_decode(str_replace(' ', '+', $encoded), true);
    $data = $json === false ? null : json_decode($json, true);
    if (!is_array($data) || empty($data['signed_field_names']) || empty($data['signature'])) throw new RuntimeException('Invalid eSewa response.');
    $required = ['transaction_code', 'status', 'total_amount', 'transaction_uuid', 'product_code', 'signed_field_names'];
    $signed = array_map('trim', explode(',', (string)$data['signed_field_names']));
    foreach ($required as $field) if (!in_array($field, $signed, true) || !array_key_exists($field, $data)) throw new RuntimeException('Incomplete signed eSewa response.');
    $expected = esewa_signature($data, (string)$data['signed_field_names'], esewa_config()['secret_key']);
    if (!hash_equals($expected, (string)$data['signature'])) throw new RuntimeException('eSewa response signature could not be verified.');
    return $data;
}

/** 'cod', the recorded status, or a fresh eSewa answer for a pending payment. Needs config/db.php; call inside a transaction. */
function esewa_gate(int $id): string {
    $p=db_row("SELECT * FROM payments WHERE order_id=? AND payment_method='esewa' FOR UPDATE",[$id]);
    if(!$p) return 'cod';
    if($p['payment_status']!=='pending') return $p['payment_status'];
    $s=esewa_status($p,(float)$p['amount'])['status']??'';
    if($s==='COMPLETE'){db_exec("UPDATE payments SET payment_status='paid',paid_at=NOW() WHERE payment_id=?",[$p['payment_id']]);return 'paid';}
    return in_array($s,['NOT_FOUND','CANCELED'],true)?'failed':'unknown';
}
