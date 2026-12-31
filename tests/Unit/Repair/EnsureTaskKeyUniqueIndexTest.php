<?php

/**
 * The task-key unique index the migration had to leave out is added by a
 * later repair run once no two tasks share a key.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/flow-tasks/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair;

use Doctrine\DBAL\Schema\Schema;
use OCA\OpenRegister\Repair\EnsureTaskKeyUniqueIndex;
use OCA\OpenRegister\Repair\Support\RepairStore;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\ITable;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\OpenRegister\Repair\EnsureTaskKeyUniqueIndex::class)]
#[UsesClass(\OCA\OpenRegister\Repair\Support\RepairStore::class)]
class EnsureTaskKeyUniqueIndexTest extends TestCase {

	private IDBConnection&MockObject $db;

	private IAppConfig&MockObject $appConfig;

	private Schema $schema;

	/**
	 * What the step did with the schema: how often it read it and applied it.
	 *
	 * @var array{read: int, applied: int}
	 */
	private array $calls = ['read' => 0, 'applied' => 0];

	protected function setUp(): void {
		parent::setUp();
		$this->schema = new Schema();
		$table        = $this->schema->createTable('openregister_tasks');
		$table->addColumn('id', 'bigint');
		$table->addColumn('task_key', 'string', ['notnull' => false, 'length' => 255]);

		$this->db = $this->createMock(IDBConnection::class);
		$this->db->method('tableExists')->willReturn(true);
		$this->db->expects($this->never())->method('createSchema');
		$this->db->expects($this->never())->method('migrateToSchema');
		$this->appConfig = $this->createMock(IAppConfig::class);
	}//end setUp()

	private function step(int $shared): EnsureTaskKeyUniqueIndex {
		// The tasks table as the targeted schema hands it out, backed by a Doctrine table.
		$doctrine = $this->schema->getTable('openregister_tasks');
		$table    = $this->createStub(ITable::class);
		$table->method('hasColumn')->willReturnCallback(static fn (string $name): bool => $doctrine->hasColumn($name));
		$table->method('hasIndex')->willReturnCallback(static fn (string $name): bool => $doctrine->hasIndex($name));
		$table->method('addUniqueIndex')->willReturnCallback(
			static function (array $columns, ?string $name = null) use ($doctrine, &$table): ITable {
				$doctrine->addUniqueIndex($columns, $name);
				return $table;
			}
		);
		$wrapper = $this->createStub(ISchemaWrapper::class);
		$wrapper->method('getTable')->willReturnCallback(
			static fn (string $name): ITable => ($name === 'openregister_tasks') ? $table : throw new \RuntimeException('no table ' . $name)
		);
		$calls = &$this->calls;

		return new class($this->db, $this->appConfig, $shared, $wrapper, $calls) extends EnsureTaskKeyUniqueIndex {
			private array $seen;

			public function __construct(IDBConnection $db, IAppConfig $appConfig, private readonly int $shared, private readonly ISchemaWrapper $wrapper, array &$calls) {
				parent::__construct(store: new RepairStore(db: $db, config: $appConfig), logger: new NullLogger());
				$this->seen = &$calls;
			}

			protected function sharedKeys(): int {
				return $this->shared;
			}

			protected function schema(): ISchemaWrapper {
				$this->seen['read']++;
				return $this->wrapper;
			}

			protected function apply(): void {
				$this->seen['applied']++;
			}
		};
	}//end step()

	/**
	 * Keys made distinct after an upgrade that left the index out: the next
	 * run adds the unique index and records that it is done.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#scenario-the-keys-are-made-distinct-after-the-upgrade
	 */
	public function testTheIndexIsAddedOnceTheKeysAreDistinct(): void {
		$this->appConfig->method('getValueBool')->willReturn(false);
		$this->appConfig->expects($this->once())->method('setValueBool')->with('openregister', EnsureTaskKeyUniqueIndex::DONE_KEY, true);
		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('warning');

		$this->step(shared: 0)->run($output);

		$table = $this->schema->getTable('openregister_tasks');
		$this->assertTrue($table->hasIndex('or_tasks_key_uniq'));
		$this->assertTrue($table->getIndex('or_tasks_key_uniq')->isUnique());
		$this->assertSame(['read' => 1, 'applied' => 1], $this->calls);
	}//end testTheIndexIsAddedOnceTheKeysAreDistinct()

	public function testSharedKeysWarnNameTheCommandAndChangeNothing(): void {
		$this->appConfig->method('getValueBool')->willReturn(false);
		$this->appConfig->expects($this->never())->method('setValueBool');
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')->with($this->stringContains('occ maintenance:repair'));

		$this->step(shared: 2)->run($output);

		$this->assertSame(['read' => 0, 'applied' => 0], $this->calls);
	}//end testSharedKeysWarnNameTheCommandAndChangeNothing()

	public function testAnExistingIndexIsOnlyRecorded(): void {
		$this->schema->getTable('openregister_tasks')->addUniqueIndex(['task_key'], 'or_tasks_key_uniq');
		$this->appConfig->method('getValueBool')->willReturn(false);
		$this->appConfig->expects($this->once())->method('setValueBool');

		$this->step(shared: 0)->run($this->createMock(IOutput::class));

		$this->assertSame(0, $this->calls['applied']);
	}//end testAnExistingIndexIsOnlyRecorded()

	/**
	 * Once recorded as done, later runs do not inspect the table again.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#scenario-the-keys-are-made-distinct-after-the-upgrade
	 */
	public function testADoneInstanceIsNotIntrospected(): void {
		$this->appConfig->method('getValueBool')->willReturn(true);
		$this->appConfig->expects($this->never())->method('setValueBool');

		$this->step(shared: 0)->run($this->createMock(IOutput::class));

		$this->assertSame(['read' => 0, 'applied' => 0], $this->calls);
	}//end testADoneInstanceIsNotIntrospected()
}//end class
