<?php

/**
 * FileSourceOrder maps a requested sort field to its SQL column and an order
 * to ASC or DESC, falling back to the newest extraction first.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Files\Db
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/text-extraction/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Db;

use OCA\OpenRegister\Files\Db\FileSourceOrder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the file source list order.
 */
#[CoversClass(FileSourceOrder::class)]
class FileSourceOrderTest extends TestCase {

	/**
	 * Each known sort field and the column it orders by.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function columns(): array {
		return [
			'file name' => ['fileName', 'fc.name'],
			'file size' => ['fileSize', 'fc.size'],
			'extracted at' => ['extractedAt', 'last_extracted'],
			'chunk count' => ['chunkCount', 'chunk_count'],
			'unknown field' => ['uuid; DROP TABLE x', 'last_extracted'],
		];
	}//end columns()

	/**
	 * A known sort field maps to its column; anything else orders by the last extraction.
	 *
	 * @param string $sort     The requested sort field.
	 * @param string $expected The column.
	 *
	 * @return void
	 */
	#[DataProvider('columns')]
	public function testSortFieldMapsToItsColumn(string $sort, string $expected): void {
		self::assertSame(expected: $expected, actual: (new FileSourceOrder(sort: $sort))->column());
	}//end testSortFieldMapsToItsColumn()

	/**
	 * Only ASC, in any case, sorts ascending; everything else sorts descending.
	 *
	 * @return void
	 */
	public function testOnlyAscInAnyCaseSortsAscending(): void {
		self::assertSame(expected: 'ASC', actual: (new FileSourceOrder(order: 'asc'))->direction());
		self::assertSame(expected: 'ASC', actual: (new FileSourceOrder(order: 'ASC'))->direction());
		self::assertSame(expected: 'DESC', actual: (new FileSourceOrder(order: 'desc'))->direction());
		self::assertSame(expected: 'DESC', actual: (new FileSourceOrder(order: 'up'))->direction());
	}//end testOnlyAscInAnyCaseSortsAscending()

	/**
	 * Without arguments the newest extraction comes first.
	 *
	 * @return void
	 */
	public function testDefaultIsNewestExtractionFirst(): void {
		$order = new FileSourceOrder();

		self::assertSame(expected: 'last_extracted', actual: $order->column());
		self::assertSame(expected: 'DESC', actual: $order->direction());
	}//end testDefaultIsNewestExtractionFirst()
}//end class
