<?php
namespace Controllers;

use Core\Controller;
use Core\Database;
use Core\FeatureGate;
use Core\Navigation;
use Core\PortalPolicy;

final class MenuController extends Controller
{
    public function dashboard()
    {
        $user=$this->auth->user();
        $uid=(int)$user['id'];
        $data=$this->getRequestBody();
        if (!$this->validateCsrfToken($data['token'] ?? null)) $this->json(['error'=>'csrf'],403);
        $allowed=Navigation::available(new FeatureGate(),$user);
        $db=Database::getInstance();
        $db->beginTransaction();
        try {
            $key='navigation_user_'.$uid;
            $db->fetch('SELECT id FROM settings WHERE setting_key=? FOR UPDATE',[$key]);
            [$defaults,$personal]=Navigation::load($uid);
            $layout=Navigation::resolve(array_keys($allowed),$defaults,$personal);
            if ($layout['locked'] || ($data['version'] ?? '')!==\Core\Dashboard::version($personal)) {
                $db->rollBack();
                $this->json(['error'=>'layout changed'],409);
            }
            if (!is_array($data['boxes'] ?? null)) throw new \InvalidArgumentException();
            if (isset($allowed['webdatabase']) && !empty($personal['insights'])) {
                foreach (\Core\Dashboard::selected($personal,\Core\Dashboard::views($uid)) as $viewId=>$label) {
                    $layout['enabled'][]='insight-'.$viewId;
                }
            }
            $personal['canvas']=\Core\Dashboard::validate($data['boxes'],$layout['enabled']);
            $db->execute('INSERT INTO settings(setting_key,setting_value) VALUES(?,?)
                ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)',[$key,json_encode($personal,JSON_THROW_ON_ERROR)]);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            if ($e instanceof \InvalidArgumentException) $this->json(['error'=>'invalid layout'],422);
            throw $e;
        }
        $this->json(['success'=>true,'version'=>\Core\Dashboard::version($personal)]);
    }

    public function edit(bool $company)
    {
        if (!$this->auth->check()) $this->redirect(BASE_PATH . '/login');
        if ($company && (!$this->auth->isAdmin() || !$this->auth->isAdminIpAllowed())) {
            http_response_code(403);
            return;
        }
        $user = $this->auth->user();
        $id = (int)$this->auth->id();
        $catalog = Navigation::available(new FeatureGate(), $user, $company);
        $scopes = $company ? PortalPolicy::scopes() : [];
        $scope = $company ? ($_GET['scope'] ?? 'defaults') : null;
        if ($company && (!is_string($scope) || !isset($scopes[$scope]))) {
            http_response_code(404);
            return;
        }
        $apps = isset($catalog['webdatabase']) ? PortalPolicy::apps($id,$company) : [];
        [$defaults, $personal] = Navigation::load($id,$scope);
        $layout = Navigation::resolve(array_keys($catalog), $defaults, $company ? [] : $personal);
        $insightOptions = !$company && isset($catalog['webdatabase']) ? \Core\Dashboard::views($id) : [];
        $selectedViews = \Core\Dashboard::selected($personal,$insightOptions);
        $editable = $company || !$layout['locked'];
        $menuAction = BASE_PATH . ($company ? '/settings/menu?scope='.rawurlencode($scope) : '/preferences/menu');
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!$editable || !$this->validateCsrfToken($_POST['csrf_token'] ?? null)) {
                http_response_code(403);
                exit(tr_text('再読み込みして権限を確認してください。', 'Reload and check your permissions.'));
            }
            $key = $company ? 'navigation_'.$scope : 'navigation_user_' . $id;
            $db = Database::getInstance();
            if (($_POST['action'] ?? '') === 'reset') {
                $db->execute('DELETE FROM settings WHERE setting_key = ?', [$key]);
            } else {
                try {
                    $prefs = Navigation::parse($_POST, $layout, $company);
                    if (!$company && isset($personal['canvas']) && $prefs['grid']===$layout['grid']) {
                        $prefs['canvas']=$personal['canvas'];
                    }
                    if (!$company) {
                        $pins = array_intersect(array_keys($insightOptions),array_filter((array)($_POST['insights'] ?? []),'is_string'));
                        if (count($pins)>3) throw new \InvalidArgumentException();
                        $prefs['insights']=array_values($pins);
                    }
                    $prefs['folders'] = PortalPolicy::folders((array)($_POST['folders'] ?? []), $apps);
                } catch (\InvalidArgumentException $e) {
                    http_response_code(422);
                    exit(tr_text('メニューを再読み込みしてください。', 'Please reload the menu.'));
                }
                $db->execute('INSERT INTO settings (setting_key,setting_value) VALUES (?,?)
                    ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)', [$key, json_encode($prefs)]);
            }
            $_SESSION['menu_saved'] = $key;
            $this->redirect($menuAction);
        }
        $saved = isset($_SESSION['menu_saved']);
        unset($_SESSION['menu_saved']);
        $title = $company ? tr_text('全社メニュー設定', 'Company menu') : tr_text('マイメニュー', 'My menu');
        $token = $this->generateCsrfToken();
        $this->view('setting/menu', compact('selectedViews','insightOptions','scopes','scope','apps','company','catalog','layout','editable','menuAction','title','token','saved'));
    }
}
