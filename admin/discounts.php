<?php
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/../config/product_catalog.php';
$admin=admin_user();
$deals=[];
foreach(db_all('SELECT d.product_id,d.discount_type,d.discount_value,d.starts_at,d.ends_at,d.show_on_homepage,d.is_enabled,c.category_name FROM product_deals d JOIN categories c ON c.category_id=d.category_id') as $r){
    $group=match($r['category_name']){'Furniture'=>'Furniture Deals','Books'=>'Books Deals','Tech'=>'Gadgets Deals',default=>'Fashion Deals'};
    $deals[(int)$r['product_id']]=['cat'=>$group,'type'=>$r['discount_type']==='fixed'?'fixed':'pct','value'=>(float)$r['discount_value'],'start'=>$r['starts_at']?str_replace(' ','T',$r['starts_at']):'','end'=>$r['ends_at']?str_replace(' ','T',$r['ends_at']):'','vis'=>(bool)$r['show_on_homepage'],'on'=>(bool)$r['is_enabled']];
}
$f=JSON_HEX_TAG|JSON_HEX_AMP|JSON_INVALID_UTF8_SUBSTITUTE;
$products=array_values(array_filter(paila_catalog('../'),fn($p)=>in_array($p['cat'],['Footwear','Bags','Travel','Tech','Furniture','Books'],true)));
foreach($products as $i=>&$p){$p['i']=$i;if(isset($deals[$p['pid']]))$p['dsc']=$deals[$p['pid']];}unset($p);
$pre='<script>window.PAILA_DISCOUNTS='.json_encode((object)$deals,$f).';window.PAILA_CSRF='.json_encode(admin_csrf_token(),$f).';localStorage.setItem("paila.products.v2",'.json_encode(json_encode($products,$f),$f).');</script>';
$html=file_get_contents(__DIR__.'/ui/discounts.html');
$html=str_replace("function persist(){ try{ localStorage.setItem(PKEY,JSON.stringify(D)); }catch(e){ /* shortcut: quota full (big uploaded images) -> keep the last good save, move to a real backend */ } }", "function persist(){ try{ localStorage.setItem(PKEY,JSON.stringify(D)); }catch(e){} if(window.pailaSaveDiscounts) window.pailaSaveDiscounts(D); }",$html);
$inject='<script>(function(){var a=[];try{a=JSON.parse(localStorage.getItem(\'paila.products.v2\'))||[]}catch(e){}a.forEach(function(p){if(p.pid&&window.PAILA_DISCOUNTS[p.pid])p.dsc=window.PAILA_DISCOUNTS[p.pid]});localStorage.setItem(\'paila.products.v2\',JSON.stringify(a));window.pailaSaveDiscounts=function(rows){var items=rows.filter(function(p){return p.pid&&p.dsc}).map(function(p){return{pid:p.pid,dsc:p.dsc}});fetch(\'api-discounts.php\',{method:\'POST\',credentials:\'same-origin\',headers:{\'Content-Type\':\'application/json\',\'X-CSRF-Token\':window.PAILA_CSRF},body:JSON.stringify({items:items})}).then(function(r){return r.json().then(function(x){if(!r.ok||!x.ok)throw new Error(x.error||\'Discount save failed\')})}).catch(function(e){alert(e.message+\'. Refresh and try again.\')})}})();</script>';
$at=strpos($html,"D=[], page=1, tab='all', sel=new Set();");
$at=$at===false?false:strrpos(substr($html,0,$at),'<script>');
if($at===false){http_response_code(500);exit('Discounts page template changed; data not connected.');}
$html=substr_replace($html,$pre.$inject,$at,0);
header('Cache-Control: no-store');echo $html;
