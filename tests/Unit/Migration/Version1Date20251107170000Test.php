<?php

/**
 * Unit tests for Version1Date20251107170000.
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

use OCA\OpenRegister\Migration\Version1Date20251107170000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The chunks column on the file texts table.
 */
class Version1Date20251107170000Test extends TestCase {
	use SchemaTableMockTrait;

	/** @var list<string> every line printed, prefixed with its level */
	private array $lines = [];

	/**
	 * An output that records every line with its level.
	 */
	private function recordingOutput(): IOutput&MockObject {
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(function (string $message): void {
			$this->lines[] = 'info ' . $message;
		});
		$output->method('warning')->willReturnCallback(function (string $message): void {
			$this->lines[] = 'warning ' . $message;
		});
		return $output;
	}

	/**
	 * A schema with a file texts table that has the chunks column or not.
	 *
	 * @param bool $hasChunks Whether the column is there.
	 *
	 * @return array{0: ISchemaWrapper&MockObject, 1: MockObject} The schema and the table.
	 */
	private function schemaWithFileTexts(bool $hasChunks): array {
		$table = $this->createTableMock();
		$table->method('hasColumn')->with('chunks_json')->willReturn($hasChunks);

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_file_texts')->willReturn(true);
		$schema->method('getTable')->with('openregister_file_texts')->willReturn($table);
		return [$schema, $table];
	}

	public function testTheChunksColumnIsAddedAsNullableText(): void {
		[$schema, $table] = $this->schemaWithFileTexts(false);
		$table->expects($this->once())->method('addColumn')->with(
			'chunks_json',
			Types::TEXT,
			['notnull' => false, 'default' => null, 'comment' => 'JSON-encoded array of text chunks with metadata']
		)->willReturn($this->createColumnMock());

		$this->assertSame($schema, (new Version1Date20251107170000())->changeSchema($this->recordingOutput(), static fn () => $schema, []));
		$this->assertSame(['info ✅ Added chunks_json column to file_texts table'], $this->lines);
	}

	public function testAnExistingColumnIsLeftAndReported(): void {
		[$schema, $table] = $this->schemaWithFileTexts(true);
		$table->expects($this->never())->method('addColumn');

		(new Version1Date20251107170000())->changeSchema($this->recordingOutput(), static fn () => $schema, []);

		$this->assertSame(['info ℹ️  chunks_json column already exists in file_texts table'], $this->lines);
	}

	public function testAMissingTableIsAWarning(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(false);
		$schema->expects($this->never())->method('getTable');

		$this->assertSame($schema, (new Version1Date20251107170000())->changeSchema($this->recordingOutput(), static fn () => $schema, []));
		$this->assertSame(['warning ⚠️  openregister_file_texts table does not exist'], $this->lines);
	}
}
