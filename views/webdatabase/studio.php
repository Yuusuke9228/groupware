<?php $en = get_locale()==='en'; ?>
<div class="container-fluid py-3" id="studio" data-no-translate="1">
    <div class="d-flex flex-wrap align-items-center gap-3 mb-3">
        <h1 class="h3 mb-0"><?= tr_text('アプリスタジオ','App Studio') ?></h1>
        <a href="<?= BASE_PATH ?>/webdatabase">WEB DB</a>
        <a href="<?= BASE_PATH ?>/help#studio-help"><?= tr_text('使い方','Help') ?></a>
    </div>
    <div id="plugin-panel"></div>
    <div class="card p-3 mb-3">
        <div id="apps" class="d-flex flex-wrap gap-2"></div>
        <div id="nodes"></div>
        <div id="commands" class="d-flex flex-wrap gap-2 align-items-center mt-3"></div>
    </div>
    <div role="alert" class="text-danger mb-2" id="studio-error"></div>
    <div class="card p-3">
        <div class="d-flex flex-wrap align-items-center gap-2 mb-3" id="tools"></div>
        <div id="results" class="table-responsive" style="max-height:65vh"></div>
    </div>
    <div id="layout-panel" class="mt-3"></div>
    <script type="application/json" id="studio-data"><?= json_encode($studio + ['en'=>$en],JSON_HEX_TAG|JSON_HEX_AMP|JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
</div>
