<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20250828120000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The object-table performance indexes: six single-column and seven composite ones.
 *
 * An index is added only when it is missing and every column it covers exists.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20250828120000::class)]
class Version1Date20250828120000Test extends TestCase {
	use SchemaTableMockTrait;

	private const ALL_COLUMNS = ['published', 'depublished', 'created', 'updated', 'owner', 'organisation', 'register', 'schema'];

	private const ALL_INDEXES = [
		'objects_published_idx'                 => ['published'],
		'objects_depublished_idx'               => ['depublished'],
		'objects_created_idx'                   => ['created'],
		'objects_updated_idx'                   => ['updated'],
		'objects_owner_idx'                     => ['owner'],
		'objects_organisation_idx'              => ['organisation'],
		'objects_published_depublished_idx'     => ['published', 'depublished'],
		'objects_register_schema_published_idx' => ['register', 'schema', 'published'],
		'objects_register_published_idx'        => ['register', 'published'],
		'objects_schema_published_idx'          => ['schema', 'published'],
		'objects_org_published_idx'             => ['organisation', 'published'],
		'objects_created_published_idx'         => ['created', 'published'],
		'objects_updated_published_idx'         => ['updated', 'published'],
	];

	public function testABareTableGetsEveryIndex(): void {
		$added    = [];
		$messages = [];
		$schema   = $this->schemaWith(self::ALL_COLUMNS, [], $added);

		$this->assertSame($schema, $this->runStep($schema, $messages));
		$this->assertSame(self::ALL_INDEXES, $added);
		$this->assertSame('Added index objects_published_idx on column published', $messages[0]);
		$this->assertSame(
			'Added composite index objects_register_schema_published_idx on columns: register, schema, published',
			$messages[7]
		);
		$this->assertCount(13, $messages);
	}

	public function testExistingIndexesAreLeft(): void {
		$added    = [];
		$messages = [];
		$schema   = $this->schemaWith(self::ALL_COLUMNS, array_keys(self::ALL_INDEXES), $added);

		$this->runStep($schema, $messages);
		$this->assertSame([], $added);
		$this->assertSame([], $messages);
	}

	public function testAMissingColumnSkipsEveryIndexOverIt(): void {
		$added    = [];
		$messages = [];
		$columns  = array_values(array_diff(self::ALL_COLUMNS, ['published']));
		$schema   = $this->schemaWith($columns, [], $added);

		$this->runStep($schema, $messages);
		$this->assertSame(
			[
				'objects_depublished_idx'  => ['depublished'],
				'objects_created_idx'      => ['created'],
				'objects_updated_idx'      => ['updated'],
				'objects_owner_idx'        => ['owner'],
				'objects_organisation_idx' => ['organisation'],
			],
			$added
		);
	}

	public function testACompositeIndexNeedsItsLastColumnToo(): void {
		$added    = [];
		$messages = [];
		$columns  = array_values(array_diff(self::ALL_COLUMNS, ['schema']));
		$schema   = $this->schemaWith($columns, [], $added);

		$this->runStep($schema, $messages);
		$this->assertArrayNotHasKey('objects_register_schema_published_idx', $added);
		$this->assertArrayNotHasKey('objects_schema_published_idx', $added);
		$this->assertArrayHasKey('objects_register_published_idx', $added);
		$this->assertCount(11, $added);
	}

	public function testAMissingTableIsLeft(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(false);
		$schema->expects($this->never())->method('getTable');

		$messages = [];
		$this->assertSame($schema, $this->runStep($schema, $messages));
	}

	/**
	 * A schema whose objects table holds the given columns and indexes, recording added indexes.
	 *
	 * @param array<int, string>                $columns The columns present.
	 * @param array<int, string>                $indexes The indexes present.
	 * @param array<string, array<int, string>> $added   Added indexes, collected.
	 *
	 * @return ISchemaWrapper The schema double.
	 */
	private function schemaWith(array $columns, array $indexes, array &$added): ISchemaWrapper {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static fn (string $name): bool => in_array($name, $columns, true));
		$table->method('hasIndex')->willReturnCallback(static fn (string $name): bool => in_array($name, $indexes, true));
		$table->method('addIndex')->willReturnCallback(static function (array $cols, string $name) use (&$added, $table) {
			$added[$name] = $cols;
			return $table;
		});
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_objects')->willReturn(true);
		$schema->method('getTable')->with('openregister_objects')->willReturn($table);
		return $schema;
	}

	/**
	 * Run changeSchema, collecting info messages.
	 *
	 * @param ISchemaWrapper     $schema   The schema double.
	 * @param array<int, string> $messages Collected messages.
	 *
	 * @return ISchemaWrapper|null The schema handed back.
	 */
	private function runStep(ISchemaWrapper $schema, array &$messages): ?ISchemaWrapper {
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(static function (string $message) use (&$messages): void {
			$messages[] = $message;
		});

		return (new Version1Date20250828120000())->changeSchema($output, static fn () => $schema, []);
	}
}
