<?php
namespace Core;

final class Dashboard
{
    public static function views(int $uid): array
    {
        $db=Database::getInstance();
        return array_column($db->fetchAll('SELECT id,name FROM teamspace_insights WHERE owner_id=? ORDER BY name,id',[$uid]),'name','id');
    }

    public static function selected(array $personal,array $views): array
    {
        return array_slice(array_intersect_key($views,array_flip($personal['insights'] ?? [])),0,3,true);
    }

    public static function validate(array $boxes, array $enabled): array
    {
        if (in_array('tasks',$enabled,true)) $enabled[]='overdue';
        $clean=[];
        foreach ($boxes as $key=>$box) {
            if (!in_array($key,$enabled,true) || !is_array($box) || !array_is_list($box) ||
                count($box)!==4 || count(array_filter($box,'is_int'))!==4) throw new \InvalidArgumentException();
            [$x,$y,$w,$h]=$box;
            if ($x<0 || $y<0 || $y>20000 || $w<100 || $x+$w>10000 || $h<140 || $h>2000) {
                throw new \InvalidArgumentException();
            }
            foreach ($clean as [$a,$b,$c,$d]) {
                if ($x<$a+$c && $a<$x+$w && $y<$b+$d && $b<$y+$h) throw new \InvalidArgumentException();
            }
            $clean[$key]=$box;
        }
        return $clean;
    }

    public static function version(array $personal): string
    {
        return hash('sha256',json_encode($personal['canvas'] ?? []));
    }
}
