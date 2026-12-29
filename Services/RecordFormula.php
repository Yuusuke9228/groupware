<?php
namespace Services;

final class RecordFormula
{
    public static function apply(array $fields, array &$values): void
    {
        $names=$formulas=$visiting=[];
        foreach ($fields as $f) {
            $id=(int)$f['id'];
            $names[$f['name']] = isset($names[$f['name']]) ? -1 : $id;
            if ($f['type']==='calc') $formulas[$id]=trim((string)($f['calc_formula']??''));
        }
        $resolve=function ($id) use (&$resolve,&$values,&$formulas,&$visiting,$names) {
            if (isset($visiting[$id]) || $id<1 || count($visiting)>32) throw new \InvalidArgumentException();
            if (!isset($formulas[$id])) {
                $v=$values[$id]??0;
                if ($v==='') return 0;
                if (!is_numeric($v)) throw new \InvalidArgumentException();
                return (float)$v;
            }
            $visiting[$id]=true;
            $formula=$formulas[$id];
            if (strlen($formula)>1024) throw new \InvalidArgumentException();
            preg_match_all('/\{[^{}]+\}|\d+(?:\.\d+)?|\S/u',$formula,$matches);
            $tokens=$matches[0];
            $i=0;
            $parse=function($min=1) use (&$parse,&$i,$tokens,$resolve,$names) {
                $tok=$tokens[$i++]??'';
                if ($tok==='(') {
                    $n=$parse();
                    if (($tokens[$i++]??'')!==')') throw new \InvalidArgumentException();
                } elseif ($tok==='-') $n=-$parse(3);
                elseif (str_starts_with($tok,'{')) $n=$resolve($names[substr($tok,1,-1)]??0);
                elseif (is_numeric($tok)) $n=(float)$tok;
                else throw new \InvalidArgumentException();
                $ops=['+'=>1,'-'=>1,'*'=>2,'/'=>2];
                while (($prec=$ops[$tokens[$i]??'']??0)>=$min) {
                    $op=$tokens[$i++];
                    $b=$parse($prec+1);
                    $n=match($op){'+'=>$n+$b,'-'=>$n-$b,'*'=>$n*$b,'/'=>$b==0?throw new \InvalidArgumentException():$n/$b};
                }
                if (!is_finite($n)) throw new \InvalidArgumentException();
                return $n;
            };
            $value=$formula===''?0:$parse();
            if ($i!==count($tokens)) throw new \InvalidArgumentException();
            $values[$id]=$formula===''?'':(string)$value;
            unset($visiting[$id],$formulas[$id]);
            return $value;
        };
        foreach (array_keys($formulas) as $id) $resolve($id);
    }
}
