<?php
namespace Services;

/** All data sources are resolved under the caller's WebAppQuery permissions. */
final class CanvasPdf
{
    private array $docs=[];
    private array $sources=[];
    private array $formulas=[];
    private int $pages=0,$groupIndex=1,$level=0;
    private array $background=[];
    private int $work=0;
    private \TCPDF $pdf;

    public function __construct(private array $definition,array $rows,private bool $en,
        private WebAppQuery $query,private array $visible,private int $root)
    {
        $this->docs=self::groups($definition,self::map($definition,$rows));
        if(!$this->docs||count($this->docs)>100)throw new \InvalidArgumentException();
        $this->load($definition,[$root]);
    }

    private static function map(array $def,array $rows): array
    {
        $keys=[];
        foreach($def['nodes'] as $i=>$n)foreach([0,...$n['columns']] as $id)$keys[]="$i-{$n['db']}-$id";
        return array_map(fn($r)=>array_combine($keys,$r),$rows);
    }

    private static function groups(array $def,array $rows): array
    {
        $out=[];
        $key=$def['report']['group']??'';
        foreach($rows as $a){
            $id=$key===''?0:$a[$key];
            if($id!==null&&$id!=='')$out[$id][]=$a;
        }
        return array_values($out);
    }

    private function load(array $def,array $path): void
    {
        if(count($path)>6)throw new \InvalidArgumentException();
        StudioDefinition::validate($def,$this->query->catalog(),$this->visible);
        foreach($def['report']['blocks']??[] as $b){
            if(empty($b['app']))continue;
            $id=$b['app'];
            if(!isset($this->visible[$id])||(!empty($b['nested'])&&in_array($id,$path,true)))throw new \InvalidArgumentException();
            if(!isset($this->sources[$id])){
                if(count($this->sources)>=10)throw new \InvalidArgumentException();
                $child=json_decode($this->visible[$id]['definition'],true,512,JSON_THROW_ON_ERROR);
                $data=$this->query->run($child['nodes']);
                $this->sources[$id]=[$child,self::map($child,$data['rows'])];
            }
            if(!empty($b['nested'])){
                if(++$this->work>100)throw new \InvalidArgumentException();
                $this->load($this->sources[$id][0],[...$path,$id]);
            }
        }
    }

    public function count(): int {return count($this->docs);}

    public function pdf(?int $only=null,array $background=[],string $signature=''): string
    {
        require_once __DIR__.'/../vendor/autoload.php';
        $this->pages=$this->work=0;
        $pdf=$this->pdf=new \TCPDF('P','mm','A4',true,'UTF-8',false);
        $this->background=$background;
        if($signature!=='')ReportSeal::sign($pdf,$signature==='demo');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetAutoPageBreak(false,0);
        $pdf->SetMargins(0,0,0);
        foreach($this->docs as $i=>$rows)if($only===null||$i===$only)$this->draw($this->definition,$rows,$i+1,0);
        if(count($background)>1&&count($background)!==$this->pages)throw new \InvalidArgumentException();
        return $pdf->Output('canvas.pdf','S');
    }

    private function text($v,$format='text'): string
    {
        if($v===null||$v==='')return '';
        if($format==='date')return str_replace('-','/',substr((string)$v,0,10));
        if(!in_array($format,['number','yen'],true))return (string)$v;
        if(!is_numeric($v))throw new \InvalidArgumentException();
        return $format==='yen'?'￥'.number_format((float)$v):rtrim(rtrim(number_format((float)$v,8),'0'),'.');
    }

    private function value(array $c,array $rows,int $i,int $page,int $pages,int $cap): mixed
    {
        if(++$this->work>60000)throw new \InvalidArgumentException();
        if(empty($c['expr']))return $rows[$i][$c['key']];
        $expr=$this->formulas[$c['expr']]??=new ReportExpression($c['expr']);
        return $expr->run($rows,$i,$page,$pages,$cap,$this->groupIndex,$this->level);
    }

    private function cell(float $x,float $y,float $w,float $h,string $s,string $align='L',bool $border=false): void
    {
        $this->pdf->SetXY($x,$y);
        $this->pdf->Cell($w,$h,$s,(int)$border,0,$align,false,'',1);
    }

    private function draw(array $def,array $rows,int $groupIndex,int $level): void
    {
        $this->groupIndex=$groupIndex;
        $this->level=$level;
        $r=$def['report'];
        $pdf=$this->pdf;
        $first=$rows[0];
        $limit=$r['limit']??20;
        $blocks=$r['blocks']??[];
        if(empty($r['free'])){
            $heads=array_filter($r['columns'],fn($c)=>$c['band']!=='line');
            $cols=array_values(array_filter($r['columns'],fn($c)=>$c['band']==='line'));
            foreach($cols as &$c)if(!empty($c['factor']))$c['expr']='['.$c['key'].']*['.$c['factor'].']';
            unset($c);
            $base=['x'=>2,'w'=>175,'h'=>9,'font'=>11,'align'=>'left'];
            $blocks=[['kind'=>'label','label'=>$r['title'],'y'=>2]+$base];
            $y=15;
            foreach($heads as $c){$blocks[]=['kind'=>'field','y'=>$y]+$c+$base;$y+=10;}
            $blocks[]=['kind'=>'table','columns'=>$cols,'y'=>$y,'h'=>250-$y,'detail'=>$r['detail']]+$base;
        }
        if(!$blocks)throw new \InvalidArgumentException();
        $tables=$children=[];
        $count=1;
        foreach($blocks as $k=>$b){
            if(!in_array($b['kind'],['table','sub'],true))continue;
            $set=$rows;
            if($b['kind']==='sub'){
                $parent=$first[$b['group']]??null;
                $link=$b['link']??$b['group'];
                $source=empty($b['app'])?$rows:$this->sources[$b['app']][1];
                $set=$parent===null||$parent===''?[]:array_values(array_filter($source,fn($a)=>
                    isset($a[$link])&&(string)$a[$link]===(string)$parent));
                if(!empty($b['nested'])){
                    $child=$this->sources[$b['app']][0];
                    foreach(self::groups($child,$set) as $idx=>$group)$children[]=[$child,$group,$idx+1];
                    continue;
                }
            }
            if(empty($b['columns'])||empty($b['detail']))throw new \InvalidArgumentException();
            $unique=[];
            foreach($set as $a){
                $id=$a[$b['detail']];
                if($id===null||$id==='')continue;
                if(isset($unique[$id]))foreach($b['columns'] as $c){
                    $refs=[$c['key']];
                    preg_match_all('/\[([\d-]+)\]/',$c['expr']??'',$m);
                    foreach([...$refs,...$m[1]] as $ref)if($a[$ref]!==$unique[$id][$ref])throw new \InvalidArgumentException();
                }
                $unique[$id]=$a;
            }
            $cap=min($limit,(int)floor($b['h']/($b['font']*.48+1.2))-3-(int)($b['subtotal']??false));
            if($cap<1)throw new \InvalidArgumentException();
            $n=max(1,(int)ceil(count($unique)/$cap));
            $count=max($n,$count);
            $tables[$k]=[array_values($unique),$cap,$n];
        }
        [$width,$height]=['A3'=>[297,420],'A4'=>[210,297],'A5'=>[148,210],'B4'=>[257,364],'B5'=>[182,257],
            'postcard'=>[100,148],'receipt'=>[80,297]][$r['media']??'A4'];
        $wide=($r['paper']??'')==='landscape';
        if($wide)[$width,$height]=[$height,$width];
        $sums=[];
        for($p=1;$p<=$count;$p++){
            if(++$this->pages>100)throw new \InvalidArgumentException();
            $pdf->AddPage($wide?'L':'P',[$width,$height]);
            if($this->background)ReportSeal::page($pdf,$this->background,$this->pages,$width,$height);
            foreach($blocks as $k=>$b){
                if(!empty($b['nested']))continue;
                if(($b['when']??'')==='first'&&$p!==1||($b['when']??'')==='last'&&$p!==$count)continue;
                $x=12+$b['x'];$y=12+$b['y'];$w=$b['w'];$h=$b['h'];
                if($x+$w>$width||$y+$h>$height)throw new \InvalidArgumentException();
                $kind=$b['kind'];$label=$b['label']??'';
                $color=fn($hex)=>array_map('hexdec',str_split(substr($hex,1),2));
                $ink=$color($b['ink']??'#15283b');
                $pdf->setTextColor(...$ink);$pdf->setDrawColor(...$ink);
                $pdf->SetFont('unifont',!empty($b['underline'])?'U':'',$b['font']);
                if(!empty($b['fill']))$pdf->Rect($x,$y,$w,$h,'F',[],$color($b['fill']));
                if(!empty($b['outline'])||$kind==='box')$pdf->Rect($x,$y,$w,$h);
                if($kind==='box')continue;
                if($kind==='oval'){$pdf->Ellipse($x+$w/2,$y+$h/2,$w/2,$h/2);continue;}
                if($kind==='line'){$pdf->Line($x,$y,$x+$w,$y);continue;}
                if(isset($tables[$k])){
                    [$set,$cap,$n]=$tables[$k];
                    if($p>$n)continue;
                    $step=$b['font']*.48+1.2;
                    if($label!==''){$this->cell($x,$y,$w,$step,$label);$y+=$step;}
                    $cw=$w/count($b['columns']);
                    $line=function($cells)use($b,$x,&$y,$step,$cw){
                        foreach($cells as $j=>$v)$this->cell($x+$j*$cw,$y,$cw,$step,(string)$v,($b['columns'][$j]['format']??'text')==='text'?'L':'R',true);
                        $y+=$step;
                    };
                    $line(array_column($b['columns'],'label'));
                    $sub=[];
                    for($i=($p-1)*$cap;$i<min(count($set),$p*$cap);$i++){
                        $cells=[];
                        foreach($b['columns'] as $j=>$c){
                            $v=$this->value($c,$set,$i,$p,$n,$cap);
                            $cells[]=$this->text($v,$c['format']??'text');
                            if(!empty($c['sum'])){
                                if(!is_numeric($v))throw new \InvalidArgumentException();
                                $sub[$j]=($sub[$j]??0)+$v;
                                $sums[$k][$j]=($sums[$k][$j]??0)+$v;
                            }
                        }
                        $line($cells);
                    }
                    $totals=function($amounts,$name)use($b,$line){
                        $cells=[];
                        foreach($b['columns'] as $j=>$c)$cells[]=isset($amounts[$j])?$this->text($amounts[$j],$c['format']??'number'):($j===0?$name:'');
                        $line($cells);
                    };
                    if(!empty($b['subtotal'])&&$sub)$totals($sub,$this->en?'Subtotal':'小計');
                    if($p===$n&&!empty($sums[$k]))$totals($sums[$k],$this->en?'Total':'合計');
                    continue;
                }
                if($kind==='stamp'){
                    $pdf->setDrawColor(165,20,20);$pdf->setTextColor(165,20,20);
                    $pdf->Ellipse($x+$w/2,$y+$h/2,$w/2,$h/2);
                    $this->cell($x+1,$y,$w-2,$h,$label,'C');continue;
                }
                if(in_array($kind,['chart','pivot'],true)){
                    $this->analytics($b,$rows,$x,$y,$w,$h);continue;
                }
                if(in_array($kind,['qr','code'],true)){
                    $v=(string)$first[$b['key']];
                    if($v===''||strlen($v)>256)throw new \InvalidArgumentException();
                    $sym=$kind==='qr'?'qrcode':($b['sym']??'code128');
                    if(in_array($sym,['qrcode','pdf417','datamatrix'],true))$pdf->write2DBarcode($v,strtoupper($sym),$x,$y,$w,$h);
                    else $pdf->write1DBarcode($v,['code128'=>'C128','code39'=>'C39','ean8'=>'EAN8','ean13'=>'EAN13','itf14'=>'I25','interleaved2of5'=>'I25','rationalizedCodabar'=>'CODABAR','gs1-128'=>'C128'][$sym],$x,$y,$w,$h);
                    continue;
                }
                $s=match($kind){
                    'date'=>date('Y/m/d'),'label'=>$label,'page'=>"$p / $count",
                    'check'=>in_array(strtolower((string)$first[$b['key']]),['yes','1','true','on'],true)?'☑':'☐',
                    default=>$label.$this->text($this->value($b,$rows,0,$p,$count,$limit),$b['format']??'text')
                };
                $this->cell($x,$y,$w,$h,$s,['left'=>'L','center'=>'C','right'=>'R'][$b['align']]);
            }
        }
        foreach($children as [$child,$group,$idx])$this->draw($child,$group,$idx,$level+1);
    }

    private function analytics(array $b,array $rows,float $x,float $y,float $w,float $h): void
    {
        $map=$columns=[];
        foreach($rows as $row){
            $key=$row[$b['group']];
            $col=$b['kind']==='chart'?'':$row[$b['detail']];
            $v=$row[$b['key']];
            if(!is_numeric($v))throw new \InvalidArgumentException();
            $map[$key][$col]=($map[$key][$col]??0)+$v;
            $columns[$col]=true;
        }
        $step=min($h/(count($map)+1),$b['font']*.55+3);
        $cw=$w/(count($columns)+1);
        if($step<3||$cw<6)throw new \InvalidArgumentException();
        if($b['kind']==='chart'){
            $max=max(1,...array_map(fn($a)=>abs($a['']),array_values($map)));
            foreach($map as $name=>$values){
                $this->cell($x,$y,$w*.4,$step,$name.' '.$values['']);
                $this->pdf->Rect($x+$w*.42,$y,$w*.56*abs($values[''])/$max,$step*.7,'F',[],[31,117,168]);
                $y+=$step;
            }
        }else{
            $j=1;
            foreach($columns as $name=>$_)$this->cell($x+$j++*$cw,$y,$cw,$step,(string)$name,'C',true);
            foreach($map as $name=>$values){
                $y+=$step;$this->cell($x,$y,$cw,$step,(string)$name,'L',true);
                $j=1;
                foreach($columns as $col=>$_)$this->cell($x+$j++*$cw,$y,$cw,$step,(string)($values[$col]??0),'R',true);
            }
        }
    }
}
