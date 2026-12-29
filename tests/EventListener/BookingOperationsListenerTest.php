<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Tests\EventListener;

use Contao\CoreBundle\Csrf\ContaoCsrfTokenManager;
use Contao\CoreBundle\DataContainer\DataContainerOperation;
use Contao\DataContainer;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Routing\RouterInterface;
use WEM\PlanningBundle\EventListener\DataContainer\BookingOperationsListener;
use WEM\PlanningBundle\Repository\ResourceRepository;
use WEM\PlanningBundle\Security\BookingAccessPolicy;
use WEM\PlanningBundle\Tests\Security\TestUser;

class BookingOperationsListenerTest extends TestCase
{
    private const ALL = ['wem_planning_plannings' => [10], 'wem_planning_resources' => [100], 'wem_planning_bookingp' => ['view', 'confirm', 'refuse', 'cancel']];

    public function testButtonUrlCarriesToken(): void
    {
        $operation = $this->operation('confirm', ['status' => 'pending']);
        $this->listener(self::ALL)->confirm($operation);

        $this->assertSame('/contao/wem-planning/booking/1/confirm?rt=tok', $operation->getUrl());
        $this->assertNull($operation->getHtml());
    }

    public function testConfirmButtonHiddenAfterStart(): void
    {
        $operation = $this->operation('confirm', ['status' => 'pending', 'start' => time() - 60]);
        $this->listener(self::ALL)->confirm($operation);

        $this->assertSame('', $operation->getHtml());
    }

    public function testConfirmHiddenWhenAlreadyConfirmed(): void
    {
        $operation = $this->operation('confirm', ['status' => 'confirmed']);
        $this->listener(self::ALL)->confirm($operation);

        $this->assertSame('', $operation->getHtml());
    }

    public function testCancelShownForConfirmed(): void
    {
        $operation = $this->operation('cancel', ['status' => 'confirmed']);
        $this->listener(self::ALL)->cancel($operation);

        $this->assertSame('/contao/wem-planning/booking/1/cancel?rt=tok', $operation->getUrl());
    }

    public function testHiddenWithoutGrant(): void
    {
        $operation = $this->operation('refuse', ['status' => 'pending']);
        $this->listener(['wem_planning_bookingp' => ['view', 'confirm']] + self::ALL)->refuse($operation);

        $this->assertSame('', $operation->getHtml());
    }

    /**
     * @param array<string, mixed> $record
     */
    private function operation(string $name, array $record): DataContainerOperation
    {
        return new DataContainerOperation($name, ['href' => '', 'icon' => 'ok.svg'], $record + ['id' => 1, 'pid' => 10, 'resource' => 100, 'start' => time() + 86400], $this->createStub(DataContainer::class));
    }

    /**
     * @param array<string, mixed> $grants
     */
    private function listener(array $grants): BookingOperationsListener
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn(TestUser::user($this, $grants));
        $resources = $this->createStub(ResourceRepository::class);
        $resources
            ->method('find')
            ->willReturn(['id' => 100, 'user' => 0])
        ;
        $router = $this->createStub(RouterInterface::class);
        $router
            ->method('generate')
            ->willReturnCallback(static fn (string $r, array $p): string => '/contao/wem-planning/booking/'.$p['id'].'/'.$p['action'].'?rt='.$p['rt'])
        ;
        $csrf = $this->createStub(ContaoCsrfTokenManager::class);
        $csrf
            ->method('getDefaultTokenValue')
            ->willReturn('tok')
        ;

        return new BookingOperationsListener(new BookingAccessPolicy(), $security, $resources, $router, $csrf);
    }
}
