<?php
// views/layouts/header.php

$pageTitle = isset($title) ? $title : $appName;

$currentPage = '';
$requestUri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

$basePath = BASE_PATH;
if ($basePath && strpos($requestUri, $basePath) === 0) {
    $requestUri = substr($requestUri, strlen($basePath));
}

$pageMap = [
    '/' => 'home', '' => 'home',
    '/organizations' => 'organizations', '/users' => 'users',
    '/schedule' => 'schedule', '/workflow' => 'workflow',
    '/messages' => 'messages', '/search' => 'search',
    '/task' => 'task', '/daily-report' => 'daily-report', '/visual-boards' => 'visual-boards',
    '/webdatabase' => 'webdatabase', '/notifications' => 'notifications',
    '/integrations' => 'integrations', '/settings' => 'settings',
    '/bulletin' => 'bulletin',
    '/address-book' => 'address-book', '/facility' => 'facility', '/chat' => 'chat',
    '/file-share' => 'file-share', '/drive' => 'file-share', '/files' => 'files', '/help' => 'help'
];

foreach ($pageMap as $navRoute => $navPage) {
    if ($navRoute === '/' || $navRoute === '') {
        if ($requestUri === '/' || $requestUri === '') {
            $currentPage = $navPage;
            break;
        }
    } elseif ($requestUri === $navRoute || strpos($requestUri, $navRoute . '/') === 0) {
        $currentPage = $navPage;
        break;
    }
}

$currentUser = \Core\Auth::getInstance()->user();
$locale = get_locale();
$dataLocale = current_data_locale();
$isJaLocale = $locale === 'ja';
$languageRedirect = urlencode((string)($_SERVER['REQUEST_URI'] ?? (BASE_PATH . '/')));

$unreadMessageCount = 0;
$unreadNotificationCount = 0;
$unreadChatCount = 0;

// システム設定からアプリ名・会社名を取得
$settingModel = new \Models\Setting();
$appName = $settingModel->getAppName();
$companyName = $settingModel->getCompanyName();
$appVersion = (string)$settingModel->get('app_version', 'v1.7.0');
$configPath = __DIR__ . '/../../config/config.php';
if ($appVersion === '' && file_exists($configPath)) {
    $cfg = require $configPath;
    $appVersion = (string)($cfg['app']['version'] ?? '');
}
if ($appVersion === '') {
    $appVersion = 'v1.7.0';
}
$pwaEnabled = filter_var((string)$settingModel->get('pwa_enabled', '0'), FILTER_VALIDATE_BOOLEAN);
$pwaThemeColor = (string)$settingModel->get('pwa_theme_color', '#2b7de9');
$pwaAppName = (string)$settingModel->get('pwa_app_name', $appName);
$featureGate = new \Core\FeatureGate();

$navItems = [];
$navVisible = [];
if ($currentUser) {
    $navItems = \Core\Navigation::available($featureGate, $currentUser);
    $navLayout = \Core\Navigation::resolve(array_keys($navItems), ...\Core\Navigation::load((int)$currentUser['id']));
    $navVisible = $navLayout['visible'];
    $messageModel = new \Models\Message();
    $unreadMessageCount = isset($navItems['messages']) ? $messageModel->getUnreadCount($currentUser['id']) : 0;
    $notificationModel = new \Models\Notification();
    $unreadNotificationCount = $notificationModel->getUnreadCount($currentUser['id']);
    if (isset($navItems['chat']) && class_exists('\\Models\\Chat')) {
        try {
            $chatModel = new \Models\Chat();
            if (method_exists($chatModel, 'isReady') && $chatModel->isReady()) {
                $unreadChatCount = (int)$chatModel->getUnreadCount((int)$currentUser['id']);
            }
        } catch (\Throwable $e) {
            $unreadChatCount = 0;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="<?php echo htmlspecialchars($locale); ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta http-equiv="Cache-Control" content="no-store, no-cache, must-revalidate, max-age=0">
    <meta http-equiv="Pragma" content="no-cache">
    <meta http-equiv="Expires" content="0">
    <meta name="theme-color" content="<?php echo htmlspecialchars($pwaThemeColor); ?>">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="<?php echo htmlspecialchars($pwaAppName); ?>">
    <title><?php echo htmlspecialchars($pageTitle); ?> - <?php echo htmlspecialchars($appName); ?></title>
    <link rel="icon" type="image/svg+xml" href="<?php echo BASE_PATH; ?>/img_icon/favicon.svg">
    <?php if ($pwaEnabled): ?>
    <link rel="manifest" href="<?php echo BASE_PATH; ?>/manifest.json">
    <link rel="apple-touch-icon" href="<?php echo BASE_PATH; ?>/public/icons/pwa-192.png">
    <?php endif; ?>

    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://code.jquery.com/ui/1.13.2/themes/base/jquery-ui.css">
    <!-- Toastr CSS -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css" rel="stylesheet">
    <!-- DataTables CSS -->
    <link href="https://cdn.datatables.net/1.11.5/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    <!-- jstree CSS -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/jstree/3.3.12/themes/default/style.min.css" rel="stylesheet">
    <!-- Select2 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" rel="stylesheet">
    <!-- Flatpickr CSS -->
    <link href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/flatpickr/dist/themes/material_blue.css" rel="stylesheet">
    <!-- FullCalendar CSS -->
    <link href="https://cdn.jsdelivr.net/npm/fullcalendar@5.10.1/main.min.css" rel="stylesheet">

    <!-- カスタムCSS -->
    <?php
    $styleCssVersion = @filemtime(__DIR__ . '/../../public/css/style.css') ?: time();
    $homeCssVersion = @filemtime(__DIR__ . '/../../public/css/home.css') ?: $styleCssVersion;
    $taskCssVersion = @filemtime(__DIR__ . '/../../public/css/task.css') ?: $styleCssVersion;
    $runtimeI18nJsVersion = @filemtime(__DIR__ . '/../../public/js/runtime-i18n.js') ?: $styleCssVersion;
    ?>
    <link href="<?php echo BASE_PATH; ?>/css/style.css?v=<?php echo $styleCssVersion; ?>" rel="stylesheet">
    <link href="<?php echo BASE_PATH; ?>/css/home.css?v=<?php echo $homeCssVersion; ?>" rel="stylesheet">
    <link href="<?php echo BASE_PATH; ?>/css/task.css?v=<?php echo $taskCssVersion; ?>" rel="stylesheet">

    <!-- JSのベースパス設定 -->
    <script>
        var BASE_PATH = "<?php echo BASE_PATH; ?>";
        var APP_LOCALE = "<?php echo htmlspecialchars($locale, ENT_QUOTES); ?>";
        var APP_DATA_LOCALE = "<?php echo htmlspecialchars($dataLocale, ENT_QUOTES); ?>";
        var RUNTIME_I18N_ENDPOINT = BASE_PATH + '/api/i18n/translate';
        var APP_I18N = <?php
            echo json_encode(
                \Core\I18n::messagesForJs([
                    'js.datatable.empty',
                    'js.datatable.searching',
                    'js.datatable.remove_all',
                    'js.error.communication',
                    'js.settings.save_failed',
                    'js.settings.saved',
                    'js.settings.processing',
                    'js.settings.send_test',
                    'js.settings.sending',
                    'js.settings.test_email_required',
                    'js.settings.test_email_success',
                    'js.settings.test_email_failed',
                    'js.settings.process_email_now',
                    'js.settings.process_email_success',
                    'js.settings.process_email_failed',
                    'js.backup.run_confirm',
                    'js.backup.run_failed',
                    'js.backup.run_success',
                    'js.backup.download',
                    'settings.backup.none',
                    'settings.backup.status_success',
                    'settings.backup.status_failed',
                    'settings.backup.status_running',
                    'js.common.select_placeholder',
                    'js.common.delete_confirm',
                    'js.common.deleted',
                    'js.common.saved',
                    'js.common.generic_error',
                ]),
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            );
        ?>;

        window.tJs = function (key, replace) {
            var text = (APP_I18N && APP_I18N[key]) ? APP_I18N[key] : key;
            if (replace && typeof replace === 'object') {
                Object.keys(replace).forEach(function (k) {
                    text = text.replace(new RegExp('\\{' + k + '\\}', 'g'), String(replace[k]));
                });
            }
            return text;
        };

        window.tLiteral = function (jaText, enText) {
            return APP_LOCALE === 'ja' ? jaText : enText;
        };

        window.getDataTablesLanguageOption = function () {
            if (APP_LOCALE === 'ja') {
                return { url: BASE_PATH + '/js/vendor/dataTables.japanese.json' };
            }
            return {};
        };

        window.getAppLocale = function () {
            return APP_LOCALE || 'ja';
        };

        window.getAppDataLocale = function () {
            return APP_DATA_LOCALE || 'ja-JP';
        };
    </script>
    <script src="<?php echo BASE_PATH; ?>/js/runtime-i18n.js?v=<?php echo $runtimeI18nJsVersion; ?>"></script>

    <!-- 共通ライブラリ -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/ui/1.13.2/jquery-ui.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@3.7.1/dist/chart.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/moment.js/2.29.1/moment.min.js"></script>
    <?php if ($isJaLocale): ?>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/moment.js/2.29.1/locale/ja.js"></script>
    <?php endif; ?>
    <script src="https://cdn.datatables.net/1.11.5/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.11.5/js/dataTables.bootstrap5.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jstree/3.3.12/jstree.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.6/Sortable.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
    <?php if ($isJaLocale): ?>
    <script src="https://cdn.jsdelivr.net/npm/flatpickr/dist/l10n/ja.js"></script>
    <?php endif; ?>
    <script src="https://cdn.jsdelivr.net/npm/fullcalendar@5.10.2/main.min.js"></script>
    <?php if ($isJaLocale): ?>
    <script src="https://cdn.jsdelivr.net/npm/fullcalendar@5.10.2/locales/ja.js"></script>
    <?php endif; ?>

    <script>
        // Bootstrap 5 への移行後も既存の jQuery モーダル呼び出しを動かす互換層。
        if (window.jQuery && window.bootstrap && typeof jQuery.fn.modal !== 'function') {
            jQuery.fn.modal = function(action) {
                return this.each(function() {
                    var modal = bootstrap.Modal.getOrCreateInstance(this);
                    if (action === 'hide') {
                        modal.hide();
                    } else if (action === 'toggle') {
                        modal.toggle();
                    } else {
                        modal.show();
                    }
                });
            };
        }
    </script>
</head>

<body data-is-admin="<?php echo $this->auth->isAdmin() ? 'true' : 'false'; ?>" data-user-id="<?php echo $this->auth->id(); ?>" data-locale="<?php echo htmlspecialchars($locale); ?>">

<?php if ($currentUser): ?>
    <!-- ========== Top Header Bar ========== -->
    <header class="gw-header">
        <a class="gw-header-logo" href="<?php echo BASE_PATH; ?>/">
            <img src="<?php echo BASE_PATH; ?>/img_icon/favicon.svg" alt="<?php echo htmlspecialchars($appName); ?>" style="height:28px;margin-right:8px;border-radius:6px;">
            <span class="d-none d-sm-inline"><?php echo htmlspecialchars($appName); ?></span>
        </a>

        <!-- 検索 -->
        <div class="gw-header-search position-relative d-none d-md-block">
            <form class="no-ajax" method="get" action="<?php echo BASE_PATH; ?>/search">
                <input class="form-control" type="search" name="q" placeholder="<?php echo htmlspecialchars(t('header.search_placeholder')); ?>" value="<?php echo htmlspecialchars(isset($_GET['q']) ? $_GET['q'] : ''); ?>" autocomplete="off">
                <i class="fas fa-search search-icon"></i>
            </form>
        </div>

        <!-- 右側アクション -->
        <div class="gw-header-actions">
            <!-- 検索（モバイル） -->
            <a href="<?php echo BASE_PATH; ?>/search" class="gw-header-btn d-md-none" title="<?php echo htmlspecialchars(t('header.search')); ?>">
                <i class="fas fa-search"></i>
            </a>

            <!-- ヘルプ -->
            <a href="<?php echo BASE_PATH; ?>/help" class="gw-header-btn" title="<?php echo htmlspecialchars(t('header.help')); ?>" target="_blank">
                <i class="fas fa-question-circle"></i>
            </a>

            <div class="dropdown">
                <button class="gw-header-btn" type="button" id="localeDropdown" data-bs-toggle="dropdown" aria-expanded="false" title="<?php echo htmlspecialchars(t('lang.switch')); ?>">
                    <?php echo strtoupper($locale); ?>
                </button>
                <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="localeDropdown">
                    <li><a class="dropdown-item" href="<?php echo BASE_PATH; ?>/locale/ja?redirect=<?php echo $languageRedirect; ?>"><?php echo htmlspecialchars(t('lang.ja')); ?></a></li>
                    <li><a class="dropdown-item" href="<?php echo BASE_PATH; ?>/locale/en?redirect=<?php echo $languageRedirect; ?>"><?php echo htmlspecialchars(t('lang.en')); ?></a></li>
                </ul>
            </div>

            <!-- 通知 -->
            <div class="dropdown">
                <button class="gw-header-btn" type="button" id="notificationDropdown" data-bs-toggle="dropdown" aria-expanded="false" title="<?php echo htmlspecialchars(t('header.notifications')); ?>">
                    <i class="fas fa-bell"></i>
                    <?php if ($unreadNotificationCount > 0): ?>
                        <span class="badge notification-unread-badge"><?php echo $unreadNotificationCount; ?></span>
                    <?php else: ?>
                        <span class="badge notification-unread-badge d-none"></span>
                    <?php endif; ?>
                </button>
                <div class="dropdown-menu dropdown-menu-end notification-dropdown" aria-labelledby="notificationDropdown">
                    <div class="dropdown-header d-flex justify-content-between align-items-center">
                        <span><?php echo htmlspecialchars(t('header.notifications')); ?></span>
                        <a href="<?php echo BASE_PATH; ?>/notifications" class="text-decoration-none small"><?php echo htmlspecialchars(t('header.notifications_all')); ?></a>
                    </div>
                    <div id="notification-list">
                        <?php
                        $notifications = [];
                        if ($currentUser) {
                            $notificationModel = new \Models\Notification();
                            $notifications = $notificationModel->getUnread($currentUser['id'], 5);
                        }
                        if (empty($notifications)):
                        ?>
                            <div class="gw-empty-state py-4">
                                <i class="far fa-bell-slash"></i>
                                <?php echo htmlspecialchars(t('header.notifications_empty')); ?>
                            </div>
                        <?php else: ?>
                            <?php foreach ($notifications as $notification): ?>
                                <a href="<?php echo BASE_PATH . $notification['link']; ?>" class="gw-list-item notification-item" data-id="<?php echo $notification['id']; ?>">
                                    <div class="gw-list-content">
                                        <div class="gw-list-title"><?php echo htmlspecialchars($notification['title']); ?></div>
                                        <div class="gw-list-desc"><?php echo htmlspecialchars($notification['content']); ?></div>
                                    </div>
                                    <span class="gw-list-time"><?php echo date('m/d H:i', strtotime($notification['created_at'])); ?></span>
                                </a>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    <div style="padding:8px 12px;border-top:1px solid var(--border-light);">
                        <a href="<?php echo BASE_PATH; ?>/notifications" class="btn btn-sm btn-primary w-100"><?php echo htmlspecialchars(t('header.notifications_view_all')); ?></a>
                    </div>
                </div>
            </div>

            <!-- ユーザーメニュー -->
            <div class="dropdown">
                <button class="gw-user-btn" type="button" id="userDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                    <span class="gw-user-avatar">
                        <?php echo mb_substr($currentUser['display_name'], 0, 1); ?>
                    </span>
                    <span class="user-name-text"><?php echo htmlspecialchars($currentUser['display_name']); ?></span>
                    <i class="fas fa-chevron-down" style="font-size:10px;opacity:0.7;"></i>
                </button>
                <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="userDropdown">
                    <li><a class="dropdown-item" href="<?php echo BASE_PATH; ?>/users/view/<?php echo $currentUser['id']; ?>"><i class="fas fa-user me-2"></i><?php echo htmlspecialchars(t('header.profile')); ?></a></li>
                    <li><a class="dropdown-item" href="<?php echo BASE_PATH; ?>/users/change-password/<?php echo $currentUser['id']; ?>"><i class="fas fa-key me-2"></i><?php echo htmlspecialchars(t('header.change_password')); ?></a></li>
                    <?php if (!empty($navLayout['folders']) && isset($navItems['webdatabase'])) require __DIR__.'/app_folders.php'; ?>
                    <li><a class="dropdown-item" href="<?= BASE_PATH ?>/preferences/menu"><i class="fas fa-list me-2"></i><?= tr_text('マイメニュー', 'My menu') ?></a></li>
                    <li><a class="dropdown-item" href="<?php echo BASE_PATH; ?>/notifications/settings"><i class="fas fa-cog me-2"></i><?php echo htmlspecialchars(t('header.notification_settings')); ?></a></li>
                    <?php if ($this->auth->isAdmin()): ?>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item" href="<?php echo BASE_PATH; ?>/settings"><i class="fas fa-sliders-h me-2"></i><?php echo htmlspecialchars(t('header.system_settings')); ?></a></li>
                        <li><a class="dropdown-item" href="<?php echo BASE_PATH; ?>/organizations"><i class="fas fa-sitemap me-2"></i><?php echo htmlspecialchars(t('header.organization_management')); ?></a></li>
                        <li><a class="dropdown-item" href="<?php echo BASE_PATH; ?>/users"><i class="fas fa-users me-2"></i><?php echo htmlspecialchars(t('header.user_management')); ?></a></li>
                    <?php endif; ?>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item" href="<?php echo BASE_PATH; ?>/help" target="_blank"><i class="fas fa-question-circle me-2"></i><?php echo htmlspecialchars(t('header.help')); ?></a></li>
                    <li><a class="dropdown-item" href="<?php echo BASE_PATH; ?>/terms" target="_blank"><i class="fas fa-file-contract me-2"></i><?php echo htmlspecialchars(t('header.terms')); ?></a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item text-danger" href="<?php echo BASE_PATH; ?>/logout"><i class="fas fa-sign-out-alt me-2"></i><?php echo htmlspecialchars(t('header.logout')); ?></a></li>
                </ul>
            </div>
        </div>
    </header>

    <!-- ========== Module Navigation (サイボウズ風アイコンメニュー) ========== -->
    <nav class="gw-module-nav" id="moduleNav">
        <!-- モバイル: 左スクロールインジケータ -->
        <div class="nav-scroll-indicator nav-scroll-left" id="navScrollLeft">
            <i class="fas fa-chevron-left"></i>
        </div>
        <ul class="gw-module-list" id="moduleList">
            <?php foreach ($navVisible as $navKey):
                [$navPath, $navIcon, $navLabel] = $navItems[$navKey];
                $navCount = ['messages' => $unreadMessageCount, 'notifications' => $unreadNotificationCount][$navKey] ?? 0;
            ?>
            <li class="gw-module-item">
                <a class="gw-module-link <?= $currentPage === str_replace('_', '-', $navKey) ? 'active' : '' ?>" href="<?= BASE_PATH . $navPath ?>">
                    <img src="<?= BASE_PATH ?>/img_icon/<?= $navIcon ?>" alt="" class="gw-module-icon">
                    <span class="gw-module-label"><?= htmlspecialchars($navLabel) ?></span>
                    <?php if ($navKey === 'chat'): ?>
                        <span id="chatModuleBadge" class="gw-module-badge <?= $unreadChatCount ? '' : 'd-none' ?>"><?= (int)$unreadChatCount ?></span>
                    <?php elseif ($navCount): ?>
                        <span class="gw-module-badge"><?= (int)$navCount ?></span>
                    <?php endif; ?>
                </a>
            </li>
            <?php endforeach; ?>
        </ul>
        <!-- モバイル: 右スクロールインジケータ -->
        <div class="nav-scroll-indicator nav-scroll-right" id="navScrollRight">
            <i class="fas fa-chevron-right"></i>
        </div>
    </nav>
<?php endif; ?>

    <!-- メインコンテンツ -->
    <div class="<?php echo $currentUser ? '' : 'container'; ?>" id="main-content">
