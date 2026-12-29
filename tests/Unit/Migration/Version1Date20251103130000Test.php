<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20251103130000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The authorization column on organisations and applications.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20251103130000::class)]
class Version1Date20251103130000Test extends TestCase {
	use SchemaTableMockTrait;

	public function testBothTablesGetTheColumnAndAreReportedInOrder(): void {
		$calls = [];
		$lines = $this->runChange(tables: [
			'openregister_organisations' => $this->table(has: false, calls: $calls, label: 'organisations'),
			'openregister_applications'  => $this->table(has: false, calls: $calls, label: 'applications'),
		]);

		$this->assertSame(['organisations', 'applications'], $calls);
		$this->assertSame(
			[
				'Added authorization column to openregister_organisations',
				'Added authorization column to openregister_applications',
			],
			$lines
		);
	}

	public function testATableWithTheColumnOrWithoutTheTableIsLeftAlone(): void {
		$calls = [];
		$lines = $this->runChange(tables: [
			'openregister_organisations' => $this->table(has: true, calls: $calls, label: 'organisations'),
		]);

		$this->assertSame([], $calls);
		$this->assertSame([], $lines);
	}

	public function testOnlyTheMissingTableIsSkipped(): void {
		$calls = [];
		$lines = $this->runChange(tables: [
			'openregister_applications' => $this->table(has: false, calls: $calls, label: 'applications'),
		]);

		$this->assertSame(['applications'], $calls);
		$this->assertSame(['Added authorization column to openregister_applications'], $lines);
	}

	/**
	 * A table double that has the authorization column or not and records an added one.
	 *
	 * @param bool         $has   Whether it has the column.
	 * @param list<string> $calls Receives the label per added column.
	 * @param string       $label Which table.
	 *
	 * @return mixed The double.
	 */
	private function table(bool $has, array &$calls, string $label): mixed {
		$table = $this->createTableMock();
		$table->method('hasColumn')->with('authorization')->willReturn($has);
		$table->method('addColumn')->willReturnCallback(function (string $name, string $type, array $options) use (&$calls, $label) {
			$this->assertSame(['authorization', Types::TEXT, ['notnull' => false, 'default' => null]], [$name, $type, $options]);
			$calls[] = $label;
			return $this->createColumnMock();
		});
		return $table;
	}

	/**
	 * Run the schema change on a schema holding these tables.
	 *
	 * @param array<string, mixed> $tables The table doubles by name; any other table is absent.
	 *
	 * @return list<string> The info lines written.
	 */
	private function runChange(array $tables): array {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $name): bool => isset($tables[$name]));
		$schema->method('getTable')->willReturnCallback(static fn (string $name): mixed => $tables[$name]);

		$lines  = [];
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(static function (string $message) use (&$lines): void {
			$lines[] = $message;
		});

		$this->assertSame($schema, (new Version1Date20251103130000())->changeSchema($output, static fn () => $schema, []));
		return $lines;
	}
}
