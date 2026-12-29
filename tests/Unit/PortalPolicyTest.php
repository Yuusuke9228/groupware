<?php
use Core\PortalPolicy;
use Services\Insights;
use PHPUnit\Framework\TestCase;

final class PortalPolicyTest extends TestCase
{
    public function testPinsSurviveAndEnforcementStopsLowerPolicies(): void
    {
        $role = PortalPolicy::layer(['pinned'=>['schedule']],['locked'=>true,'pinned'=>['task']]);
        self::assertSame(['schedule','task'],$role['pinned']);
        self::assertSame($role,PortalPolicy::layer($role,['locked'=>false]));
    }

    public function testOnlyAccessibleAppsCanBeGrouped(): void
    {
        self::assertSame([1=>'営業/見積'],PortalPolicy::folders([1=>'営業 / 見積',2=>'Other'],[1=>'A']));
        $this->expectException(InvalidArgumentException::class);
        PortalPolicy::folders([1=>'a/b/c/d'],[1=>'A']);
    }

    public function testBothBranches(): void
    {
        foreach (['ge'=>[5,4],'lt'=>[4,5],'eq'=>[5,6]] as $op=>[$yes,$no]) {
            $def=Insights::definition(['op'=>$op,'threshold'=>5],[],false,false);
            self::assertSame('notify',Insights::branch($def,$yes));
            self::assertSame('skip',Insights::branch($def,$no));
        }
    }

    public function testRejectsInvalidGrantsAndFields(): void
    {
        foreach ([['source'=>2],['metric'=>1],['group'=>1],['interval'=>60],['yes'=>'webhook'],['op'=>'bad'],['threshold'=>'1e999']] as $input) {
            try {
                Insights::definition($input,[],false,false);
                self::fail('Unexpected acceptance: '.json_encode($input));
            } catch (InvalidArgumentException $e) {
                self::addToAssertionCount(1);
            }
        }
    }
}
