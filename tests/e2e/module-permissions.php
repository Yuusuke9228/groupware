<?php
// Exercise the common policy without changing any persistent configuration.
if(PHP_SAPI!=='cli'||ini_get('pdo_mysql.default_socket')!=='/tmp/gw-evolve-db/mysql.sock')exit(1);
require __DIR__.'/../bootstrap.php';
$db=Core\Database::getInstance();
$count=0;
$db->beginTransaction();
try{
    foreach(['admin','manager','user'] as $role){
        $u=$db->fetch("SELECT id,role FROM users WHERE role=? AND status='active' LIMIT 1",[$role]);
        if(!$u)throw new RuntimeException('Missing role');
        foreach(array_keys(Core\FeatureGate::modules()) as $module){
            foreach([[0,1,1],[1,0,1],[1,1,0],[1,1,1],[1,null,null]] as [$enabled,$access,$create]){
                foreach(['enabled'=>$enabled,'create_roles'=>'admin,manager'] as $key=>$value){
                    $db->execute('INSERT INTO settings(setting_key,setting_value) VALUES(?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)',["feature_{$module}_{$key}",$value]);
                }
                $db->execute('INSERT INTO module_user_permissions(module_key,user_id,can_access,can_create) VALUES(?,?,?,?)
                    ON DUPLICATE KEY UPDATE can_access=VALUES(can_access),can_create=VALUES(can_create)',[$module,$u['id'],$access,$create]);
                $gate=new Core\FeatureGate();
                $read=$role==='admin'||($enabled&&$access!==0);
                $write=$role==='admin'||($read&&($create===1||($create===null&&$role==='manager')));
                if($gate->canAccess($module,$u)!==$read||$gate->canCreate($module,$u)!==$write)throw new RuntimeException("$module $role mismatch");
                ++$count;
            }
        }
    }
}finally{$db->rollBack();}
echo "$count policies / ".count(Core\FeatureGate::modules())." modules OK\n";
