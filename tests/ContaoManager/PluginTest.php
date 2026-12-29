<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Tests\ContaoManager;

use Contao\CoreBundle\ContaoCoreBundle;
use Contao\ManagerPlugin\Bundle\Config\BundleConfig;
use Contao\ManagerPlugin\Bundle\Parser\ParserInterface;
use PHPUnit\Framework\TestCase;
use Terminal42\NotificationCenterBundle\Terminal42NotificationCenterBundle;
use WEM\PlanningBundle\ContaoManager\Plugin;
use WEM\PlanningBundle\WemPlanningBundle;

class PluginTest extends TestCase
{
    public function testLoadsAfterContaoCoreAndNotificationCenter(): void
    {
        $bundles = (new Plugin())->getBundles($this->createStub(ParserInterface::class));

        $this->assertCount(1, $bundles);
        $this->assertInstanceOf(BundleConfig::class, $bundles[0]);
        $this->assertSame(WemPlanningBundle::class, $bundles[0]->getName());
        $this->assertContains(ContaoCoreBundle::class, $bundles[0]->getLoadAfter());
        $this->assertContains(Terminal42NotificationCenterBundle::class, $bundles[0]->getLoadAfter());

        foreach ($bundles[0]->getLoadAfter() as $class) {
            $this->assertTrue(class_exists($class), $class);
        }
    }
}
