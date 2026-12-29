<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Tests\Controller;

use Contao\CoreBundle\Csrf\ContaoCsrfTokenManager;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Flash\FlashBag;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Contracts\Translation\TranslatorInterface;
use WEM\PlanningBundle\Booking\BookingService;
use WEM\PlanningBundle\Booking\Exception\TransitionNotAllowedException;
use WEM\PlanningBundle\Controller\BookingActionController;
use WEM\PlanningBundle\Repository\BookingRepository;
use WEM\PlanningBundle\Repository\ResourceRepository;
use WEM\PlanningBundle\Security\BookingAccessPolicy;
use WEM\PlanningBundle\Tests\Security\TestUser;

class BookingActionControllerTest extends TestCase
{
    private const GRANTS = ['wem_planning_plannings' => [10], 'wem_planning_resources' => [100], 'wem_planning_bookingp' => ['view', 'confirm']];

    /**
     * @var list<string>
     */
    private array $calls = [];

    public function testConfirmCallsServiceAndRedirectsBack(): void
    {
        [$response, $flash] = $this->call('confirm', self::GRANTS);

        $this->assertSame(['confirm:1'], $this->calls);
        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/contao?do=wem_planning_plannings&table=tl_wem_planning_booking&id=10', $response->getTargetUrl());
        $this->assertSame(['MSC.wem_planning.be.confirm'], $flash->get('contao.BE.confirm'));
    }

    public function testOperationDeniedWithoutGrantIs403(): void
    {
        $this->expectException(AccessDeniedException::class);

        try {
            $this->call('refuse', self::GRANTS);
        } finally {
            $this->assertSame([], $this->calls);
        }
    }

    public function testInvalidCsrfTokenDenied(): void
    {
        $this->expectException(AccessDeniedException::class);
        $this->call('confirm', self::GRANTS, token: 'bad');
    }

    public function testServiceRefusalShowsError(): void
    {
        [, $flash] = $this->call('confirm', self::GRANTS, fail: true);

        $this->assertSame(['MSC.wem_planning.be.notAllowed'], $flash->get('contao.BE.error'));
    }

    /**
     * @param array<string, mixed> $grants
     *
     * @return array{0: Response, 1: FlashBag}
     */
    private function call(string $action, array $grants, string $token = 'good', bool $fail = false): array
    {
        $service = $this->createStub(BookingService::class);

        foreach (['confirm', 'refuse', 'cancel'] as $method) {
            $service
                ->method($method)
                ->willReturnCallback(
                    function (int $id) use ($method, $fail): void {
                        if ($fail) {
                            throw new TransitionNotAllowedException();
                        }

                        $this->calls[] = "$method:$id";
                    },
                )
            ;
        }

        $bookings = $this->createStub(BookingRepository::class);
        $bookings
            ->method('find')
            ->willReturn(['id' => 1, 'pid' => 10, 'resource' => 100, 'status' => 'pending'])
        ;
        $resources = $this->createStub(ResourceRepository::class);
        $resources
            ->method('find')
            ->willReturn(['id' => 100, 'user' => 0])
        ;

        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn(TestUser::user($this, $grants));

        $csrf = $this->createStub(ContaoCsrfTokenManager::class);
        $csrf
            ->method('isTokenValid')
            ->willReturnCallback(static fn (CsrfToken $t): bool => 'contao_csrf_token' === $t->getId() && 'good' === $t->getValue())
        ;

        $translator = $this->createStub(TranslatorInterface::class);
        $translator
            ->method('trans')
            ->willReturnArgument(0)
        ;

        $session = new Session(new MockArraySessionStorage());
        $request = Request::create('/contao/wem-planning/booking/1/'.$action.'?rt='.$token);
        $request->setSession($session);

        $router = $this->createStub(RouterInterface::class);
        $router
            ->method('generate')
            ->willReturnCallback(static fn (string $route, array $q): string => 'contao_backend' === $route ? '/contao?'.http_build_query($q) : 'wrong')
        ;

        $controller = new BookingActionController($service, $bookings, $resources, new BookingAccessPolicy(), $security, $csrf, $translator, $router, 'contao_csrf_token');

        return [$controller($request, 1, $action), $session->getFlashBag()];
    }
}
