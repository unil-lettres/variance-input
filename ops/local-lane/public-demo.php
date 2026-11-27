<?php
// Allowlisted public metadata only; isolated local database, no production IDs reused.
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use App\Services\{PublicComparisonResolver,PublicComparisonContentLoader,PublicReaderMedia};
if(config('app.env')!=='local'||config('database.connections.mysql.host')!=='mariadb'||config('database.connections.mysql.database')!=='variance_lane'
 ||trim(file_get_contents(storage_path('app/private/lane-identity.txt')))!=='reader-refactor'||DB::table('users')->count()!==0)throw new RuntimeException('Not the isolated account-free refactor lane');
$mode=$argv[1]??'';$input=json_decode(file_get_contents('/tmp/variance-public-demo.json'),true,512,JSON_THROW_ON_ERROR);
$columns=[
 'authors'=>['id','name','folder','order','is_legacy'],
 'works'=>['id','author_id','title','short_title','folder','is_legacy','catalog_group'],
 'versions'=>['id','work_id','name','folder','is_legacy'],
 'comparisons'=>['id','source_id','target_id','folder','number','prefix_label','sort_order','publication_scope','is_legacy','created_at','updated_at'],
 'chapters'=>['id','folder','level','chapter_parent','label_source','label_target','start_line_source','start_line_target','id_tome_source','id_tome_target']];
if(array_diff(array_keys($input),array_keys($columns))||count($input['comparisons'])!==5)throw new RuntimeException('Unexpected metadata bundle');
foreach($columns as $table=>$keys){if(!isset($input[$table])||count($input[$table])>2000)throw new RuntimeException('Unbounded metadata');foreach($input[$table] as $row){if(array_diff(array_keys($row),$keys)||!isset($row['id'])||!is_int($row['id']))throw new RuntimeException('Non-public field or invalid identity');if(isset($row['folder'])&&!preg_match('/\A[A-Za-z0-9_-]{1,255}\z/',$row['folder']))throw new RuntimeException('Invalid folder');}}
foreach($input['comparisons'] as $c)if($c['publication_scope']!=='prod')throw new RuntimeException('Not published');
$receiptPath=storage_path('app/private/public-demo-import.json');$digest=hash('sha256',json_encode($input));
$snapshot=function($ids)use($columns){$out=[];foreach($columns as $table=>$unused)$out[$table]=DB::table($table)->whereIn('id',$ids[$table])->orderBy('id')->get()->toArray();return $out;};
$validate=function($ids){$out=[];foreach(DB::table('comparisons')->whereIn('id',$ids['comparisons'])->get() as $c){$v=DB::table('versions')->find($c->source_id);$w=DB::table('works')->find($v->work_id);$a=DB::table('authors')->find($w->author_id);$resolved=app(PublicComparisonResolver::class)->resolve($a->folder,$w->folder,$c->folder);if(!$resolved)throw new RuntimeException('Imported comparison does not resolve');app(PublicComparisonContentLoader::class)->load($resolved);$media=app(PublicReaderMedia::class)->describe($resolved);foreach($media as $m)if($m['state']!=='available')throw new RuntimeException('Imported media unavailable');$out[]=['href'=>'/reader-preview'.$resolved->href,'pages'=>array_map(fn($m)=>$m['count'],$media)];}return $out;};
if(in_array($mode,['preflight','apply'],true)){
 if(is_file($receiptPath))throw new RuntimeException('Import receipt already exists; do not retry');
 foreach(['authors','comparisons','chapters'] as $table)if(DB::table($table)->whereIn('folder',array_column($input[$table],'folder'))->exists())throw new RuntimeException('Existing local folder collision');
 if($mode==='preflight'){echo json_encode(['ready'=>true,'counts'=>array_map('count',$input)]);exit;}
 $result=DB::transaction(function()use($input,$columns,$snapshot,$validate,$digest,$receiptPath){$maps=[];$ids=[];
  foreach($columns as $table=>$unused){$maps[$table]=[];$ids[$table]=[];foreach($input[$table] as $row){$old=$row['id'];unset($row['id']);
   foreach(['author_id'=>'authors','work_id'=>'works','source_id'=>'versions','target_id'=>'versions'] as $field=>$parent)if(isset($row[$field])){$row[$field]=$maps[$parent][$row[$field]]??throw new RuntimeException('Missing imported parent');}
   if($table==='chapters'&&$row['chapter_parent'])$row['chapter_parent']=$maps['chapters'][$row['chapter_parent']]??throw new RuntimeException('Missing chapter parent');
   if($table==='authors')$row['order']=0; // Keep demo works discoverable ahead of synthetic catalogue fixtures.
   if($table==='versions')$row['pagination_done']=false;
   $row['created_at']=$row['created_at']??now();$row['updated_at']=$row['updated_at']??now();
   $new=DB::table($table)->insertGetId($row);$maps[$table][$old]=$new;$ids[$table][]=$new;
  }}
  $views=$validate($ids);$out=['state'=>'prepared','inputSha256'=>$digest,'ids'=>$ids,'rowsSha256'=>hash('sha256',json_encode($snapshot($ids))),'views'=>$views];
  if(file_put_contents($receiptPath,json_encode($out,JSON_PRETTY_PRINT)."\n",LOCK_EX)===false)throw new RuntimeException('Cannot preserve import receipt');
  return $out;
 });
}elseif(in_array($mode,['verify','restore'],true)){
 $result=json_decode(file_get_contents($receiptPath),true,512,JSON_THROW_ON_ERROR);
 if($result['state']!=='prepared'||!hash_equals($result['inputSha256'],$digest)||!hash_equals($result['rowsSha256'],hash('sha256',json_encode($snapshot($result['ids'])))))throw new RuntimeException('Imported rows drifted; stop for review');
 if($mode==='verify')$result['views']=$validate($result['ids']);
 else{DB::transaction(function()use($result){$ids=$result['ids'];
  if(DB::table('works')->whereIn('author_id',$ids['authors'])->whereNotIn('id',$ids['works'])->exists()
   ||DB::table('versions')->whereIn('work_id',$ids['works'])->whereNotIn('id',$ids['versions'])->exists()
   ||DB::table('comparisons')->where(function($q)use($ids){$q->whereIn('source_id',$ids['versions'])->orWhereIn('target_id',$ids['versions']);})->whereNotIn('id',$ids['comparisons'])->exists()
   ||DB::table('chapters')->whereIn('folder',array_column(DB::table('comparisons')->whereIn('id',$ids['comparisons'])->get(['folder'])->toArray(),'folder'))->whereNotIn('id',$ids['chapters'])->exists())throw new RuntimeException('Later rows depend on imported data');
  foreach(['chapters','comparisons','versions','works','authors'] as $table)DB::table($table)->whereIn('id',$ids[$table])->delete();
 });$result['state']='restored';file_put_contents($receiptPath,json_encode($result,JSON_PRETTY_PRINT)."\n",LOCK_EX);}
}else throw new RuntimeException('Unsupported action');
echo json_encode($result,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)."\n";
