<?php

/**
 * The translations source_language column, with its index: added once, left alone when present.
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

use OCA\OpenRegister\Migration\Version1Date20260520120000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Version1Date20260520120000::class)]
class Version1Date20260520120000Test extends TestCase {
	use SchemaTableMockTrait;

	public function testTheColumnAndIndexAreAdded(): void {
		$added = [];
		$table = $this->createTableMock();
		$table->method('hasColumn')->with('source_language')->willReturn(false);
		$table->method('hasIndex')->with('idx_translations_source_lang')->willReturn(false);
		$table->expects($this->once())->method('addColumn')->willReturnCallback(
			function (string $name, string $type, array $options) use (&$added) {
				$added = [$name, ($options['length'] ?? null), $options['notnull'], ($options['default'] ?? null)];
				return $this->createColumnMock();
			}
		);
		$table->expects($this->once())->method('addIndex')->with(['source_language'], 'idx_translations_source_lang');

		$schema = $this->schemaWith(table: $table);
		$this->assertSame($schema, (new Version1Date20260520120000())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));
		$this->assertSame(array_merge(['source_language'], [16, true, '']), $added);
	}

	public function testAPresentColumnIsLeftAlone(): void {
		$table = $this->createTableMock();
		$table->method('hasColumn')->with('source_language')->willReturn(true);
		$table->method('hasIndex')->willReturn(true);
		$table->expects($this->never())->method('addColumn');
		$table->expects($this->never())->method('addIndex');

		$schema = $this->schemaWith(table: $table);
		$this->assertSame($schema, (new Version1Date20260520120000())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));
	}

	public function testAMissingTableIsLeftAlone(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_translations')->willReturn(false);
		$schema->expects($this->never())->method('getTable');

		$this->assertSame($schema, (new Version1Date20260520120000())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));
	}

	private function schemaWith($table): ISchemaWrapper {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_translations')->willReturn(true);
		$schema->method('getTable')->with('openregister_translations')->willReturn($table);
		return $schema;
	}
}
