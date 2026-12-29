<?php
namespace Services;

/** Rebuild documents from authorized query rows, never from client HTML. */
final class StudioPdf
{
    private ?CanvasPdf $canvas=null;
    public static function authorized(array $def, WebAppQuery $query, array $visible, int $id, bool $en): self
    {
        $data=$query->run($def['nodes']);
        StudioDefinition::validate($def,$query->catalog(),$visible);
        return new self($def,$data['rows'],$en,$query,$visible,$id);
    }

    private array $report;
    private array $docs=[];
    private array $lines=[];
    private array $keys=[];
    private bool $en;

    public function __construct(array $definition,array $rows,bool $en=false,?WebAppQuery $query=null,array $visible=[],int $id=0)
    {
        $this->en=$en;
        $r=$this->report=$definition['report'];
        if (!empty($r['free']) && $query) {
            $this->canvas=new CanvasPdf($definition,$rows,$en,$query,$visible,$id);
            return;
        }
        if (!empty($r['free']) || empty($r['columns']) || !$rows) throw new \InvalidArgumentException();
        foreach($definition['nodes'] as $i=>$node) {
            foreach([0,...$node['columns']] as $id) $this->keys[]="$i-{$node['db']}-$id";
        }
        foreach($r['columns'] as $c) if($c['band']==='line') $this->lines[]=$c;
        if (!$this->lines || count($this->lines)>10) throw new \InvalidArgumentException();
        foreach($rows as $index=>$a) {
            $row=array_combine($this->keys,$a);
            $key=empty($r['group'])?'all':$row[$r['group']];
            if($key===null || $key==='') continue;
            $this->docs[$key]??=['head'=>$row,'items'=>[]];
            $id=empty($r['detail'])?$index:$row[$r['detail']];
            foreach($r['columns'] as $c) {
                if($c['band']!=='line' && $row[$c['key']]!==$this->docs[$key]['head'][$c['key']]) throw new \InvalidArgumentException();
            }
            if($id===null||$id==='') continue;
            $cells=[];
            foreach($this->lines as $c) {
                $v=$row[$c['key']];
                if(!empty($c['factor'])) {
                    $x=self::scaled($v)*self::scaled($row[$c['factor']]);
                    if(!is_int($x)) throw new \InvalidArgumentException();
                    $v=self::decimal($x,8);
                }
                $cells[]=$v;
            }
            if(isset($this->docs[$key]['items'][$id]) && $this->docs[$key]['items'][$id]!==$cells) throw new \InvalidArgumentException();
            $this->docs[$key]['items'][$id]=$cells;
        }
        if(!$this->docs || count($this->docs)>100) throw new \InvalidArgumentException();
    }

    private static function scaled($v,int $places=4): int
    {
        if($v===null||$v==='') return 0;
        if(!preg_match('/^(-?)(\d+)(?:\.(\d+))?$/D',(string)$v,$m)) throw new \InvalidArgumentException();
        $fraction=rtrim($m[3]??'','0');
        $digits=ltrim($m[2].str_pad($fraction,$places,'0'),'0');
        if(strlen($fraction)>$places || strlen($digits)>18) throw new \InvalidArgumentException();
        return (int)($m[1].$digits);
    }

    private static function decimal(int $value,int $places): string
    {
        $digits=str_pad(ltrim((string)$value,'-'),$places+1,'0',STR_PAD_LEFT);
        return ($value<0?'-':'').substr($digits,0,-$places).rtrim('.'.substr($digits,-$places),'0.');
    }

    private static function format($v,array $c): string
    {
        if($v===null||$v==='') return '';
        if(!in_array($c['format'],['yen','number'],true)) return (string)$v;
        $number=self::decimal(self::scaled($v,8),8);
        $parts=explode('.',$number);
        return ($c['format']==='yen'?'￥':'').preg_replace('/\B(?=(\d{3})+(?!\d))/',',',$parts[0]).(isset($parts[1])?'.'.$parts[1]:'');
    }

    public function count(): int { return $this->canvas?->count()??count($this->docs); }

    public function pdf(?int $only=null,array $background=[],string $signature=''): string
    {
        require_once __DIR__.'/../vendor/autoload.php';
        // Release cyclic renderer objects before decompressing the next Japanese font.
        gc_collect_cycles();
        if($this->canvas)return $this->canvas->pdf($only,$background,$signature);
        $r=$this->report;
        $wide=($r['paper']??'')==='landscape';
        $media=$r['media']??'A4';
        [$w,$h]=['A3'=>[297,420],'A4'=>[210,297],'A5'=>[148,210],'B4'=>[257,364],'B5'=>[182,257],
            'postcard'=>[100,148],'receipt'=>[80,297]][$media];
        if($wide) [$w,$h]=[$h,$w];
        $pdf=new \TCPDF($wide?'L':'P','mm',[$w,$h],true,'UTF-8',false);

        if($signature!=='')ReportSeal::sign($pdf,$signature==='demo');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(10,10,10);
        $pdf->SetAutoPageBreak(false,0);
        $width=$w-20;
        $headers=array_filter($r['columns'],fn($c)=>$c['band']==='head');
        $footers=array_filter($r['columns'],fn($c)=>$c['band']==='foot');
        $limit=min($r['limit']??20,(int)floor(($h-72-7*(count($headers)+count($footers)))/8));
        if($limit<1) throw new \InvalidArgumentException();
        $pages=0;
        $write=function($text,$size=10,$align='L',$height=7) use($pdf,$width) {
            $pdf->SetFont('unifont','',$size);
            $pdf->Cell($width,$height,(string)$text,0,1,$align,false,'',1);
        };
        $line=function(array $values,$heading=false) use($pdf,$width) {
            $pdf->SetFont('unifont','',10);
            $pdf->SetFillColor(227,236,245);
            foreach($values as $i=>$value){
                $pdf->Cell($width/count($values),8,(string)$value,1,$i===count($values)-1?1:0,
                    $heading?'C':($this->lines[$i]['format']==='text'?'L':'R'),$heading,'',1);
            }
        };
        foreach(array_values($this->docs) as $i=>$doc) {
            if($only!==null&&$i!==$only) continue;
            $parts=array_chunk($doc['items'],$limit)?:[[]];
            $sums=[];
            foreach($parts as $p=>$part){
                if(++$pages>100) throw new \InvalidArgumentException();
                $pdf->AddPage();
                if($background)ReportSeal::page($pdf,$background,$pages,$w,$h);
                $write(($r['issuer']??'').'   '.($p+1).' / '.count($parts),9,'R');
                $write($r['title']??'',16,'C',12);
                foreach($headers as $c) $write($c['label'].'   '.self::format($doc['head'][$c['key']],$c));
                $line(array_column($this->lines,'label'),true);
                $subtotal=[];
                foreach($part as $cells){
                    $out=[];
                    foreach($this->lines as $j=>$c) {
                        $out[]=self::format($cells[$j],$c);
                        if(!empty($c['sum'])){
                            $v=self::scaled($cells[$j],8);
                            $sums[$j]=($sums[$j]??0)+$v;
                            $subtotal[$j]=($subtotal[$j]??0)+$v;
                            if(!is_int($sums[$j])||!is_int($subtotal[$j])) throw new \InvalidArgumentException();
                        }
                    }
                    $line($out);
                }
                $total=function($values,$label) use($line) {
                    if(!$values)return;
                    $out=[];
                    foreach($this->lines as $j=>$c) $out[]=isset($values[$j])?self::format(self::decimal($values[$j],8),$c):($j===0?$label:'');
                    $line($out,true);
                };
                if(count($parts)>1) $total($subtotal,$this->en?'Subtotal':'小計');
                if($p===count($parts)-1){
                    $total($sums,$this->en?'Total':'合計');
                    foreach($footers as $c) $write($c['label'].'   '.self::format($doc['head'][$c['key']],$c));
                    $write($r['notes']??'',9);
                }
            }
        }
        if(!$pages) throw new \InvalidArgumentException();
        if(count($background)>1&&count($background)!==$pages)throw new \InvalidArgumentException();
        return $pdf->Output('report.pdf','S');
    }

    public function zip(): string
    {
        if($this->count()>20 || !class_exists(\ZipArchive::class)) throw new \InvalidArgumentException();
        $path=tempnam(sys_get_temp_dir(),'tsr');
        if(!$path) throw new \RuntimeException();
        try {
            $zip=new \ZipArchive();
            if($zip->open($path,\ZipArchive::OVERWRITE)!==true) throw new \RuntimeException();
            for($i=0;$i<$this->count();$i++){
                if(!$zip->addFromString(sprintf('report-%03d.pdf',$i+1),$this->pdf($i))) throw new \RuntimeException();
            }
            if(!$zip->close()) throw new \RuntimeException();
            return file_get_contents($path);
        } finally { unlink($path); }
    }
}
