<?php

/**
 * Unit tests for Version1Date20250904170000.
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

use Exception;
use OCA\OpenRegister\Migration\Version1Date20250904170000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The single-column schema and register indexes on the objects table.
 */
class Version1Date20250904170000Test extends TestCase {
	use SchemaTableMockTrait;

	/** @var list<string> the lines the migration printed */
	private array $lines = [];

	/** @var list<array{0: list<string>, 1: string}> the indexes added */
	private array $indexes = [];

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
	 * A schema whose objects table has the given columns and indexes.
	 *
	 * @param list<string> $columns  The columns present.
	 * @param list<string> $indexes  The indexes present.
	 * @param string|null  $failing  An index whose creation throws.
	 */
	private function schemaWith(array $columns, array $indexes, ?string $failing=null): ISchemaWrapper&MockObject {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static fn (string $name): bool => in_array($name, $columns, true));
		$table->method('hasIndex')->willReturnCallback(static fn (string $name): bool => in_array($name, $indexes, true));
		$table->method('addIndex')->willReturnCallback(function (array $cols, string $name) use ($failing, $table) {
			if ($name === $failing) {
				throw new Exception('key too long');
			}

			$this->indexes[] = [$cols, $name];
			return $table;
		});

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_objects')->willReturn(true);
		$schema->method('getTable')->with('openregister_objects')->willReturn($table);
		return $schema;
	}

	public function testBothIndexesAreAddedInOrder(): void {
		$schema = $this->schemaWith(['schema', 'register'], []);

		$this->assertSame($schema, (new Version1Date20250904170000())->changeSchema($this->recordingOutput(), static fn () => $schema, []));
		$this->assertSame([[['schema'], 'idx_schema_only'], [['register'], 'idx_register_only']], $this->indexes);
		$this->assertSame(['✅ Added basic schema index', '✅ Added basic register index'], array_slice($this->lines, 1, 2));
	}

	public function testAnExistingIndexOrAMissingColumnIsSkipped(): void {
		$schema = $this->schemaWith(['schema'], ['idx_schema_only']);

		(new Version1Date20250904170000())->changeSchema($this->recordingOutput(), static fn () => $schema, []);

		$this->assertSame([], $this->indexes);
		$this->assertSame('ℹ️  Composite indexes skipped due to MySQL key length limitations with UTF8MB4', $this->lines[1]);
	}

	public function testAFailedIndexIsReportedAndTheOtherStillAdded(): void {
		$schema = $this->schemaWith(['schema', 'register'], [], 'idx_schema_only');

		(new Version1Date20250904170000())->changeSchema($this->recordingOutput(), static fn () => $schema, []);

		$this->assertSame([[['register'], 'idx_register_only']], $this->indexes);
		$this->assertSame(['⚠️  Could not create schema index: key too long', '✅ Added basic register index'], array_slice($this->lines, 1, 2));
	}

	public function testWithoutAnObjectsTableOnlyTheSummaryIsPrinted(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(false);
		$schema->expects($this->never())->method('getTable');

		(new Version1Date20250904170000())->changeSchema($this->recordingOutput(), static fn () => $schema, []);

		$this->assertCount(4, $this->lines);
		$this->assertSame('🎯 Database performance optimization completed successfully', $this->lines[1]);
	}
}
