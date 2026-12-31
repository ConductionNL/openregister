<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20261114230000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\IColumn;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Version1Date20261114230000: the nullable person-match columns on entity relations.
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20261114230000::class)]
class Version1Date20261114230000Test extends TestCase {
	use SchemaTableMockTrait;

	public function testThePersonMatchColumnsAreAddedNullableWhenAbsent(): void {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturn(false);
		$added = [];
		$table->expects($this->exactly(2))->method('addColumn')->willReturnCallback(
			function (string $name, string $type, array $options) use (&$added) {
				$added[$name] = [$type, $options];
				return $this->createMock(IColumn::class);
			}
		);

		$schema = $this->schema(hasTable: true, table: $table);
		$this->assertSame($schema, $this->change(schema: $schema));

		$this->assertSame(
			[
				'person_match' => [Types::STRING, ['notnull' => false, 'length' => 255]],
				'uncertain' => [Types::BOOLEAN, ['notnull' => false]],
			],
			$added
		);
	}

	public function testExistingColumnsAreLeftAlone(): void {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturn(true);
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
		return (new Version1Date20261114230000())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []);
	}

	private function schema(bool $hasTable, object $table): ISchemaWrapper {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_entity_relations')->willReturn($hasTable);
		$reads = $this->never();
		if ($hasTable === true) {
			$reads = $this->atLeastOnce();
		}

		$schema->expects($reads)->method('getTable')->with('openregister_entity_relations')->willReturn($table);
		return $schema;
	}
}
