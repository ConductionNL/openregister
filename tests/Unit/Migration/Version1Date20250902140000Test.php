<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20250902140000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The organisation, publication and owner indexes on objects.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20250902140000::class)]
class Version1Date20250902140000Test extends TestCase {
	use SchemaTableMockTrait;

	public function testEveryMissingIndexIsAddedAndReportedInOrder(): void {
		$calls = [];
		$lines = $this->runChange(table: $this->table(existing: [], calls: $calls));

		$this->assertSame(
			[
				'objects_organisation_idx on organisation',
				'objects_published_idx on published',
				'objects_depublished_idx on depublished',
				'objects_owner_idx on owner',
			],
			$calls
		);
		$this->assertSame(
			[
				'Skipping complex index creation to avoid MySQL key length issues',
				'Added index objects_organisation_idx for multi-tenancy performance',
				'Added index objects_published_idx for publication filtering',
				'Added index objects_depublished_idx for depublication filtering',
				'Added index objects_owner_idx for RBAC owner filtering',
				'Skipped objects_deleted_idx - JSON columns cannot have btree indexes in PostgreSQL',
				'Skipping super-performance index creation to avoid MySQL key length issues',
			],
			$lines
		);
	}

	public function testExistingIndexesAreLeftAloneAndNotReported(): void {
		$calls = [];
		$lines = $this->runChange(table: $this->table(existing: ['objects_organisation_idx', 'objects_depublished_idx'], calls: $calls));

		$this->assertSame(['objects_published_idx on published', 'objects_owner_idx on owner'], $calls);
		$this->assertSame(
			[
				'Skipping complex index creation to avoid MySQL key length issues',
				'Added index objects_published_idx for publication filtering',
				'Added index objects_owner_idx for RBAC owner filtering',
				'Skipped objects_deleted_idx - JSON columns cannot have btree indexes in PostgreSQL',
				'Skipping super-performance index creation to avoid MySQL key length issues',
			],
			$lines
		);
	}

	public function testAMissingTableIsLeftAloneSilently(): void {
		$this->assertSame([], $this->runChange(table: null));
	}

	/**
	 * A table double that has these indexes and records each added index.
	 *
	 * @param list<string> $existing The indexes it has.
	 * @param list<string> $calls    Receives one line per addIndex.
	 *
	 * @return mixed The double.
	 */
	private function table(array $existing, array &$calls): mixed {
		$table = $this->createTableMock();
		$table->method('hasIndex')->willReturnCallback(static fn (string $name): bool => in_array($name, $existing, true));
		$table->method('addIndex')->willReturnCallback(static function (array $cols, string $name) use (&$calls, $table) {
			$calls[] = $name . ' on ' . implode(',', $cols);
			return $table;
		});
		return $table;
	}

	/**
	 * Run the schema change on a schema holding this objects table, or none.
	 *
	 * @param mixed $table The objects table double, or null.
	 *
	 * @return list<string> The info lines written.
	 */
	private function runChange(mixed $table): array {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn($table !== null);
		$schema->method('getTable')->willReturnCallback(static fn (): mixed => $table);

		$lines  = [];
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(static function (string $message) use (&$lines): void {
			$lines[] = $message;
		});

		$this->assertSame($schema, (new Version1Date20250902140000())->changeSchema($output, static fn () => $schema, []));
		return $lines;
	}
}
