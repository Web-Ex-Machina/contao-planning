<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Tests\Dca;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DcaSchemaTest extends TestCase
{
    public const TABLES = [
        'tl_wem_planning' => ['id', 'tstamp', 'title', 'alias', 'slotStep', 'minNotice', 'maxAhead', 'changeUntil', 'expireAfter', 'reminderBefore', 'manageJumpTo', 'staffEmail', 'nc_booked', 'nc_confirmed', 'nc_refused', 'nc_moved', 'nc_cancelled', 'nc_expired', 'nc_reminder', 'published'],
        'tl_wem_planning_resource' => ['id', 'tstamp', 'name', 'email', 'description', 'image', 'plannings', 'user', 'sorting', 'published'],
        'tl_wem_planning_hours' => ['id', 'pid', 'tstamp', 'planning', 'weekday', 'startTime', 'endTime'],
        'tl_wem_planning_closure' => ['id', 'tstamp', 'planning', 'resource', 'start', 'end', 'label'],
        'tl_wem_planning_type' => ['id', 'pid', 'tstamp', 'title', 'alias', 'description', 'duration', 'bufferBefore', 'bufferAfter', 'resources', 'autoConfirm', 'sorting', 'published'],
        'tl_wem_planning_booking' => ['id', 'pid', 'tstamp', 'type', 'resource', 'start', 'forceSlot', 'end', 'status', 'firstname', 'lastname', 'email', 'phone', 'message', 'tokenHash', 'tokenNonce', 'createdAt', 'reminderSentAt', 'history'],
    ];

    /**
     * Form-only fields without a column.
     */
    public const VIRTUAL = ['forceSlot'];

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function tables(): iterable
    {
        foreach (self::TABLES as $table => $fields) {
            yield $table => [$table, $fields];
        }
    }

    /**
     * @param list<string> $fields
     */
    #[DataProvider('tables')]
    public function testTableLoadsWithFieldsAndSql(string $table, array $fields): void
    {
        $dca = self::loadDca($table);

        $this->assertSame('primary', $dca['config']['sql']['keys']['id'] ?? null);
        $this->assertSame($fields, array_keys($dca['fields']));

        foreach ($dca['fields'] as $name => $field) {
            if (!\in_array($name, self::VIRTUAL, true)) {
                $this->assertArrayHasKey('sql', $field, $name);
            }
        }
    }

    public function testBookingsOnlyCreatedThroughService(): void
    {
        $this->assertTrue(self::loadDca('tl_wem_planning_booking')['config']['notCreatable'] ?? false);
    }

    public function testBookingIndexes(): void
    {
        $keys = self::loadDca('tl_wem_planning_booking')['config']['sql']['keys'];

        $this->assertSame('index', $keys['resource,start']);
        $this->assertSame('index', $keys['status,start']);
        $this->assertSame('unique', $keys['tokenHash']);
    }

    /**
     * @param list<string> $fields
     */
    #[DataProvider('tables')]
    public function testEveryFieldHasEnAndFrLabel(string $table, array $fields): void
    {
        foreach (['en', 'fr'] as $lang) {
            $ids = self::xlfIds(__DIR__."/../../contao/languages/$lang/$table.xlf");

            foreach (array_diff($fields, ['id', 'pid', 'tstamp', 'sorting']) as $field) {
                $this->assertContains("$table.$field.0", $ids, "$lang: $field");
            }
        }
    }

    public function testBackendModulesRegistered(): void
    {
        $GLOBALS['BE_MOD'] = [];
        include __DIR__.'/../../contao/config/config.php';

        $this->assertSame(['tl_wem_planning', 'tl_wem_planning_type', 'tl_wem_planning_booking'], $GLOBALS['BE_MOD']['wem_planning']['wem_planning_plannings']['tables']);
        $this->assertSame(['tl_wem_planning_resource', 'tl_wem_planning_hours'], $GLOBALS['BE_MOD']['wem_planning']['wem_planning_resources']['tables']);
        $this->assertSame(['tl_wem_planning_closure'], $GLOBALS['BE_MOD']['wem_planning']['wem_planning_closures']['tables']);

        foreach (['en', 'fr'] as $lang) {
            $ids = self::xlfIds(__DIR__."/../../contao/languages/$lang/modules.xlf");

            foreach (['wem_planning', 'wem_planning_plannings.0', 'wem_planning_resources.0', 'wem_planning_closures.0'] as $id) {
                $this->assertContains("MOD.$id", $ids, $lang);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public static function loadDca(string $table): array
    {
        $GLOBALS['TL_DCA'] = [];
        $GLOBALS['TL_LANG'] = [];
        include __DIR__."/../../contao/dca/$table.php";

        return $GLOBALS['TL_DCA'][$table];
    }

    /**
     * @return list<string>
     */
    private static function xlfIds(string $file): array
    {
        self::assertFileExists($file);
        $xml = simplexml_load_file($file);
        $xml->registerXPathNamespace('x', 'urn:oasis:names:tc:xliff:document:1.2');

        return array_map(static fn ($n): string => (string) $n['id'], $xml->xpath('//x:trans-unit'));
    }
}
