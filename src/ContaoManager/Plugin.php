<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\ContaoManager;

use Contao\CoreBundle\ContaoCoreBundle;
use Contao\ManagerPlugin\Bundle\BundlePluginInterface;
use Contao\ManagerPlugin\Bundle\Config\BundleConfig;
use Contao\ManagerPlugin\Bundle\Parser\ParserInterface;
use Terminal42\NotificationCenterBundle\Terminal42NotificationCenterBundle;
use WEM\PlanningBundle\WemPlanningBundle;

class Plugin implements BundlePluginInterface
{
    public function getBundles(ParserInterface $parser): array
    {
        return [
            BundleConfig::create(WemPlanningBundle::class)
                ->setLoadAfter([ContaoCoreBundle::class, Terminal42NotificationCenterBundle::class]),
        ];
    }
}
