<?php
// Imports suppliers and manual expenses from paila-browser-data.json (admin/export-browser-data.php).
// List:   php database/import_browser_data.php file.json
// Import: php database/import_browser_data.php file.json SUP-004 EXP-012 ...
// The export mixes demo records with real ones, so only the ids you name are imported.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../config/db.php';

$data = isset($argv[1]) && is_file($argv[1]) ? json_decode(file_get_contents($argv[1]), true) : null;
if (!is_array($data)) exit("Give the path of the exported JSON file.\n");
$snap = json_decode($data['paila.shared.v3'] ?? '', true) ?: [];
$exp = json_decode($data['paila.expenses.v1'] ?? '', true) ?: [];
$rows = [];
foreach ($snap['SUP'] ?? [] as $s) $rows[$s['id']] = ['sup', $s];
foreach (array_merge($snap['EXP'] ?? [], $exp['e'] ?? []) as $e) $rows[$e['id']] = ['exp', $e];
$want = array_slice($argv, 2);
$cut = fn($v, int $n) => mb_substr(trim((string) $v), 0, $n);

if (!$want) {
    foreach ($rows as $id => [$t, $r]) echo "$id  ", $t === 'sup' ? "{$r['name']}  {$r['phone']}" : "{$r['date']}  Rs. {$r['amt']}  {$r['desc']}", "\n";
    exit(count($rows) . " records found. Nothing was imported. Check config/db.php points to the right database, then name the ids.\n");
}
foreach ($want as $id) {
    if (!isset($rows[$id])) { echo "$id: not in the file\n"; continue; }
    [$t, $r] = $rows[$id];
    if ($t === 'sup') {
        if (db_val('SELECT 1 FROM suppliers WHERE name=?', [$cut($r['name'], 80)])) { echo "$id: already there\n"; continue; }
        $extra = array_diff_key($r, array_flip(['id', 'name', 'contact', 'phone', 'email', 'status', 'act', 'address']));
        db_exec('INSERT INTO suppliers (name,contact_name,phone,email,is_active,profile) VALUES (?,?,?,?,?,?)',
            [$cut($r['name'], 80), $cut($r['contact'] ?? '', 100), $cut($r['phone'] ?? '', 20), $cut($r['email'] ?? '', 150), ($r['status'] ?? '') === 'Inactive' ? 0 : 1, json_encode($extra)]);
    } else {
        $v = [$cut($r['cat'] ?? '', 80), $cut($r['desc'] ?? '', 120), (float) ($r['amt'] ?? 0), $cut($r['date'] ?? '', 10)];
        if ($v[0] === '' || $v[2] <= 0 || !preg_match('/^\d{4}-\d\d-\d\d$/', $v[3])) { echo "$id: skipped, invalid\n"; continue; }
        if (db_val('SELECT 1 FROM expenses WHERE category=? AND description=? AND amount=? AND expense_date=?', $v)) { echo "$id: already there\n"; continue; }
        db_exec('INSERT INTO expenses (category,description,amount,expense_date,method,city,reference,notes) VALUES (?,?,?,?,?,?,?,?)',
            [...$v, $cut($r['m'] ?? '', 40), $cut($r['city'] ?? '', 100), $cut($r['ref'] ?? '', 100), $cut($r['notes'] ?? '', 500)]);
    }
    echo "$id: imported\n";
}
