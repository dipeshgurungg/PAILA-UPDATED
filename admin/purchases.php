<?php
require_once __DIR__ . '/includes/layout.php';
$u = admin_user();
$dateValid = static function ($value): bool {
    $date = DateTime::createFromFormat('!Y-m-d', (string)$value);
    return $date && $date->format('Y-m-d') === $value;
};
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    admin_require_csrf();
    $action = $_POST['action'] ?? '';
    $inTransaction = false;
    try {
        if ($action === 'create') {
            $supplierId = request_int('supplier_id');
            $areaId = request_int('service_area_id');
            $purchaseDate = $_POST['purchase_date'] ?? '';
            $expectedDate = trim((string)($_POST['expected_date'] ?? ''));
            $shipping = filter_var($_POST['shipping_cost'] ?? 0, FILTER_VALIDATE_FLOAT);
            $discount = filter_var($_POST['discount_amount'] ?? 0, FILTER_VALIDATE_FLOAT);
            $variantIds = is_array($_POST['variant_id'] ?? null) ? $_POST['variant_id'] : [];
            $quantities = is_array($_POST['quantity'] ?? null) ? $_POST['quantity'] : [];
            $costs = is_array($_POST['unit_cost'] ?? null) ? $_POST['unit_cost'] : [];
            $items = [];
            foreach ($variantIds as $i => $value) {
                $variantId = filter_var($value, FILTER_VALIDATE_INT);
                $quantity = filter_var($quantities[$i] ?? null, FILTER_VALIDATE_INT);
                $cost = filter_var($costs[$i] ?? null, FILTER_VALIDATE_FLOAT);
                if (!$value && empty($quantities[$i]) && empty($costs[$i])) continue;
                if (!$variantId || !$quantity || $quantity < 1 || $cost === false || $cost < 0
                    || !db_val('SELECT COUNT(*) FROM product_variants WHERE variant_id=? AND is_active=1', [$variantId])) {
                    throw new RuntimeException('Each purchase line needs an active variant, positive quantity and non-negative cost.');
                }
                $items[] = [(int)$variantId,(int)$quantity,(float)$cost];
            }
            if (!$supplierId || !$areaId || !$dateValid($purchaseDate) || ($expectedDate !== '' && !$dateValid($expectedDate))
                || $shipping === false || $shipping < 0 || $discount === false || $discount < 0 || !$items || count($items) > 20) {
                throw new RuntimeException('Complete the purchase details and add 1–20 valid product lines.');
            }
            $supplier = db_row("SELECT payment_terms FROM suppliers WHERE supplier_id=? AND is_active=1", [$supplierId]);
            if (!$supplier || !db_val("SELECT COUNT(*) FROM service_areas WHERE service_area_id=? AND status='active'", [$areaId])) {
                throw new RuntimeException('Choose an active supplier and service area.');
            }
            $subtotal = array_sum(array_map(static fn($item) => $item[1] * $item[2], $items));
            if ($discount > $subtotal + $shipping) throw new RuntimeException('The discount cannot exceed the purchase total.');
            getDB()->begin_transaction();
            $inTransaction = true;
            db_exec('INSERT INTO supplier_purchases(supplier_id,service_area_id,purchase_date,expected_date,supplier_reference,terms_snapshot,status,shipping_cost,discount_amount,notes,created_by) VALUES(?,?,?,?,?,? ,\'ordered\',?,?,?,?)', [
                $supplierId,$areaId,$purchaseDate,$expectedDate ?: null,trim((string)($_POST['supplier_reference'] ?? '')) ?: null,
                $supplier['payment_terms'],(float)$shipping,(float)$discount,trim((string)($_POST['notes'] ?? '')) ?: null,(int)$u['user_id']
            ]);
            $purchaseId = db_insert_id();
            foreach ($items as [$variantId,$quantity,$cost]) db_exec('INSERT INTO supplier_purchase_items(purchase_id,variant_id,quantity_ordered,unit_cost) VALUES(?,?,?,?)', [$purchaseId,$variantId,$quantity,$cost]);
            admin_log((int)$u['user_id'], 'created', 'supplier purchase', $purchaseId);
            getDB()->commit();
            $inTransaction = false;
            admin_flash('success', 'Purchase order created.');
        } elseif ($action === 'receive') {
            $purchaseId = request_int('purchase_id');
            $itemId = request_int('purchase_item_id');
            $quantity = filter_var($_POST['quantity_received'] ?? null, FILTER_VALIDATE_INT);
            if (!$purchaseId || !$itemId || !$quantity || $quantity < 1) throw new RuntimeException('Enter a positive received quantity.');
            getDB()->begin_transaction();
            $inTransaction = true;
            $purchase = db_row('SELECT service_area_id,status FROM supplier_purchases WHERE purchase_id=? FOR UPDATE', [$purchaseId]);
            $item = db_row('SELECT variant_id,quantity_ordered,quantity_received FROM supplier_purchase_items WHERE purchase_item_id=? AND purchase_id=? FOR UPDATE', [$itemId,$purchaseId]);
            if (!$purchase || !$item || in_array($purchase['status'], ['draft','cancelled','received'], true)
                || $quantity > (int)$item['quantity_ordered'] - (int)$item['quantity_received']) throw new RuntimeException('Received quantity exceeds the remaining order quantity.');
            $old = db_val('SELECT stock_quantity FROM variant_location_stock WHERE variant_id=? AND service_area_id=? FOR UPDATE', [$item['variant_id'],$purchase['service_area_id']]);
            if ($old === null) {
                $old = 0;
                db_exec('INSERT INTO variant_location_stock(variant_id,service_area_id,stock_quantity) VALUES(?,?,0)', [$item['variant_id'],$purchase['service_area_id']]);
            }
            $new = (int)$old + $quantity;
            db_exec('UPDATE variant_location_stock SET stock_quantity=? WHERE variant_id=? AND service_area_id=?', [$new,$item['variant_id'],$purchase['service_area_id']]);
            db_exec('UPDATE supplier_purchase_items SET quantity_received=quantity_received+? WHERE purchase_item_id=?', [$quantity,$itemId]);
            db_exec('INSERT INTO supplier_purchase_receipts(purchase_id,received_by,notes) VALUES(?,?,?)', [$purchaseId,(int)$u['user_id'],trim((string)($_POST['receipt_notes'] ?? '')) ?: null]);
            $receiptId = db_insert_id();
            db_exec('INSERT INTO supplier_purchase_receipt_items(receipt_id,purchase_item_id,quantity_received) VALUES(?,?,?)', [$receiptId,$itemId,$quantity]);
            $remaining = (int)db_val('SELECT COALESCE(SUM(quantity_ordered-quantity_received),0) FROM supplier_purchase_items WHERE purchase_id=?', [$purchaseId]);
            db_exec('UPDATE supplier_purchases SET status=? WHERE purchase_id=?', [$remaining === 0 ? 'received' : 'partially_received',$purchaseId]);
            db_exec("INSERT INTO stock_movements(variant_id,service_area_id,quantity_change,previous_quantity,new_quantity,reason,admin_user_id) VALUES(?,?,?,?,?,'purchase_received',?)", [$item['variant_id'],$purchase['service_area_id'],$quantity,(int)$old,$new,(int)$u['user_id']]);
            admin_log((int)$u['user_id'], 'received stock', 'supplier purchase', $purchaseId, "$quantity units");
            getDB()->commit();
            $inTransaction = false;
            admin_flash('success', 'Receipt recorded and inventory updated.');
        } elseif ($action === 'payment') {
            $purchaseId = request_int('purchase_id');
            $amount = filter_var($_POST['amount'] ?? null, FILTER_VALIDATE_FLOAT);
            $paymentDate = $_POST['payment_date'] ?? '';
            $method = trim((string)($_POST['payment_method'] ?? ''));
            if (!$purchaseId || $amount === false || $amount <= 0 || !$dateValid($paymentDate) || !in_array($method, ['Bank Transfer','Cash','Cheque','Digital Wallet'], true)) {
                throw new RuntimeException('Enter a valid payment amount, date and method.');
            }
            getDB()->begin_transaction();
            $inTransaction = true;
            $purchase = db_row("SELECT status,shipping_cost,discount_amount FROM supplier_purchases WHERE purchase_id=? FOR UPDATE", [$purchaseId]);
            if (!$purchase || $purchase['status'] === 'cancelled') throw new RuntimeException('This purchase cannot accept payments.');
            $total = (float)db_val('SELECT COALESCE(SUM(quantity_ordered*unit_cost),0) FROM supplier_purchase_items WHERE purchase_id=?', [$purchaseId]) + (float)$purchase['shipping_cost'] - (float)$purchase['discount_amount'];
            $paid = (float)db_val('SELECT COALESCE(SUM(amount),0) FROM supplier_purchase_payments WHERE purchase_id=?', [$purchaseId]);
            if ((float)$amount > round($total - $paid, 2)) throw new RuntimeException('Payment exceeds the outstanding purchase balance.');
            db_exec('INSERT INTO supplier_purchase_payments(purchase_id,payment_date,amount,payment_method,reference,notes,recorded_by) VALUES(?,?,?,?,?,?,?)', [
                $purchaseId,$paymentDate,(float)$amount,$method,trim((string)($_POST['reference'] ?? '')) ?: null,
                trim((string)($_POST['payment_notes'] ?? '')) ?: null,(int)$u['user_id']
            ]);
            admin_log((int)$u['user_id'], 'recorded payment', 'supplier purchase', $purchaseId, 'NPR '.number_format((float)$amount, 2));
            getDB()->commit();
            $inTransaction = false;
            admin_flash('success', 'Supplier payment recorded.');
        } elseif ($action === 'cancel') {
            $purchaseId = request_int('purchase_id');
            getDB()->begin_transaction();
            $inTransaction = true;
            $purchase = db_row('SELECT status FROM supplier_purchases WHERE purchase_id=? FOR UPDATE', [$purchaseId]);
            $received = (int)db_val('SELECT COALESCE(SUM(quantity_received),0) FROM supplier_purchase_items WHERE purchase_id=?', [$purchaseId]);
            $paid = (float)db_val('SELECT COALESCE(SUM(amount),0) FROM supplier_purchase_payments WHERE purchase_id=?', [$purchaseId]);
            if (!$purchase || in_array($purchase['status'], ['cancelled','received'], true) || $received || $paid) throw new RuntimeException('Only an unreceived, unpaid purchase can be cancelled.');
            db_exec("UPDATE supplier_purchases SET status='cancelled' WHERE purchase_id=?", [$purchaseId]);
            admin_log((int)$u['user_id'], 'cancelled', 'supplier purchase', $purchaseId);
            getDB()->commit();
            $inTransaction = false;
            admin_flash('success', 'Purchase cancelled.');
        } else {
            throw new RuntimeException('Unknown purchase action.');
        }
    } catch (Throwable $e) {
        if ($inTransaction) { try { getDB()->rollback(); } catch (Throwable $ignored) {} }
        admin_flash('error', $e instanceof RuntimeException ? $e->getMessage() : 'Could not save supplier purchase.');
    }
    admin_redirect('purchases.php');
}
$suppliers = db_all("SELECT supplier_id,supplier_name FROM suppliers WHERE is_active=1 ORDER BY supplier_name");
$areas = db_all("SELECT service_area_id,city_name FROM service_areas WHERE status='active' ORDER BY city_name");
$variants = db_all("SELECT v.variant_id,p.product_name,v.color_name,v.sku FROM product_variants v JOIN products p ON p.product_id=v.product_id WHERE p.is_active=1 AND v.is_active=1 ORDER BY p.product_name,v.color_name");
$purchases = db_all('SELECT p.*,s.supplier_name,a.city_name,u.full_name,
 (SELECT COALESCE(SUM(i.quantity_ordered*i.unit_cost),0) FROM supplier_purchase_items i WHERE i.purchase_id=p.purchase_id)+p.shipping_cost-p.discount_amount total,
 (SELECT COALESCE(SUM(i.quantity_ordered),0) FROM supplier_purchase_items i WHERE i.purchase_id=p.purchase_id) ordered_qty,
 (SELECT COALESCE(SUM(i.quantity_received),0) FROM supplier_purchase_items i WHERE i.purchase_id=p.purchase_id) received_qty,
 (SELECT COALESCE(SUM(pay.amount),0) FROM supplier_purchase_payments pay WHERE pay.purchase_id=p.purchase_id) paid
 FROM supplier_purchases p JOIN suppliers s ON s.supplier_id=p.supplier_id JOIN service_areas a ON a.service_area_id=p.service_area_id LEFT JOIN users u ON u.user_id=p.created_by ORDER BY p.purchase_id DESC LIMIT 100');
admin_header(admin_page_title('Supplier purchases'), 'purchases');
?>
<div class="content"><div class="grid split"><section class="card"><h2 style="margin-top:0">Create purchase order</h2>
<?php if(!$suppliers||!$areas||!$variants):?><p class="muted">Add an active supplier, service area and product variant before placing a purchase.</p><?php else:?>
<form method="post" class="form-grid" id="purchaseForm"><input type="hidden" name="csrf_token" value="<?=admin_csrf_token()?>"><input type="hidden" name="action" value="create">
<label>Supplier<select required name="supplier_id"><option value="">Select supplier</option><?php foreach($suppliers as $s):?><option value="<?=(int)$s['supplier_id']?>"><?=h($s['supplier_name'])?></option><?php endforeach?></select></label>
<label>Receive at<select required name="service_area_id"><option value="">Select location</option><?php foreach($areas as $a):?><option value="<?=(int)$a['service_area_id']?>"><?=h($a['city_name'])?></option><?php endforeach?></select></label>
<label>Order date<input required type="date" name="purchase_date" value="<?=date('Y-m-d')?>"></label><label>Expected date<input type="date" name="expected_date"></label>
<label>Supplier reference<input maxlength="100" name="supplier_reference"></label><label>Shipping (NPR)<input type="number" min="0" step="0.01" name="shipping_cost" value="0"></label>
<label>Discount (NPR)<input type="number" min="0" step="0.01" name="discount_amount" value="0"></label><label class="full">Notes<textarea maxlength="1000" name="notes"></textarea></label>
<div class="full"><strong>Purchase lines</strong><div class="table-wrap"><table id="purchaseLines"><thead><tr><th>Variant</th><th>Quantity</th><th>Unit cost</th><th></th></tr></thead><tbody><tr class="purchase-line"><td><select required name="variant_id[]"><option value="">Select product</option><?php foreach($variants as $v):?><option value="<?=(int)$v['variant_id']?>"><?=h($v['product_name'].($v['color_name']?' · '.$v['color_name']:'').($v['sku']?' ['.$v['sku'].']':''))?></option><?php endforeach?></select></td><td><input required type="number" min="1" name="quantity[]"></td><td><input required type="number" min="0" step="0.01" name="unit_cost[]"></td><td></td></tr></tbody></table></div><button type="button" class="link-button" id="addLine">Add another line</button></div>
<div class="full"><button class="button">Create purchase</button></div></form><?php endif?></section>
<section class="card"><div class="section-head"><h2>Purchase orders</h2><a class="button" href="suppliers.php">Suppliers</a></div><div class="table-wrap"><table><thead><tr><th>Purchase / supplier</th><th>Order / due</th><th>Received</th><th>Total / outstanding</th><th>Status</th></tr></thead><tbody>
<?php foreach($purchases as $p):?><tr><td><strong>PO-<?=str_pad((string)$p['purchase_id'],5,'0',STR_PAD_LEFT)?></strong><br><?=h($p['supplier_name'])?><br><small class="muted"><?=h($p['city_name'])?></small></td>
<td><?=h($p['purchase_date'])?><br><small class="muted">Expected <?=h($p['expected_date']?:'—')?></small></td><td><?=(int)$p['received_qty']?> / <?=(int)$p['ordered_qty']?></td><td>NPR <?=number_format((float)$p['total'],2)?><br><small class="muted">Due NPR <?=number_format(max(0,(float)$p['total']-(float)$p['paid']),2)?></small></td><td><?=h(str_replace('_',' ',$p['status']))?></td></tr>
<tr><td colspan="5"><details><summary class="link-button">Items, receipts and payments</summary>
<div class="table-wrap"><table><thead><tr><th>Product</th><th>Ordered / received</th><th>Unit cost</th><th>Receive</th></tr></thead><tbody>
<?php foreach(db_all('SELECT i.*,p.product_name,v.color_name,v.sku FROM supplier_purchase_items i JOIN product_variants v ON v.variant_id=i.variant_id JOIN products p ON p.product_id=v.product_id WHERE i.purchase_id=? ORDER BY i.purchase_item_id', [$p['purchase_id']]) as $item):?><tr><td><?=h($item['product_name'].' '.($item['color_name']??'').' '.($item['sku']??''))?></td><td><?=(int)$item['quantity_ordered']?> / <?=(int)$item['quantity_received']?></td><td>NPR <?=number_format((float)$item['unit_cost'],2)?></td><td><?php if(!in_array($p['status'],['draft','cancelled','received'],true)&&(int)$item['quantity_received']<(int)$item['quantity_ordered']):?><form method="post" class="actions"><input type="hidden" name="csrf_token" value="<?=admin_csrf_token()?>"><input type="hidden" name="action" value="receive"><input type="hidden" name="purchase_id" value="<?=(int)$p['purchase_id']?>"><input type="hidden" name="purchase_item_id" value="<?=(int)$item['purchase_item_id']?>"><input type="number" min="1" max="<?=(int)$item['quantity_ordered']-(int)$item['quantity_received']?>" name="quantity_received" placeholder="Qty" required><button class="link-button">Receive</button></form><?php else: ?>—<?php endif?></td></tr><?php endforeach?>
</tbody></table></div><p><?=h($p['notes']??'')?></p>
<?php if($p['status']!=='cancelled'&&(float)$p['total']>(float)$p['paid']):?><form method="post" class="form-grid"><input type="hidden" name="csrf_token" value="<?=admin_csrf_token()?>"><input type="hidden" name="action" value="payment"><input type="hidden" name="purchase_id" value="<?=(int)$p['purchase_id']?>"><label>Payment amount<input required type="number" min="0.01" max="<?=number_format((float)$p['total']-(float)$p['paid'],2,'.','')?>" step="0.01" name="amount"></label><label>Date<input required type="date" name="payment_date" value="<?=date('Y-m-d')?>"></label><label>Method<select name="payment_method"><?php foreach(['Bank Transfer','Cash','Cheque','Digital Wallet'] as $method):?><option><?=h($method)?></option><?php endforeach?></select></label><label>Reference<input maxlength="100" name="reference"></label><div class="full"><button class="link-button">Record payment</button></div></form><?php endif?>
<?php if(!in_array($p['status'],['cancelled','received'],true)&&(int)$p['received_qty']===0&&(float)$p['paid']===0.0):?><form method="post"><input type="hidden" name="csrf_token" value="<?=admin_csrf_token()?>"><input type="hidden" name="action" value="cancel"><input type="hidden" name="purchase_id" value="<?=(int)$p['purchase_id']?>"><button class="link-button danger">Cancel purchase</button></form><?php endif?>
</details></td></tr><?php endforeach?>
<?php if(!$purchases):?><tr><td colspan="5" class="empty">No supplier purchases recorded.</td></tr><?php endif?></tbody></table></div></section></div></div>
<script>
document.getElementById('addLine')?.addEventListener('click',function(){var body=document.querySelector('#purchaseLines tbody');if(body.rows.length>=20)return;var row=body.rows[0].cloneNode(true);row.querySelectorAll('input').forEach(function(e){e.value=''});row.querySelector('select').selectedIndex=0;var del=document.createElement('button');del.type='button';del.className='link-button danger';del.textContent='Remove';del.onclick=function(){row.remove()};row.lastElementChild.appendChild(del);body.appendChild(row)});
</script>
<?php admin_footer();
