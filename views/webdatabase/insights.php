<?php
$esc = static fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');
$select = static function ($key,$choices) use ($def,$esc) {
    echo '<select class="form-select" name="'.$key.'">';
    foreach ($choices as $val=>$caption) {
        echo '<option value="'.$esc($val).'" '.((string)$def[$key]===(string)$val?'selected':'').'>'.$esc($caption).'</option>';
    }
    echo '</select>';
};
$groups = [0=>tr_text('台帳別','Database')];
$metrics = [0=>tr_text('件数','Count')];
foreach ($catalog as $dbId=>$source) {
    foreach ($source['fields'] as $fid=>$field) if ($fid) {
        $groups[$fid]=$source['name'].' / '.$field['name'];
        if (in_array($field['type'],['number','currency','percent'],true)) $metrics[$fid]=$groups[$fid];
    }
}
?>
<div class="container-fluid py-3" id="insights">
<h1 class="h4"><?= $title ?></h1>
<div class="row g-3">
<aside class="col-lg-3">
<div class="list-group">
<a class="list-group-item" href="<?= $url ?>"><?= tr_text('新しいビュー','New view') ?></a>
<?php foreach ($saved as $v): ?>
<div class="list-group-item">
<a href="<?= $url ?>?id=<?= (int)$v['id'] ?>"><?= $esc($v['name']) ?></a>
<small class="d-block"><?= $esc($v['state'].' '.$v['last_run']) ?></small>
<form method="post" action="<?= $url ?>" class="no-ajax" onsubmit="return confirm('<?= tr_text('削除しますか？','Delete view?') ?>')">
<input type="hidden" name="csrf_token" value="<?= $token ?>"><input type="hidden" name="id" value="<?= (int)$v['id'] ?>"><input type="hidden" name="revision" value="<?= (int)$v['revision'] ?>">
<button name="action" value="delete" class="btn btn-sm btn-outline-danger"><?= tr_text('削除','Delete') ?></button>
</form></div>
<?php endforeach; ?>
</div>
</aside>
<section class="col-lg-9">
<form class="card card-body no-ajax" id="insight-filter" method="get" action="<?= $url ?>">
<input type="hidden" name="id" value="<?= (int)$id ?>">
<div class="row g-2">
<label class="col-md-6"><?= tr_text('対象','Source') ?><?php $select('source',[0=>tr_text('閲覧可能な全台帳','All accessible databases')]+array_map(static fn($item)=>$item['name'],$catalog)); ?></label>
<label class="col-md-6"><?= tr_text('キーワード','Keyword') ?><input class="form-control" name="q" maxlength="100" value="<?= $esc($def['q']) ?>"></label>
<label class="col-md-6"><?= tr_text('分類','Group by') ?><?php $select('group',$groups); ?></label>
<label class="col-md-6"><?= tr_text('集計（数値列は合計）','Measure (sum for numeric columns)') ?><?php $select('metric',$metrics); ?></label>
</div>
<button class="btn btn-primary mt-3"><?= tr_text('検索・再集計','Search and calculate') ?></button>
<?php if ($automate): ?>
<details class="mt-3"><summary><?= tr_text('条件分岐・自動通知','Conditional automation') ?></summary>
<div class="row g-2">
<label class="col-md-4"><?= tr_text('実行間隔','Frequency') ?><?php $select('interval',[0=>tr_text('停止','Off'),60=>tr_text('毎時','Hourly'),1440=>tr_text('毎日','Daily')]); ?></label>
<label class="col-md-4"><?= tr_text('合計値の条件','Total comparison') ?><?php $select('op',['ge'=>'≥','lt'=>'<','eq'=>'=']); ?></label>
<label class="col-md-4"><?= tr_text('しきい値','Threshold') ?><input class="form-control" type="number" step="any" name="threshold" value="<?= $esc($def['threshold']) ?>"></label>
<?php $actions = ['skip'=>tr_text('何もしない','Skip'),'notify'=>tr_text('自分に通知','Notify me')];
if ($external) $actions['webhook']='Webhook';
foreach (['yes'=>tr_text('一致','Then'),'no'=>tr_text('不一致','Else')] as $key=>$text): ?>
<label class="col-md-6"><?= $text ?><?php $select($key,$actions); ?></label>
<?php endforeach; ?>
</div></details>
<?php endif; ?>
</form>
<form class="no-ajax input-group my-3" action="<?= $url ?>" method="post" id="save-insight">
<input type="hidden" name="csrf_token" value="<?= $token ?>">
<input type="hidden" name="revision" value="<?= (int)($current['revision'] ?? 0) ?>">
<input class="form-control" name="name" maxlength="100" required placeholder="<?= tr_text('個人ビュー名','Private view name') ?>" value="<?= $esc($current['name'] ?? '') ?>">
<button class="btn btn-outline-primary"><?= $id?tr_text('更新','Update'):tr_text('保存','Save') ?></button>
</form>
<?php if ($result):
$top = array_slice($result['groups'],0,30);
$max = max(array_merge([1],array_map('abs',array_column($top,'amount')))); ?>
<div class="card card-body">
<h2 class="h5"><?= tr_text('該当件数','Records') ?>: <?= (int)$result['totals']['n'] ?> · <?= tr_text('合計','Total') ?>: <output><?= $esc($result['totals']['amount']) ?></output></h2>
<?php foreach ($top as $row): ?>
<div class="row align-items-center border-top py-1">
<span class="col-4 text-break"><?= $esc($row['category'] ?? '—') ?></span>
<div class="col-5"><div class="<?= $row['amount']<0?'bg-danger':'bg-primary' ?> rounded" style="height:12px;width:<?= 100*abs($row['amount'])/$max ?>%"></div></div>
<span class="col-3 text-end text-break"><?= $esc($row['amount']) ?></span></div>
<?php endforeach; ?>
<?php if (count($result['groups'])>30) echo tr_text('上位30分類を表示','Showing top 30 groups'); ?>
</div>
<div class="list-group mt-3">
<?php foreach ($result['records'] as $r): ?>
<a class="list-group-item list-group-item-action text-break" href="<?= BASE_PATH ?>/webdatabase/view/<?= (int)$r['database_id'] ?>/<?= (int)$r['id'] ?>"><?= $esc($catalog[$r['database_id']]['name'].' #'.$r['id'].' · '.$r['caption']) ?></a>
<?php endforeach; ?>
</div>
<?php foreach ([-1=>tr_text('前へ','Previous'),1=>tr_text('次へ','Next')] as $delta=>$label):
if ($pageNo+$delta<1 || ($pageNo+$delta-1)*25>=$result['totals']['n']) continue; ?>
<a class="btn btn-link" href="<?= $url.'?'.$esc(http_build_query(['id'=>$id,'page'=>$pageNo+$delta]+$def)) ?>"><?= $label ?></a>
<?php endforeach; endif; ?>
</section></div></div>
<script>
(() => {
    const filter = document.querySelector('#insight-filter');
    const catalog = <?= json_encode(array_map(static fn($db)=>array_keys($db['fields']),$catalog),JSON_HEX_TAG) ?>;
    function refresh() {
        const ids = catalog[filter.elements.source.value] || [];
        for (const key of ['group','metric']) {
            const el = filter.elements[key];
            for (const o of el.options) o.hidden = !!Number(o.value) && !ids.includes(Number(o.value));
            if (el.selectedOptions[0]?.hidden) el.value = '0';
        }
    }
    filter.elements.source.addEventListener('change',refresh);
    refresh();
    document.getElementById('save-insight').addEventListener('formdata', e => {
        for (const [k,v] of new FormData(filter)) e.formData.set(k,v);
    });
})();
</script>
