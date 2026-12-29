<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20250626031231;
use OCA\OpenRegister\Migration\Version1Date20251102150000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The views table moved from a configuration blob to query + favourites, and the register/schema
 * `source` columns made nullable with an `internal` default.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20251102150000::class)]
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20250626031231::class)]
class Version1Date20251102150000Test extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Changes made, in order.
	 *
	 * @var array<int, string>
	 */
	private array $changes = [];

	public function testAnOldViewsTableLosesConfigurationAndGainsQueryAndFavourites(): void {
		$options = [];
		$table = $this->table(['configuration'], $options);
		$schema = $this->schema(['openregister_views' => $table]);

		$this->assertSame($schema, (new Version1Date20251102150000())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));

		$this->assertSame(['drop configuration', 'add query', 'add favored_by'], $this->changes);
		$this->assertSame(Types::JSON, $options['query'][0]);
		// Recorded: query is NOT NULL without a default, added to a table that may hold rows.
		$this->assertTrue($options['query'][1]['notnull']);
		$this->assertArrayNotHasKey('default', $options['query'][1]);
		$this->assertFalse($options['favored_by'][1]['notnull']);
	}

	public function testAReshapeReportsEachChangeThenTheSummary(): void {
		$options = [];
		$schema  = $this->schema(['openregister_views' => $this->table(['configuration', 'query'], $options)]);

		$lines  = [];
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(static function (string $message) use (&$lines): void {
			$lines[] = $message;
		});
		(new Version1Date20251102150000())->changeSchema($output, static fn () => $schema, []);

		$this->assertSame(
			[
				'🔧 Updating views table structure...',
				'   ✓ Dropped old configuration column',
				'   ✓ Added favored_by column',
				'✅ Views table updated successfully',
				'🎯 Views now focus on:',
				'   • Query parameters (not full UI state)',
				'   • Reusable filters for API endpoints',
				'   • Favorite functionality',
			],
			$lines
		);
	}

	public function testANewViewsTableIsLeft(): void {
		$options = [];
		$schema = $this->schema(['openregister_views' => $this->table(['query', 'favored_by'], $options)]);

		(new Version1Date20251102150000())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []);

		$this->assertSame([], $this->changes);
	}

	public function testAMissingViewsTableIsReported(): void {
		$lines = [];
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(static function (string $message) use (&$lines): void {
			$lines[] = $message;
		});
		$schema = $this->schema([]);

		(new Version1Date20251102150000())->changeSchema($output, static fn () => $schema, []);

		$this->assertSame(['🔧 Updating views table structure...', '⚠️  Views table not found!'], $lines);
	}

	public function testTheSourceColumnsBecomeNullableWithAnInternalDefault(): void {
		$options = [];
		$registers = $this->table(['source'], $options, 'registers');
		$schemas = $this->table(['source'], $options, 'schemas');
		$schema = $this->schema(['openregister_registers' => $registers, 'openregister_schemas' => $schemas]);

		$this->assertSame($schema, (new Version1Date20250626031231())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));

		$this->assertSame(
			['registers.source notnull false', 'registers.source default internal', 'schemas.source notnull false', 'schemas.source default internal'],
			$this->changes
		);
	}

	public function testATableWithoutSourceIsLeft(): void {
		$options = [];
		$schema = $this->schema(['openregister_registers' => $this->table([], $options, 'registers')]);

		(new Version1Date20250626031231())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []);

		$this->assertSame([], $this->changes);
	}

	/**
	 * A schema holding the given tables.
	 *
	 * @param array<string, mixed> $tables Table doubles by name.
	 *
	 * @return ISchemaWrapper The double.
	 */
	private function schema(array $tables): ISchemaWrapper {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $name): bool => isset($tables[$name]));
		$schema->method('getTable')->willReturnCallback(static fn (string $name) => $tables[$name]);
		return $schema;
	}

	/**
	 * A table double holding the given columns and recording changes.
	 *
	 * @param array<int, string>   $columns Columns present.
	 * @param array<string, array> $options Receives the options of each added column.
	 * @param string               $label   Prefix for column-level changes.
	 *
	 * @return mixed The double.
	 */
	private function table(array $columns, array &$options, string $label = ''): mixed {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static fn (string $column): bool => in_array($column, $columns, true));
		$table->method('dropColumn')->willReturnCallback(function (string $column) use ($table) {
			$this->changes[] = 'drop ' . $column;
			return $table;
		});
		$table->method('addColumn')->willReturnCallback(function (string $column, string $type, array $spec) use (&$options) {
			$this->changes[] = 'add ' . $column;
			$options[$column] = [$type, $spec];
			return $this->createColumnMock();
		});
		$table->method('getColumn')->willReturnCallback(function (string $column) use ($label) {
			$double = $this->createColumnMock();
			$double->method('setNotnull')->willReturnCallback(function (bool $value) use ($label, $column, $double) {
				$this->changes[] = $label . '.' . $column . ' notnull ' . var_export($value, true);
				return $double;
			});
			$double->method('setDefault')->willReturnCallback(function ($value) use ($label, $column, $double) {
				$this->changes[] = $label . '.' . $column . ' default ' . $value;
				return $double;
			});
			return $double;
		});
		return $table;
	}
}
