<?php
// core/Controller.php
namespace Core;

class Controller
{
    protected $auth;

    public function __construct()
    {
        $this->auth = Auth::getInstance();
    }

    // ビューを表示するメソッド
    protected function view($view, $data = [])
    {
        $this->sendNoCacheHeaders();

        ob_start();

        // データを変数として展開
        extract($data);

        // ヘッダー表示
        require_once __DIR__ . '/../views/layouts/header.php';

        // メインコンテンツ表示
        $viewPath = __DIR__ . '/../views/' . $view . '.php';

        if (file_exists($viewPath)) {
            require_once $viewPath;
        } else {
            throw new \Exception("View {$view} not found");
        }

        // フッター表示
        require_once __DIR__ . '/../views/layouts/footer.php';

        $html = (string)ob_get_clean();
        echo RuntimeI18n::translateHtml($html);
    }

    // リダイレクト
    protected function redirect($url)
    {
        header('Location: ' . $url);
        exit;
    }

    // JSONレスポンスを返す
    protected function json($data, $statusCode = 200)
    {
        http_response_code($statusCode);
        $this->sendNoCacheHeaders();
        header('Content-Type: application/json');
        echo json_encode(RuntimeI18n::translateApiPayload($data), JSON_UNESCAPED_UNICODE);
        exit;
    }

    // GETパラメータを取得
    protected function getQuery($key = null, $default = null)
    {
        if ($key === null) {
            return $_GET;
        }

        return $_GET[$key] ?? $default;
    }

    // POSTデータを取得
    protected function getPost($key = null, $default = null)
    {
        if ($key === null) {
            return $_POST;
        }

        return $_POST[$key] ?? $default;
    }

    // リクエストボディを取得（JSON）
    protected function getRequestBody()
    {
        $input = file_get_contents('php://input');
        return json_decode($input, true);
    }

    // CSRFトークンを検証
    protected function validateCsrfToken($token)
    {
        return is_string($token) && isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'],$token);
    }

    // CSRFトークンを生成
    protected function generateCsrfToken()
    {
        if (!empty($_SESSION['csrf_token'])) return $_SESSION['csrf_token'];
        $token = bin2hex(random_bytes(32));
        $_SESSION['csrf_token'] = $token;
        return $token;
    }

    protected function sendNoCacheHeaders()
    {
        header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0, s-maxage=0, proxy-revalidate');
        header('Pragma: no-cache');
        header('Expires: 0');
        header('Surrogate-Control: no-store');
        header('CDN-Cache-Control: no-store');
        header('Vary: Cookie, Authorization, X-Requested-With');
    }
}
