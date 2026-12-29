<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Notification;

use Terminal42\NotificationCenterBundle\NotificationType\NotificationTypeInterface;
use Terminal42\NotificationCenterBundle\Token\Definition\EmailTokenDefinition;
use Terminal42\NotificationCenterBundle\Token\Definition\Factory\TokenDefinitionFactoryInterface;
use Terminal42\NotificationCenterBundle\Token\Definition\TextTokenDefinition;

class PlanningNotificationType implements NotificationTypeInterface
{
    public const NAME = 'wem_planning';

    public const TEXT_TOKENS = [
        'booking_id', 'booking_date', 'booking_start', 'booking_end', 'booking_status', 'booking_firstname',
        'booking_lastname', 'booking_phone', 'booking_message', 'type_title', 'resource_name', 'planning_title', 'manage_url',
    ];

    public const EMAIL_TOKENS = ['booking_email', 'resource_email', 'staff_email'];

    public function __construct(private readonly TokenDefinitionFactoryInterface $factory)
    {
    }

    public function getName(): string
    {
        return self::NAME;
    }

    public function getTokenDefinitions(): array
    {
        $definitions = [];

        foreach (self::TEXT_TOKENS as $token) {
            $definitions[] = $this->factory->create(TextTokenDefinition::class, $token, 'wem_planning.'.$token);
        }

        foreach (self::EMAIL_TOKENS as $token) {
            $definitions[] = $this->factory->create(EmailTokenDefinition::class, $token, 'wem_planning.'.$token);
        }

        return $definitions;
    }
}
