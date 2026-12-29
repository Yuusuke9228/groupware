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
                'jsFiles'=>array_merge($plugins,['vendor/bwip-js-min.js','studio-formula.js','studio-canvas.js','webdb-layout.js','webdb-studio.js'])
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
                if ($name==='' || mb_strlen($name)>100) throw new \InvalidArgumentException();
                $values = [$name,json_encode($def),(int)$shared];
                if (!$id) {
                    $db->execute('INSERT INTO web_database_apps(name,definition,shared,owner_id) VALUES(?,?,?,?)',array_merge($values,[$uid]));
                    $this->json(['id'=>(int)$db->lastInsertId()]);
                }
                $changed = $db->query('UPDATE web_database_apps SET name=?,definition=?,shared=?,revision=revision+1 WHERE id=? AND owner_id=? AND revision=?',array_merge($values,$guard));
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
