<?php
namespace Controllers;

use Core\Controller;
use Core\Database;
use Core\FeatureGate;
use Services\WebAppQuery;

final class WebAppController extends Controller
{
    public function studio()
    {
        $gate = new FeatureGate();
        $gate->enforceAccess('webdatabase', $this->auth->user());
        $db = Database::getInstance();
        $uid = (int)$this->auth->id();
        $admin = $this->auth->isAdmin();
        $create = $gate->canCreate('webdatabase', $this->auth->user());
        $query = new WebAppQuery($db->getConnection(), $uid, $admin);
        $catalog = $query->catalog();
        if ($_SERVER['REQUEST_METHOD']==='GET') {
            foreach ($db->fetchAll('SELECT id,database_id,options,required,relation_type FROM web_database_fields') as $field) {
                $dbid=$field['database_id'];
                $fid=$field['id'];
                if (!isset($catalog[$dbid]['fields'][$fid])) continue;
                $catalog[$dbid]['fields'][$fid] += [
                    'options'=>json_decode((string)$field['options'],true) ?: [],
                    'required'=>(bool)$field['required'],'multiple'=>$field['relation_type']!=='one_to_one'
                ];
            }
        }
        $plugins = $installed = $scriptHashes = [];
        $setting = $db->fetch("SELECT setting_value FROM settings WHERE setting_key='studio_plugins'");
        $approved = json_decode($setting['setting_value'] ?? '{}',true) ?: [];
        foreach (glob(__DIR__.'/../public/js/webdb-plugins/*.js') as $path) {
            if (preg_match('/^[a-z0-9-]+\.js$/D', basename($path))) {
                if (is_link($path)) continue;
                $file = basename($path);
                $hash = hash_file('sha256',$path);
                $enabled = ($approved[$file] ?? null) === $hash;
                $installed[$file] = compact('hash','enabled');
                if ($enabled) {
                    $plugins[] = 'webdb-plugins/'.$file;
                    $scriptHashes['webdb-plugins/'.$file] = base64_encode(hex2bin($hash));
                }
            }
        }
        if (empty($_SESSION['studio_token'])) {
            $_SESSION['studio_token'] = bin2hex(random_bytes(32));
        }
        $token = $_SESSION['studio_token'];
        try {
            $apps = $db->fetchAll('SELECT * FROM web_database_apps WHERE owner_id=? OR shared=1 ORDER BY name,id',[$uid]);
        } catch (\PDOException $e) {
            if ($e->getCode() !== '42S02') throw $e;
            http_response_code(503);
            echo 'Apply db/upgrade_20260606_webdb_apps.sql';
            return;
        }
        $visible = [];
        foreach ($apps as $app) {
            $def = json_decode($app['definition'],true);
            if (array_diff(array_column($def['nodes'],'db'),array_keys($catalog))) continue;
            $visible[$app['id']] = $app;
        }
        if ($_SERVER['REQUEST_METHOD']==='GET') {
            $this->view('webdatabase/studio', [
                'title'=>tr_text('アプリスタジオ','App Studio'),
                'scriptHashes'=>$scriptHashes,
                'studio'=>compact('token','catalog','visible','uid','admin','create','installed'),
                'jsFiles'=>array_merge($plugins,['vendor/pdf-lib.min.js','vendor/bwip-js-min.js','studio-functions.js','studio-formula.js','studio-canvas.js','webdb-layout.js','webdb-studio.js'])
            ]);
            return;
        }
        $input = $_POST ?: $this->getRequestBody();
        if (!is_array($input) || !is_string($input['token'] ?? null) || !hash_equals($token,$input['token'])) {
            $this->json(['error'=>tr_text('再読み込みしてください。','Reload the page.')],403);
        }
        if (($input['action'] ?? '') === 'plugins') {
            if (!$admin) $this->json(['error'=>'Forbidden'],403);
            $approved = $input['approved'] ?? null;
            if (!is_array($approved)) $this->json(['error'=>'Invalid selection'],400);
            foreach ($approved as $file=>$hash) {
                if (!isset($installed[$file]) || $installed[$file]['hash'] !== $hash) {
                    $this->json(['error'=>tr_text('ファイルを再確認してください。','Review files again.')],409);
                }
            }
            $db->execute("INSERT INTO settings(setting_key,setting_value) VALUES ('studio_plugins',?)
                ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)",[json_encode($approved)]);
            $this->json(['success'=>true]);
        }
        if (($input['action'] ?? '') === 'record') {
            $root = filter_var($input['db']??null,FILTER_VALIDATE_INT);
            $fields = $input['fields'] ?? [];
            if (!$create || !isset($catalog[$root]) || !is_array($fields)) $this->json(['error'=>'Forbidden'],403);
            foreach ($fields as $key=>$value) {
                $type=$catalog[$root]['fields'][$key]['type']??null;
                if (!$type || in_array($type,['calc','lookup','auto_number','file'],true)
                    || (!is_string($value) && !(is_array($value) && array_is_list($value)
                    && in_array($type,['checkbox','relation'],true) && count(array_filter($value,'is_string'))===count($value)))) {
                    $this->json(['error'=>'Invalid field'],422);
                }
            }
            $result = (new WebDatabaseController())->apiCreateRecord(['id'=>$root],['fields'=>$fields]);
            if (($result['code'] ?? 0) >= 500) $this->json(['error'=>tr_text('登録失敗','Save failed')],500);
            $this->json($result,$result['code'] ?? 200);
        }
        $id = $input['id'] ?? 0;
        $action = $input['action'] ?? '';
        $def = $input['definition'] ?? [];
        $name = is_string($input['name'] ?? null) ? trim($input['name']) : '';
        $shared = !empty($input['shared']);
        $signature=$input['signature']??'';
        if ($signature!=='' && (!is_int($id) || !$admin || !in_array($signature,['demo','certificate'],true)
            || (int)($visible[$id]['owner_id']??0)!==$uid)) $this->json(['error'=>'Forbidden'],403);
        if ($signature==='certificate' && !getenv('TEAMSPACE_PDF_P12')) $this->json(['error'=>tr_text('署名証明書が未設定です','Certificate not configured')],422);
        if (in_array($action,['schedule','cancelJob','jobStatus','fetchJob'],true)) {
            if (!$create || !is_int($id) || (int)($visible[$id]['owner_id']??0)!==$uid) $this->json(['error'=>'Forbidden'],403);
            $revision=(int)$visible[$id]['revision'];
            if (($input['revision']??0)!==$revision) $this->json(['error'=>'Conflict'],409);
            $def=json_decode($visible[$id]['definition'],true);
            if ($action==='cancelJob') {
                $db->execute('DELETE FROM studio_jobs WHERE app_id=? AND revision=?',[$id,$revision]);
                $this->json(['success'=>true]);
            }
            if ($action==='schedule') {
                $cadence=$input['cadence']??null;
                $start=$input['start']??'';
                $zone=new \DateTimeZone('Asia/Tokyo');
                $date=is_string($start)&&preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/D',$start)?\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$start,$zone):false;
                if (!$date || $date->format('Y-m-d\TH:i')!==$start || $date->getTimestamp()<time()-120 || $date->format('Y')>2099 ||
                    !in_array($cadence,['once','day','week','month'],true) || ($cadence==='month'&&$date->format('j')>28)
                    || empty($def['report'][empty($def['report']['free'])?'columns':'blocks'])) {
                    $this->json(['error'=>tr_text('開始日時を確認してください。毎月は28日までです。','Check start time. Monthly runs require day 1-28.')],422);
                }
                try {
                    $background=\Services\ReportSeal::backgrounds($input['background']??[]);
                } catch (\Throwable $e) {
                    $this->json(['error'=>tr_text('予約背景を確認してください','Invalid scheduled background')],422);
                }
                $db->execute("INSERT INTO studio_jobs(app_id,revision,cadence,next_run,locale,mail_owner,background,signature_mode,generation) VALUES(?,?,?,?,?,?,?,?,?)
                    ON DUPLICATE KEY UPDATE generation=VALUES(generation),background=VALUES(background),signature_mode=VALUES(signature_mode),mail_owner=VALUES(mail_owner),revision=VALUES(revision),cadence=VALUES(cadence),next_run=VALUES(next_run),locale=VALUES(locale),state='pending',result=NULL,generated_at=NULL",
                    [$id,$revision,$cadence,$date->format('Y-m-d H:i:s'),get_locale()==='en'?'en':'ja', (int)($admin && ($input['mail']??false)===true),json_encode($background),$signature,bin2hex(random_bytes(16))]);
            }
            $job=$db->fetch('SELECT mail_owner,signature_mode,JSON_LENGTH(background) background_pages,cadence,next_run,state,generated_at,result IS NOT NULL available FROM studio_jobs WHERE app_id=? AND revision=?',[$id,$revision]);
            if ($action!=='fetchJob') $this->json(['job'=>$job]);
            if (empty($job['available'])) $this->json(['error'=>'Not found'],404);
            try {
                \Services\StudioPdf::authorized($def,$query,$visible,$id,get_locale()==='en');
            } catch (\Throwable $e) { $this->json(['error'=>'Forbidden'],403); }
            $bytes=$db->fetch('SELECT result FROM studio_jobs WHERE app_id=? AND revision=?',[$id,$revision]);
            if (empty($bytes['result'])) $this->json(['error'=>'Not found'],404);
            header('Cache-Control: private, no-store');
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="scheduled-'.$id.'.pdf"');
            echo $bytes['result'];
            exit;
        }
        if (in_array($action,['pdf','zip','history','restore'],true)) {
            if (!is_int($id) || !isset($visible[$id])) $this->json(['error'=>'Forbidden'],403);
            $app=$visible[$id];
            if (in_array($action,['history','restore'],true)) {
                if (!$create || (int)$app['owner_id']!==$uid) $this->json(['error'=>'Forbidden'],403);
                if ($action==='history') {
                    $this->json(['history'=>$db->fetchAll('SELECT revision,name,archived_at FROM studio_revisions WHERE app_id=? ORDER BY revision DESC LIMIT 50',[$id])]);
                }
                $old=$db->fetch('SELECT name,definition FROM studio_revisions WHERE app_id=? AND revision=?',[$id,(int)($input['target']??0)]);
                if (!$old) $this->json(['error'=>'Not found'],404);
                $def=json_decode($old['definition'],true);
                $name=$old['name'];
                $shared=(bool)$app['shared'];
                $action='save';
            } else {
                if ((int)$app['revision']!==($input['revision']??0)) $this->json(['error'=>tr_text('再読み込みしてください。','Reload the page.')],409);
                try {
                    $def=json_decode($app['definition'],true);
                    $report=\Services\StudioPdf::authorized($def,$query,$visible,$id,get_locale()==='en');
                    $bytes=$action==='zip'?$report->zip():$report->pdf(null,[],$signature);
                } catch (\Throwable $e) {
                    error_log('Studio export: '.get_class($e).' at '.basename($e->getFile()).':'.$e->getLine());
                    $this->json(['error'=>tr_text('保存済みの帳票と件数を確認してください。','Check the saved report and output limits.')],422);
                }
                header('Cache-Control: private, no-store');
                header('Content-Type: application/'.$action);
                header('Content-Disposition: attachment; filename="report-'.$id.'.'.$action.'"');
                echo $bytes;
                exit;
            }
        }
        if (!is_int($id) || !in_array($action,['run','save','delete'],true)) $this->json(['error'=>'Invalid request'],400);
        if ($action !== 'run' && ((!$create && $action==='save') || ($shared && !$admin)
            || ($id && (int)($visible[$id]['owner_id'] ?? 0)!==$uid))) {
            $this->json(['error'=>tr_text('権限がありません。','Permission denied.')],403);
        }
        $guard = [$id,$uid,(int)($input['revision'] ?? 0)];
        try {
            if ($action==='delete') {
                $changed = $db->query('DELETE FROM web_database_apps WHERE id=? AND owner_id=? AND revision=?',$guard);
            } else {
                if (!is_array($def['nodes'] ?? null) || strlen(json_encode($def))>60000) throw new \InvalidArgumentException();
                foreach (['layout','report'] as $key) {
                    if (isset($def[$key]) && !is_array($def[$key])) throw new \InvalidArgumentException();
                }
                $result = $query->run($def['nodes']);
                if ($action==='run') $this->json($result);
                \Services\StudioDefinition::validate($def,$catalog,$visible);
                if(!empty($def['report']['free']) && array_filter($def['report']['blocks']??[],fn($b)=>!empty($b['nested']))){
                    new \Services\CanvasPdf($def,$result['rows'],get_locale()==='en',$query,$visible,$id);
                }
                if ($name==='' || mb_strlen($name)>100) throw new \InvalidArgumentException();
                $values = [$name,json_encode($def),(int)$shared];
                if (!$id) {
                    $db->execute('INSERT INTO web_database_apps(name,definition,shared,owner_id) VALUES(?,?,?,?)',array_merge($values,[$uid]));
                    $this->json(['id'=>(int)$db->lastInsertId()]);
                }
                $pdo=$db->getConnection();
                $pdo->beginTransaction();
                try {
                    $prior=$db->fetch('SELECT name,definition FROM web_database_apps WHERE id=? AND owner_id=? AND revision=? FOR UPDATE',$guard);
                    if (!$prior) {
                        $pdo->rollBack();
                        $this->json(['error'=>tr_text('変更されています。再読み込みしてください。','Changed elsewhere. Reload first.')],409);
                    }
                    $db->execute('INSERT INTO studio_revisions(app_id,revision,name,definition) VALUES(?,?,?,?)',
                        [$id,$guard[2],$prior['name'],$prior['definition']]);
                    $changed = $db->query('UPDATE web_database_apps SET name=?,definition=?,shared=?,revision=revision+1 WHERE id=? AND owner_id=? AND revision=?',array_merge($values,$guard));
                    $db->execute('DELETE FROM studio_jobs WHERE app_id=?',[$id]);
                    $pdo->commit();
                } catch (\Throwable $e) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    throw $e;
                }
            }
            if (!$changed->rowCount()) $this->json(['error'=>tr_text('変更されています。再読み込みしてください。','Changed elsewhere. Reload first.')],409);
            $this->json(['id'=>$action==='delete'?0:$id]);
        } catch (\PDOException $e) {
            if (!in_array((int)($e->errorInfo[1] ?? 0), [1969, 3024], true)) throw $e;
            $this->json(['error'=>tr_text('実行時間を超えました。結合条件を絞ってください。','Query timed out. Narrow your joins.')],422);
        } catch (\LengthException $e) {
            $this->json(['error'=>tr_text('2,000行を超えました。結合条件を絞ってください。','Over 2,000 rows. Narrow your joins.')],422);
        } catch (\InvalidArgumentException $e) {
            $this->json(['error'=>tr_text('名前・結合条件・参照権限を確認してください。','Check name, joins and permissions.')],422);
        }
    }
}
