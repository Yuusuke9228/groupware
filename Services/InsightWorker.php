<?php
namespace Services;

use Core\{Database,FeatureGate};

final class InsightWorker
{
    public static function process(Database $db): int
    {
        $errors = 0;
        $now = date('Y-m-d H:i:s');
        $jobs = $db->fetchAll("SELECT i.*,u.status,u.role FROM teamspace_insights i JOIN users u ON u.id=i.owner_id
            WHERE i.next_run<=? ORDER BY i.next_run,i.id LIMIT 20",[$now]);
        foreach ($jobs as $job) {
            $id = $job['id'];
            $guard = [$id,$job['revision']];
            if (!$db->query("UPDATE teamspace_insights SET next_run=NULL,state='running' WHERE id=? AND revision=? AND next_run=?",array_merge($guard,[$job['next_run']]))->rowCount()) continue;
            try {
                $uid = (int)$job['owner_id'];
                $admin = $job['role']==='admin';
                $user = ['id'=>$uid,'role'=>$job['role']];
                $gate = new FeatureGate();
                if ($job['status']!=='active' || !$gate->canCreate('automation',$user) || !$gate->canAccess('webdatabase',$user)) throw new \RuntimeException();
                $catalog = (new WebAppQuery($db->getConnection(),$uid,$admin))->catalog();
                $endpoint = getenv('TEAMSPACE_INSIGHT_WEBHOOK');
                $def = Insights::definition(json_decode($job['definition'],true),$catalog,true,$admin && $endpoint);
                if (!$def['interval']) throw new \RuntimeException();
                $totals = Insights::run($db,$def,$catalog,1,true);
                $action = Insights::branch($def,(float)$totals['amount']);
                if (!$db->fetch("SELECT id FROM teamspace_insights WHERE id=? AND revision=? AND state='running'",$guard)) continue;
                if ($action==="notify" && !(new \Models\Setting())->isNotificationEnabled()) $action="skip";
                if ($action==='notify') {
                    $db->execute("INSERT INTO notifications(user_id,type,title,content,link,is_email_sent) VALUES(?,'system',?,?,?,1)",
                        [$uid,'WEBDB #'.$id,'Σ '.$totals['amount'],'/webdatabase/insights?id='.$id]);
                } elseif ($action==='webhook') {
                    self::deliver($endpoint,['view_id'=>$id,'totals'=>$totals,'scheduled_at'=>$job['next_run']]);
                }
                $next = date('Y-m-d H:i:s', time()+60*$def['interval']);
                $state = $action;
            } catch (\Throwable $e) {
                $errors++;
                $next = null;
                $state = 'failed';
                error_log("Insight $id failed: ".get_class($e));
            }
            $db->execute('UPDATE teamspace_insights SET state=?,last_run=?,next_run=? WHERE id=? AND revision=?',[$state,$now,$next,...$guard]);
        }
        return $errors;
    }

    private static function deliver(string $url, array $payload): void
    {
        if (parse_url($url,PHP_URL_SCHEME)!=='https' || !filter_var($url,FILTER_VALIDATE_URL)) throw new \InvalidArgumentException();
        $ch = curl_init($url);
        if (ini_get("curl.cainfo")) curl_setopt($ch, CURLOPT_CAINFO, ini_get("curl.cainfo"));
        $body = json_encode($payload,JSON_THROW_ON_ERROR);
        $headers = ['Content-Type: application/json'];
        if ($secret=getenv('TEAMSPACE_INSIGHT_SECRET')) $headers[]='X-TeamSpace-Signature: '.hash_hmac('sha256',$body,$secret);
        curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body,CURLOPT_HTTPHEADER=>$headers,
            CURLOPT_FOLLOWLOCATION=>false,CURLOPT_TIMEOUT=>6,CURLOPT_CONNECTTIMEOUT=>3,
            CURLOPT_WRITEFUNCTION=>static fn($ch,$bytes)=>strlen($bytes)]);
        $ok = curl_exec($ch);
        $code = curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
        if (!$ok || $code<200 || $code>=300) throw new \RuntimeException();
    }
}
