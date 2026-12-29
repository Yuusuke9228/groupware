</div><!-- /main-content -->

<!-- ローディングインジケータ -->
<div id="page-loader" style="display: none;">
    <div class="spinner-border text-primary" role="status">
        <span class="visually-hidden">Loading...</span>
    </div>
</div>

<!-- フッター -->
<footer class="gw-footer">
    <span>&copy; 2024-<?php echo date('Y'); ?> Yuusuke9228. All rights reserved.</span>
    <?php if (!empty($appVersion)): ?>
        <span class="text-muted"><?php echo htmlspecialchars(t('footer.version')); ?> <?php echo htmlspecialchars($appVersion); ?></span>
    <?php endif; ?>
    <span class="gw-footer-links">
        <?php $languageRedirect = urlencode((string)($_SERVER['REQUEST_URI'] ?? (BASE_PATH . '/'))); ?>
        <a href="<?= BASE_PATH ?>/help" target="_blank"><?php echo htmlspecialchars(t('footer.help')); ?></a>
        <a href="<?= BASE_PATH ?>/terms" target="_blank"><?php echo htmlspecialchars(t('footer.terms')); ?></a>
        <a href="<?= BASE_PATH ?>/locale/ja?redirect=<?= $languageRedirect ?>"><?= htmlspecialchars(t('lang.ja')) ?></a>
        <a href="<?= BASE_PATH ?>/locale/en?redirect=<?= $languageRedirect ?>"><?= htmlspecialchars(t('lang.en')) ?></a>
    </span>
</footer>

<!-- モバイル ボトムナビゲーション -->
<nav class="mobile-quick-nav d-lg-none">
    <?php foreach (array_slice($navVisible ?? [], 0, 6) as $navKey):
        [$navPath, $navIcon, $navLabel] = $navItems[$navKey];
        if ($navKey === 'workflow') {
            $navPath = '/workflow/approvals';
            $navLabel = t('menu.approvals');
        }
    ?>
    <a href="<?= BASE_PATH . $navPath ?>" class="mobile-quick-nav-item <?= $currentPage === str_replace('_', '-', $navKey) ? 'active' : '' ?>">
        <img width="22" height="22" alt="" src="<?= BASE_PATH ?>/img_icon/<?= $navIcon ?>">
        <span class="text-truncate mw-100"><?= htmlspecialchars($navLabel) ?></span>
        <?php if ($navKey === 'chat'): ?>
            <span id="chatMobileBadge" class="nav-badge <?= $unreadChatCount ? '' : 'd-none' ?>"><?= (int)$unreadChatCount ?></span>
        <?php elseif ($navKey === 'messages' && $unreadMessageCount): ?>
            <span class="nav-badge"><?= (int)$unreadMessageCount ?></span>
        <?php endif; ?>
    </a>
    <?php endforeach; ?>
</nav>

<div class="footer-spacer"></div>

<!-- アプリケーションJSファイル -->
<?php $appJsVersion = @filemtime(__DIR__ . '/../../public/js/app.js') ?: time(); ?>
<script src="<?= BASE_PATH ?>/js/app.js?v=<?= $appJsVersion ?>"></script>
<?php if (in_array('chat', $navVisible ?? [], true)): ?>
<script>
(function() {
    function updateChatBadge(count) {
        var value = Number(count || 0);
        var ids = ['chatModuleBadge', 'chatMobileBadge'];
        ids.forEach(function(id) {
            var node = document.getElementById(id);
            if (!node) return;
            if (value > 0) {
                node.textContent = String(value);
                node.classList.remove('d-none');
            } else {
                node.textContent = '0';
                node.classList.add('d-none');
            }
        });
    }

    function fetchChatUnread() {
        fetch('<?= BASE_PATH ?>/api/chat/unread-count', {
            method: 'GET',
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        }).then(function(res) {
            return res.json();
        }).then(function(json) {
            if (!json || !json.success || !json.data) return;
            updateChatBadge(Number(json.data.count || 0));
        }).catch(function() {});
    }

    fetchChatUnread();
    setInterval(fetchChatUnread, 15000);
})();
</script>
<?php endif; ?>
<?php if (!empty($pwaEnabled)): ?>
    <?php $pwaJsVersion = @filemtime(__DIR__ . '/../../public/js/pwa.js') ?: $appJsVersion; ?>
    <script src="<?= BASE_PATH ?>/js/pwa.js?v=<?= $pwaJsVersion ?>"></script>
<?php endif; ?>

<!-- モジュールナビ スクロールインジケータ -->
<script>
(function() {
    var nav = document.getElementById('moduleNav');
    var list = document.getElementById('moduleList');
    var leftBtn = document.getElementById('navScrollLeft');
    var rightBtn = document.getElementById('navScrollRight');
    if (!nav || !list) return;

    function updateIndicators() {
        var sl = nav.scrollLeft;
        var maxScroll = nav.scrollWidth - nav.clientWidth;
        if (leftBtn) leftBtn.classList.toggle('visible', sl > 10);
        if (rightBtn) rightBtn.classList.toggle('visible', sl < maxScroll - 10);
    }

    nav.addEventListener('scroll', updateIndicators);
    window.addEventListener('resize', updateIndicators);
    setTimeout(updateIndicators, 100);

    if (leftBtn) {
        leftBtn.addEventListener('click', function() {
            nav.scrollBy({ left: -200, behavior: 'smooth' });
        });
    }
    if (rightBtn) {
        rightBtn.addEventListener('click', function() {
            nav.scrollBy({ left: 200, behavior: 'smooth' });
        });
    }

    // アクティブなモジュールを自動で画面内にスクロール
    var activeLink = nav.querySelector('.gw-module-link.active');
    if (activeLink) {
        var itemRect = activeLink.getBoundingClientRect();
        var navRect = nav.getBoundingClientRect();
        if (itemRect.left < navRect.left || itemRect.right > navRect.right) {
            activeLink.scrollIntoView({ behavior: 'smooth', inline: 'center', block: 'nearest' });
        }
    }
})();
</script>

<!-- ページ固有のJSファイル -->
<?php if (isset($jsFiles) && is_array($jsFiles)): ?>
    <?php foreach ($jsFiles as $jsFile): ?>
        <?php $jsFileVersion = @filemtime(__DIR__ . '/../../public/js/' . $jsFile) ?: $appJsVersion; ?>
        <script src="<?= BASE_PATH ?>/js/<?= $jsFile ?>?v=<?= $jsFileVersion ?>"<?php if (isset($scriptHashes[$jsFile])): ?> integrity="sha256-<?= htmlspecialchars($scriptHashes[$jsFile],ENT_QUOTES,'UTF-8') ?>"<?php endif; ?>></script>
    <?php endforeach; ?>
<?php endif; ?>

<?php if (!in_array($requestUri, ["/webdatabase/insights","/preferences/menu","/settings/menu"], true) && is_file(__DIR__ . "/../../public/js/locale-ui-fixes.js")): ?>
<script src="<?= BASE_PATH ?>/js/locale-ui-fixes.js?v=20260422b"></script>
<?php endif; ?>
</body>

</html>
