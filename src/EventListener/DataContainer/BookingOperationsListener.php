<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\EventListener\DataContainer;

use Contao\BackendUser;
use Contao\CoreBundle\Csrf\ContaoCsrfTokenManager;
use Contao\CoreBundle\DataContainer\DataContainerOperation;
use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Routing\RouterInterface;
use WEM\PlanningBundle\Booking\BookingStatus;
use WEM\PlanningBundle\Controller\BookingActionController;
use WEM\PlanningBundle\Repository\ResourceRepository;
use WEM\PlanningBundle\Security\BookingAccessPolicy;
use WEM\PlanningBundle\Security\UserGrants;

/**
 * Confirm / refuse / cancel buttons: shown only when allowed for this user and booking.
 */
class BookingOperationsListener
{
    public function __construct(
        private readonly BookingAccessPolicy $policy,
        private readonly Security $security,
        private readonly ResourceRepository $resources,
        private readonly RouterInterface $router,
        private readonly ContaoCsrfTokenManager $csrfTokenManager,
    ) {
    }

    #[AsCallback(table: 'tl_wem_planning_booking', target: 'list.operations.confirm.button')]
    public function confirm(DataContainerOperation $operation): void
    {
        $record = $operation->getRecord() ?? [];
        $this->apply($operation, 'confirm', BookingStatus::Pending === $this->status($record) && !$this->started($record));
    }

    #[AsCallback(table: 'tl_wem_planning_booking', target: 'list.operations.refuse.button')]
    public function refuse(DataContainerOperation $operation): void
    {
        $this->apply($operation, 'refuse', BookingStatus::Pending === $this->status($operation->getRecord() ?? []));
    }

    #[AsCallback(table: 'tl_wem_planning_booking', target: 'list.operations.cancel.button')]
    public function cancel(DataContainerOperation $operation): void
    {
        $this->apply($operation, 'cancel', (bool) $this->status($operation->getRecord() ?? [])?->isOpen());
    }

    private function apply(DataContainerOperation $operation, string $action, bool $statusAllows): void
    {
        $record = $operation->getRecord() ?? [];
        $user = $this->security->getUser();

        if (
            !$statusAllows
            || !$user instanceof BackendUser
            || !$this->policy->canBooking(UserGrants::fromBackendUser($user), $action, $record, $this->resources->find((int) ($record['resource'] ?? 0)))
        ) {
            $operation->hide();

            return;
        }

        $operation->setUrl($this->router->generate(BookingActionController::ROUTE, [
            'id' => (int) $record['id'],
            'action' => $action,
            'rt' => $this->csrfTokenManager->getDefaultTokenValue(),
        ]));
    }

    /**
     * @param array<string, mixed> $record
     */
    private function status(array $record): BookingStatus|null
    {
        return BookingStatus::tryFrom((string) ($record['status'] ?? ''));
    }

    /**
     * @param array<string, mixed> $record
     */
    private function started(array $record): bool
    {
        return time() >= (int) ($record['start'] ?? 0);
    }
}
