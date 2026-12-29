<?php
use PHPUnit\Framework\TestCase;
use Services\ReportExpression;

final class ReportExpressionTest extends TestCase
{
    public function testSharedExpressions(): void
    {
        $rows=array_map(fn($i)=>['0-1-1'=>$i*10,'0-1-2'=>$i%2,'0-1-4'=>null],[1,2,3]);
        foreach(json_decode(file_get_contents(__DIR__.'/../e2e/expressions.json'),true) as [$expr,$expected]){
            self::assertEquals($expected,(new ReportExpression($expr))->run($rows,1,1,2,2),$expr);
        }
        foreach(['1/0','1;2','system("x")','1 2','1e2000','[1-2-3]'] as $bad){
            try{(new ReportExpression($bad))->run($rows);self::fail($bad);}
            catch(InvalidArgumentException $e){self::assertNotEmpty($e->getMessage());}
        }
    }
}
