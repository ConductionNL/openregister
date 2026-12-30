<?php

/**
 * The approval step requester_id column: added once, left alone when present.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260714010000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Version1Date20260714010000::class)]
class Version1Date20260714010000Test extends TestCase {
	use SchemaTableMockTrait;

	public function testTheColumnIsAdded(): void {
		$table = $this->createTableMock();
		$table->method('hasColumn')->with('requester_id')->willReturn(false);
		$table->expects($this->once())->method('addColumn')
			->with('requester_id', Types::STRING, ['notnull' => false, 'length' => 255])
			->willReturn($this->createColumnMock());

		$schema = $this->schemaWith(table: $table);
		$this->assertSame($schema, (new Version1Date20260714010000())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));
	}

	public function testAPresentColumnIsLeftAlone(): void {
		$table = $this->createTableMock();
		$table->method('hasColumn')->with('requester_id')->willReturn(true);
		$table->expects($this->never())->method('addColumn');

		$schema = $this->schemaWith(table: $table);
		$this->assertSame($schema, (new Version1Date20260714010000())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));
	}

	public function testAMissingTableIsLeftAlone(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_approval_steps')->willReturn(false);
		$schema->expects($this->never())->method('getTable');

		$this->assertSame($schema, (new Version1Date20260714010000())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));
	}

	private function schemaWith($table): ISchemaWrapper {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_approval_steps')->willReturn(true);
		$schema->method('getTable')->with('openregister_approval_steps')->willReturn($table);
		return $schema;
	}
}
