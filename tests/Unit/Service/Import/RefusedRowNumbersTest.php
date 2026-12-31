<?php

/**
 * Refused import objects map back to their spreadsheet rows.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

use OCA\OpenRegister\Service\Import\RefusedRowNumbers;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Import\RefusedRowNumbers::class)]
final class RefusedRowNumbersTest extends TestCase {
	/**
	 * The four-row CSV of data-import-export::validation-errors-with-partial-success.
	 *
	 * @return RefusedRowNumbers
	 */
	private function meldingen(): RefusedRowNumbers {
		return new RefusedRowNumbers(
			objects: [
				['title' => 'Losliggende stoeptegel', 'status' => 'nieuw'],
				['title' => '', 'status' => 'nieuw'],
				['title' => 'Kapotte lantaarnpaal', 'status' => 'afgehandeld'],
				['title' => 'Volle prullenbak', 'status' => 'ongeldig'],
			],
			rows: [2, 3, 4, 5],
		);
	}//end meldingen()

	/**
	 * Each refused object answers its own row, whatever the save added to it.
	 *
	 * @return void
	 */
	public function testARefusedObjectAnswersItsRow(): void {
		$rows = $this->meldingen();

		self::assertSame(expected: 5, actual: $rows->rowOf(refused: ['title' => 'Volle prullenbak', 'status' => 'ongeldig', '@self' => ['register' => 1]]));
		self::assertSame(expected: 3, actual: $rows->rowOf(refused: ['status' => 'nieuw']));
	}//end testARefusedObjectAnswersItsRow()

	/**
	 * Two identical rows answer two refusals, earliest first, and a third gets none.
	 *
	 * @return void
	 */
	public function testIdenticalRowsAreEachClaimedOnce(): void {
		$rows = new RefusedRowNumbers(objects: [['title' => 'x'], ['title' => 'x']], rows: [7, 9]);

		self::assertSame(expected: 7, actual: $rows->rowOf(refused: ['title' => 'x']));
		self::assertSame(expected: 9, actual: $rows->rowOf(refused: ['title' => 'x']));
		self::assertNull(actual: $rows->rowOf(refused: ['title' => 'x']));
	}//end testIdenticalRowsAreEachClaimedOnce()

	/**
	 * A batch index the save gave wins; an unknown object or no rows answer null.
	 *
	 * @return void
	 */
	public function testIndexWinsAndUnknownAnswersNull(): void {
		$rows = $this->meldingen();

		self::assertSame(expected: 4, actual: $rows->rowOf(refused: ['anything' => 1], index: 2));
		self::assertNull(actual: $rows->rowOf(refused: ['title' => 'Onbekend']));
		self::assertNull(actual: (new RefusedRowNumbers(objects: [['title' => 'x']], rows: []))->rowOf(refused: ['title' => 'x']));
	}//end testIndexWinsAndUnknownAnswersNull()

	/**
	 * A claimed or unknown index falls back to matching the refused object.
	 *
	 * @return void
	 */
	public function testAClaimedOrUnknownIndexFallsBackToTheObject(): void {
		$rows = $this->meldingen();

		self::assertSame(expected: 4, actual: $rows->rowOf(refused: ['anything' => 1], index: 2));
		self::assertSame(expected: 5, actual: $rows->rowOf(refused: ['title' => 'Volle prullenbak', 'status' => 'ongeldig'], index: 2));
		self::assertNull(actual: $rows->rowOf(refused: ['title' => 'Kapotte lantaarnpaal', 'status' => 'afgehandeld'], index: 2));
		self::assertSame(expected: 2, actual: $rows->rowOf(refused: ['title' => 'Losliggende stoeptegel', 'status' => 'nieuw'], index: 9));
	}//end testAClaimedOrUnknownIndexFallsBackToTheObject()

	/**
	 * A list or object value is matched as it is, not as a string: only an identical one carries the row.
	 *
	 * @return void
	 */
	public function testANonScalarValueMatchesOnlyWhenIdentical(): void {
		$rows = new RefusedRowNumbers(objects: [['tags' => ['a', 'b']], ['tags' => ['a', 'c']]], rows: [2, 3]);

		self::assertSame(expected: 3, actual: $rows->rowOf(refused: ['tags' => ['a', 'c']]));
		self::assertNull(actual: $rows->rowOf(refused: ['tags' => ['b', 'a']]));
		self::assertNull(actual: $rows->rowOf(refused: ['tags' => 'a,b']));
	}//end testANonScalarValueMatchesOnlyWhenIdentical()

	/**
	 * A parsed row with only empty or metadata values carries nothing, so no refusal is matched to it.
	 *
	 * @return void
	 */
	public function testARowWithNothingToCompareIsNeverMatched(): void {
		$rows = new RefusedRowNumbers(objects: [['title' => '', 'tags' => [], '@self' => ['id' => 'x']], ['title' => 'Bank']], rows: [2, 3]);

		self::assertNull(actual: $rows->rowOf(refused: ['title' => 'Stoel', '@self' => ['id' => 'x']]));
		self::assertSame(expected: 3, actual: $rows->rowOf(refused: ['title' => 'Bank', 'tags' => []]));
	}//end testARowWithNothingToCompareIsNeverMatched()
}//end class
