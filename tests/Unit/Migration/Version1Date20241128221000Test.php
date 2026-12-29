<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20241128221000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The uri, files and relations columns on the objects table.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20241128221000::class)]
class Version1Date20241128221000Test extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Changes made, in order.
	 *
	 * @var array<int, string>
	 */
	private array $changes = [];

	public function testEveryMissingColumnIsAddedWithItsTypeOptionsAndDefault(): void {
		$this->change(existing: []);

		$this->assertSame(
			[
				'add uri string {"notnull":true,"length":255}',
				"default ''",
				'add files json {"notnull":false}',
				'add relations json {"notnull":false}',
			],
			$this->changes
		);
	}

	public function testExistingColumnsAreLeftAlone(): void {
		$this->change(existing: ['uri', 'relations']);

		$this->assertSame(['add files json {"notnull":false}'], $this->changes);
	}

	/**
	 * Run the change on an objects table holding these columns.
	 *
	 * @param array<int, string> $existing The columns the objects table has.
	 *
	 * @return void
	 */
	private function change(array $existing): void {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static fn (string $column): bool => in_array($column, $existing, true));
		$table->method('addColumn')->willReturnCallback(function (string $column, string $type, array $options) {
			$this->changes[] = 'add ' . $column . ' ' . $type . ' ' . json_encode($options);
			$added           = $this->createColumnMock();
			$added->method('setDefault')->willReturnCallback(function ($value) use ($added) {
				$this->changes[] = 'default ' . var_export($value, true);
				return $added;
			});
			return $added;
		});

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('getTable')->with('openregister_objects')->willReturn($table);

		$this->assertSame($schema, (new Version1Date20241128221000())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));
	}
}
