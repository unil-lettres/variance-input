<?php
require '/var/www/html/vendor/autoload.php';
$app=require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
if(config('app.env')!=='local'||config('database.connections.mysql.host')!=='mariadb'||config('database.connections.mysql.database')!=='variance_lane'){exit(41);}
if(DB::table('authors')->count()||DB::table('users')->count()){throw new RuntimeException('Fixture initialization requires empty editorial tables');}
$lane=$argv[1];
if(!in_array($lane,['production-maintenance','reader-refactor'],true)){exit(42);}
$now=date('Y-m-d H:i:s');
$a=DB::table('authors')->insertGetId(['name'=>'Lane fixture','folder'=>'lane_fixture','order'=>1,'is_legacy'=>false,'created_at'=>$now,'updated_at'=>$now]);
$w=DB::table('works')->insertGetId(['author_id'=>$a,'title'=>'Reader fixture (1900)','short_title'=>'lane','folder'=>'reader_fixture','desc'=>'Synthetic local infrastructure fixture','is_legacy'=>false,'catalog_group'=>'main','created_at'=>$now,'updated_at'=>$now]);
$ids=[];
foreach(['v1','v2'] as $v){$ids[]=DB::table('versions')->insertGetId(['work_id'=>$w,'name'=>$v,'folder'=>$v,'is_legacy'=>false,'pagination_done'=>false,'created_at'=>$now,'updated_at'=>$now]);}
$c=DB::table('comparisons')->insertGetId(['source_id'=>$ids[0],'target_id'=>$ids[1],'folder'=>'v1-v2','number'=>1,'prefix_label'=>'Synthetic comparison','publication_scope'=>'prod','is_legacy'=>false,'created_at'=>$now,'updated_at'=>$now]);
foreach(['/var/www/variance/uploads/lane_fixture/reader_fixture/v1-v2',storage_path('app/public/uploads/lane_fixture/reader_fixture/comparisons/'.$c)] as $dir){
 if(!is_dir($dir)){mkdir($dir,0775,true);}
 foreach(['source','target','d','i','r','s'] as $part){file_put_contents($dir.'/'.$part.'.xhtml','<div><p id="'.$part.'-1">Synthetic '.$part.' — '.$lane.' — texte français.</p></div>');}
}
file_put_contents(storage_path('app/private/lane-identity.txt'),$lane);
file_put_contents('/var/www/variance/uploads/lane-identity.txt',$lane);
echo json_encode(['lane'=>$lane,'data'=>'synthetic-only','author'=>$a,'work'=>$w,'comparison'=>$c,'usersCreated'=>0])."\n";
