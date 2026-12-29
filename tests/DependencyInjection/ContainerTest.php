<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Tests\DependencyInjection;

use Contao\CoreBundle\Csrf\ContaoCsrfTokenManager;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Routing\ContentUrlGenerator;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Terminal42\NotificationCenterBundle\NotificationCenter;
use Terminal42\NotificationCenterBundle\Token\Definition\Factory\TokenDefinitionFactoryInterface;
use WEM\PlanningBundle\Availability\BookingBusyBlockProvider;
use WEM\PlanningBundle\Availability\ScheduleLoader;
use WEM\PlanningBundle\Booking\BookingService;
use WEM\PlanningBundle\Command\RunCronCommand;
use WEM\PlanningBundle\Controller\BookingActionController;
use WEM\PlanningBundle\Controller\ContentElement\PlanningBookingController;
use WEM\PlanningBundle\Controller\ContentElement\PlanningManageController;
use WEM\PlanningBundle\Cron\PlanningCron;
use WEM\PlanningBundle\EventListener\BookingNotificationListener;
use WEM\PlanningBundle\WemPlanningBundle;

class ContainerTest extends TestCase
{
    public function testEveryServiceIsWiredAndValueObjectsExcluded(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.secret', 'test');
        $container->setParameter('kernel.environment', 'test');
        $container->setParameter('kernel.build_dir', sys_get_temp_dir());
        $container->setParameter('contao.csrf_token_name', 'contao_csrf_token');
        $container->setParameter('contao.backend.route_prefix', '/contao');

        foreach ([Connection::class, TranslatorInterface::class, EventDispatcherInterface::class, Security::class, ContaoCsrfTokenManager::class, RouterInterface::class, RequestStack::class, ContaoFramework::class, ContentUrlGenerator::class, NotificationCenter::class, TokenDefinitionFactoryInterface::class] as $id) {
            $container->register($id)->setSynthetic(true)->setPublic(true);
        }

        // Provided by FrameworkBundle in a real app (AbstractController::setContainer).
        $container->setAlias(ContainerInterface::class, 'service_container');

        $bundle = new WemPlanningBundle();
        $bundle->getContainerExtension()->load([], $container);

        $container->addCompilerPass(new class() implements CompilerPassInterface {
            public function process(ContainerBuilder $container): void
            {
                foreach ($container->getDefinitions() as $id => $definition) {
                    if (str_starts_with($id, 'WEM\\')) {
                        $definition->setPublic(true);
                    }
                }
            }
        });

        try {
            $container->compile();
        } catch (\Throwable $e) {
            $this->fail($e::class.': '.$e->getMessage());
        }

        foreach ([BookingService::class, ScheduleLoader::class, PlanningCron::class, RunCronCommand::class, BookingNotificationListener::class, BookingActionController::class, PlanningBookingController::class, PlanningManageController::class] as $id) {
            $this->assertTrue($container->has($id), $id);
        }

        $this->assertFalse($container->has('WEM\PlanningBundle\Availability\Slot'));
        $this->assertFalse($container->has('WEM\PlanningBundle\Booking\BookingRequest'));
        $this->assertFalse($container->has('WEM\PlanningBundle\Front\PageView'));
        $this->assertFalse($container->has('WEM\PlanningBundle\Security\UserGrants'));
        $this->assertArrayHasKey(BookingBusyBlockProvider::class, $container->findTaggedServiceIds('wem_planning.busy_provider'));
    }
}
