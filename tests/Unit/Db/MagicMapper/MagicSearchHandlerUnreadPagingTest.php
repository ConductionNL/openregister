<?php

/**
 * The unread lens is resolved inside the query, so paging and the total are right.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-read-state/spec.md#requirement-unread-is-a-filter-and-a-badge-resolved-in-the-query-req-ors-002
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Doctrine\DBAL\Platforms\PostgreSQL120Platform;
use OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchAccess;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchCore;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler;
use OCA\OpenRegister\Db\ObjectReadStateMapper;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Service\Object\SchemaTypeConverter;
use OCA\OpenRegister\Service\Query\RelatedRowQueryApplier;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PDO;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * Runs the WHERE fragment applyUnreadFilter() adds against a real SQLite table:
 * 120 objects, 30 unread for the reader, pages of 25.
 */
class MagicSearchHandlerUnreadPagingTest extends TestCase {

	/**
	 * Conditions the outer query builder received.
	 *
	 * @var string[]
	 */
	private array $where = [];

	/**
	 * Values bound on the outer query builder, by placeholder.
	 *
	 * @var array<string,mixed>
	 */
	private array $params = [];

	/**
	 * An inner query builder double that renders the SQL it is given.
	 *
	 * @return IQueryBuilder The double.
	 */
	private function makeInnerBuilder(): IQueryBuilder {
		$parts = ['select' => '', 'from' => '', 'where' => []];

		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturnCallback(static fn ($left, $right): string => "{$left} = {$right}");

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('select')->willReturnCallback(
			static function (...$columns) use (&$parts, $qb) {
				$parts['select'] = implode(', ', $columns);
				return $qb;
			}
		);
		$qb->method('from')->willReturnCallback(
			static function ($table, $alias = null) use (&$parts, $qb) {
				$parts['from'] = trim("{$table} {$alias}");
				return $qb;
			}
		);
		foreach (['where', 'andWhere'] as $method) {
			$qb->method($method)->willReturnCallback(
				static function (...$predicates) use (&$parts, $qb) {
					foreach ($predicates as $predicate) {
						$parts['where'][] = (string)$predicate;
					}

					return $qb;
				}
			);
		}

		$qb->method('createNamedParameter')->willReturnCallback(
			static fn () => self::fail('the reader must be bound on the outer builder, not the subquery')
		);
		$qb->method('getSQL')->willReturnCallback(
			static function () use (&$parts): string {
				return "SELECT {$parts['select']} FROM {$parts['from']} WHERE " . implode(' AND ', $parts['where']);
			}
		);

		return $qb;
	}//end makeInnerBuilder()

	/**
	 * An outer query builder double that keeps its conditions and bound values.
	 *
	 * @return IQueryBuilder The double.
	 */
	private function makeOuterBuilder(): IQueryBuilder {
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('createNamedParameter')->willReturnCallback(
			function ($value): string {
				$name                = ':reader' . count($this->params);
				$this->params[$name] = $value;
				return $name;
			}
		);
		$qb->method('createFunction')->willReturnCallback(static fn (string $sql): string => $sql);
		$qb->method('andWhere')->willReturnCallback(
			function (...$predicates) use ($qb) {
				foreach ($predicates as $predicate) {
					$this->where[] = (string)$predicate;
				}

				return $qb;
			}
		);

		return $qb;
	}//end makeOuterBuilder()

	/**
	 * Run applyUnreadFilter() for a reader and return the outer WHERE fragments.
	 *
	 * @param mixed $reader The reader, or null for no lens.
	 *
	 * @return string[] The conditions added.
	 */
	private function unreadConditions(mixed $reader): array {
		$logger = $this->createMock(LoggerInterface::class);
		$db     = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn($this->createMock(PostgreSQL120Platform::class));
		$db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->makeInnerBuilder());

		$handler = new MagicSearchHandler(
			core: new MagicSearchCore(
				db: $db,
				logger: $logger,
				schemaTypeConverter: new SchemaTypeConverter(),
				dateTimeNormalizer: new DateTimeNormalizer($logger)
			),
			access: new MagicSearchAccess(
				rbacHandler: $this->createMock(MagicRbacHandler::class),
				organizationHandler: $this->createMock(MagicOrganizationHandler::class),
				relatedRows: $this->createMock(RelatedRowQueryApplier::class)
			)
		);

		$this->where  = [];
		$this->params = [];
		$method       = new ReflectionMethod(MagicSearchHandler::class, 'applyUnreadFilter');
		$method->invoke($handler, $this->makeOuterBuilder(), $reader);

		return $this->where;
	}//end unreadConditions()

	/**
	 * 120 objects; the reader has a read-state row for 90, another user for all.
	 *
	 * @return PDO The seeded database.
	 */
	private function seed(): PDO {
		if (in_array('sqlite', PDO::getAvailableDrivers(), true) === false) {
			$this->markTestSkipped('pdo_sqlite is not available');
		}

		$pdo = new PDO('sqlite::memory:');
		$pdo->exec('CREATE TABLE objects (id INTEGER PRIMARY KEY, _uuid TEXT)');
		$pdo->exec('CREATE TABLE ' . ObjectReadStateMapper::TABLE . ' (user_id TEXT, object_uuid TEXT)');

		$insertObject = $pdo->prepare('INSERT INTO objects (id, _uuid) VALUES (?, ?)');
		$insertState  = $pdo->prepare('INSERT INTO ' . ObjectReadStateMapper::TABLE . ' (user_id, object_uuid) VALUES (?, ?)');
		for ($id = 1; $id <= 120; $id++) {
			$uuid = sprintf('obj-%03d', $id);
			$insertObject->execute([$id, $uuid]);
			$insertState->execute(['colleague', $uuid]);
			// Every fourth object changed since the reader looked: no row for them.
			if ($id % 4 !== 0) {
				$insertState->execute(['reader', $uuid]);
			}
		}

		return $pdo;
	}//end seed()

	/**
	 * Run a SELECT over `objects t` with the captured conditions and bound values.
	 *
	 * @param PDO    $pdo    The database.
	 * @param string $select The select list.
	 * @param string $tail   ORDER BY / LIMIT clause.
	 *
	 * @return array<int,mixed> The first column of every row.
	 */
	private function fetchColumn(PDO $pdo, string $select, string $tail = ''): array {
		$statement = $pdo->prepare("SELECT {$select} FROM objects t WHERE " . implode(' AND ', $this->where) . " {$tail}");
		$statement->execute($this->params);
		return $statement->fetchAll(PDO::FETCH_COLUMN);
	}//end fetchColumn()

	public function testAnUnreadOnlyListPagesCorrectly(): void {
		$pdo = $this->seed();
		$this->assertCount(1, $this->unreadConditions('reader'), 'one condition, inside the query');
		$this->assertSame(['reader'], array_values($this->params), 'the reader is bound on the outer builder');

		$total = (int)$this->fetchColumn($pdo, 'COUNT(*)')[0];
		$page1 = array_map('intval', $this->fetchColumn($pdo, 'id', 'ORDER BY id LIMIT 25 OFFSET 0'));
		$page2 = array_map('intval', $this->fetchColumn($pdo, 'id', 'ORDER BY id LIMIT 25 OFFSET 25'));

		$this->assertSame(30, $total, 'the total counts only the unread objects');
		$this->assertCount(25, $page1);
		$this->assertSame([104, 108, 112, 116, 120], $page2, 'the second page holds the next 5 unread objects');

		$read = array_merge(
			array_filter($page1, static fn (int $id): bool => $id % 4 !== 0),
			array_filter($page2, static fn (int $id): bool => $id % 4 !== 0)
		);
		$this->assertSame([], $read, 'no page contains a read object');
	}

	public function testAnotherReadersRowsDoNotHideUnreadObjects(): void {
		$pdo = $this->seed();
		$this->unreadConditions('newcomer');

		$this->assertSame(120, (int)$this->fetchColumn($pdo, 'COUNT(*)')[0], 'a reader with no rows sees everything as unread');
	}

	public function testWithoutAReaderTheQueryIsUntouched(): void {
		$this->assertSame([], $this->unreadConditions(null));
		$this->assertSame([], $this->unreadConditions(''));
		$this->assertSame([], $this->params);
	}
}//end class
