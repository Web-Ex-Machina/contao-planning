<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Notification;

use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Routing\ContentUrlGenerator;
use Contao\PageModel;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Absolute URL of the manage page carrying the personal token.
 */
class ManageUrlGenerator
{
    public function __construct(
        private readonly ContaoFramework $framework,
        private readonly ContentUrlGenerator $urlGenerator,
    ) {
    }

    public function generate(int $pageId, string $token): string
    {
        $this->framework->initialize();
        $page = $this->framework->getAdapter(PageModel::class)->findById($pageId);

        if (null === $page) {
            return '';
        }

        return $this->urlGenerator->generate($page, ['booking' => $token], UrlGeneratorInterface::ABSOLUTE_URL);
    }
}
