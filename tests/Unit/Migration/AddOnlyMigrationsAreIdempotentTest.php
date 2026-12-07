<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every migration step that only adds columns or indexes adds nothing to a schema that has them.
 *
 * The steps are found by reading lib/Migration: a step whose source reads a table and adds a
 * column or index, and does not create, drop or change anything, touch rows or take constructor
 * services, is in scope (so a new one is covered without editing this test). Run against tables
 * that already hold every column and index, each must add nothing and hand the schema back: a
 * step without its `hasColumn`/`hasIndex` guard fails an upgrade that meets the column already.
 *
 * @coversNothing Contract over many migration classes; the per-class tests name their own.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
class AddOnlyMigrationsAreIdempotentTest extends TestCase {
	use SchemaTableMockTrait;

	private const ADDS = '/->add(Column|Index|UniqueIndex)\(/';

	private const OUT_OF_SCOPE = '/createTable|__construct|dropTable|dropColumn|dropIndex|changeColumn|modifyColumn|executeStatement|'
		. 'executeQuery|executeUpdate|getQueryBuilder|Server::get|\\\\OC::|getColumn\(/';

	/**
	 * The add-only steps, by class.
	 *
	 * @return array<string, array{0: class-string}>
	 */
	public static function addOnlyProvider(): array {
		$steps = [];
		foreach (glob(__DIR__ . '/../../../lib/Migration/Version*.php') as $file) {
			$source = (string) file_get_contents($file);
			if (str_contains($source, 'getTable(') === false || preg_match(self::ADDS, $source) !== 1) {
				continue;
			}

			if (preg_match(self::OUT_OF_SCOPE, $source) === 1) {
				continue;
			}

			$steps[basename($file, '.php')] = ['OCA\\OpenRegister\\Migration\\' . basename($file, '.php')];
		}

		return $steps;
	}

	public function testTheDiscoveryFindsSteps(): void {
		$this->assertGreaterThan(100, count(self::addOnlyProvider()));
	}

	/**
	 * A fully migrated schema gets nothing added.
	 *
	 * @param class-string $class The migration step.
	 *
	 * @return void
	 */
	#[DataProvider('addOnlyProvider')]
	public function testAFullyMigratedSchemaGetsNothingAdded(string $class): void {
		$added = [];
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturn(true);
		$table->method('hasIndex')->willReturn(true);
		$table->method('addColumn')->willReturnCallback(function (string $name) use (&$added) {
			$added[] = 'column ' . $name;
			return $this->createColumnMock();
		});
		foreach (['addIndex', 'addUniqueIndex'] as $method) {
			$table->method($method)->willReturnCallback(static function (array $columns, ?string $name = null) use (&$added, $table) {
				$added[] = 'index ' . ($name ?? implode(',', $columns));
				return $table;
			});
		}

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(true);
		$schema->method('getTable')->willReturn($table);

		$handedBack = (new $class())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []);

		$this->assertSame([], $added, $class . ' added to a table that already has it');
		$this->assertSame($schema, $handedBack);
	}
}
