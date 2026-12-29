<?php
if(PHP_SAPI!=='cli')exit(1);
date_default_timezone_set('Asia/Tokyo');
spl_autoload_register(function($class){
    $path=__DIR__.'/../'.str_replace('\\','/',$class).'.php';
    if(is_file($path)) require_once $path;
});
$db=Core\Database::getInstance();
if(!$db->fetch("SELECT GET_LOCK('teamspace_studio_pdf',0) ok")['ok']) exit;
$now=new DateTimeImmutable();
$stamp=$now->format('Y-m-d H:i:s');
$db->execute('UPDATE studio_jobs SET result=NULL WHERE result IS NOT NULL AND generated_at<?',[$now->modify('-7 days')->format('Y-m-d H:i:s')]);
$jobs=$db->fetchAll("SELECT j.*,a.owner_id,a.definition,u.role,u.status,u.email FROM studio_jobs j
    JOIN web_database_apps a ON j.app_id=a.id AND j.revision=a.revision JOIN users u ON a.owner_id=u.id
    WHERE j.next_run<=? AND j.state<>'failed' ORDER BY j.next_run LIMIT 5",[$stamp]);
$errors=0;
foreach($jobs as $job){
    $id=$job['app_id'];
    try{
        $user=['id'=>(int)$job['owner_id'],'role'=>$job['role']];
        if($job['status']!=='active'||!(new Core\FeatureGate())->canCreate('webdatabase',$user))throw new RuntimeException();
        $query=new Services\WebAppQuery($db->getConnection(),$user['id'],$user['role']==='admin');
        $def=json_decode($job['definition'],true,512,JSON_THROW_ON_ERROR);
        $visible=[];
        foreach($db->fetchAll('SELECT id,definition FROM web_database_apps WHERE owner_id=? OR shared=1',[$user['id']]) as $app){
            $nodes=json_decode($app['definition'],true)['nodes'];
            if(!array_diff(array_column($nodes,'db'),array_keys($query->catalog())))$visible[$app['id']]=$app;
        }
        $signature=$job['signature_mode']??'';
        if($signature!=='' && $user['role']!=='admin')throw new RuntimeException();
        $background=json_decode($job['background']??'[]',true,16,JSON_THROW_ON_ERROR);
        $bytes=Services\StudioPdf::authorized($def,$query,$visible,(int)$id,$job['locale']==='en')->pdf(null,$background,$signature);
        if(strlen($bytes)>3000000)throw new LengthException();
        $due=new DateTimeImmutable($job['next_run']);
        $interval=match($job['cadence']){
            'day'=>'+1 day','week'=>'+1 week','month'=>'+1 month','once'=>null
        };
        if($interval)while($due<=$now)$due=$due->modify($interval);
        $next=$interval?$due->format('Y-m-d H:i:s'):'9999-12-31 00:00:00';
        $saved=$db->query("UPDATE studio_jobs SET next_run=?,state='ready',generated_at=?,result=? WHERE app_id=? AND revision=? AND next_run=? AND generation <=> ?",
            [$next,$stamp,$bytes,$id,$job['revision'],$job['next_run'],$job['generation']]);
        if(!$saved->rowCount())continue;
        if(!empty($job['mail_owner'])){
            if($user['role']!=='admin')throw new RuntimeException();
            try{
                (new Core\Mailer())->send($job['email'],'TeamSpace PDF #'.$id,
                    $job['locale']==='en'?'Scheduled report attached.':'予約帳票を添付しました。',false,$bytes);
            }catch(Throwable $mailError){
                $db->execute("UPDATE studio_jobs SET state='mail_error' WHERE app_id=? AND revision=? AND generated_at=? AND generation <=> ?",[$id,$job['revision'],$stamp,$job['generation']]);
                throw $mailError;
            }
        }
        echo "Report $id ready\n";
    }catch(Throwable $e){
        $errors++;
        $db->execute("UPDATE studio_jobs SET state='failed',result=NULL WHERE app_id=? AND revision=? AND next_run=? AND generation <=> ?",[$id,$job['revision'],$job['next_run'],$job['generation']]);
        fwrite(STDERR,"Report $id failed: ".get_class($e)."\n");
    }
}
try {
    $errors += Services\InsightWorker::process($db);
} catch (Throwable $e) {
    fwrite(STDERR, "Insight worker failed: ".get_class($e)."\n");
    $errors++;
}
exit($errors?1:0);
