<?php

/**
 * Unit tests for Version1Date20251114120000.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20251114120000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The allOf, oneOf and anyOf columns on the schemas table.
 */
class Version1Date20251114120000Test extends TestCase {
	use SchemaTableMockTrait;

	/** @var list<string> the lines the migration printed */
	private array $lines = [];

	/** @var list<array{0: string, 1: string, 2: array<string, mixed>}> the columns added */
	private array $added = [];

	/**
	 * An output that records every line.
	 */
	private function recordingOutput(): IOutput&MockObject {
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(function (string $message): void {
			$this->lines[] = $message;
		});
		return $output;
	}

	/**
	 * A schemas table that has the given columns and remembers the ones added.
	 *
	 * @param list<string> $columns The columns present.
	 */
	private function schemaWithSchemasTable(array $columns): ISchemaWrapper&MockObject {
		$present = $columns;
		$table   = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static function (string $name) use (&$present): bool {
			return in_array($name, $present, true);
		});
		$table->method('addColumn')->willReturnCallback(function (string $name, string $type, array $options) use (&$present) {
			$present[]     = $name;
			$this->added[] = [$name, $type, $options];
			return $this->createColumnMock();
		});

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(true);
		$schema->method('getTable')->with('openregister_schemas')->willReturn($table);
		return $schema;
	}

	public function testTheThreeColumnsAreAddedInOrderAsNullableText(): void {
		$schema = $this->schemaWithSchemasTable([]);

		$this->assertSame($schema, (new Version1Date20251114120000())->changeSchema($this->recordingOutput(), static fn () => $schema, []));
		$this->assertSame(['all_of', 'one_of', 'any_of'], array_column($this->added, 0));
		foreach ($this->added as [$name, $type, $options]) {
			$this->assertSame(Types::TEXT, $type, $name);
			$this->assertFalse($options['notnull'], $name);
			$this->assertNull($options['default'], $name);
		}

		$this->assertStringContainsString('EXACTLY ONE', $this->added[1][2]['comment']);
	}

	public function testAnAddedColumnIsReportedAddedAndThenPresent(): void {
		$schema = $this->schemaWithSchemasTable(['one_of']);

		(new Version1Date20251114120000())->changeSchema($this->recordingOutput(), static fn () => $schema, []);

		$this->assertSame(['all_of', 'any_of'], array_column($this->added, 0));
		$this->assertSame(
			[
				'   ✓ Added all_of column to schemas table',
				'   ⚠️  all_of column already exists',
				'   ⚠️  one_of column already exists',
				'   ✓ Added any_of column to schemas table',
				'   ⚠️  any_of column already exists',
			],
			array_slice($this->lines, 1, 5)
		);
		$this->assertSame('✅ JSON Schema composition support added successfully', $this->lines[6]);
	}

	public function testAnUpToDateTableGetsNoColumn(): void {
		$schema = $this->schemaWithSchemasTable(['all_of', 'one_of', 'any_of']);

		(new Version1Date20251114120000())->changeSchema($this->recordingOutput(), static fn () => $schema, []);

		$this->assertSame([], $this->added);
	}

	public function testWithoutASchemasTableItSaysSoAndChangesNothing(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(false);
		$schema->expects($this->never())->method('getTable');

		$this->assertSame($schema, (new Version1Date20251114120000())->changeSchema($this->recordingOutput(), static fn () => $schema, []));
		$this->assertSame(['🔧 Adding JSON Schema composition support...', '⚠️  Schemas table does not exist!'], $this->lines);
	}
}
