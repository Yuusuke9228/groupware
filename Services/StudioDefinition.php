<?php
namespace Services;

final class StudioDefinition
{
    private static function check(bool $valid): void
    {
        if (!$valid) throw new \InvalidArgumentException('Invalid studio layout');
    }

    public static function validate(array $definition, array $catalog): void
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
