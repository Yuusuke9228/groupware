<?php
use PHPUnit\Framework\TestCase;
use Services\StudioPdf;

final class StudioPdfTest extends TestCase
{
    private function definition(): array
    {
        return ['nodes'=>[['db'=>1,'columns'=>[2,3,4]]],
            'report'=>['group'=>'0-1-2','detail'=>'0-1-0','title'=>'売上',
                'columns'=>[['key'=>'0-1-3','label'=>'数量','band'=>'line','format'=>'number'],
                ['key'=>'0-1-3','factor'=>'0-1-4','label'=>'金額','band'=>'line','format'=>'yen','sum'=>true]]]];
    }

    public function testSplitAndDeduplicate(): void
    {
        $a=[1,'A','0.1','100.01'];
        $report=new StudioPdf($this->definition(),[$a,$a,[2,'B','-1','500']]);
        self::assertSame(2,$report->count());
        self::assertStringStartsWith('%PDF-',$report->pdf());
        self::assertStringStartsWith("PK",$report->zip());
    }

    public function testRejectsUnrepresentableOrConflictingValues(): void
    {
        foreach([['0.00001','1'],['10000000000','10000000000'],['1','non-number'],['2','100']] as [$qty,$price]){
            try{
                new StudioPdf($this->definition(),[[1,'A','1','100'],[1,'A',$qty,$price]]);
                self::fail('Invalid amounts accepted');
            }catch(InvalidArgumentException){self::assertTrue(true);}
        }
    }
}
