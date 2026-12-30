<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260916223000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use OCP\DB\Types;
use ReflectionMethod;

/**
 * The processing purposes table and the purpose column on audit trails.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20260916223000::class)]
class Version1Date20260916223000Test extends TestCase {
	use SchemaTableMockTrait;

	public function testAnAbsentPurposeTableIsCreatedWithItsShape(): void {
		$calls   = [];
		$created = $this->table(columns: [], indexes: [], calls: $calls);
		$created->expects($this->once())->method('setPrimaryKey')->with(['id']);
		$schema  = $this->schema(tables: []);
		$schema->expects($this->once())->method('createTable')->with('openregister_processing_purposes')->willReturn($created);

		$this->runChange(schema: $schema);

		$this->assertSame(
			['id', 'uuid', 'code', 'name', 'description', 'activity', 'activity_uuid', 'organisation_id', 'status', 'created', 'updated',
				'unique or_purpose_code_uniq', 'or_purpose_uuid_idx', 'or_purpose_activity_idx', 'or_purpose_status_idx'],
			array_column($calls, 0)
		);
		$this->assertSame(['notnull' => true, 'length' => 16, 'default' => 'active'], $calls[8][2]);
		$this->assertSame(
			[
				['id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]],
				['uuid', Types::STRING, ['notnull' => false, 'length' => 36]],
				['code', Types::STRING, ['notnull' => true, 'length' => 128]],
				['name', Types::STRING, ['notnull' => false, 'length' => 255]],
				['description', Types::TEXT, ['notnull' => false]],
				['activity', Types::STRING, ['notnull' => false, 'length' => 128]],
				['activity_uuid', Types::STRING, ['notnull' => false, 'length' => 36]],
				['organisation_id', Types::STRING, ['notnull' => false, 'length' => 64]],
				['status', Types::STRING, ['notnull' => true, 'length' => 16, 'default' => 'active']],
				['created', Types::DATETIME, ['notnull' => false]],
				['updated', Types::DATETIME, ['notnull' => false]],
			],
			array_slice($calls, 0, 11)
		);
	}

	public function testTheAuditTrailsGetThePurposeColumnAndIndex(): void {
		$calls  = [];
		$schema = $this->schema(tables: [
			'openregister_processing_purposes' => $this->createTableMock(),
			'openregister_audit_trails'        => $this->table(columns: [], indexes: [], calls: $calls),
		]);
		$schema->expects($this->never())->method('createTable');

		$this->runChange(schema: $schema);

		$this->assertSame(
			[
				['purpose', Types::STRING, ['notnull' => false, 'length' => 128]],
				['or_audit_purpose_idx', ['purpose']],
			],
			$calls
		);
	}

	public function testExistingAuditColumnAndIndexAreLeftAlone(): void {
		$calls  = [];
		$schema = $this->schema(tables: [
			'openregister_processing_purposes' => $this->createTableMock(),
			'openregister_audit_trails'        => $this->table(columns: ['purpose'], indexes: ['or_audit_purpose_idx'], calls: $calls),
		]);

		$this->runChange(schema: $schema);

		$this->assertSame([], $calls);
	}

	/**
	 * Run the protected targeted change.
	 *
	 * @param ISchemaWrapper $schema The schema double.
	 *
	 * @return void
	 */
	private function runChange(ISchemaWrapper $schema): void {
		$method = new ReflectionMethod(Version1Date20260916223000::class, 'changeTargetedSchema');
		$this->assertSame($schema, $method->invoke(new Version1Date20260916223000(), $this->createMock(IOutput::class), static fn () => $schema, []));
	}

	/**
	 * A table double with these columns and indexes that records what is added to it.
	 *
	 * @param list<string> $columns The columns it has.
	 * @param list<string> $indexes The indexes it has.
	 * @param list<array>  $calls   Receives one entry per addition.
	 *
	 * @return mixed The double.
	 */
	private function table(array $columns, array $indexes, array &$calls): mixed {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static fn (string $name): bool => in_array($name, $columns, true));
		$table->method('hasIndex')->willReturnCallback(static fn (string $name): bool => in_array($name, $indexes, true));
		$table->method('addColumn')->willReturnCallback(function (string $name, string $typeName, array $options = []) use (&$calls) {
			$calls[] = [$name, $typeName, $options];
			return $this->createColumnMock();
		});
		$table->method('addIndex')->willReturnCallback(static function (array $columns, string $indexName) use (&$calls, $table) {
			$calls[] = [$indexName, $columns];
			return $table;
		});
		$table->method('addUniqueIndex')->willReturnCallback(static function (array $columns, string $indexName) use (&$calls, $table) {
			$calls[] = ['unique ' . $indexName, $columns];
			return $table;
		});
		return $table;
	}

	/**
	 * A schema double holding these tables; any other is absent.
	 *
	 * @param array<string, mixed> $tables The table doubles by name.
	 *
	 * @return ISchemaWrapper The double.
	 */
	private function schema(array $tables): ISchemaWrapper {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $tableName): bool => isset($tables[$tableName]));
		$schema->method('getTable')->willReturnCallback(static fn (string $tableName): mixed => $tables[$tableName]);
		return $schema;
	}

}
