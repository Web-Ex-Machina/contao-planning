<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Tests\Security;

use Contao\BackendUser;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * Back-office user stubs for permission tests.
 */
final class TestUser
{
    /**
     * @param array<string, mixed> $fields
     */
    public static function token(TestCase $test, array $fields): UsernamePasswordToken
    {
        return new UsernamePasswordToken(self::user($test, $fields), 'contao_backend', ['ROLE_USER']);
    }

    /**
     * @param array<string, mixed> $fields
     */
    public static function user(TestCase $test, array $fields): BackendUser
    {
        $fields['admin'] = !empty($fields['isAdmin']) ? '1' : '';
        unset($fields['isAdmin']);
        $fields += ['id' => 5, 'wem_planning_plannings' => [], 'wem_planning_resources' => [], 'wem_planning_bookingp' => [], 'wem_planning_planningp' => []];

        $user = (new \ReflectionClass(BackendUser::class))->newInstanceWithoutConstructor();
        $data = new \ReflectionProperty(BackendUser::class, 'arrData');

        foreach ($fields as $key => $value) {
            $fields[$key] = \is_array($value) ? serialize(array_map('strval', $value)) : $value;
        }

        $data->setValue($user, $fields);

        return $user;
    }
}
