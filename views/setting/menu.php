<div class="container py-3" style="max-width:880px">
    <div class="d-flex flex-wrap align-items-center justify-content-between mb-3">
        <h1 class="h4"><?= htmlspecialchars($title) ?></h1>
        <?php if ($this->auth->isAdmin()): ?>
        <a href="<?= BASE_PATH . ($company ? '/preferences/menu' : '/settings/menu') ?>"><?= $company ? tr_text('マイメニュー','My menu') : tr_text('全社メニュー設定','Company menu') ?></a>
        <?php endif; ?>
    </div>
    <?php if ($saved): ?><div role="status" class="alert alert-success"><?= tr_text('設定を保存しました。','Settings saved.') ?></div><?php endif; ?>
    <p><?= tr_text('非表示にしても、ここから開けます。固定項目は常に先頭です。','Hidden apps still open here. Pinned apps always appear first.') ?>
    <?php if ($company): ?>
        <?= tr_text('標準配置は個人設定がない場合に適用します。利用自体を禁止するには','Defaults apply when no personal layout exists. To restrict access, use') ?>
        <a href="<?= BASE_PATH ?>/settings/security#moduleFeatureSettingsForm"><?= tr_text('機能・権限制御','Feature and permission controls') ?></a>
    <?php endif; ?></p>
    <?php if ($company): ?>
    <form class="no-ajax input-group mb-3" method="get">
        <label class="input-group-text" for="scope"><?= tr_text('適用先','Audience') ?></label>
        <select class="form-select" name="scope" id="scope">
        <?php foreach ($scopes as $value=>$name): ?>
            <option value="<?= $value ?>" <?= $scope===$value?'selected':'' ?>><?= htmlspecialchars($name) ?></option>
        <?php endforeach; ?>
        </select>
        <button class="btn btn-outline-primary"><?= tr_text('読み込む','Load') ?></button>
    </form>
    <p><?= tr_text('全社 → ロール → 役職 → 主所属 → 個人の順。上位の固定は継承し、強制適用で後続を停止します。','Company → role → position → primary department → individual. Pins carry over. Enforcement stops inheritance.') ?></p>
    <?php endif; ?>
    <form class="no-ajax" method="post" action="<?= htmlspecialchars($menuAction) ?>" id="menu-editor">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token) ?>">
        <?php if ($company): ?>
        <label class="mb-3"><input type="checkbox" name="locked" <?= $layout['locked'] ? 'checked' : '' ?>> <?= tr_text('全員に標準配置を適用し、個人設定を一時停止','Enforce company layout and pause personal settings') ?></label>
        <?php elseif (!$editable): ?>
        <p class="alert alert-info"><?= tr_text('管理者が配置を指定しています。','Your administrator manages this layout.') ?></p>
        <?php endif; ?>
        <fieldset class="mb-3">
            <legend class="fs-6 fw-bold"><?= tr_text('ホームに表示する情報', 'Home widgets') ?></legend>
            <?php foreach ($layout['widgets'] as $part => $caption): ?>
                <label class="me-3 mb-1"><input type="checkbox" name="widgets[]" value="<?= $part ?>" <?= in_array($part,$layout['enabled'],true) ? 'checked' : '' ?> <?= $editable ? '' : 'disabled' ?>> <?= htmlspecialchars($caption) ?></label>
            <?php endforeach; ?>
        </fieldset>
        <?php if ($insightOptions): ?>
        <fieldset class="card p-3 mb-3" <?= $editable?'':'disabled' ?> id="insight-options">
            <legend class="fs-6"><?= tr_text('ホームに表示するWEBDB集計（最大3件）','Web database summaries on home (up to 3)') ?></legend>
            <?php foreach ($insightOptions as $viewId=>$viewName): ?>
            <label><input type="checkbox" name="insights[]" value="<?= (int)$viewId ?>" <?= isset($selectedViews[$viewId])?'checked':'' ?>> <?= htmlspecialchars($viewName) ?></label>
            <?php endforeach; ?>
        </fieldset>
        <?php endif; ?>
        <details class="card p-3 mb-3">
            <summary><?= tr_text('ダッシュボード配置・サイズ','Dashboard layout and size') ?></summary>
            <p><?= tr_text('幅は12分割。全て0で従来配置。高さ0は自動。スマホは縦一列。','12-column grid. All widths zero restores classic layout. Zero height is automatic. Mobile stacks vertically.') ?></p>
            <fieldset <?= $editable?'':'disabled' ?>>
            <?php foreach ($layout['widgets'] as $part=>$caption):
                [$width,$rank,$height] = $layout['grid'][$part] ?? [0,1,0]; ?>
                <div class="d-flex gap-2 flex-wrap mb-2"><strong class="me-auto"><?= htmlspecialchars($caption) ?></strong>
                <?php foreach (['width'=>[tr_text('幅','Width'),0,12], 'rank'=>[tr_text('順番','Order'),1,12], 'height'=>[tr_text('高さ','Height'),0,900]] as $attr=>[$hint,$min,$max]): ?>
                    <label><?= $hint ?> <input style="width:4.5em" type="number" min="<?= $min ?>" max="<?= $max ?>" name="<?= $attr ?>[<?= $part ?>]" value="<?= (int)$$attr ?>"></label>
                <?php endforeach; ?></div>
            <?php endforeach; ?>
            </fieldset>
        </details>
        <?php if ($apps): ?>
        <details class="card p-3 mb-3">
            <summary><?= tr_text('アプリの階層メニュー','App folders') ?></summary>
            <p><?= tr_text('例：営業/見積。最大3階層・100件。空欄で非表示。','Example: Sales/Quotes. Up to 3 levels and 100 apps. Leave blank to hide.') ?></p>
            <?php foreach ($apps as $appId=>$appName): ?>
            <label class="d-block mb-2"><?= htmlspecialchars($appName) ?><input class="form-control" maxlength="60" name="folders[<?= $appId ?>]" value="<?= htmlspecialchars($layout['folders'][$appId] ?? '') ?>" <?= $editable?'':'disabled' ?>></label>
            <?php endforeach; ?>
        </details>
        <?php endif; ?>
        <div class="card mb-3">
            <div class="card-body">
                <strong><?= tr_text('スマホ下部のプレビュー','Mobile shortcut preview') ?></strong>
                <div class="d-flex gap-2 flex-wrap mt-2" aria-live="polite">
                    <span class="badge bg-primary"><?= htmlspecialchars($catalog['home'][2]) ?></span>
                    <span id="menu-preview" class="d-flex gap-2 flex-wrap"></span>
                </div>
            </div>
        </div>
        <?php if ($editable): ?>
        <div class="d-flex gap-2 align-items-center mb-2 flex-wrap">
            <button type="button" class="btn btn-outline-secondary btn-sm" data-preset="basic"><?= tr_text('基本だけ','Essentials') ?></button>
            <button type="button" class="btn btn-outline-secondary btn-sm" data-preset="all"><?= tr_text('すべて表示','Show all') ?></button>
            <small><?= tr_text('ドラッグまたは矢印で並べ替え','Drag or use arrows to reorder') ?></small>
        </div>
        <?php endif; ?>
        <ul class="list-group" id="menu-order">
        <?php foreach ($layout['order'] as $key):
            [$url, $icon, $label] = $catalog[$key];
            $pinned = in_array($key, $layout['pinned'], true);
            $movable = $editable && ($company || !$pinned);
        ?>
            <li class="list-group-item d-flex gap-2 align-items-center px-2" draggable="<?= $movable ? 'true' : 'false' ?>">
                <input type="hidden" name="order[]" value="<?= $key ?>">
                <img src="<?= BASE_PATH ?>/img_icon/<?= $icon ?>" alt="" draggable="false" width="24" height="24">
                <a class="me-auto text-break" draggable="false" href="<?= BASE_PATH . $url ?>" data-mobile="<?= htmlspecialchars($key === 'workflow' ? t('menu.approvals') : $label) ?>"><?= htmlspecialchars($label) ?></a>
                <label><input type="checkbox" name="shown[]" value="<?= $key ?>" <?= in_array($key,$layout['visible'],true) ? 'checked' : '' ?> <?= !$movable ? 'disabled' : '' ?>> <?= tr_text('表示','Show') ?></label>
                <?php if ($company): ?>
                    <label><input type="checkbox" name="pinned[]" value="<?= $key ?>" <?= $pinned ? 'checked' : '' ?>> <?= tr_text('固定','Pin') ?></label>
                <?php elseif ($pinned): ?><span class="badge bg-secondary"><?= tr_text('固定','Pinned') ?></span><?php endif; ?>
                <?php if ($movable): ?>
                <?php foreach (['up'=>tr_text('上へ','Move up'),'down'=>tr_text('下へ','Move down')] as $dir => $hint): ?>
                    <button type="button" class="btn btn-sm btn-light" data-dir="<?= $dir ?>" aria-label="<?= htmlspecialchars($label . ' ' . $hint) ?>"><i class="fas fa-chevron-<?= $dir ?>"></i></button>
                <?php endforeach; ?>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
        </ul>
        <?php if ($editable): ?>
        <div class="py-3 d-flex justify-content-between bg-white sticky-bottom" style="bottom:var(--mobile-nav-height, 0)">
            <button class="btn btn-outline-secondary" name="action" value="reset" data-confirm="<?= tr_text('配置を初期化しますか？','Reset this layout?') ?>"><?= $company ? tr_text('初期配置に戻す','Restore original layout') : tr_text('全社標準に戻す','Use company defaults') ?></button>
            <button class="btn btn-primary" name="action" value="save"><?= tr_text('保存','Save') ?></button>
        </div>
        <?php endif; ?>
    </form>
</div>
<script src="<?= BASE_PATH ?>/js/menu-editor.js?v=<?= filemtime(__DIR__.'/../../public/js/menu-editor.js') ?>"></script>
