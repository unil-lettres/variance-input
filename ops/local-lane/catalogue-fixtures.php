<?php
// Add synthetic review data only to the isolated refactor lane, once.
require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use App\Services\PublicCatalogueStorage;
if (config('app.env') !== 'local' || config('database.connections.mysql.host') !== 'mariadb'
    || config('database.connections.mysql.database') !== 'variance_lane'
    || trim(file_get_contents(storage_path('app/private/lane-identity.txt'))) !== 'reader-refactor') {
    throw new RuntimeException('Not the isolated refactor fixture database');
}
$receipt = storage_path('app/private/catalogue-fixtures.json');
if (is_file($receipt)) { echo file_get_contents($receipt); exit; }
if (DB::table('users')->count() || DB::table('authors')->count() !== 1 || DB::table('works')->count() !== 1
    || DB::table('authors')->value('folder') !== 'lane_fixture') {
    throw new RuntimeException('Expected untouched synthetic baseline; refusing to add fixtures');
}
if (!is_file('/var/www/variance/uploads/pdf/catalogue-demo.pdf')) { throw new RuntimeException('Missing synthetic notice'); }
$paths = [];
try {
    $result = DB::transaction(function () use (&$paths) {
        $now = date('Y-m-d H:i:s'); $authors = [];
        foreach (['Camille Démonstration', 'Alexandre Exemple au nom composé très long', 'Zoé Réécriture', 'Émile Allographie'] as $i => $name) {
            $authors[] = DB::table('authors')->insertGetId(['name'=>$name, 'folder'=>'catalogue_demo_'.$i, 'order'=>$i+2, 'is_legacy'=>false, 'created_at'=>$now, 'updated_at'=>$now]);
        }
        for ($i=0; $i<47; $i++) {
            $author = $i>=42 ? 3 : $i%3; $folder='work_'.$i;
            $title = $i===0 ? 'Une œuvre au titre particulièrement long, pour la lecture (1890–1898)' : 'Œuvre de démonstration '.($i+1).($i%5===0 ? '' : ' ('.(1900+$i).')');
            if ($i>=44) $title='HIDDEN DRAFT '.$i;
            $w=DB::table('works')->insertGetId(['author_id'=>$authors[$author], 'title'=>$title, 'short_title'=>'demo'.$i, 'folder'=>$folder, 'desc'=>'<p>Contenu entièrement synthétique pour la revue du catalogue.</p>', 'image_url'=>'catalogue-demo.svg', 'pdf_url'=>$i%3===0?'catalogue-demo.pdf':null, 'is_legacy'=>false, 'catalog_group'=>$i>=42?'allographic':'main', 'created_at'=>$now, 'updated_at'=>$now]);
            $versions=[];
            foreach (['v1','v2'] as $v) $versions[]=DB::table('versions')->insertGetId(['work_id'=>$w,'name'=>$i===0?'Une édition au libellé très long, avec accents et ponctuation — '.$v:$v,'folder'=>$v,'is_legacy'=>false,'pagination_done'=>false,'created_at'=>$now,'updated_at'=>$now]);
            DB::table('comparisons')->insertGetId(['source_id'=>$versions[0],'target_id'=>$versions[1],'folder'=>'v1-v2','number'=>1,'prefix_label'=>null,'publication_scope'=>$i===44||$i===45?'dev':'prod','is_legacy'=>false,'created_at'=>$now,'updated_at'=>$now]);
            if ($i===44) continue; // Draft without a mirror.
            $dir='/var/www/variance/uploads/catalogue_demo_'.$author.'/'.$folder.'/v1-v2';
            if (file_exists($dir)) throw new RuntimeException('Unexpected fixture path');
            mkdir($dir,0775,true);
            foreach (PublicCatalogueStorage::COMPONENTS as $file) {
                if ($i===46 && $file==='target.xhtml') continue; // Incomplete publication.
                $path=$dir.'/'.$file; $paths[]=$path;
                file_put_contents($path,'<div><p>Texte synthétique de démonstration — '.$file.'</p></div>');
            }
        }
        return ['synthetic'=>true,'authorsAdded'=>4,'worksAdded'=>47,'publicMainIncludingBaseline'=>43,'publicAllographic'=>2,'hiddenCases'=>3,'usersCreated'=>0];
    });
} catch (Throwable $e) {
    foreach ($paths as $path) unlink($path);
    throw $e;
}
file_put_contents($receipt,json_encode($result,JSON_PRETTY_PRINT)."\n");
echo file_get_contents($receipt);
