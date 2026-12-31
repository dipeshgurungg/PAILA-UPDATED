<?php
require_once __DIR__.'/orders-data.php';

// Serves an approved UI page with its browser stores filled from the database.
function paila_serve_ui(string $page): never {
    $clean=fn($v)=>str_replace(['<','>','"'],'',(string)$v);
    $items=[];
    foreach(db_all('SELECT order_id,product_name,quantity,subtotal FROM order_items') as $i)
        $items[$i['order_id']][]=['name'=>$clean($i['product_name']),'variant'=>'','qty'=>(int)$i['quantity'],'price'=>(float)$i['subtotal']/max(1,(int)$i['quantity'])];
    $orders=[];
    foreach(db_all('SELECT o.order_id,o.order_status,o.payment_method,o.placed_at,u.full_name,u.phone,u.email,a.city,ru.full_name rider FROM orders o JOIN users u ON u.user_id=o.user_id LEFT JOIN addresses a ON a.address_id=o.address_id LEFT JOIN riders r ON r.rider_id=o.rider_id LEFT JOIN users ru ON ru.user_id=r.user_id') as $o)
        $orders[]=['id'=>paila_ui_id((int)$o['order_id']),'customer'=>$clean($o['full_name']),'phone'=>$clean($o['phone']),'email'=>$clean($o['email']),'city'=>$clean($o['city']),'address'=>$clean($o['city']),'payment'=>$o['payment_method']==='esewa'?'eSewa':'Cash on Delivery','date'=>str_replace(' ','T',$o['placed_at']),'status'=>$o['order_status'],'items'=>$items[$o['order_id']]??[],'rider'=>$o['rider']?['name'=>$clean($o['rider'])]:null];
    $products=[];
    foreach(db_all('SELECT p.product_name,p.price,p.is_active,c.category_name,COALESCE(SUM(v.stock_quantity),0) stock FROM products p JOIN categories c ON c.category_id=p.category_id LEFT JOIN product_variants v ON v.product_id=p.product_id AND v.is_active=1 GROUP BY p.product_id,p.product_name,p.price,p.is_active,c.category_name') as $p){
        $cat=$clean($p['category_name']);
        $products[]=['name'=>$clean($p['product_name']),'cat'=>$cat,'category'=>$cat,'price'=>(float)$p['price'],'stock'=>(int)$p['stock'],'status'=>$p['is_active']?'active':'inactive'];
    }
    $riders=[];foreach(db_all('SELECT r.rider_id,r.user_id,r.phone,u.full_name,u.status FROM riders r JOIN users u ON u.user_id=r.user_id') as $r)$riders[]=['id'=>'RID-'.$r['rider_id'],'name'=>$clean($r['full_name']),'phone'=>$clean($r['phone']),'account'=>$r['status'],'avail'=>((json_decode((string)db_val('SELECT setting_value FROM app_settings WHERE setting_key=?',['rider_prefs_'.$r['user_id']]),true)['online']??true)?'online':'offline')];
    $hubs=[];foreach(db_all("SELECT city_name FROM service_areas WHERE status='active' ORDER BY city_name") as $h)$hubs[]=['name'=>$clean($h['city_name'])];
    $js='';
    foreach(['paila.orders.v1'=>$orders,'paila.products.v2'=>$products,'paila.riders.v1'=>$riders,'paila.hubs.v1'=>$hubs] as $k=>$v)
        $js.='localStorage.setItem('.json_encode($k).','.json_encode(json_encode($v,JSON_INVALID_UTF8_SUBSTITUTE),JSON_HEX_TAG|JSON_HEX_AMP).');';
    // goes just before the first script that reads the orders store
    $html=file_get_contents(__DIR__.'/../ui/'.$page.'.html');
    $use=strpos($html,'paila.orders.v1');$at=$use===false?false:strrpos(substr($html,0,$use),'<script');
    if($at===false){http_response_code(500);exit('Page template changed; data not connected.');}
    echo substr_replace($html,'<script>'.$js.'</script>',$at,0);exit;
}
