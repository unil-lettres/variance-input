<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
if (config('app.env') !== 'local' || config('database.connections.mysql.host') !== 'mariadb'
    || config('database.connections.mysql.database') !== 'variance_lane' || DB::table('users')->count() !== 0) throw new RuntimeException('Wrong fixture database');
$base = DB::table('comparisons as c')->join('versions as s','s.id','=','c.source_id')->join('versions as t','t.id','=','c.target_id')
    ->join('works as w','w.id','=','s.work_id')->join('authors as a','a.id','=','w.author_id')
    ->where('a.folder','lane_fixture')->where('w.folder','reader_fixture')->where('c.folder','v1-v2')
    ->where('s.folder','v1')->where('t.folder','v2')->whereColumn('t.work_id','w.id')->get(['c.source_id','c.target_id']);
if ($base->count() !== 1) throw new RuntimeException('Wrong fixture identity');
$folder = 'v1-v2-preview';
$snapshot = function () use ($folder): array {
    return ['comparisons'=>DB::table('comparisons')->where('folder',$folder)->orderBy('id')->get()->toArray(),
        'chapters'=>DB::table('chapters')->where('folder',$folder)->orderBy('id')->get()->toArray()];
};
$mode = $argv[1] ?? '';
$result = DB::transaction(function () use ($mode,$snapshot,$folder,$base,$argv) {
    $current = $snapshot();
    $hash = hash('sha256', json_encode($current));
    if ($mode === 'preflight' || $mode === 'apply') {
        if ($current !== ['comparisons'=>[], 'chapters'=>[]]) throw new RuntimeException('Fixture rows already exist');
        if ($mode === 'preflight') return ['empty'=>true];
        $now = now();
        DB::table('comparisons')->insert(['source_id'=>$base[0]->source_id, 'target_id'=>$base[0]->target_id,
            'folder'=>$folder,'number'=>2,'prefix_label'=>'Local navigation demo','publication_scope'=>'prod',
            'is_legacy'=>false,'created_at'=>$now,'updated_at'=>$now]);
        $parent = null;
        for ($i=0; $i<2; $i++) {
            $id = DB::table('chapters')->insertGetId(['folder'=>$folder, 'level'=>$i===0?'1':'1.1',
                'chapter_parent'=>$parent, 'label_source'=>$i===0?'Au bord du lac':'La promenade continue',
                'label_target'=>$i===0?'À la gare':'Le voyage reprend', 'start_line_source'=>'1','start_line_target'=>'1',
                'id_tome_source'=>$i,'id_tome_target'=>$i,'created_at'=>$now,'updated_at'=>$now]);
            $parent = $id;
        }
        $current = $snapshot();
    } elseif (in_array($mode,['verify','restore'],true)) {
        if (!hash_equals($argv[2] ?? '',$hash) || count($current['comparisons'])!==1 || count($current['chapters'])!==2) throw new RuntimeException('Fixture rows changed; stop for review');
        if ($mode === 'restore') {
            DB::table('chapters')->whereIn('id',array_column($current['chapters'],'id'))->delete();
            DB::table('comparisons')->where('id',$current['comparisons'][0]->id)->delete();
            return ['restored'=>true,'remaining'=>$snapshot()];
        }
    } else throw new RuntimeException('Unknown fixture action');
    return ['comparisonId'=>$current['comparisons'][0]->id,'chapterIds'=>array_column($current['chapters'],'id'),
        'databaseSha256'=>hash('sha256',json_encode($current))];
});
echo json_encode($result,JSON_UNESCAPED_UNICODE)."\n";
