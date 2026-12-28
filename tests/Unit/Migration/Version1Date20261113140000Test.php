<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20261113140000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\IColumn;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * Version1Date20261113140000: the steps column on the anonymisation log. The text disclosures table it
 * creates is pinned by TableMigrationGoldenTest.
 *
 * @covers \OCA\OpenRegister\Migration\Version1Date20261113140000
 */
class Version1Date20261113140000Test extends TestCase {
	use SchemaTableMockTrait;

	public function testTheStepsColumnIsAddedNullableWhenAbsent(): void {
		$log = $this->createTableMock();
		$log->method('hasColumn')->with('steps')->willReturn(false);
		$log->expects($this->once())->method('addColumn')
			->with('steps', Types::TEXT, ['notnull' => false])
			->willReturn($this->createMock(IColumn::class));
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with('Added steps to openregister_anonymisation_log');

		$this->change(schema: $this->schema(hasLog: true, log: $log), output: $output);
	}

	public function testAnExistingStepsColumnIsLeftAlone(): void {
		$log = $this->createTableMock();
		$log->method('hasColumn')->with('steps')->willReturn(true);
		$log->expects($this->never())->method('addColumn');

		$this->change(schema: $this->schema(hasLog: true, log: $log), output: $this->createMock(IOutput::class));
	}

	public function testAnInstallWithoutTheLogIsLeftAlone(): void {
		$log = $this->createTableMock();
		$log->expects($this->never())->method('addColumn');
		$schema = $this->schema(hasLog: false, log: $log);

		$this->assertSame($schema, $this->change(schema: $schema, output: $this->createMock(IOutput::class)));
	}

	private function change(ISchemaWrapper $schema, IOutput $output): ?ISchemaWrapper {
		return (new Version1Date20261113140000())->changeSchema($output, static fn () => $schema, []);
	}

	// A schema that already holds the text disclosures table, with or without the anonymisation log.
	private function schema(bool $hasLog, object $log): ISchemaWrapper {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnMap([
			['openregister_text_disclosures', true],
			['openregister_anonymisation_log', $hasLog],
		]);
		$schema->expects($this->never())->method('createTable');
		$getTable = $this->never();
		if ($hasLog === true) {
			$getTable = $this->once();
		}

		$schema->expects($getTable)->method('getTable')->with('openregister_anonymisation_log')->willReturn($log);
		return $schema;
	}
}
