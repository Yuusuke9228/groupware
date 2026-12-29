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
        $plugins = [];
        foreach (glob(__DIR__.'/../public/js/webdb-plugins/*.js') as $path) {
            if (preg_match('/^[a-z0-9-]+\.js$/D', basename($path))) {
                $plugins[] = 'webdb-plugins/'.basename($path);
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
                'studio'=>compact('token','catalog','visible','uid','admin','create'),
                'jsFiles'=>array_merge($plugins,['webdb-studio.js'])
            ]);
            return;
        }
        $input = $this->getRequestBody();
        if (!is_string($input['token'] ?? null) || !hash_equals($token,$input['token'])) {
            $this->json(['error'=>tr_text('再読み込みしてください。','Reload the page.')],403);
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
                if (!is_array($def['nodes'] ?? null) || strlen(json_encode($def))>16000) throw new \InvalidArgumentException();
                $result = $query->run($def['nodes']);
                if ($action==='run') $this->json($result);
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
