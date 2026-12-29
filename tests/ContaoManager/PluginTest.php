<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Tests\ContaoManager;

use Contao\CoreBundle\ContaoCoreBundle;
use Contao\ManagerPlugin\Bundle\Config\BundleConfig;
use Contao\ManagerPlugin\Bundle\Parser\ParserInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\Config\Loader\LoaderResolverInterface;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Routing\RouteCollection;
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

    public function testLoadsControllerRoutes(): void
    {
        $collection = new RouteCollection();
        $loader = $this->createMock(LoaderInterface::class);
        $loader
            ->expects($this->once())
            ->method('load')
            ->with(\dirname(__DIR__, 2).'/src/Controller', 'attribute')
            ->willReturn($collection)
        ;

        $resolver = $this->createStub(LoaderResolverInterface::class);
        $resolver
            ->method('resolve')
            ->willReturnCallback(static fn (mixed $resource, string|null $type): LoaderInterface|false => 'attribute' === $type ? $loader : false)
        ;

        $this->assertSame($collection, (new Plugin())->getRouteCollection($resolver, $this->createStub(KernelInterface::class)));
    }
}
