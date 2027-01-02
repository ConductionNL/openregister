<?php

/**
 * Unit tests for RowsTable: the labels a PDF section prints above its columns.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Export
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/export-pdf-format/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Export;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Export\RowsTable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RowsTable::class)]
final class RowsTableTest extends TestCase {

	public function testAListOfKeysLabelsItself(): void {
		$table = new RowsTable(title: 'Notes', columns: ['title', 'author'], rows: []);

		self::assertSame(['title' => 'title', 'author' => 'author'], $table->labels());
	}

	public function testAMapOfKeysToLabelsIsKeptAsGiven(): void {
		$table = new RowsTable(title: 'Notes', columns: ['title' => 'Title', 'author' => 'Written by'], rows: []);

		self::assertSame(['title' => 'Title', 'author' => 'Written by'], $table->labels());
	}

	public function testANumericKeyListIsStringifiedIntoLabels(): void {
		$table = new RowsTable(title: 'Ids', columns: [1, 2], rows: []);

		self::assertSame(['1' => '1', '2' => '2'], $table->labels());
	}

	public function testTheTableHoldsItsTitleRowsAndCellMode(): void {
		$rows  = [['title' => 'First'], ['title' => 'Second']];
		$cut   = new RowsTable(title: 'Notes', columns: ['title'], rows: $rows);
		$whole = new RowsTable(title: 'Notes', columns: ['title'], rows: $rows, wholeCells: true);

		self::assertSame('Notes', $cut->title);
		self::assertSame($rows, $cut->rows);
		self::assertFalse($cut->wholeCells);
		self::assertTrue($whole->wholeCells);
	}
}
