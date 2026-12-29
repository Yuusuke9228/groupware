<?php
// 曜日名
$dayNames = ['日', '月', '火', '水', '木', '金', '土'];
$todayDow = $dayNames[date('w', strtotime($today))];
?>

<div class="gw-portal">
    <!-- ========== メインエリア ========== -->
    <div class="gw-portal-main">

        <!-- 日付表示 -->
        <div class="gw-portal-date">
            <?= get_locale() === 'en' ? date('D, M j, Y', strtotime($today)) : date('Y年n月j日', strtotime($today)) . ' (' . $todayDow . ')' ?>
            <?php if (!$navLayout['locked']): ?>
            <button type="button" id="canvas-edit" class="btn btn-outline-primary btn-sm ms-auto"><?= tr_text('配置を編集','Edit layout') ?></button>
            <?php endif; ?>
            <a class="float-end small" href="<?= BASE_PATH ?>/preferences/menu"><?= tr_text('表示設定', 'Customize') ?></a>
        </div>

        <?php if (isset($homeParts['today'])): ?>
        <!-- 今日の予定 ウィジェット -->
        <div data-widget="today" class="gw-widget">
            <div class="gw-widget-header">
                <div class="gw-widget-title">
                    <span class="icon"><i class="far fa-calendar-check"></i></span>
                    今日の予定
                    <?php if (!empty($todaySchedules)): ?>
                        <span class="badge bg-primary"><?php echo count($todaySchedules); ?></span>
                    <?php endif; ?>
                </div>
                <div class="gw-widget-actions">
                    <?php if ($featureGate->canCreate('schedule', $currentUser)): ?><a href="<?php echo BASE_PATH; ?>/schedule/create" class="btn btn-sm btn-primary">
                        <i class="fas fa-plus"></i> 予定登録
                    </a><?php endif; ?>
                    <a href="<?php echo BASE_PATH; ?>/schedule/organization-day?date=<?php echo $today; ?>&organization_id=<?php echo (int)$selectedOrganizationId; ?>" class="btn btn-sm btn-outline-secondary">
                        組織1日表示
                    </a>
                </div>
            </div>
            <div class="gw-widget-body">
                <?php if (empty($todaySchedules)): ?>
                    <div class="gw-empty-state">
                        <i class="far fa-calendar"></i>
                        今日の予定はありません
                    </div>
                <?php else: ?>
                    <div class="gw-schedule-list">
                        <?php foreach ($todaySchedules as $schedule): ?>
                            <?php
                            $priorityClass = $schedule['priority'] ?? 'normal';
                            $displayTime = $schedule['all_day'] ?
                                '終日' :
                                date('H:i', strtotime($schedule['start_time'])) . ' - ' .
                                date('H:i', strtotime($schedule['end_time']));
                            ?>
                            <a href="<?php echo BASE_PATH; ?>/schedule/view/<?php echo $schedule['id']; ?>" class="gw-schedule-item">
                                <div class="gw-schedule-color <?php echo $priorityClass; ?>"></div>
                                <div class="gw-schedule-time"><?php echo $displayTime; ?></div>
                                <div class="gw-schedule-content">
                                    <div class="gw-schedule-title"><?php echo htmlspecialchars($schedule['title']); ?></div>
                                    <div class="gw-schedule-meta">
                                        <?php if (!empty($schedule['creator_name'])): ?>
                                            <i class="fas fa-user"></i> <?php echo htmlspecialchars($schedule['creator_name']); ?>
                                        <?php endif; ?>
                                        <?php if (!empty($schedule['location'])): ?>
                                            <span class="ms-2"><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($schedule['location']); ?></span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <?php endif; ?>
        <?php if (isset($homeParts['week'])): ?>
        <!-- 週間スケジュール ウィジェット -->
        <div data-widget="week" class="gw-widget">
            <div class="gw-widget-header">
                <div class="gw-widget-title">
                    <span class="icon"><i class="far fa-calendar-alt"></i></span>
                    週間スケジュール
                    <?php if (!empty($selectedOrganization['name'])): ?>
                        <span style="font-weight:400;color:var(--text-muted);font-size:12px;">
                            (<?php echo htmlspecialchars($selectedOrganization['name']); ?>)
                        </span>
                    <?php endif; ?>
                </div>
                <div class="gw-widget-actions">
                    <a href="<?php echo BASE_PATH; ?>/schedule/organization-week?organization_id=<?php echo (int)$selectedOrganizationId; ?>" class="btn btn-sm btn-outline-secondary">
                        <i class="fas fa-external-link-alt"></i> 詳細表示
                    </a>
                </div>
            </div>
            <div class="gw-widget-body">
                <!-- 週ナビゲーション -->
                <div style="padding:8px 16px;background:var(--bg-sidebar);border-bottom:1px solid var(--border-light);">
                    <div class="gw-week-nav">
                        <div class="btn-group">
                            <a href="<?php echo BASE_PATH; ?>/?date=<?php echo date('Y-m-d', strtotime($weekStart->format('Y-m-d') . ' -7 days')); ?>" class="btn btn-sm btn-outline-secondary">
                                <i class="fas fa-chevron-left"></i>
                            </a>
                            <a href="<?php echo BASE_PATH; ?>/" class="btn btn-sm btn-outline-primary">今週</a>
                            <a href="<?php echo BASE_PATH; ?>/?date=<?php echo date('Y-m-d', strtotime($weekStart->format('Y-m-d') . ' +7 days')); ?>" class="btn btn-sm btn-outline-secondary">
                                <i class="fas fa-chevron-right"></i>
                            </a>
                        </div>
                        <span class="gw-week-range">
                            <?php echo $weekStart->format('n/j'); ?> - <?php echo $weekEnd->format('n/j'); ?>
                        </span>
                    </div>
                </div>

                <!-- 組織週間タイムライン -->
                <div class="home-org-timeline-wrap" style="overflow:auto;max-height:500px;-webkit-overflow-scrolling:touch;">
                    <?php if (empty($userWeekSchedules)): ?>
                        <div class="text-center text-muted p-4">組織メンバーがいません</div>
                    <?php else: ?>
                    <div class="home-org-timeline">
                        <!-- ヘッダー行 -->
                        <div class="home-org-header">
                            <div class="home-org-user-col">ユーザー</div>
                            <?php foreach ($weekDates as $date): ?>
                                <?php
                                $dow = date('w', strtotime($date));
                                $dn = $dayNames[$dow];
                                $isTd = $date === $today;
                                $wkend = ($dow == 0 || $dow == 6);
                                ?>
                                <div class="home-org-day-col <?= $isTd ? 'today' : '' ?> <?= $wkend ? 'weekend' : '' ?>">
                                    <div class="home-org-day-name"><?= $dn ?></div>
                                    <div class="home-org-day-num"><?= date('n/j', strtotime($date)) ?></div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <!-- ユーザー行 -->
                        <div class="home-org-body">
                            <?php foreach ($userWeekSchedules as $memberId => $memberData): ?>
                                <?php
                                $memberColorRaw = strtoupper((string)($memberData['user']['calendar_color'] ?? ''));
                                $hasMemberColor = preg_match('/^#[0-9A-F]{6}$/', $memberColorRaw) === 1;
                                $memberColorStyle = '';
                                if ($hasMemberColor) {
                                    $red = hexdec(substr($memberColorRaw, 1, 2));
                                    $green = hexdec(substr($memberColorRaw, 3, 2));
                                    $blue = hexdec(substr($memberColorRaw, 5, 2));
                                    $memberColorStyle = '--home-user-color: ' . $memberColorRaw . '; '
                                        . '--home-user-bg: rgba(' . $red . ', ' . $green . ', ' . $blue . ', 0.16); '
                                        . '--home-user-bg-strong: rgba(' . $red . ', ' . $green . ', ' . $blue . ', 0.24);';
                                }
                                ?>
                                <div class="home-org-row">
                                    <div class="home-org-user-col">
                                        <div class="home-org-user-name <?= $hasMemberColor ? 'has-color' : '' ?>" <?= $hasMemberColor ? 'style="' . htmlspecialchars('--home-user-color: ' . $memberColorRaw . ';', ENT_QUOTES, 'UTF-8') . '"' : '' ?>><?= htmlspecialchars($memberData['user']['display_name']) ?></div>
                                    </div>
                                    <?php foreach ($weekDates as $date): ?>
                                        <?php
                                        $dow = date('w', strtotime($date));
                                        $isTd = $date === $today;
                                        $wkend = ($dow == 0 || $dow == 6);
                                        $dayEvts = $memberData['daily'][$date] ?? [];
                                        usort($dayEvts, function($a, $b) {
                                            if ($a['all_day'] && !$b['all_day']) return -1;
                                            if (!$a['all_day'] && $b['all_day']) return 1;
                                            return strtotime($a['start_time']) - strtotime($b['start_time']);
                                        });
                                        $maxShow = 3;
                                        $showEvts = array_slice($dayEvts, 0, $maxShow);
                                        $remaining = max(0, count($dayEvts) - $maxShow);
                                        ?>
                                        <div class="home-org-day-cell <?= $isTd ? 'today' : '' ?> <?= $wkend ? 'weekend' : '' ?>">
                                            <?php foreach ($showEvts as $ev): ?>
                                                <?php
                                                $pClass = 'priority-' . ($ev['priority'] ?? 'normal');
                                                $tDisp = $ev['all_day'] ? '終日' : date('H:i', strtotime($ev['start_time'])) . '-' . date('H:i', strtotime($ev['end_time']));
                                                ?>
                                                <a href="<?= BASE_PATH ?>/schedule/view/<?= $ev['id'] ?>" class="home-org-item <?= $pClass ?> <?= $hasMemberColor ? 'home-org-item-user' : '' ?>" <?= $hasMemberColor ? 'style="' . htmlspecialchars($memberColorStyle, ENT_QUOTES, 'UTF-8') . '"' : '' ?>>
                                                    <span class="home-org-time"><?= $tDisp ?></span>
                                                    <span class="home-org-title"><?= htmlspecialchars($ev['title']) ?></span>
                                                </a>
                                            <?php endforeach; ?>
                                            <?php if ($remaining > 0): ?>
                                                <div class="home-org-more">他 <?= $remaining ?> 件</div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>

            </div>
        </div>

        <?php endif; ?>
        <!-- タスク概要 ウィジェット -->
        <?php if (isset($navItems['task']) && isset($taskSummary) && !empty($taskSummary)): ?>
        <div data-widget="tasks" class="gw-widget">
            <div class="gw-widget-header">
                <div class="gw-widget-title">
                    <span class="icon"><i class="fas fa-tasks"></i></span>
                    タスク概要
                </div>
                <div class="gw-widget-actions">
                    <a href="<?php echo BASE_PATH; ?>/task" class="btn btn-sm btn-outline-secondary">タスク管理</a>
                </div>
            </div>
            <div class="gw-widget-body with-padding">
                <div class="gw-stats-row">
                    <div class="gw-stat-card">
                        <div class="gw-stat-value"><?php echo $taskSummary['total'] ?? 0; ?></div>
                        <div class="gw-stat-label">担当タスク</div>
                    </div>
                    <div class="gw-stat-card">
                        <div class="gw-stat-value" style="color:var(--success);">
                            <?php
                            $completed = 0;
                            foreach ($taskSummary['status'] ?? [] as $status) {
                                if ($status['status'] == 'completed') { $completed = $status['count']; break; }
                            }
                            echo $completed;
                            ?>
                        </div>
                        <div class="gw-stat-label">完了</div>
                    </div>
                    <div class="gw-stat-card">
                        <div class="gw-stat-value" style="color:var(--warning);"><?php echo $taskSummary['due_dates']['today'] ?? 0; ?></div>
                        <div class="gw-stat-label">今日期限</div>
                    </div>
                    <div class="gw-stat-card">
                        <div class="gw-stat-value" style="color:var(--danger);"><?php echo $taskSummary['due_dates']['overdue'] ?? 0; ?></div>
                        <div class="gw-stat-label">期限切れ</div>
                    </div>
                </div>

                <!-- ステータスバー -->
                <?php if (!empty($taskSummary['status'])): ?>
                <div style="margin-top:12px;">
                    <div class="progress" style="height:8px;border-radius:4px;">
                        <?php
                        $statusColors = ['not_started' => 'bg-secondary', 'in_progress' => 'bg-primary', 'completed' => 'bg-success', 'deferred' => 'bg-warning'];
                        foreach ($taskSummary['status'] ?? [] as $st) {
                            $pct = ($st['count'] / max(1, $taskSummary['total'])) * 100;
                            $col = $statusColors[$st['status']] ?? 'bg-info';
                            echo '<div class="progress-bar '.$col.'" style="width:'.$pct.'%"></div>';
                        }
                        ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- 近日タスク -->
                <?php if (!empty($upcomingTasks)): ?>
                <div style="margin-top:16px;">
                    <h6 style="font-size:12px;font-weight:600;color:var(--text-secondary);margin-bottom:8px;">近日中のタスク</h6>
                    <?php foreach (array_slice($upcomingTasks, 0, 3) as $task): ?>
                        <?php
                        $priorityColors = ['highest' => 'danger', 'high' => 'warning', 'normal' => 'primary', 'low' => 'info', 'lowest' => 'secondary'];
                        $pc = $priorityColors[$task['priority']] ?? 'primary';
                        ?>
                        <a href="<?php echo BASE_PATH; ?>/task/card/<?php echo $task['id']; ?>" class="gw-list-item" style="padding:8px 0;">
                            <div class="gw-list-content">
                                <div class="gw-list-title"><?php echo htmlspecialchars($task['title']); ?></div>
                                <div class="gw-list-desc">
                                    <span class="badge bg-<?php echo $pc; ?>" style="font-size:10px;"><?php echo $task['due_date'] ? date('n/j', strtotime($task['due_date'])) . ' 期限' : '期限なし'; ?></span>
                                </div>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

    </div>

    <!-- ========== サイドバー ========== -->
    <div class="gw-portal-sidebar">
        <?php if (!$navLayout['locked'] && isset($navItems['webdatabase'])):
            [, $personalHome] = \Core\Navigation::load((int)$currentUser['id']);
            if (!empty($personalHome['insights'])):
                foreach (\Core\Dashboard::selected($personalHome,\Core\Dashboard::views((int)$currentUser['id'])) as $viewId=>$label): ?>
                <div class="gw-widget" data-widget="insight-<?= (int)$viewId ?>">
                    <div class="gw-widget-header"><a class="gw-widget-title text-break" href="<?= BASE_PATH ?>/webdatabase/insights?id=<?= (int)$viewId ?>"><?= htmlspecialchars($label) ?></a></div>
                    <div class="gw-widget-body p-3" aria-live="polite">
                        <small><?= tr_text('合計','Total') ?></small>
                        <output class="d-block fs-3">...</output>
                        <span class="text-muted"></span>
                    </div>
                </div>
                <?php endforeach;
            endif;
        endif; ?>

        <?php if (isset($homeParts['inbox'])): ?>
        <!-- 未読メッセージ -->
        <div data-widget="inbox" class="gw-widget">
            <div class="gw-widget-header">
                <div class="gw-widget-title">
                    <span class="icon"><i class="far fa-envelope"></i></span>
                    メッセージ
                    <?php if (!empty($unreadMessages)): ?>
                        <span class="badge bg-danger"><?php echo count($unreadMessages); ?></span>
                    <?php endif; ?>
                </div>
                <div class="gw-widget-actions">
                    <?php if ($featureGate->canCreate('messages', $currentUser)): ?><a href="<?php echo BASE_PATH; ?>/messages/compose" class="btn btn-sm btn-primary"><i class="fas fa-pen"></i></a><?php endif; ?>
                    <a href="<?php echo BASE_PATH; ?>/messages/inbox" class="btn btn-sm btn-outline-secondary">受信箱</a>
                </div>
            </div>
            <div class="gw-widget-body">
                <?php if (empty($unreadMessages)): ?>
                    <div class="gw-empty-state">
                        <i class="far fa-envelope-open"></i>
                        未読メッセージなし
                    </div>
                <?php else: ?>
                    <?php foreach ($unreadMessages as $msg): ?>
                        <a href="<?php echo BASE_PATH; ?>/messages/view/<?php echo $msg['id']; ?>" class="gw-list-item unread">
                            <div class="gw-list-icon">
                                <i class="far fa-envelope"></i>
                            </div>
                            <div class="gw-list-content">
                                <div class="gw-list-title"><?php echo htmlspecialchars($msg['subject']); ?></div>
                                <div class="gw-list-desc"><?php echo htmlspecialchars($msg['sender_name']); ?> から</div>
                            </div>
                            <span class="gw-list-time"><?php echo date('n/j H:i', strtotime($msg['created_at'])); ?></span>
                        </a>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <?php endif; ?>
        <?php if (isset($homeParts['alerts'])): ?>
        <!-- 通知 -->
        <div data-widget="alerts" class="gw-widget">
            <div class="gw-widget-header">
                <div class="gw-widget-title">
                    <span class="icon"><i class="far fa-bell"></i></span>
                    通知
                    <?php if (!empty($unreadNotifications)): ?>
                        <span class="badge bg-danger"><?php echo count($unreadNotifications); ?></span>
                    <?php endif; ?>
                </div>
                <div class="gw-widget-actions">
                    <a href="<?php echo BASE_PATH; ?>/notifications" class="btn btn-sm btn-outline-secondary">すべて</a>
                </div>
            </div>
            <div class="gw-widget-body">
                <?php if (empty($unreadNotifications)): ?>
                    <div class="gw-empty-state">
                        <i class="far fa-bell-slash"></i>
                        未読通知なし
                    </div>
                <?php else: ?>
                    <?php foreach ($unreadNotifications as $notif): ?>
                        <a href="<?php echo BASE_PATH . $notif['link']; ?>" class="gw-list-item">
                            <div class="gw-list-icon" style="background:#e6f4ea;color:var(--success);">
                                <i class="fas fa-bell"></i>
                            </div>
                            <div class="gw-list-content">
                                <div class="gw-list-title"><?php echo htmlspecialchars($notif['title']); ?></div>
                                <div class="gw-list-desc"><?php echo htmlspecialchars($notif['content']); ?></div>
                            </div>
                            <span class="gw-list-time"><?php echo date('n/j H:i', strtotime($notif['created_at'])); ?></span>
                        </a>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <?php endif; ?>
        <!-- 期限切れタスク -->
        <?php if (isset($navItems['task']) && !empty($overdueTasks)): ?>
        <div data-widget="overdue" class="gw-widget" style="border-color:var(--danger);">
            <div class="gw-widget-header" style="background:#fce8e6;">
                <div class="gw-widget-title" style="color:var(--danger);">
                    <span class="icon"><i class="fas fa-exclamation-triangle"></i></span>
                    期限切れタスク
                    <span class="badge bg-danger"><?php echo count($overdueTasks); ?></span>
                </div>
            </div>
            <div class="gw-widget-body">
                <?php foreach ($overdueTasks as $task): ?>
                    <a href="<?php echo BASE_PATH; ?>/task/card/<?php echo $task['id']; ?>" class="gw-list-item">
                        <div class="gw-list-icon" style="background:#fce8e6;color:var(--danger);">
                            <i class="fas fa-exclamation"></i>
                        </div>
                        <div class="gw-list-content">
                            <div class="gw-list-title"><?php echo htmlspecialchars($task['title']); ?></div>
                            <div class="gw-list-desc">
                                <span class="text-danger"><?php echo date('n/j', strtotime($task['due_date'])); ?> 期限</span>
                                <span class="text-muted ms-1"><?php echo htmlspecialchars($task['board_name']); ?></span>
                            </div>
                        </div>
                    </a>
                <?php endforeach; ?>
                <div style="padding:8px 16px;text-align:center;border-top:1px solid var(--border-light);">
                    <a href="<?php echo BASE_PATH; ?>/task/my-tasks?due_date=overdue" class="btn btn-sm btn-outline-danger">すべて表示</a>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <?php if (!empty($portalLinks)): ?>
        <div data-widget="portal" class="gw-widget">
            <div class="gw-widget-header">
                <div class="gw-widget-title">
                    <span class="icon"><i class="fas fa-door-open"></i></span>
                    <?php echo htmlspecialchars(tr_text('社内システム入口', 'Internal systems')); ?>
                </div>
            </div>
            <div class="gw-widget-body with-padding">
                <div class="d-grid gap-2">
                    <?php foreach ($portalLinks as $link): ?>
                        <a href="<?php echo htmlspecialchars($link['url']); ?>" target="<?php echo htmlspecialchars($link['target'] ?: '_blank'); ?>" rel="noopener noreferrer" class="btn btn-sm btn-outline-primary text-start">
                            <i class="<?php echo htmlspecialchars($link['icon_class'] ?: 'fas fa-link'); ?> me-2"></i><?php echo htmlspecialchars($link['title']); ?>
                            <?php if (!empty($link['description'])): ?><small class="d-block text-muted mt-1"><?php echo htmlspecialchars($link['description']); ?></small><?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <?php if (isset($homeParts['quick']) && array_filter(['schedule','messages','workflow','daily_report'], static function ($key) use ($featureGate, $currentUser) { return $featureGate->canCreate($key, $currentUser); })): ?>
        <!-- クイックリンク -->
        <div data-widget="quick" class="gw-widget">
            <div class="gw-widget-header">
                <div class="gw-widget-title">
                    <span class="icon"><i class="fas fa-link"></i></span>
                    クイックアクセス
                </div>
            </div>
            <div class="gw-widget-body with-padding">
                <div class="d-grid gap-2">
                    <?php if ($featureGate->canCreate('schedule', $currentUser)): ?><a href="<?php echo BASE_PATH; ?>/schedule/create" class="btn btn-sm btn-outline-primary text-start">
                        <i class="far fa-calendar-plus me-2"></i>予定登録
                    </a><?php endif; ?>
                    <?php if ($featureGate->canCreate('messages', $currentUser)): ?><a href="<?php echo BASE_PATH; ?>/messages/compose" class="btn btn-sm btn-outline-primary text-start">
                        <i class="far fa-edit me-2"></i>メッセージ作成
                    </a><?php endif; ?>
                    <?php if ($featureGate->canCreate('workflow', $currentUser)): ?><a href="<?php echo BASE_PATH; ?>/workflow/requests" class="btn btn-sm btn-outline-primary text-start">
                        <i class="fas fa-file-alt me-2"></i>ワークフロー申請
                    </a><?php endif; ?>
                    <?php if ($featureGate->canCreate('daily_report', $currentUser)): ?><a href="<?php echo BASE_PATH; ?>/daily-report/create" class="btn btn-sm btn-outline-primary text-start">
                        <i class="fas fa-pencil-alt me-2"></i>日報作成
                    </a><?php endif; ?>
                </div>
            </div>
        </div>

        <?php endif; ?>
    </div>
</div>

<?php if (!empty($navLayout['grid'])): ?>
<style>
.gw-portal.custom-grid {grid-template-columns:repeat(12,minmax(0,1fr));align-items:start}
.custom-grid > .gw-portal-main,.custom-grid > .gw-portal-sidebar {display:contents}
.custom-grid .gw-portal-date {grid-column:span 12}
.custom-grid .gw-widget {grid-column:span var(--cols);order:var(--rank);height:var(--size);overflow:auto}
@media(max-width:760px){.custom-grid .gw-widget{grid-column:span 12;height:auto}}
</style>
<script>
(() => {
    const grid = <?= json_encode($navLayout['grid'],JSON_HEX_TAG) ?>;
    const portal = document.querySelector('.gw-portal');
    portal.classList.add('custom-grid');
    portal.querySelectorAll('[data-widget]').forEach(el => {
        const [cols, rank, height] = grid[el.dataset.widget] || [6,12,0];
        el.style.setProperty('--cols',cols);
        el.style.setProperty('--rank',rank);
        el.style.setProperty('--size',height ? Math.max(160,height)+'px' : 'auto');
    });
})();
</script>
<?php endif; ?>

<?php if (!$navLayout['locked']):
    [, $canvasPrefs] = \Core\Navigation::load((int)$currentUser['id']);
    $canvasSettings = [
        'boxes'=>$canvasPrefs['canvas'] ?? [],
        'version'=>\Core\Dashboard::version($canvasPrefs),
        'token'=>$this->generateCsrfToken(),
        'url'=>BASE_PATH.'/preferences/dashboard',
        'records'=>tr_text('該当件数','Records'),
        'unavailable'=>tr_text('集計を取得できません。','Summary unavailable.'),
        'move'=>tr_text('移動','Move'),'size'=>tr_text('サイズ変更','Resize'),
        'error'=>tr_text('保存できませんでした。再読み込みして確認してください。','Not saved. Reload and check your changes.'),
    ];
?>
<link rel="stylesheet" href="<?= BASE_PATH ?>/css/dashboard.css?v=180">
<div id="canvas-tools" hidden>
    <span role="status"><?= tr_text('ドラッグまたは矢印キーで移動・サイズ変更','Drag or use arrow keys to move and resize') ?></span>
    <button class="btn btn-sm btn-light" id="canvas-undo"><?= tr_text('元に戻す','Undo') ?></button>
    <button class="btn btn-sm btn-light" id="canvas-reset"><?= tr_text('標準に戻す','Reset') ?></button>
    <button class="btn btn-sm btn-light" id="canvas-cancel"><?= tr_text('取消','Cancel') ?></button>
    <button class="btn btn-sm btn-primary" id="canvas-save"><?= tr_text('保存','Save') ?></button>
</div>
<script type="application/json" id="canvas-settings"><?= json_encode($canvasSettings,JSON_HEX_TAG) ?></script>
<script src="<?= BASE_PATH ?>/js/dashboard.js?v=1801"></script>
<?php endif; ?>
