<?php
namespace Services;

use PDO;
use InvalidArgumentException;

final class WebAppQuery
{
    private $pdo;
    private $catalog = [];

    public function __construct(PDO $pdo, int $user, bool $admin)
    {
        $this->pdo = $pdo;
        $stmt = $pdo->prepare("SELECT d.id,d.name,f.id fid,f.name label,f.type,f.relation_database_id target
            FROM web_databases d LEFT JOIN web_database_fields f ON f.database_id=d.id
            WHERE CAST(? AS SIGNED)=1 OR d.is_public=1 OR d.creator_id=? OR EXISTS (
                SELECT 1 FROM web_database_permissions p WHERE p.database_id=d.id AND (
                (p.target_type='user' AND p.target_id=?) OR (p.target_type='organization' AND p.target_id IN
                (SELECT organization_id FROM user_organizations WHERE user_id=?))))
            ORDER BY d.name,f.sort_order,f.id");
        $stmt->execute([(int)$admin,$user,$user,$user]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $id = $r['id'];
            if (!isset($this->catalog[$id])) {
                $this->catalog[$id] = ['name'=>$r['name'],'fields'=>[0=>['name'=>'ID']]];
            }
            if ($r['fid']) {
                $this->catalog[$id]['fields'][$r['fid']] = ['name'=>$r['label'],'type'=>$r['type'],'target'=>$r['target']];
            }
        }
        foreach ($this->catalog as &$db) {
            foreach ($db['fields'] as &$field) {
                if (!isset($this->catalog[$field['target'] ?? 0])) {
                    unset($field['target']);
                }
            }
        }
    }

    public function catalog()
    {
        return $this->catalog;
    }

    private function check($ok)
    {
        if (!$ok) {
            throw new InvalidArgumentException('Invalid or inaccessible app configuration');
        }
    }

    private function column($alias, $db, $key)
    {
        $this->check(is_int($key) && isset($this->catalog[$db]['fields'][$key]));
        if (!$key) {
            return "$alias.id";
        }
        return "(SELECT v.value FROM web_database_record_data v WHERE v.record_id=$alias.id AND v.field_id=$key ORDER BY v.id DESC LIMIT 1)";
    }

    public function run(array $nodes)
    {
        $this->check(count($nodes) >= 1 && count($nodes) <= 12 && array_values($nodes) === $nodes);
        $select = $labels = $order = [];
        foreach ($nodes as $i=>$node) {
            $db = $node['db'] ?? null;
            $this->check(is_int($db) && isset($this->catalog[$db]) && is_array($node['columns'] ?? null));
            $alias = "r$i";
            $order[] = count($select);
            if (!$i) {
                $from = "web_database_records r0";
                $where = "r0.database_id=$db";
            } else {
                $p = $node['parent'] ?? null;
                $this->check(is_int($p) && $p >= 0 && $p < $i);
                $parentDb = $nodes[$p]['db'];
                $join = !empty($node['required']) ? 'INNER JOIN' : 'LEFT JOIN';
                $kind = $node['kind'] ?? '';
                $left = $node['left'] ?? null;
                $right = $node['right'] ?? null;
                if ($kind === 'key') {
                    $a = $this->column("r$p", $parentDb, $left);
                    $b = $this->column($alias, $db, $right);
                    $from .= " $join web_database_records $alias ON $alias.database_id=$db AND NULLIF(CAST($a AS CHAR),'')=CAST($b AS CHAR)";
                } else {
                    $this->check(in_array($kind,['forward','reverse'],true));
                    $forward = $kind === 'forward';
                    $source = $forward ? $parentDb : $db;
                    $target = $forward ? $db : $parentDb;
                    $field = $forward ? $left : $right;
                    $this->check(is_int($field) && (int)($this->catalog[$source]['fields'][$field]['target'] ?? 0) === $target);
                    list($start,$end) = $forward ? ['source_record_id','target_record_id'] : ['target_record_id','source_record_id'];
                    $from .= " $join (web_database_relations e$i INNER JOIN web_database_records $alias
                        ON $alias.id=e$i.$end AND $alias.database_id=$db)
                        ON e$i.$start=r$p.id AND e$i.source_field_id=$field AND e$i.target_database_id=$target";
                }
            }
            $this->check(array_is_list($node['columns']) && count($node['columns']) <= 12 && count(array_unique($node['columns'],SORT_REGULAR))===count($node['columns']));
            foreach ($node['columns'] as $id) $this->check(is_int($id) && $id>0);
            foreach (array_merge([0],array_unique($node['columns'])) as $key) {
                $select[] = $this->column($alias,$db,$key);
                $labels[] = ($i+1).' · '.$this->catalog[$db]['name'].' / '.$this->catalog[$db]['fields'][$key]['name'];
            }
        }
        $this->check(count($select)<=48);
        $predicate = [];
        $bindings = [];
        foreach ($nodes as $i=>$node) {
            $filter = $node['filter'] ?? null;
            if ($filter === null) continue;
            $column = $this->column("r$i", $node['db'], $filter['field'] ?? null);
            $op = $filter['op'] ?? '';
            $value = $filter['value'] ?? null;
            $this->check(is_string($value) && strlen($value)<=512);
            if ($op === 'contains') {
                $predicate[] = "INSTR($column, ?) > 0";
            } elseif ($filter['field']===0 && in_array($op,['>=','<='],true) && ctype_digit($value) && strlen($value)<=10) {
                $predicate[] = "$column $op ?";
            } elseif (in_array($op,['=','<>'],true)) {
                $predicate[] = "CAST($column AS CHAR) $op ?";
            } else {
                $this->check(in_array($op,['>=','<='],true) && is_numeric($value));
                $predicate[] = "CAST(NULLIF($column,'') AS DECIMAL(30,8)) $op CAST(? AS DECIMAL(30,8))";
            }
            $bindings[] = $value;
        }
        if ($predicate) $where .= ' AND '.implode(' AND ', $predicate);
        $sql = 'SELECT '.implode(',',$select)." FROM $from WHERE $where LIMIT 2001";
        // LIMIT alone does not bound the work needed to sort a branching join.
        if ($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
            $sql = stripos($this->pdo->getAttribute(PDO::ATTR_SERVER_VERSION), 'MariaDB') !== false
                ? 'SET STATEMENT max_statement_time=5 FOR '.$sql
                : 'SELECT /*+ MAX_EXECUTION_TIME(5000) */ '.substr($sql, 7);
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($bindings);
        $rows = $stmt->fetchAll(PDO::FETCH_NUM);
        if (count($rows)>2000) {
            throw new \LengthException('Result exceeds 2000 rows');
        }
        // Sorting before LIMIT forces a full scan even for rejected million-row results.
        usort($rows,static function($a,$b)use($order){
            foreach($order as $key)if($cmp=$a[$key]<=>$b[$key])return $cmp;
            return 0;
        });
        return compact('labels','rows');
    }
}
