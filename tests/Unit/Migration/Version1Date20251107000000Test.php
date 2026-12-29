<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20251107000000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The removal of the deprecated `roles` column from organisations.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20251107000000::class)]
class Version1Date20251107000000Test extends TestCase {
	use SchemaTableMockTrait;

	public function testTheRolesColumnIsDropped(): void {
		$table = $this->createTableMock();
		$table->method('hasColumn')->with('roles')->willReturn(true);
		$table->expects($this->once())->method('dropColumn')->with('roles');

		$messages = [];
		$schema   = $this->schemaWith($table);
		$this->assertSame($schema, $this->runStep($schema, $messages));
		$this->assertSame(
			[
				'🗑️  Removing deprecated roles column from organisations table...',
				'   ✓ Dropped roles column',
				'✅ Cleanup completed - organisations table now only uses groups column',
			],
			$messages
		);
	}

	public function testAnAlreadyRemovedColumnIsReported(): void {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturn(false);
		$table->expects($this->never())->method('dropColumn');

		$messages = [];
		$this->runStep($this->schemaWith($table), $messages);
		$this->assertSame(['   ℹ️  Roles column already removed'], $messages);
	}

	public function testAMissingTableIsLeftQuietly(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(false);
		$schema->expects($this->never())->method('getTable');

		$messages = [];
		$this->assertSame($schema, $this->runStep($schema, $messages));
		$this->assertSame([], $messages);
	}

	/**
	 * A schema holding the organisations table.
	 *
	 * @param object $table The table double.
	 *
	 * @return ISchemaWrapper The schema double.
	 */
	private function schemaWith(object $table): ISchemaWrapper {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_organisations')->willReturn(true);
		$schema->method('getTable')->with('openregister_organisations')->willReturn($table);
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

		return (new Version1Date20251107000000())->changeSchema($output, static fn () => $schema, []);
	}
}
