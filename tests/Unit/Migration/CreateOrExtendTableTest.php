<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\CreateOrExtendTable;
use OCA\OpenRegister\Tests\Support\RecordsSchemaCalls;
use OCP\DB\ISchemaWrapper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A missing table is created from its definition; an older one gets only the columns it lacks.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\CreateOrExtendTable::class)]
class CreateOrExtendTableTest extends TestCase {
	use RecordsSchemaCalls;

	private const DEFINITION = [
		'table' => 'demo_links',
		'columns' => [
			'id' => ['bigint', ['autoincrement' => true]],
			'name' => ['string', ['length' => 64]],
		],
		'indexes' => ['demo_name_uniq' => [['name'], true]],
		'added' => [
			'schema_id' => ['bigint', ['notnull' => false], 'demo_schema_idx'],
			'url' => ['string', ['length' => 512], null],
		],
	];

	public function testAMissingTableIsCreatedWithItsColumnsKeyAndIndexes(): void {
		(new CreateOrExtendTable(definition: self::DEFINITION))->apply($this->recordingSchema(existing: []), $this->recordingOutput());

		$this->assertSame(
			[
				['demo_links', 'createTable'],
				['demo_links', 'addColumn', 'id', 'bigint', ['autoincrement' => true]],
				['demo_links', 'addColumn', 'name', 'string', ['length' => 64]],
				['demo_links', 'setPrimaryKey', ['id']],
				['demo_links', 'addUniqueIndex', ['name'], 'demo_name_uniq'],
				['output', 'info', 'Created demo_links table (Tier-2 schema)'],
			],
			$this->calls
		);
	}

	public function testAnOlderTableGetsEachAddedColumnAndOnlyTheIndexItNames(): void {
		(new CreateOrExtendTable(definition: self::DEFINITION))->apply($this->recordingSchema(existing: ['demo_links']), $this->recordingOutput());

		$this->assertSame(
			[
				['demo_links', 'addColumn', 'schema_id', 'bigint', ['notnull' => false]],
				['demo_links', 'addIndex', ['schema_id'], 'demo_schema_idx'],
				['output', 'info', 'Added schema_id column to demo_links'],
				['demo_links', 'addColumn', 'url', 'string', ['length' => 512]],
				['output', 'info', 'Added url column to demo_links'],
			],
			$this->calls
		);
	}

	public function testAColumnTheTableAlreadyHasIsLeftAlone(): void {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static fn (string $column): bool => $column === 'schema_id');
		$table->expects($this->once())->method('addColumn')->with('url', 'string', ['length' => 512]);
		$table->expects($this->never())->method('addIndex');

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(true);
		$schema->expects($this->never())->method('createTable');
		$schema->method('getTable')->willReturn($table);

		(new CreateOrExtendTable(definition: self::DEFINITION))->apply($schema, $this->recordingOutput());

		$this->assertSame([['output', 'info', 'Added url column to demo_links']], $this->calls);
	}
}//end class
