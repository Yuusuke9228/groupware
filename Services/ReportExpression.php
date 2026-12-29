<?php
namespace Services;

final class ReportExpression
{
    private array $tokens;
    private int $i=0;
    private const OPS=['='=>1,'!='=>1,'<>'=>1,'>'=>1,'<'=>1,'>='=>1,'<='=>1,'+'=>2,'-'=>2,'*'=>3,'/'=>3,'%'=>3,'^'=>4];

    private static function invalid(): never { throw new \InvalidArgumentException('Invalid expression'); }

    public function __construct(string $source)
    {
        if(strlen($source)>400) self::invalid();
        preg_match_all('/\[\d+-\d+-\d+\]|"[^"]*"|\d+(?:\.\d+)?|[A-Za-z]+|>=|<=|<>|!=|\S/u',$source,$matches);
        $this->tokens=$matches[0];
        if(count($this->tokens)>160) self::invalid();
        $this->tree=$this->parse();
        if($this->i!==count($this->tokens)) self::invalid();
    }
    private array $tree;

    private function take(string $t): bool
    {
        if(($this->tokens[$this->i]??'')!==$t)return false;
        ++$this->i;
        return true;
    }

    private function parse(int $min=1): array
    {
        $t=$this->tokens[$this->i++]??self::invalid();
        if($t==='('){
            $node=$this->parse();
            if(!$this->take(')')) self::invalid();
        }elseif($t==='-') $node=['-', [['value',0],$this->parse(4)]];
        elseif($t[0]==='[')$node=['ref',substr($t,1,-1)];
        elseif($t[0]==='"'&&strlen($t)>1)$node=['value',substr($t,1,-1)];
        elseif(is_numeric($t))$node=['value',0+$t];
        else{
            if(!$this->take('('))self::invalid();
            $args=[];
            if(!$this->take(')')){
                do{$args[]=$this->parse();}while($this->take(','));
                if(!$this->take(')'))self::invalid();
            }
            $function=strtoupper($t);
            $arity=match($function){
                'TODAY','NOW','PAGE','TOTALPAGES','ROWNUMBER','GROUPCOUNT'=>[0,0],
                'ABS','CEIL','CEILING','FLOOR','ISNULL','NOT','LEN','UPPER','LOWER','TRIM','YEAR','MONTH','DAY','WEEKDAY','GROUPSUM','PAGESUM','RUNNINGSUM','PREVIOUS','NEXT'=>[1,1],
                'MOD','POWER','LEFT','RIGHT','DATEDIFF','DATEADD','COUNTIF'=>[2,2],
                'IF','MID','SUBSTITUTE','DATE'=>[3,3],
                'REPLACE'=>[4,4],
                'ROUND','ROUNDUP','ROUNDDOWN','EOMONTH'=>[1,2],
                'SUMIF'=>[2,3],
                'SWITCH'=>[3,160],
                'IFS'=>[2,160],
                'SUM','AVG','MAX','MIN','COUNT','COUNTDISTINCT','COALESCE','CONCAT','OR','AND'=>[1,160],
                default=>self::invalid()
            };
            if(count($args)<$arity[0]||count($args)>$arity[1]||($function==='IFS'&&count($args)%2))self::invalid();
            $node=[$function,$args];
        }
        while(($p=self::OPS[$this->tokens[$this->i]??'']??0)>=$min){
            $op=$this->tokens[$this->i++];
            $node=[$op,[$node,$this->parse($p+($op==='^'?0:1))]];
        }
        return $node;
    }

    public function run(array $rows,int $index=0,int $page=1,int $pages=1,int $cap=2000): mixed
    {
        return $this->evaluate($this->tree,$rows,$index,$page,$pages,$cap);
    }

    private function evaluate(array $node,array $rows,int $i,int $p,int $pages,int $cap): mixed
    {
        [$fn,$args]=$node;
        if($fn==='value') return $args;
        if($fn==='ref')return array_key_exists($args,$rows[$i])?$rows[$i][$args]:self::invalid();
        $get=fn($n)=>$this->evaluate($args[$n]??self::invalid(),$rows,$i,$p,$pages,$cap);
        if($fn==='IF'&&count($args)===3)return $get(0)?$get(1):$get(2);
        if(in_array($fn,['IFS','AND','OR','COALESCE','SWITCH'],true)){
            $start=$fn==='SWITCH'?1:0;
            $switch=$start?$get(0):null;
            for($k=$start;$k<count($args);$k++){
                $v=$get($k);
                if($fn==='AND'&&!$v)return 0;
                if($fn==='OR'&&$v)return 1;
                if($fn==='COALESCE'&&$v!==null&&$v!=='')return $v;
                if($fn==='IFS'||$fn==='SWITCH'){
                    if($fn==='SWITCH'&&$k===count($args)-1)return $v;
                    if($fn==='IFS'?$v:$v==$switch)return $get($k+1);
                    $k++;
                }
            }
            return match($fn){'AND'=>1,'OR'=>0,'COALESCE'=>null,default=>self::invalid()};
        }
        if(in_array($fn,['PAGE','TOTALPAGES','ROWNUMBER','GROUPCOUNT','TODAY','NOW'],true)&&!$args)
            return match($fn){'PAGE'=>$p,'TOTALPAGES'=>$pages,'ROWNUMBER'=>$i+1,'GROUPCOUNT'=>count($rows),'TODAY'=>date('Y-m-d'),'NOW'=>date('Y-m-d H:i:s')};
        if(in_array($fn,['GROUPSUM','PAGESUM','RUNNINGSUM','PREVIOUS','NEXT','SUMIF','COUNTIF'],true)){
            if(($args[0][0]??'')!=='ref')self::invalid();
            $key=$args[0][1];
            if($fn==='PREVIOUS'||$fn==='NEXT')return $rows[$i+($fn==='NEXT'?1:-1)][$key]??null;
            $set=match($fn){'PAGESUM'=>array_slice($rows,($p-1)*$cap,$cap),'RUNNINGSUM'=>array_slice($rows,0,$i+1),default=>$rows};
            if($fn==='SUMIF'||$fn==='COUNTIF'){
                $match=$get(1);
                $set=array_filter($set,fn($row)=>$row[$key]==$match);
                if($fn==='COUNTIF')return count($set);
                if(isset($args[2]))$key=$args[2][0]==='ref'?$args[2][1]:self::invalid();
            }
            return array_sum(array_map(fn($row)=>is_numeric($row[$key])?$row[$key]:self::invalid(),$set));
        }
        $a=array_map($get,array_keys($args));
        if(!$a)self::invalid();
        $x=$a[0];$y=$a[1]??0;$z=$a[2]??0;
        if(in_array($fn,['YEAR','MONTH','DAY','EOMONTH','DATEADD','DATEDIFF','WEEKDAY'],true)){
            $date=self::date($x);
            return match($fn){
                'YEAR'=>(int)$date->format('Y'),'MONTH'=>(int)$date->format('n'),'DAY'=>(int)$date->format('j'),
                'WEEKDAY'=>1+(int)$date->format('w'),'DATEDIFF'=>(int)$date->diff(self::date($y))->format('%r%a'),
                'DATEADD'=>$date->modify((int)$y.' days')->format('Y-m-d'),
                'EOMONTH'=>$date->modify('first day of this month')->modify((int)$y.' months')->modify('last day of this month')->format('Y-m-d')
            };
        }
        if(str_starts_with($fn,'ROUND')&&(!is_numeric($y)||abs($y)>8||(int)$y!=$y))self::invalid();
        if(in_array($fn,['REPLACE','SUBSTITUTE'],true)&&strlen((string)$z)*max(1,strlen((string)$x))>100000)self::invalid();
        $v=match($fn){
            '+'=>$x+$y,'-'=>$x-$y,'*'=>$x*$y,'/'=>$y!=0?$x/$y:self::invalid(),'%','MOD'=>$y!=0?fmod($x,$y):self::invalid(),
            '^','POWER'=>pow($x,$y),'='=>(int)($x==$y),'<>','!='=>(int)($x!=$y),'>'=>(int)($x>$y),'<'=> (int)($x<$y),'>='=>(int)($x>=$y),'<='=>(int)($x<=$y),
            'ISNULL'=>(int)($x===null),'NOT'=>(int)!$x,'SUM'=>array_sum($a),'AVG'=>array_sum($a)/count($a),
            'COUNT'=>count($a),'COUNTDISTINCT'=>count(array_unique($a)),'MIN'=>min($a),'MAX'=>max($a),
            'ROUND'=>round($x,$y),'ROUNDUP','ROUNDDOWN'=>($x<0?-1:1)*($fn==='ROUNDUP'?ceil(abs($x)*10**$y):floor(abs($x)*10**$y))/10**$y,
            'ABS'=>abs($x),'FLOOR'=>floor($x),'CEILING','CEIL'=>ceil($x),
            'DATE'=>self::date(sprintf('%04d-%02d-%02d',$x,$y,$z))->format('Y-m-d'),
            'CONCAT'=>implode('',$a),'LEFT'=>mb_substr($x,0,max(0,$y)),'RIGHT'=>$y>0?mb_substr($x,-$y):'',
            'MID'=>mb_substr($x,max(0,$y-1),max(0,$z)),'LEN'=>mb_strlen($x),'UPPER'=>mb_strtoupper($x),'LOWER'=>mb_strtolower($x),
            'TRIM'=>trim($x),'SUBSTITUTE'=>str_replace((string)$y,(string)$z,$x),
            'REPLACE'=>mb_substr($x,0,max(0,$y-1)).($a[3]??self::invalid()).mb_substr($x,max(0,$y-1+$z)),
            default=>self::invalid()
        };
        if((is_float($v)&&!is_finite($v))||(is_string($v)&&strlen($v)>4096))self::invalid();
        return $v;
    }

    private static function date(string $s): \DateTimeImmutable
    {
        $date=\DateTimeImmutable::createFromFormat('!Y-m-d',substr($s,0,10));
        if(!$date||$date->format('Y-m-d')!==substr($s,0,10))self::invalid();
        return $date;
    }
}
