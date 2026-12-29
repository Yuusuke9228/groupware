<?php
use PHPUnit\Framework\TestCase;
use Services\StudioDefinition;

final class StudioDefinitionTest extends TestCase
{
    public function testRejectsInvalidLayoutsAndStaleReportColumns(): void
    {
        $catalog=[1=>['fields'=>[4=>['type'=>'text']]]];
        $item=['id'=>'4','label'=>'氏名','width'=>6];
        $column=['key'=>'0-1-4','label'=>'得意先名','band'=>'head','format'=>'text'];
        $valid=['nodes'=>[['db'=>1,'columns'=>[4]]],'layout'=>['db'=>1,'items'=>[$item]],'report'=>['columns'=>[$column]]];
        StudioDefinition::validate($valid,$catalog);
        $block=['kind'=>'code','key'=>'0-1-4','font'=>12,'x'=>0,'y'=>0,'w'=>30,'h'=>30,'align'=>'left','sym'=>'ean13','ink'=>'#123456'];
        StudioDefinition::validate(['report'=>['media'=>'A3','blocks'=>[$block]]]+$valid,$catalog);
        foreach ([
            ['report'=>['media'=>'unknown']],
            ['report'=>['blocks'=>[['key'=>'']+$block]]],
            ['report'=>['blocks'=>[['ink'=>'url(x)']+$block]]],
            ['report'=>['blocks'=>[['sym'=>'invalid']+$block]]],
            ['report'=>['blocks'=>[['app'=>4,'kind'=>'sub']+$block]]],
            ['report'=>['blocks'=>[['expr'=>'[0-2-4]']+$block]]],
            ['layout'=>['items'=>'invalid']],
            ['layout'=>['db'=>1,'items'=>[$item,$item]]],
            ['layout'=>['db'=>2,'items'=>[$item]]],
            ['report'=>['columns'=>[['key'=>'0-2-4']+$column]]],
            ['report'=>['columns'=>array_fill(0,49,$column)]],
            ['report'=>['columns'=>[['factor'=>'0-1-3']+$column]]],
        ] as $bad) {
            try {
                StudioDefinition::validate($bad+$valid,$catalog);
                self::fail('Bad definition accepted');
            } catch(InvalidArgumentException $e) {
                self::assertSame('Invalid studio layout',$e->getMessage());
            }
        }
    }
}
