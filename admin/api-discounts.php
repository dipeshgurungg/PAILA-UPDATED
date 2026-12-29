<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/core.php';
header('Content-Type: application/json; charset=utf-8');
$admin=admin_user();
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);echo json_encode(['ok'=>false,'error'=>'Method not allowed.']);exit;}
admin_require_csrf();
$input=json_decode((string)file_get_contents('php://input'),true);
if(!is_array($input)||!is_array($input['items']??null)){http_response_code(422);echo json_encode(['ok'=>false,'error'=>'Invalid discount data.']);exit;}
$groupIds=[];
foreach(db_all('SELECT category_id,category_name FROM categories') as $c)$groupIds[$c['category_name']]=(int)$c['category_id'];
$mapping=['Furniture Deals'=>'Furniture','Books Deals'=>'Books','Fashion Deals'=>'Footwear','Gadgets Deals'=>'Tech'];
$db=getDB();
try{
    $db->begin_transaction();
    $seen=[];
    foreach($input['items'] as $item){
        $pid=(int)($item['pid']??0);$d=$item['dsc']??null;
        $product=$pid?db_row('SELECT product_id,price FROM products WHERE product_id=?',[$pid]):null;
        if(!$product||!is_array($d))throw new RuntimeException('A selected product is no longer available.');
        $group=(string)($d['cat']??'');$type=($d['type']??'pct')==='fixed'?'fixed':'percentage';$value=(float)($d['value']??0);
        $minValue=$type==='percentage'?5:(float)$product['price']*.05;
        if(!isset($mapping[$group],$groupIds[$mapping[$group]])||$value<$minValue||$value>1000000||($type==='percentage'&&$value>90)||($type==='fixed'&&$value>(float)$product['price']*.9))throw new RuntimeException('Discount must be between 5% and 90% of the product price.');
        $start=trim((string)($d['start']??''));$end=trim((string)($d['end']??''));
        $start=$start!==''?date('Y-m-d H:i:s',strtotime($start)):null;$end=$end!==''?date('Y-m-d H:i:s',strtotime($end)):null;
        if($start&&$end&&$start>$end)throw new RuntimeException('A discount end date must follow its start date.');
        $enabled=empty($d['on'])?0:1;$visible=empty($d['vis'])?0:1;
        $percent=$type==='percentage'?$value:($value/(float)$product['price'])*100;
        if($enabled&&(!$start||$start<=date('Y-m-d H:i:s'))&&(!$end||$end>=date('Y-m-d H:i:s'))) $productPercent=min(100,$percent); else $productPercent=0;
        db_exec('INSERT INTO product_deals(product_id,category_id,discount_type,discount_value,starts_at,ends_at,show_on_homepage,is_enabled,created_by,updated_by) VALUES(?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE category_id=VALUES(category_id),discount_type=VALUES(discount_type),discount_value=VALUES(discount_value),starts_at=VALUES(starts_at),ends_at=VALUES(ends_at),show_on_homepage=VALUES(show_on_homepage),is_enabled=VALUES(is_enabled),updated_by=VALUES(updated_by)',[$pid,$groupIds[$mapping[$group]],$type,$value,$start,$end,$visible,$enabled,(int)$admin['user_id'],(int)$admin['user_id']]);
        db_exec('UPDATE products SET discount_percentage=? WHERE product_id=?',[$productPercent,$pid]);$seen[]=$pid;
    }
    // Removing a discount returns its product to the regular price.
    $existing=array_map('intval',array_column(db_all('SELECT product_id FROM product_deals'), 'product_id'));
    foreach(array_diff($existing,$seen) as $pid){db_exec('DELETE FROM product_deals WHERE product_id=?',[$pid]);db_exec('UPDATE products SET discount_percentage=0 WHERE product_id=?',[$pid]);}
    $db->commit();
    admin_log((int)$admin['user_id'],'updated','discount',null,'product discounts');
    echo json_encode(['ok'=>true]);
}catch(Throwable $e){$db->rollback();error_log('Discount save failed: '.$e->getMessage());http_response_code(422);echo json_encode(['ok'=>false,'error'=>'Discounts could not be saved. Refresh and try again.']);}
