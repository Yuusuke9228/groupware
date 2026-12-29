<?php
namespace Controllers;

use Core\{Controller,Database,FeatureGate};
use Services\{Insights,WebAppQuery};

final class InsightsController extends Controller
{
    public function index()
    {
        $gate = new FeatureGate();
        $user = $this->auth->user();
        $gate->enforceAccess('webdatabase',$user);
        $uid = (int)$user['id'];
        $db = Database::getInstance();
        $catalog = (new WebAppQuery($db->getConnection(),$uid,$this->auth->isAdmin()))->catalog();
        $automate = $gate->canCreate('automation',$user);
        $external = $this->auth->isAdmin() && $this->auth->isAdminIpAllowed() && getenv('TEAMSPACE_INSIGHT_WEBHOOK');
        $url = BASE_PATH.'/webdatabase/insights';
        $post = $_SERVER['REQUEST_METHOD']==='POST';
        if ($post && !$this->validateCsrfToken($_POST['csrf_token'] ?? null)) {
            http_response_code(403);
            exit;
        }
        $input = $post ? $_POST : $_GET;
        $id = (int)($input['id'] ?? 0);
        $saved = $db->fetchAll('SELECT * FROM teamspace_insights WHERE owner_id=? ORDER BY id DESC',[$uid]);
        $current = array_column($saved,null,'id')[$id] ?? null;
        if ($id && !$current) {
            http_response_code(404);
            exit;
        }
        $guard = [$id,$uid,(int)($input['revision'] ?? 0)];
        try {
            if ($post && ($input['action'] ?? '')==='delete') {
                if (!$db->query('DELETE FROM teamspace_insights WHERE id=? AND owner_id=? AND revision=?',$guard)->rowCount()) throw new \InvalidArgumentException();
                $this->redirect($url);
            }
            if (!$post && isset($_GET['summary'])) {
                if (!$current || !$catalog) $this->json(['error'=>'not found'],404);
                $raw = json_decode($current['definition'],true);
                $filter = Insights::definition(array_intersect_key($raw,array_flip(['source','metric','group','q'])),$catalog,false,false);
                $this->json(Insights::run($db,$filter,$catalog,1,true));
            }
            $raw = (!$post && $current && !isset($_GET['source'])) ? json_decode($current['definition'],true) : $input;
            $def = Insights::definition($raw,$catalog,$automate,$external);
            if ($post) {
                $name = trim((string)($input['name'] ?? ''));
                if (!$name || mb_strlen($name)>100 || (!$id && count($saved)>=50)) throw new \InvalidArgumentException();
                $args = [$name,json_encode($def,JSON_THROW_ON_ERROR),$def['interval'] ? date('Y-m-d H:i:s') : null];
                if ($id) {
                    if (!$db->query("UPDATE teamspace_insights SET name=?,definition=?,next_run=?,state='idle',revision=revision+1 WHERE id=? AND owner_id=? AND revision=?",array_merge($args,$guard))->rowCount()) throw new \InvalidArgumentException();
                } else {
                    $db->execute('INSERT INTO teamspace_insights(name,definition,next_run,owner_id) VALUES(?,?,?,?)',array_merge($args,[$uid]));
                    $id = $db->lastInsertId();
                }
                $this->redirect($url.'?id='.$id);
            }
            $pageNo = max(1,min(1000000,(int)($_GET['page'] ?? 1)));
            $result = $catalog ? Insights::run($db,$def,$catalog,$pageNo) : null;
        } catch (\InvalidArgumentException $e) {
            http_response_code(422);
            exit(tr_text('条件、権限、更新競合を確認してください。','Check filters, permissions or revision conflicts.'));
        }
        $token = $this->generateCsrfToken();
        $title = tr_text('横断検索・集計','Search and analytics');
        $this->view('webdatabase/insights',compact('url','catalog','title','token','saved','current','def','id','result','pageNo','automate','external'));
    }
}
