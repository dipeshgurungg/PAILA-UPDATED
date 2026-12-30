<?php
require_once __DIR__ . '/includes/layout.php';
admin_user();
if ($_SERVER['REQUEST_METHOD'] === 'GET' && !isset($_GET['legacy'])) { 
    // same UI, database rows instead of sample data
    require_once __DIR__.'/includes/orders-data.php';
    $clean=fn($v)=>str_replace(['<','>','"'],'',(string)$v);
    $orders=[];
    foreach(db_all('SELECT o.order_id,o.total_amount,o.order_status,o.payment_method,o.placed_at,u.full_name,u.phone,a.city FROM orders o JOIN users u ON u.user_id=o.user_id LEFT JOIN addresses a ON a.address_id=o.address_id') as $o)
        $orders[]=['id'=>paila_ui_id((int)$o['order_id']),'customer'=>$clean($o['full_name']),'phone'=>$clean($o['phone']),'city'=>$clean($o['city']),'payment'=>$o['payment_method']==='esewa'?'eSewa':'Cash on Delivery','date'=>str_replace(' ','T',$o['placed_at']),'status'=>$o['order_status'],'items'=>[['qty'=>1,'price'=>(float)$o['total_amount']]]];
    $products=[];
    foreach(db_all('SELECT p.product_name,p.is_active,c.category_name,COALESCE(SUM(v.stock_quantity),0) stock FROM products p JOIN categories c ON c.category_id=p.category_id LEFT JOIN product_variants v ON v.product_id=p.product_id AND v.is_active=1 GROUP BY p.product_id,p.product_name,p.is_active,c.category_name') as $p)
        $products[]=['name'=>$clean($p['product_name']),'cat'=>$clean($p['category_name']),'stock'=>(int)$p['stock'],'status'=>$p['is_active']?'active':'inactive'];
    $hubs=[];foreach(db_all("SELECT city_name FROM service_areas WHERE status='active' ORDER BY city_name") as $h)$hubs[]=['name'=>$clean($h['city_name'])];
    $pre='';
    foreach(['paila.orders.v1'=>$orders,'paila.products.v2'=>$products,'paila.hubs.v1'=>$hubs,'paila.customers.v1'=>(object)[]] as $k=>$v)
        $pre.='localStorage.setItem('.json_encode($k).','.json_encode(json_encode($v,JSON_INVALID_UTF8_SUBSTITUTE),JSON_HEX_TAG|JSON_HEX_AMP).');';
    $html=file_get_contents(__DIR__.'/ui/dashboard.html');
    foreach(["<script>/* the dataset's own 'today'"=>'<script>'.$pre."</script>\n<script>/* the dataset's own 'today'","seedIf('paila.orders.v1','orders.php'); seedIf('paila.products.v2','products.php');"=>''] as $from=>$to){
        if(substr_count($html,$from)!==1){http_response_code(500);exit('Dashboard template changed; data not connected.');}
        $html=str_replace($from,$to,$html);
    }
    echo $html;exit;
 } // UI stage: demo data, ?legacy=1 shows the working page
$day = fn($k,$d) => preg_match('/^\d{4}-\d\d-\d\d$/', (string)($_GET[$k] ?? '')) ? $_GET[$k] : $d;
$tabs = ['7D'=>'-6 days','30D'=>'-29 days','3M'=>'-3 months','6M'=>'-6 months'];
$tab = isset($tabs[$_GET['range'] ?? '']) ? $_GET['range'] : (isset($_GET['from']) ? '' : '30D');
$to = $tab ? date('Y-m-d') : $day('to', date('Y-m-d'));
$from = $tab ? date('Y-m-d', strtotime($tabs[$tab])) : $day('from', date('Y-m-d', strtotime('-29 days')));
if ($from > $to) [$from,$to] = [$to,$from];
$in = "placed_at >= ? AND placed_at < DATE_ADD(?, INTERVAL 1 DAY)";
$sum = fn($a,$b) => db_row("SELECT COALESCE(SUM(IF(order_status='delivered',total_amount,0)),0) rev, COUNT(*) n, COALESCE(SUM(order_status='placed'),0) pend FROM orders WHERE $in", [$a,$b]);
$now = $sum($from,$to);
$len = (int)((strtotime($to)-strtotime($from))/86400)+1;
$prev = $sum(date('Y-m-d',strtotime("$from -$len days")), date('Y-m-d',strtotime("$from -1 day")));
$fmt = $len > 62 ? '%Y-%m' : '%Y-%m-%d';
$got = array_column(db_all("SELECT DATE_FORMAT(placed_at,'$fmt') k, SUM(total_amount) v FROM orders WHERE order_status='delivered' AND $in GROUP BY k", [$from,$to]), 'v', 'k');
$series = [];
for ($t=strtotime($from); $t<=strtotime($to); $t+=86400) { $k=date($len>62?'Y-m':'Y-m-d',$t); $series[$k]=(float)($got[$k]??0); }
if (isset($_GET['export'])) {
    header('Content-Type: text/csv'); header('Content-Disposition: attachment; filename="sales.csv"');
    echo "period,delivered_revenue\n"; foreach ($series as $k=>$v) echo "$k,$v\n"; exit;
}
$cities = db_all("SELECT s.city_name c, COALESCE(SUM(o.total_amount),0) v FROM service_areas s LEFT JOIN addresses a ON a.service_area_id=s.service_area_id LEFT JOIN orders o ON o.address_id=a.address_id AND o.order_status='delivered' AND o.$in WHERE s.city_name IN ('Kathmandu','Pokhara','Butwal','Chitwan','Biratnagar') GROUP BY s.service_area_id ORDER BY v DESC", [$from,$to]);
$low = db_all("SELECT p.product_name, c.category_name, s.city_name, v.color_name, l.stock_quantity q, (SELECT image_url FROM product_images i WHERE i.variant_id=v.variant_id ORDER BY is_primary DESC LIMIT 1) img FROM variant_location_stock l JOIN product_variants v USING(variant_id) JOIN products p USING(product_id) JOIN categories c USING(category_id) JOIN service_areas s USING(service_area_id) WHERE l.stock_quantity<=5 AND p.is_active=1 AND s.city_name IN ('Kathmandu','Pokhara','Butwal','Chitwan','Biratnagar') ORDER BY q LIMIT 5");
$customers = db_val("SELECT COUNT(*) FROM users WHERE role='customer'");
$trend = function($a,$b) { if (!(float)$b) return '<div class="trend grey">no earlier data</div>'; $p=($a-$b)/$b*100; return '<div class="trend '.($p<0?'down':'up').'">'.number_format(abs($p),1).'% <span class="grey">vs previous period</span></div>'; };
$cards = [['Total Revenue','Rs. '.number_format($now['rev'], 2),$trend($now['rev'],$prev['rev']),'<svg class="icon" viewBox="0 0 24 24"><rect x="2.5" y="6" width="19" height="13" rx="2.5"/><path d="M2.5 10h19"/><circle cx="17.5" cy="14.5" r="1.4"/></svg>'],['Total Orders',number_format($now['n']),$trend($now['n'],$prev['n']),'<svg class="icon" viewBox="0 0 24 24"><path d="M12 3 4 7v10l8 4 8-4V7z"/><path d="M4 7l8 4 8-4M12 11v10"/></svg>'],['Total Customers',number_format($customers),'<div class="trend grey">all time</div>','<svg class="icon" viewBox="0 0 24 24"><circle cx="9" cy="8" r="3"/><path d="M3.5 19c0-3 2.5-5.5 5.5-5.5s5.5 2.5 5.5 5.5"/><circle cx="17" cy="9" r="2.4"/><path d="M15.5 13.6a4.3 4.3 0 0 1 4.9 5"/></svg>'],['Pending Orders',number_format($now['pend']),$trend($now['pend'],$prev['pend']),'<svg class="icon" viewBox="0 0 24 24"><circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/></svg>']];
$max = max(1, ...array_values($series)); $n = max(1,count($series)-1); $pts=[]; $i=0;
foreach ($series as $v) $pts[] = round($i++/$n*600,1).','.round(210-$v/$max*200,1);
admin_header(admin_page_title('Dashboard'), 'dashboard', ['heading'=>'']); ?>
<link rel="stylesheet" href="assets/dashboard.css">
<div class="content dash">
<div class="page-head"><div><h1>Dashboard</h1><p>Welcome back! Here's what's happening with your store today.</p></div>
<form class="head-actions"><input class="pill-btn" type="date" name="from" value="<?=$from?>" aria-label="From"><input class="pill-btn" type="date" name="to" value="<?=$to?>" aria-label="To"><button class="pill-btn">Apply</button><button class="pill-btn primary" name="export" value="1">Export</button></form></div>
<div class="stats"><?php foreach ($cards as [$label,$value,$t,$icon]): ?><div class="card stat"><div class="stat-top"><div class="stat-ico" style="background:var(--blue-50);color:var(--blue)"><?=$icon?></div><?=$label?></div><div class="stat-value"><?=$value?></div><?=$t?></div><?php endforeach ?></div>
<div class="row"><div class="card card-pad"><div class="card-head"><div class="card-title">Sales Overview</div><div class="tabs"><?php foreach ($tabs as $k=>$x): ?><a href="?range=<?=$k?>"><button type="button" class="<?=$tab===$k?'active':''?>" onclick="location='?range=<?=$k?>'"><?=$k?></button></a><?php endforeach ?></div></div>
<svg class="c" viewBox="0 0 600 220" preserveAspectRatio="none" role="img" aria-label="Delivered sales"><?php foreach ([1,.75,.5,.25,0] as $f): $y=210-200*$f; ?><line x1="0" x2="600" y1="<?=$y?>" y2="<?=$y?>" stroke="var(--line,#e5e9f2)"/><text x="2" y="<?=$y-3?>" font-size="10" fill="#8a94a8">Rs. <?=number_format($max*$f)?></text><?php endforeach ?><polyline fill="none" stroke="var(--blue)" stroke-width="3" points="<?=implode(' ',$pts)?>"/></svg>
<div class="line"><span><?=$from?></span><span>Peak Rs. <?=number_format(max($series),2)?></span><span><?=$to?></span></div></div>
<div class="card card-pad"><div class="card-head"><div class="card-title">Sales by Location</div></div><?php foreach ($cities as $c): ?><div class="line"><span><?=h($c['c'])?></span><b>Rs. <?=number_format($c['v'],2)?></b></div><?php $pc=100*$c['v']/max(1,array_sum(array_column($cities,'v'))); ?><div class="line bar"><progress max="100" value="<?=$pc?>"></progress><small><?=number_format($pc,1)?>%</small></div><?php endforeach ?></div></div>
<div class="row"><div class="card card-pad" style="overflow-x:auto"><div class="card-head"><div class="card-title">Recent Orders</div><a class="card-link" href="orders.php">View All</a></div><table class="recent"><tr><th>Order ID</th><th>Customer</th><th>Date</th><th>Amount</th><th>Status</th><th>Location</th></tr>
<?php foreach (db_all("SELECT o.order_id,u.full_name,o.placed_at,o.total_amount,o.order_status,a.city FROM orders o JOIN users u ON u.user_id=o.user_id JOIN addresses a ON a.address_id=o.address_id WHERE $in ORDER BY o.placed_at DESC LIMIT 5", [$from,$to]) as $o): ?><tr><td>#<?=(int)$o['order_id']?></td><td><?=h($o['full_name'])?></td><td><?=date('M j',strtotime($o['placed_at']))?></td><td>Rs. <?=number_format($o['total_amount'],2)?></td><td><?=h(ucwords(str_replace('_',' ',$o['order_status'])))?></td><td><?=h($o['city'])?></td></tr><?php endforeach ?></table></div>
<div class="card card-pad"><div class="card-head"><div class="card-title">Inventory Alerts</div><a class="card-link" href="inventory.php?stock=low">View All</a></div>
<div class="alerts"><?php foreach ($low as $r): ?><div class="alert-row line"><div class="thumb" style="width:44px;height:44px"><?php if ($r['img']): ?><img alt="" src="<?=h(preg_match('#^(https?:|/)#',$r['img'])?$r['img']:'../'.$r['img'])?>"><?php endif ?></div><div style="flex:1"><b><?=h($r['product_name'])?></b><div class="grey"><?=h(implode(', ',array_filter([$r['category_name'],$r['color_name'],$r['city_name']])))?></div></div><b><?=(int)$r['q']?> left</b></div><?php endforeach; if (!$low) echo '<p class="grey">No low stock.</p>'; ?></div></div></div>
</div>
<?php admin_footer();
