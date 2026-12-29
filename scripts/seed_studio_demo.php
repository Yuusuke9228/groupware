<?php
// Opt-in only. Never replace an existing app or database.
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--demo') exit(1);
require __DIR__.'/../Core/Database.php';
require __DIR__.'/../Services/WebAppQuery.php';
$db=Core\Database::getInstance()->getConnection();
$insert=function($table,$values) use($db) {
    $db->prepare("INSERT INTO $table (".implode(',',array_keys($values)).') VALUES ('.implode(',',array_fill(0,count($values),'?')).')')
        ->execute(array_values($values));
    return (int)$db->lastInsertId();
};
$name='[Studio] 得意先別 売上明細書';
$owner=(int)$db->query("SELECT id FROM users WHERE username='admin' AND role='admin'")->fetchColumn();
if (!$owner) throw new RuntimeException('No demo admin');
$check=$db->prepare('SELECT id FROM web_database_apps WHERE name=?');
$check->execute([$name]);
if ($existing=$check->fetchColumn()) {echo "Existing app $existing\n";exit;}
if ($db->query("SELECT id FROM web_databases WHERE name LIKE '[Studio] %'")->fetchColumn()) throw new RuntimeException('Name conflict');
$db->beginTransaction();
try {
    $make=fn($label)=>$insert('web_databases',['name'=>'[Studio] '.$label,'creator_id'=>$owner,'is_public'=>1]);
    $field=fn($id,$label,$type='text',$target=null,$ref=null)=>$insert('web_database_fields',[
        'database_id'=>$id,'name'=>$label,'type'=>$type,'relation_database_id'=>$target,'relation_field_id'=>$ref]);
    $record=function($id,$values) use ($insert,$owner) {
        $rid=$insert('web_database_records',['database_id'=>$id,'creator_id'=>$owner]);
        foreach($values as $fid=>$value) $insert('web_database_record_data',['record_id'=>$rid,'field_id'=>$fid,'value'=>$value]);
        return $rid;
    };
    $link=fn($src,$field,$dest,$id)=>$insert('web_database_relations',['source_record_id'=>$src,'source_field_id'=>$field,'target_record_id'=>$dest,'target_database_id'=>$id]);
    $customers=$make('得意先');
    $client=$field($customers,'得意先名');
    $orders=$make('売上伝票');
    $no=$field($orders,'伝票番号');
    $date=$field($orders,'売上日','date');
    $customer=$field($orders,'得意先','relation',$customers,$client);
    $lines=$make('明細');
    $item=$field($lines,'品名');
    $qty=$field($lines,'数量','number');
    $price=$field($lines,'単価','currency');
    $order=$field($lines,'伝票','relation',$orders,$no);
    foreach(['青空商事','みなと製作所'] as $i=>$label) {
        $c=$record($customers,[$client=>$label]);
        $o=$record($orders,[$no=>'TS-00'.($i+1),$date=>date('Y-m-d')]);
        $link($o,$customer,$c,$customers);
        for($j=1;$j<=($i?12:2);$j++) {
            $line=$record($lines,[$item=>'部材 '.sprintf('%02d',$j),$qty=>$j,$price=>1000]);
            $link($line,$order,$o,$orders);
        }
    }
    $column=fn($key,$label,$band='line',$format='text')=>compact('key','label','band','format');
    $definition=['nodes'=>[
        ['db'=>$customers,'columns'=>[$client]],
        ['db'=>$orders,'columns'=>[$no,$date],'parent'=>0,'kind'=>'reverse','right'=>$customer],
        ['db'=>$lines,'columns'=>[$item,$qty,$price],'parent'=>1,'kind'=>'reverse','right'=>$order]
    ],'layout'=>['db'=>$customers,'items'=>[['id'=>(string)$client,'label'=>'得意先名','required'=>true,'width'=>6]]],
    'report'=>['title'=>'売上明細書','issuer'=>'TeamSpace Demo','group'=>"1-$orders-0",'detail'=>"2-$lines-0",'limit'=>10,
        'notes'=>'金額は税抜です。','columns'=>[
            $column("0-$customers-$client",'納入先','head'),
            $column("1-$orders-$no",'伝票番号','head'),
            $column("1-$orders-$date",'発行日','head','date'),
            $column("2-$lines-$item",'商品名'),
            $column("2-$lines-$qty",'数量','line','number'),
            $column("2-$lines-$price",'販売単価','line','yen'),
            $column("2-$lines-$qty",'売上高','line','yen')+['factor'=>"2-$lines-$price",'sum'=>true]
        ]]];
    $result=(new Services\WebAppQuery($db,$owner,true))->run($definition['nodes']);
    if(count($result['rows'])!==14) throw new RuntimeException('Join mismatch');
    $id=$insert('web_database_apps',['name'=>$name,'owner_id'=>$owner,'shared'=>1,'definition'=>json_encode($definition,JSON_THROW_ON_ERROR)]);
    $db->commit();
    echo "Created app $id\n";
} catch(Throwable $e) {
    $db->rollBack();
    throw $e;
}
