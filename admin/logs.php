<?php
require_once __DIR__ . '/includes/layout.php';admin_user();if(!isset($_GET['legacy'])){$out=[];$users=[];
foreach(db_all('SELECT l.*,u.full_name FROM admin_activity_logs l LEFT JOIN users u ON u.user_id=l.admin_user_id ORDER BY l.activity_id DESC LIMIT 2000') as $r){
    $who=$r['full_name']?:'System';$users[$who]=[$who,'Admin','—','—'];
    $act=preg_match('/delet|cancel|remov/i',$r['action'])?'Delete':(preg_match('/creat|add/i',$r['action'])?'Create':'Update');
    $mod=['order'=>'Orders','product'=>'Products','category'=>'Products','customer'=>'Customers','rider'=>'Riders','complaint'=>'Support','review'=>'Reviews','admin'=>'Auth','settings'=>'Settings'][$r['entity_type']]??'System';
    $out[]=['id'=>'LOG-'.$r['activity_id'],'ts'=>strtotime($r['created_at'])*1000,'user'=>$who,'role'=>'Admin','act'=>$act,'mod'=>$mod,'sev'=>$act==='Delete'?'Medium':'Info','kind'=>$r['entity_type']==='admin'?'security':'user','d'=>ucfirst($r['action']).' '.$r['entity_type'].($r['entity_id']?' #'.$r['entity_id']:'').($r['details']?': '.$r['details']:''),'prev'=>'','next'=>'','link'=>(function($t,$i){if(!$i)return'';return match($t){'order'=>'orders.php#order/PAI-'.str_pad((string)$i,5,'0',STR_PAD_LEFT),'product'=>'products.php#product-p'.$i,'customer'=>'customers.php#customer/u'.$i,'rider'=>'riders.php#rider-RID-'.$i,'complaint'=>'support.php?v=support-tickets#TKT-'.$i,default=>''};})($r['entity_type'],(int)$r['entity_id']),'ip'=>'—','dev'=>'—','ses'=>'—'];
}
$f=JSON_HEX_TAG|JSON_HEX_AMP|JSON_INVALID_UTF8_SUBSTITUTE;
$users=array_values($users)?:[[admin_user()['full_name'],'Admin','—','—']];
$html=file_get_contents(__DIR__.'/ui/audit-logs.html');
$from='var LG=[]';
if(substr_count($html,$from)!==1){http_response_code(500);exit('Audit page template changed; data not connected.');}
echo str_replace($from,'USERS.length=0; [].push.apply(USERS,'.json_encode($users,$f).'); var LG='.json_encode($out,$f),$html);exit;} // data comes from MySQL (see api-*.php)
$rows=db_all('SELECT l.*,u.full_name FROM admin_activity_logs l LEFT JOIN users u ON u.user_id=l.admin_user_id ORDER BY l.created_at DESC LIMIT 200');admin_header(admin_page_title('Activity log'),'activity-log');?><div class="content"><div class="section-head"><h2>Admin activity</h2></div><div class="table-wrap"><table><thead><tr><th>When</th><th>Admin</th><th>Action</th><th>Record</th><th>Details</th></tr></thead><tbody><?php foreach($rows as $r):?><tr><td><?=h($r['created_at'])?></td><td><?=h($r['full_name']??'System')?></td><td><?=h($r['action'])?></td><td><?=h($r['entity_type'])?><?= $r['entity_id']?' #'.$r['entity_id']:''?></td><td><?=h($r['details'])?></td></tr><?php endforeach;if(!$rows):?><tr><td colspan="5" class="empty">Activity will be recorded as administrators make changes.</td></tr><?php endif;?></tbody></table></div></div><?php admin_footer();
