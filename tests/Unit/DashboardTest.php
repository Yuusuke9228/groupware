<?php
use Core\Dashboard;
use PHPUnit\Framework\TestCase;

final class DashboardTest extends TestCase
{
    public function testAdjacentAndDistinctTaskCards(): void
    {
        $boxes=['tasks'=>[0,0,5000,400],'overdue'=>[5000,0,5000,400]];
        self::assertSame($boxes,Dashboard::validate($boxes,['tasks']));
        self::assertNotSame(Dashboard::version([]),Dashboard::version(['canvas'=>$boxes]));
    }

    public function testRefusesUnknownOverlappingAndInvalidCoordinates(): void
    {
        foreach ([['tasks'=>[0,0,2000,200]],['week'=>[3000,20,2000,200]],['week'=>[-1,0,500,200]],
            ['week'=>[9999,0,500,200]],['week'=>[1,2,3]],['week'=>[1,2,500,0]],['week'=>[1,2,500,'200']]] as $extra) {
            try {
                Dashboard::validate(['today'=>[0,0,4000,250]]+$extra,['today','week']);
                self::fail('Unexpected layout accepted');
            } catch (InvalidArgumentException $e) { self::addToAssertionCount(1); }
        }
    }

    public function testSelectionIntersectsOwnedViews(): void
    {
        self::assertSame([3=>'A'], Dashboard::selected(['insights'=>[3,4]],[3=>'A',5=>'B']));
    }
}
