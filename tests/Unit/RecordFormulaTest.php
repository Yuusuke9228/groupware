<?php
use PHPUnit\Framework\TestCase;
use Services\RecordFormula;

final class RecordFormulaTest extends TestCase
{
    public function testRecomputesDependentAmounts(): void
    {
        $fields = [
            ['id'=>4,'name'=>'税込','type'=>'calc','calc_formula'=>'{金額} * 1.1'],
            ['id'=>3,'name'=>'金額','type'=>'calc','calc_formula'=>'{数量} * {単価}'],
            ['id'=>1,'name'=>'数量','type'=>'number'],
            ['id'=>2,'name'=>'単価','type'=>'number'],
        ];
        $values = [1=>2,2=>150,3=>100,4=>0];
        RecordFormula::apply($fields, $values);
        self::assertSame('330', $values[4]);
        self::assertSame('300', $values[3]);
    }

    public function testInvalidExpressions(): void
    {
        foreach (['{金額}', '1/0', 'phpinfo()', '{不明}'] as $formula) {
            $values = [];
            try {
                RecordFormula::apply([['id'=>1,'type'=>'calc','name'=>'金額','calc_formula'=>$formula]], $values);
                self::fail($formula);
            } catch (InvalidArgumentException $e) {
                self::assertSame([], $values);
            }
        }
    }
}
