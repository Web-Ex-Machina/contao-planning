<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Controller;

use Contao\BackendUser;
use Contao\CoreBundle\Csrf\ContaoCsrfTokenManager;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Contracts\Translation\TranslatorInterface;
use WEM\PlanningBundle\Booking\Actor;
use WEM\PlanningBundle\Booking\BookingService;
use WEM\PlanningBundle\Booking\Exception\TransitionNotAllowedException;
use WEM\PlanningBundle\Repository\BookingRepository;
use WEM\PlanningBundle\Repository\ResourceRepository;
use WEM\PlanningBundle\Security\BookingAccessPolicy;
use WEM\PlanningBundle\Security\UserGrants;

/**
 * Back-office confirm / refuse / cancel buttons of the bookings list.
 */
#[Route('%contao.backend.route_prefix%/wem-planning/booking/{id}/{action}', name: self::ROUTE, requirements: ['id' => '\d+', 'action' => 'confirm|refuse|cancel'], defaults: ['_scope' => 'backend'], methods: ['GET'])]
class BookingActionController
{
    public const ROUTE = 'wem_planning_booking_action';

    public function __construct(
        private readonly BookingService $bookingService,
        private readonly BookingRepository $bookings,
        private readonly ResourceRepository $resources,
        private readonly BookingAccessPolicy $policy,
        private readonly Security $security,
        private readonly ContaoCsrfTokenManager $csrfTokenManager,
        private readonly TranslatorInterface $translator,
        private readonly RouterInterface $router,
        #[Autowire('%contao.csrf_token_name%')]
        private readonly string $csrfTokenName,
    ) {
    }

    public function __invoke(Request $request, int $id, string $action): RedirectResponse
    {
        $user = $this->security->getUser();
        $booking = $this->bookings->find($id);

        if (
            !$user instanceof BackendUser
            || null === $booking
            || !$this->csrfTokenManager->isTokenValid(new CsrfToken($this->csrfTokenName, (string) $request->query->get('rt')))
            || !$this->policy->canBooking(UserGrants::fromBackendUser($user), $action, $booking, $this->resources->find((int) $booking['resource']))
        ) {
            throw new AccessDeniedException('Not allowed to '.$action.' this booking.');
        }

        $now = new \DateTimeImmutable();

        try {
            match ($action) {
                'confirm' => $this->bookingService->confirm($id, $now),
                'refuse' => $this->bookingService->refuse($id, $now),
                'cancel' => $this->bookingService->cancel($id, Actor::Staff, $now),
                default => throw new AccessDeniedException('Unknown action.'),
            };

            $this->flash($request, 'contao.BE.confirm', 'MSC.wem_planning.be.'.$action);
        } catch (TransitionNotAllowedException) {
            $this->flash($request, 'contao.BE.error', 'MSC.wem_planning.be.notAllowed');
        }

        return new RedirectResponse($this->router->generate('contao_backend', ['do' => 'wem_planning_plannings', 'table' => 'tl_wem_planning_booking', 'id' => (int) $booking['pid']]));
    }

    private function flash(Request $request, string $type, string $message): void
    {
        $session = $request->getSession();

        if ($session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add($type, $this->translator->trans($message, [], 'contao_default'));
        }
    }
}
