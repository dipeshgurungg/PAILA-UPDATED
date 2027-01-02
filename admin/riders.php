<?php
if(isset($_GET['avail']))define('PAILA_BACKGROUND',true); // a poll must not postpone the idle sign-out
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/../config/order.php';
require_once __DIR__ . '/../config/rider_ratings.php';$u=admin_user();
if(isset($_GET['avail'])){ // live online/offline for the open page
    $a=[];foreach(db_all('SELECT rider_id,user_id FROM riders') as $r)$a['RID-'.$r['rider_id']]=rider_online((int)$r['user_id'])?'online':'offline';
    header('Content-Type: application/json');header('Cache-Control: no-store');echo json_encode($a);exit;
}
if($_SERVER['REQUEST_METHOD']==='POST'&&isset($_POST['set_avail'])){
    admin_require_csrf();
    $uid=(int)db_val('SELECT user_id FROM riders WHERE rider_id=?',[(int)($_POST['id']??0)]);
    if(!$uid){http_response_code(404);exit;}
    $key='rider_prefs_'.$uid;$p=json_decode((string)db_val('SELECT setting_value FROM app_settings WHERE setting_key=?',[$key]),true)?:[];
    $p['online']=$_POST['set_avail']!=='offline';
    db_exec('INSERT INTO app_settings (setting_key,setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)',[$key,json_encode($p)]);
    http_response_code(204);exit;
}
if($_SERVER['REQUEST_METHOD']==='POST'&&isset($_POST['set_status'])){ // only rider accounts, only active/inactive
    admin_require_csrf();
    $id=(int)($_POST['id']??0);$st=$_POST['set_status']==='inactive'?'inactive':'active';
    $u=db_row("SELECT u.user_id FROM riders r JOIN users u ON u.user_id=r.user_id AND u.role='rider' WHERE r.rider_id=?",[$id]);
    if(!$u){http_response_code(404);exit;}
    if($st==='active'&&!rider_docs_ok((int)$u['user_id'])){http_response_code(422);exit;} // all documents must be verified first
    if($st==='inactive'&&rider_active_orders($id)){http_response_code(409);exit;}
    db_exec('UPDATE users SET status=? WHERE user_id=?',[$st,$u['user_id']]);
    admin_log((int)admin_user()['user_id'],'updated','rider',$id,$st);http_response_code(204);exit;
}
if($_SERVER['REQUEST_METHOD']==='POST'&&isset($_POST['docs'])){ // rider documents
    admin_require_csrf();
    $uid=(int)db_val('SELECT user_id FROM riders WHERE rider_id=?',[(int)($_POST['id']??0)]);
    $in=json_decode((string)$_POST['docs'],true);
    if(!$uid||!is_array($in)||strlen((string)$_POST['docs'])>4000000){http_response_code(422);exit;}
    $docs=[];foreach(['nid','dl','reg','ins'] as $k){if(!($d=$in[$k]??null))continue;$photo=(string)($d['photo']??'');if(!preg_match('#^data:image/(jpeg|png|webp);base64,[A-Za-z0-9+/=]+$#',$photo))$photo='';$docs[$k]=admin_safe(['no'=>mb_substr((string)($d['no']??''),0,60),'exp'=>mb_substr((string)($d['exp']??''),0,10),'note'=>mb_substr((string)($d['note']??''),0,200),'st'=>in_array($d['st']??'',['verified','pending','rejected','expired'],true)?$d['st']:'pending'])+['photo'=>$photo];}
    foreach($docs as $k=>&$d){if($d['st']==='verified'&&($d['no']===''||$d['exp']===''||$d['exp']<date('Y-m-d')))$d['st']='pending';}unset($d);
    $nk=fn($v)=>strtolower(preg_replace('/[\s-]/','',(string)$v));
    foreach(db_all("SHOW TABLES LIKE 'rider_documents'")?db_all('SELECT user_id,docs FROM rider_documents WHERE user_id<>?',[$uid]):[] as $o){$od=json_decode($o['docs'],true)?:[];foreach($docs as $k=>$d){if($d['no']!==''&&isset($od[$k]['no'])&&$nk($od[$k]['no'])===$nk($d['no'])){http_response_code(422);exit;}}}
    db_exec('CREATE TABLE IF NOT EXISTS rider_documents (user_id INT UNSIGNED PRIMARY KEY, docs LONGTEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    db_exec('INSERT INTO rider_documents (user_id,docs) VALUES (?,?) ON DUPLICATE KEY UPDATE docs=VALUES(docs)',[$uid,json_encode($docs)]);
    http_response_code(204);exit;
}
if($_SERVER['REQUEST_METHOD']==='GET'&&!isset($_GET['legacy'])){ // same UI, database rows instead of sample data
    require_once __DIR__.'/includes/orders-data.php';
    $clean=fn($v)=>str_replace(['<','>','"'],'',(string)$v);
    $hubs=[];foreach(db_all('SELECT service_area_id,city_name,status FROM service_areas ORDER BY city_name') as $h)$hubs[]=['id'=>'h'.$h['service_area_id'],'name'=>$clean($h['city_name']),'active'=>$h['status']==='active'];
    $riders=[];$by=[];$docs=[];
    if(db_all("SHOW TABLES LIKE 'rider_documents'"))foreach(db_all('SELECT user_id,docs FROM rider_documents') as $d)$docs[$d['user_id']]=json_decode($d['docs'],true);
    foreach(db_all("SELECT r.*,u.full_name,u.email,u.status,u.profile_image,u.phone uphone,u.date_joined FROM riders r JOIN users u ON u.user_id=r.user_id AND u.role='rider' ORDER BY r.rider_id") as $r){
        $photo=(string)($r['profile_image']??'');$extra=json_decode((string)db_val('SELECT setting_value FROM app_settings WHERE setting_key=?',['rider_profile_'.$r['user_id']]),true)?:[];
        $x=['id'=>'RID-'.$r['rider_id'],'name'=>$clean($r['full_name']),'phone'=>$clean($r['phone']?:$r['uphone']),'hub'=>'h'.$r['service_area_id'],'account'=>$r['status'],'avail'=>(rider_online((int)$r['user_id'])?'online':'offline'),'photo'=>$photo,'email'=>$clean($r['email']),'vehicle'=>$clean($r['vehicle_type']),'plate'=>$clean($r['vehicle_number']),'dob'=>$clean($extra['dob']??''),'address'=>$clean($extra['addr']??''),'model'=>$clean($extra['model']??''),'created'=>str_replace(' ','T',$r['date_joined'])];
        if(!empty($docs[$r['user_id']]))$x['docs']=$docs[$r['user_id']];
        $riders[]=$x;$by[$r['rider_id']]=$x;
    }
    $orders=[];$items=[];$stars=[];
    $snap=paila_snapshots(array_column(db_all('SELECT order_id FROM orders WHERE rider_id IS NOT NULL'),'order_id'));
    foreach(db_all('SELECT order_id,product_name,color_name,quantity,unit_price FROM order_items') as $i)$items[$i['order_id']][]=['name'=>$clean($i['product_name']),'variant'=>$clean($i['color_name']),'qty'=>(int)$i['quantity'],'price'=>(float)$i['unit_price']];
    paila_ensure_rider_ratings();
    foreach(db_all('SELECT order_id,rating FROM rider_ratings') as $g)$stars[$g['order_id']]=(int)$g['rating'];
    foreach(db_all('SELECT o.order_id,o.rider_id,o.total_amount,o.order_status,o.payment_method,o.placed_at,o.delivered_at,u.full_name,u.phone,a.city FROM orders o JOIN users u ON u.user_id=o.user_id LEFT JOIN addresses a ON a.address_id=o.address_id WHERE o.rider_id IS NOT NULL') as $o){
        if(!($x=$by[$o['rider_id']]??null))continue;
        $a=$snap[$o['order_id']]??[];
        $o['phone']=$a['recipient_phone']??$o['phone'];$o['full_name']=$a['recipient_name']??$o['full_name'];
        $where=$a?paila_address_line($a):$o['city'];
        $orders[]=['id'=>paila_order_no((int)$o['order_id']),'customer'=>$clean($o['full_name']),'phone'=>$clean($o['phone']),'email'=>'','city'=>$clean($o['city']),'address'=>$clean($where),'payment'=>$o['payment_method']==='cod'?'Cash on Delivery':'eSewa','date'=>str_replace(' ','T',$o['placed_at']),'deliveredAt'=>$o['delivered_at']?str_replace(' ','T',$o['delivered_at']):null,'status'=>$o['order_status'],'rating'=>$stars[$o['order_id']]??0,'items'=>$items[$o['order_id']]??[],'rider'=>['name'=>$x['name'],'phone'=>$x['phone'],'plate'=>$x['plate'],'vehicle'=>$x['vehicle']]];
    }
    $json=fn($v)=>json_encode($v,JSON_HEX_TAG|JSON_HEX_AMP|JSON_INVALID_UTF8_SUBSTITUTE);
    $pre='lsSet(HKEY,'.$json($hubs).'); var RIDER_CSRF='.$json(admin_csrf_token()).', RR='.$json($riders).', RO='.$json($orders).', PS={}, PAV={}; RR.forEach(function(r){PS[r.id]=r.account;PAV[r.id]=r.avail;}); lsSet(RKEY,RR); var PDOC={}; RR.forEach(function(r){PDOC[r.id]=JSON.stringify(r.docs||{});}); var HUBS=loadHubs(), RD=RR,';
    $save='function saveR(){ RD.forEach(function(r){ var dj=JSON.stringify(r.docs||{}); if(r.id in PDOC&&PDOC[r.id]!==dj){ PDOC[r.id]=dj; fetch("riders.php",{method:"POST",body:new URLSearchParams({id:r.id.slice(4),docs:dj,csrf_token:'.json_encode(admin_csrf_token()).'})}).then(function(x){if(x.status!==204)throw 0;}).catch(function(){alert("Document was not saved. Refresh and try again.");}); } if(r.id in PAV&&PAV[r.id]!==r.avail){ PAV[r.id]=r.avail; fetch("riders.php",{method:"POST",body:new URLSearchParams({id:r.id.slice(4),set_avail:r.avail,csrf_token:'.$json(admin_csrf_token()).'})}).then(function(x){if(x.status!==204)throw 0;}).catch(function(){alert("Availability was not saved. Refresh and try again.");}); } if(!(r.id in PS)||PS[r.id]===r.account)return; PS[r.id]=r.account; fetch("riders.php",{method:"POST",body:new URLSearchParams({id:r.id.slice(4),set_status:r.account==="active"?"active":"inactive",csrf_token:'.$json(admin_csrf_token()).'})}).then(function(x){if(x.status!==204)throw 0;}).catch(function(){alert("Status was not saved. Refresh and try again.");});});';
    $pre='setInterval(function(){ if(document.hidden)return; fetch("riders.php?avail=1",{cache:"no-store"}).then(function(x){return x.json();}).then(function(a){ var n=0; RD.forEach(function(r){ if(a[r.id]&&a[r.id]!==r.avail){r.avail=PAV[r.id]=a[r.id];n++;} }); if(n){render(); if(location.hash.indexOf("#rider-")===0)detail();} }).catch(function(){}); },10000); '.$pre;
    $html=file_get_contents(__DIR__.'/ui/riders.html');
    foreach(['var HUBS=loadHubs(), RD=loadRiders(),'=>$pre,'function saveR(){'=>$save] as $from=>$to){if(substr_count($html,$from)!==1){http_response_code(500);exit('Riders page template changed; data not connected.');}$html=str_replace($from,$to,$html);}
    $html=preg_replace('/^function orders\(\)\{.*$/m','function orders(){ return RO; }',$html,1,$n);
    if($n!==1){http_response_code(500);exit('Riders page template changed; data not connected.');}
    echo $html;exit;
}
if($_SERVER['REQUEST_METHOD']==='POST'){admin_require_csrf();try{$action=$_POST['action']??'';if($action==='create'){$name=trim($_POST['full_name']??'');$email=trim($_POST['email']??'');$password=$_POST['password']??'';$area=request_int('service_area_id');if($bad=email_problem($email)?:password_problem($password))throw new RuntimeException($bad);if(!$name||!filter_var($email,FILTER_VALIDATE_EMAIL)||!$area)throw new RuntimeException('Enter a name, valid email, 8-character password and location.');getDB()->begin_transaction();db_exec("INSERT INTO users(full_name,email,phone,password_hash,role,status) VALUES(?,?,?,?, 'rider','inactive')", [$name,$email,trim($_POST['phone']??''),password_hash($password,PASSWORD_DEFAULT)]);$uid=(int)db_insert_id();db_exec('INSERT INTO riders(user_id,service_area_id,phone,vehicle_type,vehicle_number) VALUES(?,?,?,?,?)', [$uid,$area,trim($_POST['phone']??''),trim($_POST['vehicle_type']??''),trim($_POST['vehicle_number']??'')]);getDB()->commit();admin_log((int)$u['user_id'],'created','rider',$uid,$name);admin_flash('success','Rider created.');}elseif($action==='toggle'){$id=request_int('rider_id');if(db_val("SELECT u.status FROM riders r JOIN users u ON u.user_id=r.user_id WHERE r.rider_id=?",[$id])!=='active'&&!rider_docs_ok((int)db_val('SELECT user_id FROM riders WHERE rider_id=?',[$id])))throw new RuntimeException('All 4 documents must be verified before activating this rider.');if(rider_active_orders($id))throw new RuntimeException('This rider has active orders.');db_exec("UPDATE users u JOIN riders r ON r.user_id=u.user_id SET u.status=IF(u.status='active','inactive','active') WHERE r.rider_id=?", [$id]);admin_log((int)$u['user_id'],'changed status','rider',$id);admin_flash('success','Rider account updated.');}}catch(Throwable $e){getDB()->rollback();admin_flash('error',$e->getMessage()?:'Could not save rider.');}admin_redirect('riders.php?legacy=1');}$areas=db_all("SELECT service_area_id,city_name FROM service_areas WHERE status='active' ORDER BY city_name");$rows=db_all("SELECT r.*,u.full_name,u.email,u.status,sa.city_name,(SELECT COUNT(*) FROM orders o WHERE o.rider_id=r.rider_id) assigned,(SELECT COUNT(*) FROM orders o WHERE o.rider_id=r.rider_id AND o.order_status='delivered') delivered FROM riders r JOIN users u ON u.user_id=r.user_id JOIN service_areas sa ON sa.service_area_id=r.service_area_id ORDER BY u.full_name");admin_header(admin_page_title('Riders'),'riders');?><div class="content"><div class="grid split"><section class="card"><div class="section-head"><h2>Riders</h2></div><div class="table-wrap"><table><thead><tr><th>Rider</th><th>Location</th><th>Availability</th><th>Assigned / done</th><th></th></tr></thead><tbody><?php foreach($rows as $r):?><tr><td><strong><?=h($r['full_name'])?></strong><br><small class="muted"><?=h($r['phone']?:$r['email'])?></small></td><td><?=h($r['city_name'])?></td><td><span class="badge"><?=h($r['rider_status'])?></span></td><td><?=$r['assigned']?> / <?=$r['delivered']??0?></td><td><form method="post"><input type="hidden" name="csrf_token" value="<?=admin_csrf_token()?>"><input type="hidden" name="action" value="toggle"><input type="hidden" name="rider_id" value="<?=$r['rider_id']?>"><button class="link-button danger"><?=$r['status']==='active'?'Deactivate':'Activate'?></button></form></td></tr><?php endforeach;?></tbody></table></div></section><section class="card"><h2 style="margin-top:0">Add rider</h2><form method="post" class="form-grid"><input type="hidden" name="csrf_token" value="<?=admin_csrf_token()?>"><input type="hidden" name="action" value="create"><label>Name<input required name="full_name"></label><label>Email<input required type="email" name="email"></label><label>Phone<input name="phone"></label><label>Temporary password<input required minlength="8" type="password" name="password"></label><label>Location<select required name="service_area_id"><option value="">Select location</option><?php foreach($areas as $a):?><option value="<?=$a['service_area_id']?>"><?=h($a['city_name'])?></option><?php endforeach;?></select></label><label>Vehicle type<input name="vehicle_type" placeholder="Bike"></label><label class="full">Vehicle number<input name="vehicle_number"></label><div class="full"><button class="button">Create rider</button></div></form></section></div></div><?php admin_footer();
