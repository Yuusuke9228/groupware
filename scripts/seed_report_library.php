<?php
// Explicit demo install only. Each template is a normal editable app, not a rendered document.
if (PHP_SAPI!=='cli' || ($argv[1]??'')!=='--demo') exit(1);
foreach(['Core/Database','Services/WebAppQuery','Services/StudioDefinition'] as $file) require_once __DIR__.'/../'.$file.'.php';
$db=Core\Database::getInstance()->getConnection();
$owner=(int)$db->query("SELECT id FROM users WHERE username='admin' AND role='admin'")->fetchColumn();
if (!$owner) throw new RuntimeException('No demo admin');
$specs=[
 ['見積書','見積先','青空商事','品目,数量,見積単価','制御盤,2,125000;配線,5,3500','見積金額','有効期限：発行後30日 / 金額は税抜'],
 ['注文書','発注先','みなと製作所','部材,発注数,単価','端子,60,20;ケーブル,20,550','発注額','納入場所：第1倉庫'],
 ['納品書','納品先','青空商事','品名,注文数,納品数','制御盤,2,2;ケーブル,5,4','','受領印：________________'],
 ['請求書','請求先','青空商事','内容,数量,税込単価','保守料,1,55000;部品,4,1100','税込請求額','支払条件：翌月末振込 / 消費税率10%'],
 ['領収書','宛名','みなと製作所','但し書き,受領額','修理代,33000','受領額','上記正に領収いたしました。再発行不可（見本）'],
 ['売上明細書','営業所','北陸支店','伝票,数量,単価','S-101,8,2500;S-102,13,3100','売上額','対象：当月売上'],
 ['得意先別売上集計表','集計月','2026-01','得意先,件数,売上額','青空商事,12,360000;みなと製作所,6,185000','売上額','得意先単位の月次実績'],
 ['商品別売上集計表','分類','機械部品','商品,販売数量,単価','軸受,45,580;ボルト,250,15','販売金額','返品を除く'],
 ['在庫一覧表','倉庫','本社倉庫','棚番,品名,在庫数,評価単価','A-01,軸受,40,550;B-02,端子,500,18','評価額','移動平均単価による評価'],
 ['棚卸表','棚卸場所','第2倉庫','品番,帳簿数,実棚数,差異','BR-11,25,24,-1;BR-12,60,60,0','差異','実査者：____________  確認者：____________'],
 ['作業指示書','担当班','組立一班','工程,内容,予定時間（分）','10,配線,60;20,通電検査,25','予定時間（分）','作業前に安全確認を実施'],
 ['製造指示書','製品','制御ユニット','部材,必要数量,現在庫,不足数','基板,6,2,4;筐体,6,6,0','不足数','不足分は購買担当へ手配依頼'],
 ['出荷指示書','配送先','新潟営業所','箱番号,配送便,出荷数','BX-01,午前便,12;BX-02,午後便,8','出荷数','梱包後に二者照合'],
 ['商品ラベル','商品名','制御盤 A型','型番,製造番号,検査','CP-A,2026-001,合格','','取扱注意・上積厳禁'],
 ['バーコードラベル','保管場所','A-01','品番,ロット','TS-001,L2601','','読取後に品番と照合'],
 ['宛名ラベル','郵便番号','100-0001','住所,宛先','東京都千代田区丸の内,青空商事 御中','','親展'],
 ['有給休暇申請書','申請者','見本 太郎','取得日,区分,日数','2026-04-15,終日,1;2026-04-16,午前,0.5','日数','承認欄：____________'],
 ['経費精算書','申請者','見本 花子','日付,費目,支払額','2026-04-01,交通費,1280;2026-04-02,消耗品,2530','支払額','領収書添付：2枚'],
 ['日報','担当者','見本 一郎','開始,終了,作業,時間','09:00,12:00,点検,3;13:00,17:00,部品交換,4','時間','翌日の予定：試運転'],
 ['総合業務帳票','担当部署','製造部','受注,製品,部材,必要量,調達単価','SO-01,A型,基板,10,3000;SO-01,A型,筐体,10,2500','調達金額','受注別の構成部材と調達金額'],
];
$insert=function($table,$values)use($db){
    $stmt=$db->prepare("INSERT INTO $table(".implode(',',array_keys($values)).') VALUES('.implode(',',array_fill(0,count($values),'?')).')');
    $stmt->execute(array_values($values));
    return (int)$db->lastInsertId();
};
$make=fn($name)=>$insert('web_databases',['name'=>'[帳票見本] '.$name,'creator_id'=>$owner,'is_public'=>1]);
$field=fn($id,$name,$type='text',$target=null,$ref=null)=>$insert('web_database_fields',[
    'database_id'=>$id,'name'=>$name,'type'=>$type,'relation_database_id'=>$target,'relation_field_id'=>$ref]);
$add=function($id,$values)use($owner,$insert){
    $rid=$insert('web_database_records',['database_id'=>$id,'creator_id'=>$owner]);
    foreach($values as $fid=>$value)$insert('web_database_record_data',['record_id'=>$rid,'field_id'=>$fid,'value'=>$value]);
    return $rid;
};
$link=fn($src,$fid,$dest,$target)=>$insert('web_database_relations',['source_record_id'=>$src,'source_field_id'=>$fid,'target_record_id'=>$dest,'target_database_id'=>$target]);
$db->beginTransaction();
try {
    $existing=$db->query("SELECT COUNT(*) FROM web_database_apps WHERE name LIKE '[帳票見本] %'")->fetchColumn();
    if($existing==20){$db->rollBack();exit("Already installed\n");}
    if($existing||$db->query("SELECT COUNT(*) FROM web_databases WHERE name LIKE '[帳票見本] %'")->fetchColumn()) throw new RuntimeException('Name conflict');
    $header=$make('伝票');
    $head=[$field($header,'帳票種別'),$field($header,'宛先・担当'),$field($header,'発行日','date'),$field($header,'管理番号')];
    $body=$make('明細');
    $ref=$field($body,'伝票','relation',$header,$head[3]);
    $data=[];
    for($i=1;$i<=5;$i++)$data[]=$field($body,'明細項目'.$i);
    $part=$make('部材台帳');
    $partName=$field($part,'部材');
    $vendor=$field($part,'仕入先');
    $partRef=$field($body,'部材参照','relation',$part,$partName);
    $query=new Services\WebAppQuery($db,$owner,true);
    foreach($specs as $n=>[$title,$caption,$to,$labels,$raw,$sum,$notes]){
        $no=sprintf('DEMO-%02d',$n+1);
        $parent=$add($header,array_combine($head,[$title,$to,date('Y-m-d'),$no]));
        $names=explode(',',$labels);
        $ids=array_slice($data,0,count($names));
        $deep=in_array($n,[11,19],true);
        foreach(explode(';',$raw) as $j=>$line){
            $values=explode(',',$line);
            $id=$add($body,array_combine($ids,$values));
            $link($id,$ref,$parent,$header);
            if($deep){
                $pid=$add($part,[$partName=>$values[$n===11?0:2],$vendor=>$j?'山川工業':'青空部品']);
                $link($id,$partRef,$pid,$part);
            }
        }
        $nodes=[['db'=>$header,'columns'=>$head,'filter'=>['field'=>$head[0],'op'=>'=','value'=>$title]],
            ['db'=>$body,'columns'=>$ids,'parent'=>0,'kind'=>'reverse','right'=>$ref]];
        $columns=[];
        foreach([1=>$caption,2=>'発行日',3=>'管理番号'] as $i=>$label)$columns[]=['key'=>"0-$header-".$head[$i],'label'=>$label,'band'=>'head','format'=>$i===2?'date':'text'];
        foreach($ids as $i=>$fid){
            $label=$names[$i];
            $columns[]=['key'=>"1-$body-$fid",'label'=>$label,'band'=>'line','sum'=>$sum===$label,
                'format'=>preg_match('/単価|金額|額/',$label)?'yen':($sum===$label?'number':'text')];
        }
        if($deep){
            $nodes[]=['db'=>$part,'columns'=>[$vendor],'parent'=>1,'kind'=>'forward','left'=>$partRef];
            $columns[]=['key'=>"2-$part-$vendor",'label'=>'仕入先','band'=>'line','format'=>'text'];
        }
        if($sum!==''&&!in_array($sum,$names,true))$columns[]=['key'=>"1-$body-".$ids[count($ids)-2],'factor'=>"1-$body-".end($ids),'label'=>$sum,'band'=>'line','sum'=>true,'format'=>'yen'];
        $report=['title'=>$title,'issuer'=>'TeamSpace DEMO','group'=>"0-$header-0",'detail'=>"1-$body-0",'columns'=>$columns,'notes'=>$notes,'limit'=>10];
        if(in_array($n,[13,14,15],true)){
            $report['free']=true;
            $report['media']='postcard';
            $base=['font'=>11,'x'=>3,'w'=>66,'h'=>12,'align'=>'left'];
            $report['blocks']=[['kind'=>'label','label'=>$title,'y'=>3]+$base,['kind'=>'field','key'=>$columns[0]['key'],'label'=>$caption.' ','y'=>18]+$base];
            foreach($ids as $i=>$fid)$report['blocks'][]=['kind'=>'field','key'=>"1-$body-$fid",'label'=>$names[$i].' ','y'=>34+$i*14]+$base;
            if($n===14)$report['blocks'][]=['kind'=>'code','key'=>"1-$body-".$ids[0],'y'=>66,'h'=>24]+$base;
            $report['blocks'][]=['kind'=>'label','label'=>$notes,'y'=>98]+$base;
        }
        $def=compact('nodes','report');
        Services\StudioDefinition::validate($def,$query->catalog());
        if(count($query->run($nodes)['rows'])!==count(explode(';',$raw))) throw new RuntimeException('Unexpected join');
        $app=$insert('web_database_apps',['name'=>'[帳票見本] '.$no.' '.$title,'owner_id'=>$owner,'shared'=>1,'definition'=>json_encode($def,JSON_THROW_ON_ERROR)]);
        echo "$app $title\n";
    }
    $db->commit();
} catch(Throwable $e){$db->rollBack();throw $e;}
