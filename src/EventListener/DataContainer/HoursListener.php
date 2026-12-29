<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\EventListener\DataContainer;

use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use Contao\DataContainer;
use Contao\StringUtil;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Translation\TranslatorInterface;
use WEM\PlanningBundle\Util\TimeOfDay;

class HoursListener
{
    public function __construct(
        private readonly Connection $connection,
        private readonly TranslatorInterface $translator,
        private readonly RequestStack $requestStack,
    ) {
    }

    #[AsCallback(table: 'tl_wem_planning_hours', target: 'fields.startTime.load')]
    #[AsCallback(table: 'tl_wem_planning_hours', target: 'fields.endTime.load')]
    public function loadTime(mixed $value): string
    {
        return '' === $value || null === $value ? '' : TimeOfDay::fromMinutes((int) $value);
    }

    #[AsCallback(table: 'tl_wem_planning_hours', target: 'fields.startTime.save')]
    public function saveStart(mixed $value): int
    {
        return $this->toMinutes((string) $value);
    }

    #[AsCallback(table: 'tl_wem_planning_hours', target: 'fields.endTime.save')]
    public function saveEnd(mixed $value, DataContainer $dc): int
    {
        $end = $this->toMinutes((string) $value);
        // Contao saves fields in a batch: the stored row still has the old start, so
        // read the submitted one.
        $submitted = $this->requestStack->getCurrentRequest()?->request->get('startTime');
        $start = null !== $submitted ? $this->toMinutes((string) $submitted) : $this->toMinutes((string) ($dc->getCurrentRecord()['startTime'] ?? '0'), true);

        if ($end <= $start) {
            throw new \RuntimeException($this->translator->trans('tl_wem_planning_hours.endBeforeStart', [], 'contao_tl_wem_planning_hours'));
        }

        return $end;
    }

    /**
     * Plannings of the parent resource, plus "all".
     *
     * @return array<int, string>
     */
    #[AsCallback(table: 'tl_wem_planning_hours', target: 'fields.planning.options')]
    public function planningOptions(DataContainer $dc): array
    {
        $resourceId = (int) ($dc->getCurrentRecord()['pid'] ?? 0);
        $ids = StringUtil::deserialize($this->connection->fetchOne('SELECT plannings FROM tl_wem_planning_resource WHERE id = ?', [$resourceId]), true);
        $options = [0 => $this->translator->trans('tl_wem_planning_hours.allPlannings', [], 'contao_tl_wem_planning_hours')];

        if ([] !== $ids) {
            $rows = $this->connection->fetchAllKeyValue(
                'SELECT id, title FROM tl_wem_planning WHERE id IN (?) ORDER BY title',
                [array_map('intval', $ids)],
                [ArrayParameterType::INTEGER],
            );

            foreach ($rows as $id => $title) {
                $options[(int) $id] = (string) $title;
            }
        }

        return $options;
    }

    /**
     * @param array<string, mixed> $row
     */
    #[AsCallback(table: 'tl_wem_planning_hours', target: 'list.sorting.child_record')]
    public function childRecord(array $row): string
    {
        $day = $this->translator->trans('tl_wem_planning_hours.weekdays.'.$row['weekday'], [], 'contao_tl_wem_planning_hours');
        $planning = (int) $row['planning'] > 0
            ? (string) $this->connection->fetchOne('SELECT title FROM tl_wem_planning WHERE id = ?', [(int) $row['planning']])
            : $this->translator->trans('tl_wem_planning_hours.allPlannings', [], 'contao_tl_wem_planning_hours');

        return \sprintf(
            '%s %s – %s <span class="label-info">[%s]</span>',
            $day,
            TimeOfDay::fromMinutes((int) $row['startTime']),
            TimeOfDay::fromMinutes((int) $row['endTime']),
            StringUtil::specialchars($planning),
        );
    }

    private function toMinutes(string $value, bool $stored = false): int
    {
        if ($stored && ctype_digit($value)) {
            return (int) $value;
        }

        try {
            return TimeOfDay::toMinutes($value);
        } catch (\InvalidArgumentException) {
            throw new \RuntimeException($this->translator->trans('tl_wem_planning_hours.invalidTime', [], 'contao_tl_wem_planning_hours'));
        }
    }
}
