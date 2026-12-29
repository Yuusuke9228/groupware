<?php
if(PHP_SAPI!=='cli'||getenv('STUDIO_TEST_SOCKET')!=='/tmp/gw-evolve-db/mysql.sock'||ini_get('pdo_mysql.default_socket')!==getenv('STUDIO_TEST_SOCKET'))exit(1);
spl_autoload_register(function($c){
    $f=__DIR__.'/../../'.str_replace('\\','/',$c).'.php';
    if(is_file($f))require_once $f;
});
$db=Core\Database::getInstance();
if($db->fetch('SELECT DATABASE() n')['n']!=='g_session')exit(2);
$q=new Services\WebAppQuery($db->getConnection(),1,true);
$visible=array_column($db->fetchAll("SELECT * FROM web_database_apps WHERE owner_id=1 OR shared=1"),null,'id');
$apps=[];
foreach($visible as $id=>$a)if(preg_match('/^\[Studio\] (得意先別|自由配置)/u',$a['name'],$m))$apps[$m[1]]=$id;
if(count($apps)!==2)throw new RuntimeException();
$start=microtime(true);
$times=[];$total=0;$pages=0;
$path=tempnam(sys_get_temp_dir(),'pdfcheck');
try{
    for($i=0;$i<1000;$i++){
        $id=$apps[$i%2?'得意先別':'自由配置'];
        $def=json_decode($visible[$id]['definition'],true);
        $def['report']['title']='Batch-'.$i;
        if(!empty($def['report']['free']))$def['report']['blocks'][0]['label']='Batch-'.$i;
        $t=hrtime(true);
        $bytes=Services\StudioPdf::authorized($def,$q,$visible,$id,false)->pdf();
        $times[]=(hrtime(true)-$t)/1e6;
        $total+=strlen($bytes);
        file_put_contents($path,$bytes);
        $text=shell_exec('pdftotext -layout '.escapeshellarg($path).' -');
        if(substr_count($text,"\f")!==3||!str_contains($text,'TS-001')||!str_contains($text,'TS-002')||
            !str_contains($text,'Batch-'.$i)||!str_contains($text,'78,000'))throw new RuntimeException("Mismatch $i");
        $pages+=3;
        if($i%100===99)echo ($i+1)." verified\n";
    }
    sort($times);
    echo json_encode(['pages'=>$pages,'totalBytes'=>$total,'peakBytes'=>memory_get_peak_usage(true),'wallSec'=>microtime(true)-$start,
        'renderMs'=>array_sum($times),'p50'=>$times[499],'p95'=>$times[949],'p99'=>$times[989]]).PHP_EOL;
}finally{unlink($path);}
