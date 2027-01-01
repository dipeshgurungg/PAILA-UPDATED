<?php
require_once __DIR__ . '/includes/layout.php';
// Description and picture of a category or subcategory, checked before they are stored.
function category_extra(array $m): array {
    $desc=mb_substr(trim((string)($m['desc']??'')),0,500);$img=(string)($m['img']??'');
    if(strlen($img)>60000||($img!==''&&!preg_match('#^(data:image/(jpeg|png|webp);base64,[A-Za-z0-9+/=]+|\.\./(assets|uploads)/[\w./-]+)$#',$img)))throw new RuntimeException('Invalid category picture');
    $out=['desc'=>$desc,'img'=>$img,'active'=>!isset($m['active'])||(bool)$m['active']];
    if(!empty($m['updated']))$out['updated']=(int)$m['updated'];
    if(!empty($m['col'])&&preg_match('/^#[0-9a-f]{6}$/i',(string)($m['col'][0]??$m['col'])))$out['col']=$m['col'];
    return admin_safe($out);
}
if($_SERVER['REQUEST_METHOD']==='POST'&&isset($_POST['taxonomy'])){ // subcategory save from the approved UI
    $uid=(int)admin_user()['user_id'];admin_require_csrf();
    try{
        $in=json_decode((string)$_POST['taxonomy'],true,8,JSON_THROW_ON_ERROR);
        $ids=[];foreach(db_all('SELECT category_id,category_name FROM categories') as $c)$ids[$c['category_name']]=(int)$c['category_id'];
        $map=[];$kept=[];
        foreach($in['cats'] as $cat=>$subs)foreach($subs as $n=>$x){
            $name=trim((string)$x['name']);
            if(!isset($ids[$cat])||$name===''||mb_strlen($name)>100||preg_match('/[<>"]/',$name))throw new RuntimeException("Invalid subcategory in $cat");
            if(count(array_filter($subs,fn($o)=>strcasecmp(trim((string)$o['name']),$name)===0))>1)throw new RuntimeException("Duplicate subcategory in $cat");
            $db=(int)($x['db']??0);$on=(int)!empty($x['active']);
            if($db)db_exec('UPDATE subcategories SET category_id=?,name=?,is_active=?,display_order=? WHERE subcategory_id=?',[$ids[$cat],$name,$on,$n,$db]);
            else{db_exec('INSERT INTO subcategories(category_id,name,is_active,display_order) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE subcategory_id=LAST_INSERT_ID(subcategory_id)',[$ids[$cat],$name,$on,$n]);$db=(int)db_insert_id();}
            $map[$x['id']]=$db;$kept[]=$db;setting_save('subextra_'.$db,category_extra($x));
        }
        // delete only rows this page had loaded and then removed, and never one that products still use
        foreach(array_diff(array_map('intval',$in['known']),$kept) as $gone){
            if(db_row('SELECT product_id FROM products WHERE subcategory_id=? LIMIT 1',[$gone]))throw new RuntimeException('Subcategory has products');
            db_exec('DELETE FROM subcategories WHERE subcategory_id=?',[$gone]);
        }
        foreach((array)($in['meta']??[]) as $cat=>$m){if(!isset($ids[$cat])||!is_array($m))continue;$m=category_extra($m);setting_save('catmeta_'.$ids[$cat],['name'=>$cat]+$m);}
        admin_log($uid,'updated','category',null,'subcategories');
        header('Content-Type: application/json');echo json_encode((object)$map);
    }catch(Throwable $e){error_log($e->getMessage());http_response_code(409);}
    exit;
}
if($_SERVER['REQUEST_METHOD']==='GET'&&!isset($_GET['legacy'])&&!isset($_GET['edit'])){
    admin_user();
    $clean=fn($v)=>str_replace(['<','>','"'],'',(string)$v);
    $tax=[];$S=[];
    foreach(db_all('SELECT category_name FROM categories') as $c)$tax[$c['category_name']]=[];
    foreach(['Footwear','Bags','Travel','Tech','Furniture','Books'] as $c)$tax[$c]??=[];
    if(db_all("SHOW TABLES LIKE 'subcategories'"))foreach(db_all('SELECT s.*,c.category_name FROM subcategories s JOIN categories c ON c.category_id=s.category_id ORDER BY s.display_order,s.name') as $r){
        $tax[$r['category_name']][]=['id'=>'s'.$r['subcategory_id'],'name'=>$clean($r['name']),'active'=>(bool)$r['is_active']]+array_intersect_key(setting_json('subextra_'.$r['subcategory_id']),['desc'=>1,'img'=>1,'updated'=>1]);$S['s'.$r['subcategory_id']]=(int)$r['subcategory_id'];
    }
    // No subcategory rows yet (table missing or empty): show the same lists the storefront category pages use.
    if(!array_filter($tax)){
        foreach(['Tech'=>'tech','Footwear'=>'footwear','Bags'=>'bags','Travel'=>'travel','Books'=>'books','Furniture'=>'furniture'] as $cn=>$sl){
            $f=__DIR__.'/../app/data/categories/'.$sl.'.json';
            $d=is_file($f)?json_decode((string)file_get_contents($f),true):null;
            if(!is_array($d)||!isset($tax[$cn]))continue;
            $first=reset($d);
            foreach((array)($first['sub']??[]) as $n)$tax[$cn][]=['id'=>trim(preg_replace('/[^a-z0-9]+/','-',strtolower(str_replace('&','and',$cn.' '.$n))),'-'),'name'=>$clean($n),'active'=>true];
        }
    }
    $products=[];
    foreach(db_all('SELECT p.*,c.category_name,COUNT(v.variant_id) vars,COALESCE(SUM((SELECT SUM(l.stock_quantity) FROM variant_location_stock l WHERE l.variant_id=v.variant_id)),0) stock FROM products p JOIN categories c ON c.category_id=p.category_id LEFT JOIN product_variants v ON v.product_id=p.product_id GROUP BY p.product_id,c.category_name') as $n=>$p)
        $products[]=['i'=>$n,'name'=>$clean($p['product_name']),'cat'=>$p['category_name'],'sku'=>'','price'=>(float)$p['price'],'vars'=>(int)$p['vars'],'stock'=>(int)$p['stock'],'status'=>$p['is_active']?'active':'inactive','subId'=>!empty($p['subcategory_id'])?'s'.$p['subcategory_id']:'','brand'=>$clean($p['brand']??''),'desc'=>'','upd'=>strtotime($p['updated_at'])*1000,'created'=>strtotime($p['created_at'])*1000,
            'img'=>category_image((string)db_val('SELECT i.image_url FROM product_images i JOIN product_variants v ON v.variant_id=i.variant_id WHERE v.product_id=? ORDER BY i.is_primary DESC,i.display_order LIMIT 1',[$p['product_id']]))];
    $meta=setting_json('category_meta');
    $shop=['Footwear'=>'sneakers','Bags'=>'handbags','Travel'=>'travel','Tech'=>'tech','Furniture'=>'furniture','Books'=>'books'];
    foreach(db_all('SELECT c.category_id,c.category_name,c.image_url,MAX(p.updated_at) u FROM categories c LEFT JOIN products p ON p.category_id=c.category_id GROUP BY c.category_id,c.category_name,c.image_url') as $c){
        $n=$c['category_name'];$m=array_merge($meta[$n]??[],setting_json('catmeta_'.$c['category_id']));unset($m['name']);
        if(!isset($m['img']))$m['img']=category_image((string)$c['image_url'])?:(isset($shop[$n])?'../assets/images/categories/cat-'.$shop[$n].'.png':'');
        if(empty($m['updated'])&&$c['u'])$m['updated']=strtotime($c['u'])*1000;
        $meta[$n]=$m+['active'=>true,'desc'=>''];
    }
    $f=JSON_HEX_TAG|JSON_HEX_AMP|JSON_INVALID_UTF8_SUBSTITUTE;
    $pre='<script>localStorage.setItem("paila.taxonomy",'.json_encode(json_encode(['v'=>2,'cats'=>$tax,'meta'=>(object)$meta],$f),$f).');localStorage.setItem("paila.products.v2",'.json_encode(json_encode($products,$f),$f).');var SID='.json_encode((object)$S,$f).',LAST=null;'
        .'function pailaSaveTax(t){var c={};Object.keys(t.cats).forEach(function(k){c[k]=t.cats[k].map(function(s){return{id:s.id,db:SID[s.id]||0,name:s.name,active:s.active,desc:s.desc,img:s.img,updated:s.updated};});});var j=JSON.stringify([c,t.meta||{}]);if(j===LAST)return true;'
        .'var x=new XMLHttpRequest();x.open("POST","categories.php",false);x.send(new URLSearchParams({taxonomy:JSON.stringify({cats:c,known:Object.values(SID),meta:t.meta||{}}),csrf_token:'.json_encode(admin_csrf_token(),$f).'}));'
        .'if(x.status!==200){alert("Could not save. Refresh and try again.");return false;}SID=JSON.parse(x.responseText);LAST=j;return true;}</script>';
    $html=file_get_contents(__DIR__.'/ui/categories.html');
    $swap=['var TAX=(function(){'=>'var TAX=(function(){',
        'function refreshCats(){ CATS={};'=>'function refreshCats(){ if(!pailaSaveTax(TAX)) return false; CATS={};',
        'if(Array.isArray(a)&&a.length){ D.length=0;'=>'if(Array.isArray(a)){ D.length=0;'];
    foreach($swap as $from=>$to){if(substr_count($html,$from)!==1){http_response_code(500);exit('Categories page template changed; data not connected.');}$html=str_replace($from,$to,$html);}
    $at=strrpos(substr($html,0,strpos($html,'var TAX=(function(){')),'<script');
    echo substr_replace($html,$pre,$at,0);exit;
}
 $u=admin_user(); 
if($_SERVER['REQUEST_METHOD']==='POST'){ admin_require_csrf(); $id=request_int('category_id'); $name=trim($_POST['category_name']??''); $slug=strtolower(trim(preg_replace('/[^a-z0-9]+/i','-',$_POST['slug']??$name),'-')); if($name===''||$slug===''){admin_flash('error','Name and slug are required.');admin_redirect('categories.php');}
try { if(($_POST['action']??'')==='save'){ $params=[$name,$slug,trim($_POST['description']??''),trim($_POST['image_url']??''),(int)!empty($_POST['is_active']),(int)($_POST['display_order']??0)]; if($id){$params[]=$id;db_exec('UPDATE categories SET category_name=?,slug=?,description=?,image_url=?,is_active=?,display_order=? WHERE category_id=?', $params);admin_log((int)$u['user_id'],'updated','category',$id,$name);}else{db_exec('INSERT INTO categories(category_name,slug,description,image_url,is_active,display_order) VALUES(?,?,?,?,?,?)', $params);$id=(int)db_insert_id();admin_log((int)$u['user_id'],'created','category',$id,$name);} admin_flash('success','Category saved.'); }
elseif(($_POST['action']??'')==='toggle'){ db_exec('UPDATE categories SET is_active=1-is_active WHERE category_id=?', [$id]);admin_log((int)$u['user_id'],'changed visibility','category',$id);admin_flash('success','Category visibility updated.');} }catch(Throwable $e){admin_flash('error','Could not save category. Check that the name and slug are unique.');} admin_redirect('categories.php'); }
$edit=(int)($_GET['edit']??0);$editing=null;if($edit){$editing=db_row('SELECT * FROM categories WHERE category_id=?',[$edit]);} $cats=db_all('SELECT c.*,(SELECT COUNT(*) FROM products p WHERE p.category_id=c.category_id) product_count FROM categories c ORDER BY c.display_order,c.category_name'); admin_header(admin_page_title('Categories'),'categories'); ?>
<div class="content"><div class="grid split"><section class="card"><div class="section-head"><h2>Product categories</h2><span class="muted"><?=count($cats)?> categories</span></div><div class="table-wrap"><table><thead><tr><th>Category</th><th>Products</th><th>Visibility</th><th></th></tr></thead><tbody><?php foreach($cats as $c):?><tr><td><strong><?=h($c['category_name'])?></strong><br><small class="muted">/<?=h($c['slug']??'')?></small></td><td><?=$c['product_count']?></td><td><span class="badge"><?=$c['is_active']?'Visible':'Hidden'?></span></td><td class="actions"><a class="link-button" href="categories.php?edit=<?=$c['category_id']?>">Edit</a><form method="post"><input type="hidden" name="csrf_token" value="<?=admin_csrf_token()?>"><input type="hidden" name="category_id" value="<?=$c['category_id']?>"><input type="hidden" name="action" value="toggle"><button class="link-button danger">Toggle</button></form></td></tr><?php endforeach;?></tbody></table></div></section><section class="card"><h2 style="margin-top:0"><?= $editing?'Edit category':'New category' ?></h2><form method="post" class="form-grid"><input type="hidden" name="csrf_token" value="<?=admin_csrf_token()?>"><input type="hidden" name="action" value="save"><input type="hidden" name="category_id" value="<?=$editing['category_id']??0?>"><label>Name<input name="category_name" required value="<?=h($editing['category_name']??'')?>"></label><label>Slug<input name="slug" value="<?=h($editing['slug']??'')?>"></label><label class="full">Description<textarea name="description"><?=h($editing['description']??'')?></textarea></label><label class="full">Image path or URL<input name="image_url" value="<?=h($editing['image_url']??'')?>"></label><label>Homepage order<input type="number" min="0" name="display_order" value="<?=h((string)($editing['display_order']??0))?>"></label><label><span>Visible publicly</span><input type="checkbox" name="is_active" <?=!$editing||$editing['is_active']?'checked':''?>></label><div class="full"><button class="button">Save category</button> <?php if($editing):?><a class="link-button" href="categories.php">Cancel</a><?php endif;?></div></form></section></div></div><?php admin_footer();
