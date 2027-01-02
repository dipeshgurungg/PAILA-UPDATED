<?php
require_once __DIR__ . '/includes/layout.php';require_once __DIR__ . '/../config/order.php';admin_user();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['set_status'])) { // only customer accounts, only active/inactive
    admin_require_csrf();
    $id=(int)($_POST['id']??0);$st=$_POST['set_status']==='inactive'?'inactive':'active';
    if(!db_row("SELECT user_id FROM users WHERE user_id=? AND role='customer'",[$id])){http_response_code(404);exit;}
    db_exec("UPDATE users SET status=? WHERE user_id=? AND role='customer'",[$st,$id]);
    admin_log((int)admin_user()['user_id'],'updated','customer',$id,$st);http_response_code(204);exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['meta'])) { // notes and "delete" (hidden and blocked; orders are kept)
    admin_require_csrf();
    $id=(int)($_POST['id']??0);
    if(!db_row("SELECT user_id FROM users WHERE user_id=? AND role='customer'",[$id])){http_response_code(404);exit;}
    $del=!empty($_POST['del']);
    setting_save("customer_meta_$id",['notes'=>mb_substr(trim((string)$_POST['meta']),0,2000),'del'=>$del]);
    if($del){db_exec("UPDATE users SET status='inactive' WHERE user_id=?",[$id]);admin_log((int)admin_user()['user_id'],'deleted','customer',$id);}
    http_response_code(204);exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'GET' && !isset($_GET['legacy'])) { // same UI, database rows instead of sample data
    require_once __DIR__.'/includes/orders-data.php';
    $clean=fn($v)=>str_replace(['<','>','"'],'',(string)$v);
    $orders=[];$cm=['p'=>[],'x'=>[]];
    foreach(db_all("SELECT user_id,full_name,email,phone,status,UNIX_TIMESTAMP(date_joined) j FROM users WHERE role='customer'") as $u){
        $k='u'.$u['user_id'];
        $cm['x'][]=['k'=>$k,'name'=>$clean($u['full_name']),'phone'=>$clean($u['phone']),'email'=>$clean($u['email']),'city'=>'','joined'=>$u['j']*1000];
        $m=admin_safe(setting_json('customer_meta_'.$u['user_id']));
        if($u['status']!=='active'||$m)$cm['p'][$k]=['act'=>$u['status']==='active','notes'=>$m['notes']??'','del'=>!empty($m['del'])];
    }
    
    foreach(db_all("SELECT o.order_id,o.user_id,o.total_amount,o.order_status,UNIX_TIMESTAMP(o.placed_at) t,u.full_name,u.email,u.phone,a.city FROM orders o JOIN users u ON u.user_id=o.user_id AND u.role='customer' LEFT JOIN addresses a ON a.address_id=o.address_id") as $o){
        $orders[]=['k'=>'u'.$o['user_id'],'id'=>paila_order_no((int)$o['order_id']),'customer'=>$clean($o['full_name']),'email'=>$clean($o['email']),'phone'=>$clean($o['phone']),'city'=>$clean($o['city']),'date'=>$o['t']*1000,'status'=>$o['order_status'],'items'=>[['price'=>(float)$o['total_amount'],'qty'=>1]]];
    }
    $json=fn($v)=>json_encode($v,JSON_HEX_TAG|JSON_HEX_AMP|JSON_INVALID_UTF8_SUBSTITUTE);
    $save='var PS={},PM={};function pailaMeta(c){var id=c.k.slice(1),now=JSON.stringify([c.notes||"",!!c.del]),m=CM.p[c.k]||{},was=id in PM?PM[id]:JSON.stringify([m.notes||"",!!m.del]);if(was===now)return;PM[id]=now;fetch("customers.php",{method:"POST",body:new URLSearchParams({id:id,meta:c.notes||"",del:c.del?"1":"",csrf_token:'.json_encode(admin_csrf_token()).'})}).then(function(r){if(r.status!==204)throw 0;}).catch(function(){alert("Change was not saved. Refresh and try again.");});}function pailaSave(c){var id=c.k.slice(1),was=id in PS?PS[id]:!(CM.p[c.k]&&CM.p[c.k].act===false);if(was===c.act)return;PS[id]=c.act;fetch("customers.php",{method:"POST",body:new URLSearchParams({id:id,set_status:c.act?"active":"inactive",csrf_token:'.$json(admin_csrf_token()).'})}).then(function(r){if(r.status!==204)throw 0;}).catch(function(){alert("Status was not saved. Refresh and try again.");});}';
    $swap=[
        "var CKEY='paila.customers.v1', CM=(function(){ try{ return JSON.parse(localStorage.getItem(CKEY))||{}; }catch(e){ return {}; } })(), CMS='';"
            =>"var CKEY='paila.customers.v1', CM=".$json(['p'=>(object)$cm['p'],'x'=>$cm['x']]).", CMS='';".$save."dsToday=function(){return new Date();};",
        "var O=[]; try{ O=JSON.parse(localStorage.getItem('paila.orders.v1')||'[]'); }catch(e){}"=>"var O=".$json($orders).";",
        "var k=dig(o.phone)||('n:'+o.customer)"=>"var k=o.k",
        "function cmSync(){ D.forEach(function(c){"=>"function cmSync(){ D.forEach(function(c){ if(c.k&&c.k[0]==='u'){pailaMeta(c);pailaSave(c);}",
        "seedIf('paila.orders.v1','orders.php',function(){ rebuild(); render(); });"=>"",
    ];
    $html=file_get_contents(__DIR__.'/ui/customers.html');
    foreach($swap as $from=>$to){if(substr_count($html,$from)!==1){http_response_code(500);exit('Customers page template changed; data not connected.');}$html=str_replace($from,$to,$html);}
    echo $html;exit;
}
$term=trim($_GET['q']??'');$rows=db_all("SELECT u.user_id,u.full_name,u.email,u.phone,u.status,u.date_joined,(SELECT COUNT(*) FROM orders o WHERE o.user_id=u.user_id) orders,(SELECT COALESCE(SUM(o.total_amount),0) FROM orders o WHERE o.user_id=u.user_id AND o.order_status='delivered') spent FROM users u WHERE u.role='customer' AND (u.full_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?) ORDER BY u.date_joined DESC LIMIT 150",['%'.$term.'%','%'.$term.'%','%'.$term.'%']);admin_header(admin_page_title('Customers'),'customers');?><div class="content"><div class="section-head"><h2>Customers</h2><form class="filters"><input name="q" value="<?=h($term)?>" placeholder="Name, email or phone"><button class="button">Search</button></form></div><div class="table-wrap"><table><thead><tr><th>Customer</th><th>Contact</th><th>Joined</th><th>Orders</th><th>Delivered spend</th><th>Account</th></tr></thead><tbody><?php foreach($rows as $r):?><tr><td><strong><?=h($r['full_name'])?></strong></td><td><?=h($r['email'])?><br><small class="muted"><?=h($r['phone'])?></small></td><td><?=h($r['date_joined'])?></td><td><?=$r['orders']?></td><td>NPR <?=number_format((float)$r['spent'],2)?></td><td><span class="badge"><?=h($r['status'])?></span></td></tr><?php endforeach;if(!$rows):?><tr><td colspan="6" class="empty">No customers found.</td></tr><?php endif;?></tbody></table></div></div><?php admin_footer();
