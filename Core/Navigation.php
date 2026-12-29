<?php
namespace Core;

final class Navigation
{
    // Only trusted routes and icons belong here. Preferences contain keys, never URLs.
    public static function catalog()
    {
        return [
            'home' => ['/', 'icon_portal.svg', t('menu.top')],
            'schedule' => ['/schedule', 'icon_schedule.svg', t('menu.schedule')],
            'messages' => ['/messages/inbox', 'icon_message.svg', t('menu.messages')],
            'chat' => ['/chat', 'icon_chat.png', tr_text('チャット', 'Chat')],
            'workflow' => ['/workflow', 'icon_workflow.svg', t('menu.workflow')],
            'task' => ['/task', 'icon_todo.svg', t('menu.task')],
            'daily_report' => ['/daily-report', 'icon_report.svg', t('menu.daily_report')],
            'visual_boards' => ['/visual-boards', 'icon_project_management.svg', tr_text('ビジュアルボード', 'Visual Boards')],
            'bulletin' => ['/bulletin', 'icon_bulletin.svg', t('menu.bulletin')],
            'webdatabase' => ['/webdatabase', 'icon_appsuite.svg', t('menu.webdatabase')],
            'address_book' => ['/address-book', 'icon_address_book.svg', t('menu.address_book')],
            'facility' => ['/facility', 'icon_equipment_reservation.svg', t('menu.facility')],
            'file_share' => ['/file-share', 'icon_drive.svg', tr_text('ファイル共有', 'File Sharing')],
            'files' => ['/files', 'icon_cabinet.svg', t('menu.file_management')],
            'integrations' => ['/integrations', 'icon_smartphone.png', t('menu.integrations')],
            'notifications' => ['/notifications', 'icon_info.svg', t('header.notifications')],
            'settings' => ['/settings', 'icon_management_function.png', t('header.system_settings')],
        ];
    }

    public static function available(FeatureGate $gate, array $user, bool $adminEditor = false)
    {
        if (!$adminEditor) $gate->prepareMenu($user);
        $items = self::catalog();
        foreach ($items as $key => $item) {
            if ($key === 'settings') {
                if (($user['role'] ?? '') !== 'admin') unset($items[$key]);
            } elseif (!$adminEditor && !in_array($key, ['home', 'notifications'], true)
                && !$gate->canAccess($key, $user)) {
                unset($items[$key]);
            }
        }
        return $items;
    }

    public static function load(int $userId, ?string $scope = null)
    {
        return PortalPolicy::read($userId, $scope);
    }

    private static function keys($input, array $allowed)
    {
        $keys = [];
        foreach (is_array($input) ? $input : [] as $key) {
            if (is_string($key) && in_array($key, $allowed, true)) $keys[$key] = true;
        }
        return array_keys($keys);
    }

    public static function widgets()
    {
        return [
            'today' => tr_text('今日の予定', "Today's schedule"),
            'week' => tr_text('週間スケジュール', 'Weekly schedule'),
            'tasks' => tr_text('タスク概要・期限切れ', 'Tasks and overdue items'),
            'inbox' => tr_text('未読メッセージ', 'Unread messages'),
            'alerts' => tr_text('通知', 'Notifications'),
            'portal' => tr_text('社内システム入口', 'Internal systems'),
            'quick' => tr_text('クイックアクセス', 'Quick access'),
        ];
    }

    public static function resolve(array $available, array $defaults, array $personal)
    {
        $allowed = array_values(array_diff($available, ['home']));
        $locked = !empty($defaults['locked']);
        if ($locked) $personal = [];
        $pinned = self::keys($defaults['pinned'] ?? [], $allowed);
        $order = array_values(array_unique(array_merge(
            $pinned, self::keys($personal['order'] ?? [], $allowed),
            self::keys($defaults['order'] ?? [], $allowed), $allowed
        )));
        $hidden = array_diff(self::keys($defaults['hidden'] ?? [], $allowed),
            self::keys($personal['shown'] ?? [], $allowed));
        $hidden = array_diff(array_merge($hidden, self::keys($personal['hidden'] ?? [], $allowed)), $pinned);
        $visible = array_merge(['home'], array_diff($order, $hidden));
        $widgets = self::widgets();
        foreach (['today'=>'schedule', 'week'=>'schedule', 'tasks'=>'task', 'inbox'=>'messages'] as $part=>$module) {
            if (!in_array($module, $allowed, true)) unset($widgets[$part]);
        }
        $enabled = array_diff(array_keys($widgets), self::keys($personal['off'] ?? $defaults['off'] ?? [], array_keys($widgets)));
        $grid = $personal['grid'] ?? $defaults['grid'] ?? [];
        $folders = $personal['folders'] ?? $defaults['folders'] ?? [];
        return compact('grid','folders','order', 'visible', 'pinned', 'locked', 'widgets', 'enabled');
    }

    public static function parse(array $input, array $state, bool $admin)
    {
        $allowed = $state['order'];
        $order = self::keys($input['order'] ?? [], $allowed);
        if (count($order) !== count($allowed) || $order !== ($input['order'] ?? null)) {
            throw new \InvalidArgumentException('Invalid menu order');
        }
        $shown = self::keys($input['shown'] ?? [], $allowed);
        $pinned = $admin ? self::keys($input['pinned'] ?? [], $order) : $state['pinned'];
        $pinned = array_values(array_intersect($order, $pinned));
        $hidden = array_values(array_diff($order, $shown, $pinned));
        $parts = array_keys($state['widgets']);
        $off = array_values(array_diff($parts, self::keys($input['widgets'] ?? [], $parts)));
        $grid = [];
        foreach ($parts as $part) {
            $size = (int)($input['width'][$part] ?? 0);
            if ($size >= 1 && $size <= 12) {
                $grid[$part] = [$size, max(1,min(12,(int)($input['rank'][$part] ?? 1))), max(0,min(900,(int)($input['height'][$part] ?? 0)))];
            }
        }
        if (!$admin) return ['grid'=>$grid,'off' => $off, 'order' => $order, 'hidden' => $hidden, 'shown' => array_values(array_diff($shown, $pinned))];
        $locked = isset($input['locked']);
        return compact('grid','order', 'hidden', 'pinned', 'locked', 'off');
    }
}
