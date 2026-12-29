<?php

declare(strict_types=1);

namespace WEM\PlanningBundle\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use PHPUnit\Framework\TestCase;
use WEM\PlanningBundle\Tests\Dca\DcaSchemaTest;

/**
 * Real MySQL with the bundle tables built from the DCA "sql" definitions.
 */
abstract class DatabaseTestCase extends TestCase
{
    protected static Connection $db;

    public static function setUpBeforeClass(): void
    {
        $params = (new DsnParser(['mysql' => 'pdo_mysql']))->parse((string) getenv('DATABASE_URL'));
        self::$db = DriverManager::getConnection($params);

        foreach (array_keys(DcaSchemaTest::TABLES) as $table) {
            self::$db->executeStatement("DROP TABLE IF EXISTS $table");
            self::$db->executeStatement(self::createTableSql($table));
        }
    }

    protected function setUp(): void
    {
        foreach (array_keys(DcaSchemaTest::TABLES) as $table) {
            self::$db->executeStatement("TRUNCATE $table");
        }
    }

    protected static function createTableSql(string $table): string
    {
        $dca = DcaSchemaTest::loadDca($table);
        $lines = [];

        foreach ($dca['fields'] as $name => $field) {
            if (!isset($field['sql'])) {
                continue;
            }

            $sql = $field['sql'];

            if (\is_array($sql)) {
                $sql = match ($sql['type']) {
                    'boolean' => 'tinyint(1) NOT NULL default '.(int) $sql['default'],
                    default => throw new \LogicException('Unsupported sql type '.$sql['type']),
                };
            }

            $lines[] = "`$name` $sql";
        }

        foreach ($dca['config']['sql']['keys'] as $columns => $kind) {
            $cols = implode(',', array_map(static fn (string $c): string => "`$c`", explode(',', $columns)));
            $lines[] = match ($kind) {
                'primary' => "PRIMARY KEY ($cols)",
                'unique' => "UNIQUE KEY ($cols)",
                default => "KEY ($cols)",
            };
        }

        return "CREATE TABLE $table (\n".implode(",\n", $lines)."\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    }

    /**
     * @param array<string, mixed> $row
     */
    protected function insert(string $table, array $row): int
    {
        self::$db->insert($table, $row);

        return (int) self::$db->lastInsertId();
    }

    protected function planning(array $row = []): int
    {
        return $this->insert('tl_wem_planning', $row + ['title' => 'Salon', 'slotStep' => 15, 'minNotice' => 0, 'maxAhead' => 60, 'changeUntil' => 24, 'published' => 1]);
    }

    /**
     * @param list<int> $plannings
     */
    protected function resource(array $plannings, array $row = []): int
    {
        return $this->insert('tl_wem_planning_resource', $row + ['name' => 'Marie', 'plannings' => serialize(array_map('strval', $plannings)), 'sorting' => 128, 'published' => 1]);
    }

    /**
     * @param list<int> $resources
     */
    protected function type(int $planningId, array $resources, array $row = []): int
    {
        return $this->insert('tl_wem_planning_type', $row + ['pid' => $planningId, 'title' => 'Haircut', 'duration' => 30, 'resources' => serialize(array_map('strval', $resources)), 'published' => 1]);
    }

    protected function hours(int $resourceId, int $weekday, int $start, int $end, int $planningId = 0): int
    {
        return $this->insert('tl_wem_planning_hours', ['pid' => $resourceId, 'planning' => $planningId, 'weekday' => $weekday, 'startTime' => $start, 'endTime' => $end]);
    }

    protected function booking(int $planningId, int $typeId, int $resourceId, string $start, int $minutes = 30, string $status = 'confirmed', array $row = []): int
    {
        $ts = self::ts($start);

        return $this->insert('tl_wem_planning_booking', $row + ['pid' => $planningId, 'type' => $typeId, 'resource' => $resourceId, 'start' => $ts, 'end' => $ts + $minutes * 60, 'status' => $status, 'firstname' => 'A', 'lastname' => 'B', 'email' => 'a@example.com']);
    }

    protected static function ts(string $local): int
    {
        return (new \DateTimeImmutable($local, new \DateTimeZone('Europe/Paris')))->getTimestamp();
    }

    protected static function dt(string $local): \DateTimeImmutable
    {
        return new \DateTimeImmutable($local, new \DateTimeZone('Europe/Paris'));
    }
}
