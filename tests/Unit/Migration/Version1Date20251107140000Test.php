<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20251107140000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The views, agents, sources and applications columns on configurations.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20251107140000::class)]
class Version1Date20251107140000Test extends TestCase {
	use SchemaTableMockTrait;

	private const TABLE = 'openregister_configurations';

	public function testEveryMissingColumnIsAddedInOrder(): void {
		$calls = [];
		$this->runChange(table: $this->table(columns: [], indexes: [], calls: $calls));

		$options = ['notnull' => false, 'default' => null];
		$this->assertSame(
			[
				['views', Types::JSON, $options],
				['agents', Types::JSON, $options],
				['sources', Types::JSON, $options],
				['applications', Types::JSON, $options],
			],
			$calls
		);
	}

	public function testExistingColumnsAreLeftAlone(): void {
		$calls = [];
		$this->runChange(table: $this->table(columns: ['views', 'sources'], indexes: [], calls: $calls));

		$this->assertSame(['agents', 'applications'], array_column($calls, 0));
	}

	public function testAMissingTableIsLeftAloneSilently(): void {
		$this->assertSame([], $this->runChange(table: null));
	}

	/**
	 * A table double with these columns and indexes; what is added to it, it then has.
	 *
	 * @param list<string> $columns The columns it has.
	 * @param list<string> $indexes The indexes it has.
	 * @param list<array>  $calls   Receives one entry per addColumn or addIndex.
	 *
	 * @return mixed The double.
	 */
	private function table(array $columns, array $indexes, array &$calls): mixed {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static function (string $name) use (&$columns): bool {
			return in_array($name, $columns, true);
		});
		$table->method('hasIndex')->willReturnCallback(static fn (string $name): bool => in_array($name, $indexes, true));
		$table->method('addColumn')->willReturnCallback(function (string $name, string $type, array $options) use (&$calls, &$columns) {
			$calls[]   = [$name, $type, $options];
			$columns[] = $name;
			return $this->createColumnMock();
		});
		$table->method('addIndex')->willReturnCallback(static function (array $cols, string $name) use (&$calls, $table) {
			$calls[] = [$name, $cols];
			return $table;
		});
		return $table;
	}

	/**
	 * Run the schema change on a schema holding this table, or none.
	 *
	 * @param mixed $table The table double, or null.
	 *
	 * @return list<string> The info lines written.
	 */
	private function runChange(mixed $table): array {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(fn (string $name): bool => $name === self::TABLE && $table !== null);
		$schema->method('getTable')->willReturnCallback(static fn (): mixed => $table);

		$lines  = [];
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(static function (string $message) use (&$lines): void {
			$lines[] = $message;
		});

		$this->assertSame($schema, (new Version1Date20251107140000())->changeSchema($output, static fn () => $schema, []));
		return $lines;
	}
}
