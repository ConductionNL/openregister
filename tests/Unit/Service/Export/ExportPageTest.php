<?php

/**
 * ExportPage tests: a request's `_page` reads as a positive whole number or as
 * page 1, and the page count of a set is at least one.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Export
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Export;

use OCA\OpenRegister\Service\Export\ExportPage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests ExportPage.
 */
#[CoversClass(ExportPage::class)]
class ExportPageTest extends TestCase
{
	/**
	 * The `_page` values a request can send, and the page number each one reads as.
	 *
	 * @return array<string, array{0: mixed, 1: int}>
	 */
	public static function requestedPages(): array
	{
		return [
			'an integer'                   => [3, 3],
			'a numeric string'             => ['7', 7],
			'zero'                         => [0, 1],
			'the string zero'              => ['0', 1],
			'a negative integer'           => [-2, 1],
			'a negative string'            => ['-2', 1],
			'a decimal string'             => ['2.5', 1],
			'a word'                       => ['last', 1],
			'an empty string'              => ['', 1],
			'null'                         => [null, 1],
			'a float'                      => [2.0, 1],
			'an array'                     => [[2], 1],
		];

	}//end requestedPages()

	/**
	 * A malformed `_page` narrows to the first page at the public page size.
	 *
	 * @param mixed $requested The `_page` parameter.
	 * @param int   $expected  The page number it reads as.
	 *
	 * @return void
	 */
	#[DataProvider('requestedPages')]
	public function testPublicFromReadsAPositiveWholeNumberOrPageOne(mixed $requested, int $expected): void
	{
		$page = ExportPage::publicFrom(requested: $requested);

		$this->assertSame(expected: $expected, actual: $page->number);
		$this->assertSame(expected: ExportPage::PUBLIC_SIZE, actual: $page->size);

	}//end testPublicFromReadsAPositiveWholeNumberOrPageOne()

	/**
	 * Row totals and the page count they take, at a size of 10.
	 *
	 * @return array<string, array{0: int, 1: int}>
	 */
	public static function totals(): array
	{
		return [
			'an empty set is one page' => [0, 1],
			'one row'                  => [1, 1],
			'exactly one page'         => [10, 1],
			'one row over a page'      => [11, 2],
			'several pages'            => [95, 10],
		];

	}//end totals()

	/**
	 * The page count rounds up and is never below one.
	 *
	 * @param int $total    The rows matching the export.
	 * @param int $expected The page count.
	 *
	 * @return void
	 */
	#[DataProvider('totals')]
	public function testPagesForRoundsUpAndIsAtLeastOne(int $total, int $expected): void
	{
		$this->assertSame(expected: $expected, actual: (new ExportPage(number: 1, size: 10))->pagesFor(total: $total));

	}//end testPagesForRoundsUpAndIsAtLeastOne()

	/**
	 * A size of zero does not divide by zero: it counts every row as a page.
	 *
	 * @return void
	 */
	public function testPagesForTreatsASizeBelowOneAsOne(): void
	{
		$this->assertSame(expected: 4, actual: (new ExportPage(number: 1, size: 0))->pagesFor(total: 4));

	}//end testPagesForTreatsASizeBelowOneAsOne()
}//end class
