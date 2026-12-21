<?php

/**
 * SchemaTeardownGuardDirectTest
 *
 * Direct tests of {@see \OCA\OpenRegister\Service\SchemaTeardownGuard}'s row
 * counts and forced-teardown audit line, which no test called directly.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditEntry;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Service\WholeTableRows;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Service\SchemaDeletionService;
use OCA\OpenRegister\Service\SchemaTeardownGuard;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IFunctionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\QueryBuilder\IQueryFunction;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Row counts of orphaned tables and the forced-teardown audit line.
 */
final class SchemaTeardownGuardDirectTest extends TestCase {

	/** @var IDBConnection&MockObject */
	private IDBConnection $db;

	/** @var AuditTrailMapper&MockObject */
	private AuditTrailMapper $audit;

	private SchemaTeardownGuard $guard;

	/**
	 * Row counts by table; a table missing here does not exist, a RuntimeException fails the count.
	 *
	 * @var array<string, int|RuntimeException>
	 */
	private array $tables = [];

	/**
	 * Tables whose result cursor was closed.
	 *
	 * @var list<string>
	 */
	private array $closed = [];

	/**
	 * Build the guard over a database that answers from $this->tables.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->db    = $this->createMock(IDBConnection::class);
		$this->audit = $this->createMock(AuditTrailMapper::class);

		$this->db->method('tableExists')->willReturnCallback(fn (string $table): bool => array_key_exists($table, $this->tables));
		$this->db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->countingBuilder());

		$this->guard = new SchemaTeardownGuard(
			rows: new WholeTableRows(reader: $mapper = $this->createMock(MagicMapper::class), tables: $mapper, access: new \OCA\OpenRegister\Tests\Unit\Service\Support\FileGuardOnlyAccess(), lock: new \OCA\OpenRegister\Service\WholeTableRowLock(tables: $mapper, db: $this->db)),
			db: $this->db,
			audit: $this->audit
		);
	}//end setUp()

	/**
	 * An absent table counts as empty; a present one answers its count and closes the cursor.
	 *
	 * @return void
	 */
	public function testCountAllRows(): void {
		$this->tables = ['openregister_table_7_9' => 12];

		$this->assertSame(0, $this->guard->countAllRows(tableName: 'openregister_table_absent'));
		$this->assertSame(12, $this->guard->countAllRows(tableName: 'openregister_table_7_9'));
		$this->assertSame(['openregister_table_7_9'], $this->closed);
	}//end testCountAllRows()

	/**
	 * Tables of a register that no longer exists are counted whole and summed.
	 *
	 * @return void
	 */
	public function testCountKeptSumsOrphanedTables(): void {
		$this->tables = ['t_a' => 3, 't_b' => 0];

		$kept = $this->guard->countKept(
			tables: [['register' => null, 'tableName' => 't_a'], ['register' => null, 'tableName' => 't_b'], ['register' => null, 'tableName' => 't_absent']],
			schema: new Schema()
		);

		$this->assertSame(3, $kept);
	}//end testCountKeptSumsOrphanedTables()

	/**
	 * A table whose count fails counts as one kept row, so the teardown stays refused.
	 *
	 * @return void
	 */
	public function testCountKeptFailsClosed(): void {
		$this->tables = ['t_a' => new RuntimeException('read failed')];

		$this->assertSame(1, $this->guard->countKept(tables: [['register' => null, 'tableName' => 't_a']], schema: new Schema()));
	}//end testCountKeptFailsClosed()

	/**
	 * Rows of an orphaned table refuse the teardown; an empty or absent one does not.
	 *
	 * @return void
	 */
	public function testAssertNoneKeptOnOrphanedTables(): void {
		$this->tables = ['t_empty' => 0, 't_full' => 2];

		$this->guard->assertNoneKept(tables: [['register' => null, 'tableName' => 't_empty'], ['register' => null, 'tableName' => 't_absent']], schema: new Schema());

		$this->expectException(ValidationException::class);
		$this->expectExceptionMessage('magic table t_full holds rows of a register that no longer exists');
		$this->guard->assertNoneKept(tables: [['register' => null, 'tableName' => 't_full']], schema: new Schema());
	}//end testAssertNoneKeptOnOrphanedTables()

	/**
	 * A forced teardown that kept nothing of a non-archival schema writes no audit line.
	 *
	 * @return void
	 */
	public function testRecordForcedSkipsANothingKeptTeardown(): void {
		$this->audit->expects($this->never())->method('writeObjectEvent');

		$this->guard->recordForced(schema: $this->schema(archival: false), keptRows: 0);
	}//end testRecordForcedSkipsANothingKeptTeardown()

	/**
	 * Kept rows, or an archival schema, write one audit line by `occ` naming the schema.
	 *
	 * @return void
	 */
	public function testRecordForcedWritesTheAuditLine(): void {
		$events = [];
		$this->audit->method('writeObjectEvent')->willReturnCallback(
			function (ObjectAuditEntry $event) use (&$events): void {
				$events[] = $event;
			}
		);

		$this->guard->recordForced(schema: $this->schema(archival: false), keptRows: 4);
		$this->guard->recordForced(schema: $this->schema(archival: true), keptRows: 0);

		$this->assertCount(2, $events);
		$this->assertSame(SchemaDeletionService::ACTION_FORCED_TEARDOWN, $events[0]->action);
		$this->assertSame(['schemaSlug' => 'zaak', 'keptRows' => 4, 'archivalSchema' => false], $events[0]->context);
		$this->assertSame(['schemaSlug' => 'zaak', 'keptRows' => 0, 'archivalSchema' => true], $events[1]->context);
		$this->assertSame('schema-uuid', $events[0]->object->getUuid());
		$this->assertSame('42', $events[0]->object->getSchema());
		$this->assertSame('occ', $events[0]->actorId);
		$this->assertSame('occ', $events[0]->actorName);
	}//end testRecordForcedWritesTheAuditLine()

	/**
	 * A schema, archival or not.
	 *
	 * @param bool $archival Whether it carries x-openregister-archival.
	 *
	 * @return Schema The schema.
	 */
	private function schema(bool $archival): Schema {
		$schema = new Schema();
		$schema->setId(42);
		$schema->setUuid('schema-uuid');
		$schema->setSlug('zaak');
		if ($archival === true) {
			$schema->setConfiguration(['x-openregister-archival' => ['retention' => 'P7Y']]);
		}

		return $schema;
	}//end schema()

	/**
	 * A query builder whose count query answers from $this->tables.
	 *
	 * @return IQueryBuilder The builder.
	 */
	private function countingBuilder(): IQueryBuilder {
		$table   = null;
		$builder = $this->createMock(IQueryBuilder::class);
		$func    = $this->createMock(IFunctionBuilder::class);
		$func->method('count')->willReturn($this->createMock(IQueryFunction::class));
		$builder->method('func')->willReturn($func);
		$builder->method('select')->willReturnSelf();
		$builder->method('from')->willReturnCallback(
			function (string $from) use (&$table, $builder): IQueryBuilder {
				$table = $from;
				return $builder;
			}
		);
		$builder->method('executeQuery')->willReturnCallback(
			function () use (&$table): IResult {
				$count = $this->tables[$table];
				if ($count instanceof RuntimeException) {
					throw $count;
				}

				$result = $this->createMock(IResult::class);
				$result->method('fetchOne')->willReturn((string) $count);
				$result->method('closeCursor')->willReturnCallback(
					function () use ($table): bool {
						$this->closed[] = $table;
						return true;
					}
				);
				return $result;
			}
		);

		return $builder;
	}//end countingBuilder()
}//end class
