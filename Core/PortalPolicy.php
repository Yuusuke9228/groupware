<?php
namespace Core;

final class PortalPolicy
{
    public static function scopes(): array
    {
        $db = Database::getInstance();
        $options = ['defaults'=>tr_text('全社','Company')];
        foreach (['user','manager','admin'] as $role) $options['role_'.$role] = $role;
        foreach ($db->fetchAll("SELECT DISTINCT position FROM users WHERE position IS NOT NULL AND position<>'' ORDER BY position") as $r) {
            $options[self::position($r['position'])] = tr_text('役職：','Position: ').$r['position'];
        }
        foreach ($db->fetchAll('SELECT id,name FROM organizations ORDER BY name,id') as $r) {
            $options['org_'.$r['id']] = '#'.$r['id'].' '.$r['name'];
        }
        return $options;
    }

    private static function position(string $name): string
    {
        return 'pos_'.substr(hash('sha256',$name),0,32);
    }

    public static function layer(array $base, array $next): array
    {
        if (!empty($base['locked'])) return $base;
        $next['pinned'] = array_values(array_unique(array_merge($base['pinned'] ?? [],$next['pinned'] ?? [])));
        return array_replace($base,$next);
    }

    public static function read(int $id, ?string $scope = null): array
    {
        $db = Database::getInstance();
        $keys = ['defaults'];
        if ($scope !== null) {
            $keys = [$scope];
        } else {
            $u = $db->fetch('SELECT role,position,(SELECT MIN(organization_id) FROM user_organizations WHERE user_id=users.id AND is_primary=1) org FROM users WHERE id=?',[$id]);
            if ($u) {
                $keys[] = 'role_'.$u['role'];
                if (!empty($u['position'])) $keys[] = self::position($u['position']);
                if (!empty($u['org'])) $keys[] = 'org_'.$u['org'];
            }
        }
        $keys = array_map(static fn($k)=>'navigation_'.$k,$keys);
        $personal = 'navigation_user_'.$id;
        $args = array_merge($keys,[$personal]);
        $layouts = [];
        foreach ($db->fetchAll('SELECT setting_key,setting_value FROM settings WHERE setting_key IN ('.implode(',',array_fill(0,count($args),'?')).')',$args) as $row) {
            $value = json_decode($row['setting_value'],true);
            if (is_array($value)) $layouts[$row['setting_key']] = $value;
        }
        $base = [];
        foreach ($keys as $key) if (isset($layouts[$key])) $base = self::layer($base,$layouts[$key]);
        return [$base,$layouts[$personal] ?? []];
    }

    public static function apps(int $id, bool $company = false): array
    {
        $db = Database::getInstance();
        if (!$db->fetch("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='web_database_apps'")) return [];
        $user = $db->fetch('SELECT role FROM users WHERE id=?',[$id]);
        $catalog = (new \Services\WebAppQuery($db->getConnection(),$id,$user['role']==='admin'))->catalog();
        $apps = [];
        foreach ($db->fetchAll('SELECT id,name,definition FROM web_database_apps WHERE shared=1 OR owner_id=? ORDER BY name,id',[$company ? -1 : $id]) as $row) {
            $nodes = json_decode($row['definition'],true)['nodes'] ?? [];
            if ($nodes && !array_diff(array_column($nodes,'db'),array_keys($catalog))) $apps[$row['id']]=$row['name'];
        }
        return $apps;
    }

    public static function folders(array $input, array $apps): array
    {
        $paths = [];
        foreach ($apps as $id=>$name) {
            $path = $input[$id] ?? '';
            if (!is_string($path) || trim($path)==='') continue;
            $parts = array_map('trim',explode('/',trim($path)));
            if (count($parts)>3 || in_array('',$parts,true) || mb_strlen($path)>60) throw new \InvalidArgumentException();
            $paths[$id] = implode('/',$parts);
        }
        if (count($paths)>100) throw new \InvalidArgumentException();
        return $paths;
    }
}
