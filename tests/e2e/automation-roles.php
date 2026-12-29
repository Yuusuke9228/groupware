<?php
if(PHP_SAPI!=='cli'||ini_get('pdo_mysql.default_socket')!=='/tmp/gw-evolve-db/mysql.sock')exit(1);
require __DIR__.'/../bootstrap.php';
$db=Core\Database::getInstance();
$jobs=new Models\AutomationJob();
$db->beginTransaction();
try{
    foreach(['admin','manager','user'] as $role){
        $u=$db->fetch('SELECT id FROM users WHERE role=? LIMIT 1',[$role]);
        if(!$u)throw new RuntimeException('Missing role');
        $id=$jobs->create(['name'=>'QA role','job_type'=>'periodic_report'],$u['id']);
        $contains=fn($user,$admin)=>in_array($id,array_column($jobs->getAll($user,$admin),'id'));
        if(!$id||!$contains($u['id'],false)||$contains(-1,false)||!$contains(1,true)
            ||$jobs->toggle($id,false,-1,false)||!$jobs->toggle($id,false,$u['id'])
            ||$jobs->getById($id)['is_active']||!$jobs->toggle($id,true,1,true))throw new RuntimeException('Permission mismatch');
        echo "$role: create, read, own toggle and admin override OK\n";
    }
}finally{$db->rollBack();}
