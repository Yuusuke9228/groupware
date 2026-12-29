<?php
namespace Services;

final class ReportFunctions
{
    public static function supports(string $fn,int $n): bool
    {
        return ($n===3&&in_array($fn,['DATEDIFF','DATEADD'],true))
            ||str_contains(' ACOS ASIN ATAN COS COSH EXP FIX LOG LOG10 SIGN SIN SINH SQRT TAN TANH TRUNCATE TOLOWER TOUPPER TRIMSTART TRIMEND ISARRAY ISDATE ISNOTHING ISNUMERIC TOBOOLEAN TOCHAR TODATETIME TOINT16 TOINT32 TOINT64 TOUINT16 TOUINT32 TOUINT64 TODECIMAL TOBYTE TODOUBLE TOSINGLE TOSTRING HOUR MINUTE SECOND QUARTER QUARTERNAME DATEVALUE TIMEVALUE FIRST LAST MEDIAN DISTINCTSUM STDEV STDEVP VAR VARP MODE TOARRAY ATAN2 BIGMUL IEEEREMAINDER POW CONTAINS ENDSWITH STARTSWITH INSTR FORMAT ADDYEARS ADDMONTHS ADDDAYS ADDHOURS ADDMINUTES ADDSECONDS ADDMILLISECONDS RUNNINGVALUE DATEPART COUNTROWS DATESTRING TIMEOFDAY TIMER TIMESTRING LOOKUP LOOKUPSET JOIN MONTHNAME WEEKDAYNAME INDEXOF LASTINDEXOF SUBSTRING CHOOSE AGGREGATEIF TIMESERIAL PARTITION ',' '.$fn.' ');
    }

    private static function bad(): never {throw new \InvalidArgumentException('Invalid function arguments');}

    public static function aggregate(string $fn,array $a): mixed
    {
        $n=count($a);
        if($fn==='COUNT')return $n;
        if($fn==='COUNTDISTINCT')return count(array_unique($a));
        if(in_array($fn,['TOARRAY','LOOKUPSET'],true))return $a;
        if(!$n)return $fn==='SUM'?0:null;
        if($fn==='FIRST'||$fn==='LOOKUP')return $a[0];
        if($fn==='LAST')return $a[$n-1];
        if($fn==='MODE'){
            $counts=array_count_values(array_map('strval',$a));
            $max=max($counts);
            foreach($a as $v)if($counts[(string)$v]===$max)return $v;
        }
        foreach($a as $v)if(!is_numeric($v))self::bad();
        $mean=array_sum($a)/$n;
        if($fn==='MEDIAN'){sort($a,SORT_NUMERIC);return ($a[intdiv($n,2)]+$a[intdiv($n-1,2)])/2;}
        if(in_array($fn,['STDEV','STDEVP','VAR','VARP'],true)){
            $d=$n-(int)!str_ends_with($fn,'P');
            if(!$d)return null;
            $v=array_sum(array_map(fn($x)=>($x-$mean)**2,$a))/$d;
            return str_starts_with($fn,'ST')?sqrt($v):$v;
        }
        return match($fn){
            'SUM'=>array_sum($a),'DISTINCTSUM'=>array_sum(array_unique($a)),
            'MIN'=>min($a),'MAX'=>max($a),'AVG'=>$mean,default=>self::bad()
        };
    }

    private static function date($x): \DateTimeImmutable
    {
        if(!is_string($x)||!preg_match('/^\d{4}-\d\d-\d\d(?:[ T]\d\d:\d\d(?::\d\d(?:\.\d{3})?)?)?$/D',$x))self::bad();
        try{$d=new \DateTimeImmutable($x,new \DateTimeZone('Asia/Tokyo'));}catch(\Exception $e){self::bad();}
        if(!str_starts_with($d->format('Y-m-d H:i:s.v'),str_replace('T',' ',$x)))self::bad();
        return $d;
    }

    public static function call(string $f,array $a): mixed
    {
        $x=$a[0]??null;$y=$a[1]??null;$z=$a[2]??null;
        if($f==='ISARRAY')return (int)is_array($x);
        if($f==='JOIN'){
            if(!is_array($x)||strlen((string)$y)*count($x)>4096)self::bad();
            return implode($y??' ',$x);
        }
        if(is_array($x)&&$f==='INDEXOF')return ($pos=array_search($y,$x,true))===false?-1:$pos;
        if(array_filter($a,'is_array'))self::bad();
        $s=(string)$x;
        $t=(string)$y;
        if(in_array($f,['ACOS','ASIN','ATAN','COS','COSH','EXP','LOG','LOG10','SIN','SINH','SQRT','TAN','TANH'],true)){
            if(!is_numeric($x))self::bad();
            return $f((float)$x);
        }
        if(preg_match('/^TO(U?INT(16|32|64)|BYTE|SINGLE|DOUBLE|DECIMAL)$/',$f,$m)){
            if(!is_numeric($x))self::bad();
            if(in_array($m[1],['SINGLE','DOUBLE','DECIMAL'],true))return (float)$x;
            $u=$f[2]==='U'||$f==='TOBYTE';
            $limit=2**min(53,($m[2]??8)-(int)!$u);
            $v=round($x,0,PHP_ROUND_HALF_EVEN);
            return $v>=($u?0:-$limit)&&$v<$limit&&abs($v)<2**53?(int)$v:self::bad();
        }
        switch($f){
            case 'POW':return pow($x,$y);
            case 'BIGMUL':return $x*$y;
            case 'ATAN2':return atan2($x,$y);
            case 'SIGN':return $x<=>0;
            case 'FIX':case 'TRUNCATE':return (int)$x;
            case 'IEEEREMAINDER':return $y!=0?$x-round($x/$y,0,PHP_ROUND_HALF_EVEN)*$y:self::bad();
            case 'CONTAINS':return (int)str_contains($s,$t);
            case 'STARTSWITH':return (int)str_starts_with($s,$t);
            case 'ENDSWITH':return (int)str_ends_with($s,$t);
            case 'TOLOWER':return mb_strtolower($s);
            case 'TOUPPER':return mb_strtoupper($s);
            case 'TRIMSTART':return ltrim($s);
            case 'TRIMEND':return rtrim($s);
            case 'SUBSTRING':return mb_substr($s,$y,$z);
            case 'INDEXOF':case 'INSTR':case 'LASTINDEXOF':
                $pos=$f==='LASTINDEXOF'?mb_strrpos($z===null?$s:mb_substr($s,0,$z+1),$t):mb_strpos($s,$t,$z??0);
                return ($pos===false?-1:$pos)+(int)($f==='INSTR');
            case 'TOSTRING':return $s;
            case 'TOCHAR':return mb_substr($s,0,1);
            case 'TOBOOLEAN':return match(strtolower($s)){'true'=>1,'false'=>0,default=>is_numeric($x)?(int)($x!=0):self::bad()};
            case 'ISNUMERIC':return (int)is_numeric($x);
            case 'ISNOTHING':return (int)($x===null);
            case 'ISDATE':try{self::date($x);return 1;}catch(\InvalidArgumentException $e){return 0;}
            case 'FORMAT':
                if(preg_match('/^([NFCP])([0-8])?$/iD',$t,$m)){
                    $k=strtoupper($m[1]);
                    return ($k==='C'?'$':'').number_format($x*($k==='P'?100:1),$m[2]??2,'.',$k==='F'?'':',').($k==='P'?'%':'');
                }
                return self::date($x)->format(strtr($t,['yyyy'=>'Y','MM'=>'m','dd'=>'d','HH'=>'H','mm'=>'i','ss'=>'s']));
            case 'PARTITION':
                if($a[3]<1||$y<0||$z<=$y)self::bad();
                $lo=$y+floor(($x-$y)/$a[3])*$a[3];
                $w=strlen((string)($z+1));
                return str_pad($x<$y?'':min($lo,$z+1),$w,' ',STR_PAD_LEFT).':'.str_pad($x>$z?'':($x<$y?$y-1:min($z,$lo+$a[3]-1)),$w,' ',STR_PAD_LEFT);
            case 'MONTHNAME':return $x>=1&&$x<=12?date($y?'M':'F',mktime(12,0,0,$x,1,2020)):self::bad();
            case 'WEEKDAYNAME':return gmdate($y?'D':'l',(($x+($z??1)-2)+3)*86400);
            case 'TIMESERIAL':return gmdate('H:i:s',$x*3600+$y*60+$z);
            case 'TIMEVALUE':if(!str_contains($s,'-'))$x='2000-01-01 '.$s;break;
            case 'TIMEOFDAY':case 'TIMESTRING':return date('H:i:s');
            case 'DATESTRING':return date('Y-m-d');
            case 'TIMER':return date('G')*3600+date('i')*60+date('s');
        }
        $d=self::date(match($f){'DATEPART','DATEDIFF'=>$y,'DATEADD'=>$z,default=>$x});
        $unit=match($f){
            'DATEPART','DATEADD','DATEDIFF'=>strtolower($s),'ADDYEARS'=>'yyyy','ADDMONTHS'=>'m','ADDDAYS'=>'d',
            'ADDHOURS'=>'h','ADDMINUTES'=>'n','ADDSECONDS'=>'s','ADDMILLISECONDS'=>'ms',default=>null};
        if(!$unit)return match($f){
            'DATEVALUE'=>$d->format('Y-m-d'),'TODATETIME'=>$d->format('Y-m-d H:i:s'),'TIMEVALUE'=>$d->format('H:i:s'),
            'QUARTER'=>(int)ceil($d->format('n')/3),'QUARTERNAME'=>'Q'.ceil($d->format('n')/3),
            'HOUR'=>(int)$d->format('G'),'MINUTE'=>(int)$d->format('i'),'SECOND'=>(int)$d->format('s'),default=>self::bad()};
        $parts=['yyyy'=>'Y','m'=>'n','d'=>'j','ww'=>'W','h'=>'G','n'=>'i','s'=>'s','ms'=>'v'];
        if($f==='DATEPART')return match($unit){'q'=>(int)ceil($d->format('n')/3),'y'=>1+$d->format('z'),'w'=>1+$d->format('w'),default=>(int)$d->format($parts[$unit]??self::bad())};
        $months=['yyyy'=>12,'q'=>3,'m'=>1][$unit]??0;
        $ms=['ww'=>604800000,'w'=>86400000,'y'=>86400000,'d'=>86400000,'h'=>3600000,'n'=>60000,'s'=>1000,'ms'=>1][$unit]??0;
        if(!$ms&&!$months)self::bad();
        if($f==='DATEDIFF'){
            $end=self::date($z);
            $index=fn($v)=>$v->format('Y')*12+$v->format('n')-1;
            return $months?intdiv($index($end),$months)-intdiv($index($d),$months):(int)(($end->format('Uv')-$d->format('Uv'))/$ms);
        }
        if(!is_numeric($y)||abs($y)>100000000)self::bad();
        if($months){
            $start=$d->modify('first day of this month')->modify(((int)$y*$months).' months');
            $out=$start->modify((min($d->format('j'),$start->format('t'))-1).' days');
        }else $out=$d->modify(((int)$y*$ms).' milliseconds');
        return $out->format($unit==='ms'?'Y-m-d H:i:s.v':($ms&&$ms<86400000||strlen($f==='DATEADD'?$z:$s)>10?'Y-m-d H:i:s':'Y-m-d'));
    }
}
