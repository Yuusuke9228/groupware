<?php
namespace Services;

use Core\Database;
use InvalidArgumentException;

final class Insights
{
    public static function definition(array $data, array $catalog, bool $automate, bool $external): array
    {
        $db = (int)($data['source'] ?? 0);
        if ($db && !isset($catalog[$db])) throw new InvalidArgumentException();
        $q = trim((string)($data['q'] ?? ''));
        if (mb_strlen($q)>100) throw new InvalidArgumentException();
        $group = (int)($data['group'] ?? 0);
        $metric = (int)($data['metric'] ?? 0);
        $fields = $catalog[$db]['fields'] ?? [];
        if ($group && !isset($fields[$group])) throw new InvalidArgumentException();
        if ($metric && !in_array($fields[$metric]['type'] ?? '', ['number','currency','percent'], true)) throw new InvalidArgumentException();
        $op = $data['op'] ?? 'ge';
        $threshold = $data['threshold'] ?? '1';
        if (!in_array($op,['ge','lt','eq'],true) || !is_numeric($threshold) || !is_finite((float)$threshold)) throw new InvalidArgumentException();
        $threshold = (float)$threshold;
        $interval = (int)($data['interval'] ?? 0);
        if (!in_array($interval,[0,60,1440],true) || ($interval && !$automate)) throw new InvalidArgumentException();
        $yes = $data['yes'] ?? 'notify';
        $no = $data['no'] ?? 'skip';
        foreach ([$yes,$no] as $action) {
            if (!in_array($action,['notify','skip','webhook'],true) || ($action==='webhook' && !$external)) throw new InvalidArgumentException();
        }
        return ['source'=>$db]+compact('q','group','metric','op','threshold','interval','yes','no');
    }

    public static function branch(array $def, float $value): string
    {
        $pass = match($def['op']) {
            'ge'=>$value >= $def['threshold'], 'lt'=>$value < $def['threshold'], 'eq'=>$value == $def['threshold']
        };
        return $pass ? $def['yes'] : $def['no'];
    }

    // Authorize against the current catalog, not a list of IDs captured at save time.
    public static function run(Database $db, array $def, array $catalog, int $page=1, bool $summaryOnly=false): array
    {
        $ids = $def['source'] ? array_intersect(array_keys($catalog),[$def['source']]) : array_keys($catalog);
        if (!$ids) throw new InvalidArgumentException();
        $args = array_values($ids);
        $where = 'r.database_id IN ('.implode(',',array_fill(0,count($args),'?')).')';
        if ($def['q']!=='') {
            $where .= ' AND EXISTS (SELECT 1 FROM web_database_record_data s JOIN web_database_fields f ON f.id=s.field_id AND f.database_id=r.database_id WHERE s.record_id=r.id AND LOCATE(?,s.value)>0)';
            $args[] = $def['q'];
        }
        $cell = static fn($id)=>'(SELECT v.value FROM web_database_record_data v WHERE v.record_id=r.id AND v.field_id='.(int)$id.' ORDER BY v.id DESC LIMIT 1)';
        $value = $def['metric'] ? 'COALESCE(SUM(CAST('.$cell($def['metric']).' AS DECIMAL(30,6))),0)' : 'COUNT(*)';
        $from = " FROM web_database_records r WHERE $where";
        $totals = $db->fetch("SELECT COUNT(*) n,$value amount".$from,$args);
        if ($summaryOnly) return $totals;
        $label = $def['group'] ? 'LEFT('.$cell($def['group']).',100)' : 'r.database_id';
        $groups = $db->fetchAll("SELECT $label category,$value amount".$from.' GROUP BY category ORDER BY amount DESC,category LIMIT 31',$args);
        if (!$def['group']) {
            foreach ($groups as $i=>$row) $groups[$i]['category']=$catalog[$row['category']]['name'];
        }
        $offset = (max(1,min(1000000,$page))-1)*25;
        $records = $db->fetchAll("SELECT r.id,r.database_id,(SELECT LEFT(t.value,100) FROM web_database_record_data t JOIN web_database_fields f ON f.id=t.field_id AND f.database_id=r.database_id WHERE t.record_id=r.id ORDER BY f.sort_order,f.id LIMIT 1) caption".$from." ORDER BY r.id DESC LIMIT 25 OFFSET $offset",$args);
        return compact('totals','groups','records');
    }
}
