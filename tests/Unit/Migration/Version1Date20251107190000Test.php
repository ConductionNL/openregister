<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20251107190000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The removal of the `is_default` column from organisations.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20251107190000::class)]
class Version1Date20251107190000Test extends TestCase {
	use SchemaTableMockTrait;

	public function testTheColumnIsDropped(): void {
		$table = $this->createTableMock();
		$table->method('hasColumn')->with('is_default')->willReturn(true);
		$table->expects($this->once())->method('dropColumn')->with('is_default');
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with('✅ Removed is_default column from organisations table');
		$output->expects($this->never())->method('warning');

		$schema = $this->schemaWith($table);
		$this->assertSame($schema, (new Version1Date20251107190000())->changeSchema($output, static fn () => $schema, []));
	}

	public function testAMissingColumnIsReported(): void {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturn(false);
		$table->expects($this->never())->method('dropColumn');
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with('ℹ️  is_default column does not exist in organisations table');
		$output->expects($this->never())->method('warning');

		$schema = $this->schemaWith($table);
		$this->assertSame($schema, (new Version1Date20251107190000())->changeSchema($output, static fn () => $schema, []));
	}

	public function testAMissingTableIsWarnedAbout(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(false);
		$schema->expects($this->never())->method('getTable');
		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('info');
		$output->expects($this->once())->method('warning')->with('⚠️  openregister_organisations table does not exist');

		$this->assertSame($schema, (new Version1Date20251107190000())->changeSchema($output, static fn () => $schema, []));
	}

	public function testPostSchemaChangeReportsTheOutcome(): void {
		$messages = [];
		$output   = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(static function (string $message) use (&$messages): void {
			$messages[] = $message;
		});

		(new Version1Date20251107190000())->postSchemaChange($output, static fn () => null, []);

		$this->assertSame(
			[
				'✅ Migration complete - is_default column removed from organisations table',
				'   Default organisation is now managed via configuration',
			],
			$messages
		);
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
}
