<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20261226040000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Adding the `fields` column to the federated shares table.
 *
 *
 * @spec openspec/changes/federated-share-field-projection/specs/federation-scope-enforcement/spec.md#requirement-a-share-may-name-the-fields-it-serves-req-fse-006
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20261226040000::class)]
#[UsesClass(\OCA\OpenRegister\Migration\TargetedMigrationStep::class)]
class Version1Date20261226040000Test extends TestCase {
	use SchemaTableMockTrait;

	public function testTheColumnIsAddedWhenItIsMissing(): void {
		$table = $this->createTableMock();
		$table->method('hasColumn')->with('fields')->willReturn(false);
		$table->expects($this->once())->method('addColumn')->with('fields', Types::TEXT, ['notnull' => false, 'default' => null]);
		$schema = $this->schema(hasTable: true, table: $table);

		$this->assertSame($schema, $this->change(schema: $schema));
	}

	public function testAnExistingColumnIsLeftAlone(): void {
		$table = $this->createTableMock();
		$table->method('hasColumn')->with('fields')->willReturn(true);
		$table->expects($this->never())->method('addColumn');
		$schema = $this->schema(hasTable: true, table: $table);

		$this->assertSame($schema, $this->change(schema: $schema));
	}

	public function testAnInstallWithoutTheTableIsLeftAlone(): void {
		$table = $this->createTableMock();
		$table->expects($this->never())->method('addColumn');
		$schema = $this->schema(hasTable: false, table: $table);

		$this->assertSame($schema, $this->change(schema: $schema));
	}

	private function change(ISchemaWrapper $schema): ?ISchemaWrapper {
		return (new Version1Date20261226040000())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []);
	}

	private function schema(bool $hasTable, object $table): ISchemaWrapper {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_federated_shares')->willReturn($hasTable);
		$schema->expects($hasTable === true ? $this->atLeastOnce() : $this->never())->method('getTable')->with('openregister_federated_shares')->willReturn($table);
		return $schema;
	}
}
