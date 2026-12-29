<?php
use Core\Navigation;
use PHPUnit\Framework\TestCase;

final class NavigationTest extends TestCase
{
    private const ITEMS = ['home','schedule','messages','task','files'];

    public function testUnconfiguredOrderMatchesCatalog(): void
    {
        self::assertSame(self::ITEMS, Navigation::resolve(self::ITEMS, [], [])['visible']);
        foreach (Navigation::catalog() as $key => [$path, $icon]) {
            self::assertFileExists(dirname(__DIR__, 2) . '/public/img_icon/' . $icon);
            if (!in_array($key, ['home','notifications','settings'], true)) {
                self::assertArrayHasKey($key, Core\FeatureGate::modules());
            }
        }
    }

    public function testPermissionWinsOverPinAndPersonalPreferences(): void
    {
        $layout = Navigation::resolve(['home','task','files'],
            ['pinned'=>['schedule','task'], 'hidden'=>['task']],
            ['order'=>['files','chat'], 'hidden'=>['task'], 'shown'=>['messages']]);
        self::assertSame(['home','task','files'], $layout['visible']);
        self::assertSame(['tasks','alerts','portal','quick'], array_keys($layout['widgets']));
    }

    public function testLockOverridesPersonalLayoutAndWidgets(): void
    {
        $defaults = ['locked'=>true, 'order'=>['files'], 'hidden'=>['messages'], 'off'=>['week']];
        $personal = ['order'=>['task'], 'shown'=>['messages'], 'off'=>[]];
        $layout = Navigation::resolve(self::ITEMS, $defaults, $personal);
        self::assertSame(['home','files','schedule','task'], $layout['visible']);
        self::assertNotContains('week', $layout['enabled']);
        $defaults['locked'] = false;
        $layout = Navigation::resolve(self::ITEMS, $defaults, $personal);
        self::assertSame(['home','task','files','schedule','messages'], $layout['visible']);
        self::assertContains('week', $layout['enabled']);
    }

    public function testPersonalInputCannotSetCompanyPolicy(): void
    {
        $state = Navigation::resolve(self::ITEMS, [], []);
        $input = ['order'=>$state['order'],'shown'=>['task','settings'],'locked'=>'1',
            'pinned'=>['files'],'widgets'=>['week','invalid']];
        $prefs = Navigation::parse($input, $state, false);
        self::assertSame(['task'], $prefs['shown']);
        self::assertArrayNotHasKey('locked', $prefs);
        self::assertArrayNotHasKey('pinned', $prefs);
        self::assertSame(['week'], array_values(Navigation::resolve(self::ITEMS, [], $prefs)['enabled']));
        $policy = Navigation::parse($input, $state, true);
        self::assertSame(['home','files','task'], Navigation::resolve(self::ITEMS, $policy, [])['visible']);
    }

    public function testRejectsDuplicateOrStaleOrder(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Navigation::parse(['order'=>['files','files']], Navigation::resolve(self::ITEMS, [], []), false);
    }
}
