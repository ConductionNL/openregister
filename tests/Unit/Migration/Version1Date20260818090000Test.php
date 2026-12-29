<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260818090000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The application_slug column and its index on flows.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20260818090000::class)]
class Version1Date20260818090000Test extends TestCase {
	use SchemaTableMockTrait;

	private const TABLE = 'openregister_flows';

	public function testTheColumnAndItsIndexAreAdded(): void {
		$calls = [];
		$lines = $this->runChange(table: $this->table(columns: [], indexes: [], calls: $calls));

		$this->assertSame(
			[
				['application_slug', Types::STRING, ['notnull' => false, 'length' => 255, 'default' => null]],
				['or_flow_app_slug_idx', ['application_slug', 'id']],
			],
			$calls
		);
		$this->assertSame([], $lines);
	}

	public function testOnlyTheMissingIndexIsAdded(): void {
		$calls = [];
		$this->runChange(table: $this->table(columns: ['application_slug'], indexes: [], calls: $calls));

		$this->assertSame([['or_flow_app_slug_idx', ['application_slug', 'id']]], $calls);
	}

	public function testNothingMissingAddsNothing(): void {
		$calls = [];
		$this->runChange(table: $this->table(columns: ['application_slug'], indexes: ['or_flow_app_slug_idx'], calls: $calls));

		$this->assertSame([], $calls);
	}

	public function testAMissingTableIsLeftAlone(): void {
		$this->assertSame([], $this->runChange(table: null));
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
		return $table;
	}

	/**
	 * Run the change on a schema holding this table, or none, and collect the info lines.
	 *
	 * @param mixed $table The table double, or null.
	 *
	 * @return list<string> The info lines written.
	 */
	private function runChange(mixed $table): array {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $tableName): bool => $tableName === self::TABLE && $table !== null);
		$schema->method('getTable')->willReturnCallback(static fn (): mixed => $table);

		$lines  = [];
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(static function (string $message) use (&$lines): void {
			$lines[] = $message;
		});

		$this->assertSame($schema, (new Version1Date20260818090000())->changeSchema($output, static fn () => $schema, []));
		return $lines;
	}
}
