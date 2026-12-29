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
$jobs=$db->fetchAll("SELECT j.*,a.owner_id,a.definition,u.role,u.status FROM studio_jobs j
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
        $result=$query->run($def['nodes']);
        Services\StudioDefinition::validate($def,$query->catalog());
        $bytes=(new Services\StudioPdf($def,$result['rows'],$job['locale']==='en'))->pdf();
        if(strlen($bytes)>3000000)throw new LengthException();
        $due=new DateTimeImmutable($job['next_run']);
        $interval=match($job['cadence']){
            'day'=>'+1 day','week'=>'+1 week','month'=>'+1 month','once'=>null
        };
        if($interval)while($due<=$now)$due=$due->modify($interval);
        $next=$interval?$due->format('Y-m-d H:i:s'):'9999-12-31 00:00:00';
        $db->execute("UPDATE studio_jobs SET next_run=?,state='ready',generated_at=?,result=? WHERE app_id=? AND revision=? AND next_run=?",
            [$next,$stamp,$bytes,$id,$job['revision'],$job['next_run']]);
        echo "Report $id ready\n";
    }catch(Throwable $e){
        $errors++;
        $db->execute("UPDATE studio_jobs SET state='failed',result=NULL WHERE app_id=? AND revision=? AND next_run=?",[$id,$job['revision'],$job['next_run']]);
        fwrite(STDERR,"Report $id failed: ".get_class($e)."\n");
    }
}
exit($errors?1:0);
