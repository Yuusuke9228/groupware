<?php
namespace Services;

final class StudioDefinition
{
    private static function check(bool $valid): void
    {
        if (!$valid) throw new \InvalidArgumentException('Invalid studio layout');
    }

    public static function validate(array $definition, array $catalog, array $visible=[]): void
    {
        $layout = $definition['layout'] ?? [];
        $report = $definition['report'] ?? [];
        self::check(is_array($layout) && is_array($report));
        $items = $layout['items'] ?? [];
        $columns = $report['columns'] ?? [];
        self::check(is_array($items) && array_is_list($items) && count($items)<=96);
        self::check(is_array($columns) && array_is_list($columns) && count($columns)<=48);
        $keys = [];
        foreach ($definition['nodes'] as $i=>$node) {
            foreach (array_merge([0],$node['columns']) as $id) $keys["$i-{$node['db']}-$id"]=true;
        }
        $blocks=$report['blocks']??[];
        self::check(is_array($blocks) && array_is_list($blocks) && count($blocks)<=40);
        self::check(in_array($report['limit']??20,[10,15,20,30],true));
        self::check(in_array($report['media']??'A4',['A3','A4','A5','B4','B5','postcard','receipt'],true));
        self::check(in_array($report['paper']??'portrait',['portrait','landscape'],true));
        $children=[];
        foreach ($blocks as $b) {
            self::check(is_array($b));
            foreach (['ink','fill'] as $color) {
                if (isset($b[$color])) self::check(is_string($b[$color]) && preg_match('/^#[a-f0-9]{6}$/iD',$b[$color])===1);
            }
            foreach (['bold','italic','underline','vertical','outline','locked','subtotal','nested'] as $flag) {
                self::check(is_bool($b[$flag]??false));
            }
            self::check(in_array($b['when']??'all',['all','first','last'],true));
            self::check(in_array($b['sym']??'code128',['code128','code39','ean8','ean13','itf14','interleaved2of5','rationalizedCodabar','gs1-128','datamatrix','pdf417'],true));
            $childKeys=$keys;
            if (!empty($b['app'])) {
                $app=$b['app'];
                self::check(is_int($app) && isset($visible[$app]) && ($b['kind']??null)==='sub');
                $children[$app]=true;
                self::check(count($children)<=5);
                $childKeys=[];
                foreach (json_decode($visible[$app]['definition'],true)['nodes'] as $i=>$n) {
                    foreach (array_merge([0],$n['columns']) as $id) $childKeys["$i-{$n['db']}-$id"]=true;
                }
            }
            self::check(is_array($b) && in_array($b['kind']??null,['field','label','page','line','code','qr','formula','sub','table','date','oval','box','check','stamp','chart','pivot'],true));
            foreach (['x','y','w','h','font'] as $key) {
                self::check(is_int($b[$key]??null) && $b[$key]>=0 && $b[$key]<=300);
            }
            self::check($b['w']>=6 && $b['h']>=2 && $b['font']>=6 && $b['font']<=48);
            self::check(in_array($b['align']??null,['left','center','right'],true));
            if(in_array($b['kind'],['field','check','qr','code'],true))self::check(is_string($b['key']??null)&&isset($keys[$b['key']]));
            if($b['kind']==='formula') self::check(is_string($b['expr']??null)&&trim($b['expr'])!=='');
            if($b['kind']==='sub')self::check(is_string($b['group']??null)&&isset($keys[$b['group']])&&is_string($b['link']??$b['group'])&&isset($childKeys[$b['link']??$b['group']]));
            if(!empty($b['nested']))self::check(!empty($b['app'])&&$b['kind']==='sub');
            if(in_array($b['kind'],['chart','pivot'],true)){
                foreach(['key','group','detail'] as $ref)self::check(is_string($b[$ref]??null)&&isset($keys[$b[$ref]]));
            }
            $cells=$b['columns']??[];
            self::check(is_array($cells) && array_is_list($cells) && count($cells)<=12);
            foreach (array_merge([$b],$cells) as $index=>$cell) {
                self::check(is_array($cell) && is_string($cell['label']??'') && mb_strlen($cell['label']??'')<=150);
                foreach (['key','group','link','detail'] as $key) {
                    $ref=$cell[$key]??'';
                    $valid=$index===0 && in_array($key,['group','key'],true)?$keys:$childKeys;
                    self::check(is_string($ref) && ($ref==='' || isset($valid[$ref])));
                }
                $expr=$cell['expr']??'';
                self::check(is_string($expr) && strlen($expr)<=400);
                if($expr!=='')new ReportExpression($expr);
                preg_match_all('/\[([^\]]+)\]/',$expr,$matches);
                foreach ($matches[1] as $ref) self::check(isset($childKeys[$ref]));
            }
        }
        $root = $definition['nodes'][0]['db'];
        $seen = [];
        foreach ($items as $item) {
            self::check(is_array($item) && is_string($item['label'] ?? null) && mb_strlen($item['label'])<=150);
            if (($item['heading'] ?? false) === true) continue;
            $id = $item['id'] ?? null;
            self::check(($layout['db'] ?? null)===$root && is_string($id) && ctype_digit($id) && !isset($seen[$id]));
            self::check(isset($catalog[$root]['fields'][$id]['type']) && in_array($item['width'] ?? null,[3,4,6,12],true));
            $seen[$id]=true;
        }
        foreach (['title','issuer','notes'] as $key) {
            $value=$report[$key] ?? '';
            self::check(is_string($value) && mb_strlen($value)<=150);
        }
        foreach (['detail','group'] as $key) {
            $value=$report[$key] ?? '';
            self::check(is_string($value) && (!$columns || $value==='' || isset($keys[$value])));
        }
        foreach ($columns as $column) {
            self::check(is_array($column) && is_string($column['label'] ?? null) && mb_strlen($column['label'])<=150);
            self::check(in_array($column['band'] ?? null,['head','line','foot'],true));
            self::check(in_array($column['format'] ?? null,['text','yen','number','date'],true));
            self::check(is_string($column['key'] ?? null) && isset($keys[$column['key']]));
            $factor=$column['factor'] ?? '';
            self::check(is_string($factor) && ($factor==='' || isset($keys[$factor])));
        }
    }
}
