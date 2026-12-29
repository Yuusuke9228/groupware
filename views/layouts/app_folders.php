<?php
$menuApps = \Core\PortalPolicy::apps((int)$currentUser['id']);
$tree = [];
foreach ($navLayout['folders'] as $appId=>$folder) {
    if (!isset($menuApps[$appId])) continue;
    $branch = &$tree;
    foreach (explode('/', $folder) as $segment) $branch = &$branch['children'][$segment];
    $branch['apps'][$appId] = $menuApps[$appId];
    unset($branch);
}
$renderFolders = static function ($node) use (&$renderFolders) {
    foreach ($node['children'] ?? [] as $name=>$child) {
        echo '<details class="px-2 py-1"><summary>'.htmlspecialchars($name).'</summary>';
        $renderFolders($child);
        echo '</details>';
    }
    foreach ($node['apps'] ?? [] as $id=>$name) {
        echo '<a class="dropdown-item text-wrap" href="'.BASE_PATH.'/webdatabase/studio?app='.(int)$id.'">'.htmlspecialchars($name).'</a>';
    }
};
?>
<li style="max-height:45vh;overflow:auto" onclick="event.stopPropagation()"><?php $renderFolders($tree); ?></li>
