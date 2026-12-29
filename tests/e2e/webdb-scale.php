<?php
// Only the disposable MariaDB fixture on a local socket is supported.
require __DIR__.'/../../Services/WebAppQuery.php';
if (PHP_SAPI!=='cli' || getenv('STUDIO_TEST_SOCKET')!=='/tmp/gw-evolve-db/mysql.sock') exit(1);
$db=new PDO('mysql:unix_socket='.getenv('STUDIO_TEST_SOCKET').';dbname=g_session;charset=utf8mb4',get_current_user(),'',
    [PDO::ATTR_EMULATE_PREPARES=>false]);
$db->beginTransaction();
try {
    $db->exec("INSERT INTO web_database_records(id,database_id,creator_id) SELECT seq+100000,3,1 FROM seq_1_to_100000");
    $db->exec("INSERT INTO web_database_record_data(record_id,field_id,value) SELECT seq+100000,5,seq FROM seq_1_to_100000");
    $db->exec("INSERT INTO web_database_relations(source_record_id,source_field_id,target_record_id,target_database_id)
        SELECT seq+100000,4,2,2 FROM seq_1_to_100000");
    $q=new Services\WebAppQuery($db,1,true);
    $path=[['db'=>3,'columns'=>[5],'filter'=>['field'=>0,'op'=>'>=','value'=>'199001']],
        ['db'=>2,'columns'=>[3],'parent'=>0,'kind'=>'forward','left'=>4],
        ['db'=>1,'columns'=>[1],'parent'=>1,'kind'=>'forward','left'=>2]];
    foreach([0,5] as $key) {
        $path[0]['filter']=['field'=>$key,'op'=>'>=','value'=>$key?'99001':'199001'];
        $times=[];
        for ($i=0;$i<5;$i++) {
            $start=hrtime(true);
            $rows=$q->run($path)['rows'];
            $times[]=round((hrtime(true)-$start)/1e6,1);
            if(count($rows)!==1000 || $rows[999][5]!=='青空商事' || array_sum(array_column($rows,1))!==99500500) throw new RuntimeException('Wrong result');
        }
        echo "100000 lines, 3 nodes, filter $key, ms ",json_encode($times),"\n";
    }
    unset($path[0]['filter']);
    try { $q->run($path); throw new RuntimeException('Missing result limit'); }
    catch(LengthException $e) {echo "Limit OK\n";}
} finally {
    $db->rollBack();
}
