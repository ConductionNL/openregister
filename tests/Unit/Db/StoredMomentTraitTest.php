<?php

/**
 * Unit test for StoredMomentTrait: a raw row's timestamp column read as a moment.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-tasks-progress-report/specs/flow-progress-report/spec.md#requirement-a-flow-reports-its-progress-per-step
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\StoredMomentTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Checks which column values become a moment and which become null.
 */
class StoredMomentTraitTest extends TestCase {

	/**
	 * Reads one value through the trait's private method.
	 *
	 * @param mixed $value The column value.
	 *
	 * @return DateTime|null The moment the trait returns.
	 */
	private function read(mixed $value): DateTime|null {
		$reader = new class {
			use StoredMomentTrait;

			/**
			 * Exposes the trait's private reader.
			 *
			 * @param mixed $value The column value.
			 *
			 * @return DateTime|null The moment.
			 */
			public function moment(mixed $value): DateTime|null {
				return $this->storedMoment(value: $value);
			}//end moment()
		};

		return $reader->moment(value: $value);
	}//end read()

	/**
	 * A DateTime passes through as the same instance.
	 *
	 * @return void
	 */
	public function testDateTimePassesThroughUnchanged(): void {
		$moment = new DateTime(datetime: '2026-12-05 10:15:00');

		$this->assertSame(expected: $moment, actual: $this->read(value: $moment));
	}//end testDateTimePassesThroughUnchanged()

	/**
	 * A stored timestamp string in the platform's format parses to that moment.
	 *
	 * @return void
	 */
	public function testStoredStringParsesToItsMoment(): void {
		$moment = $this->read(value: '2026-12-05 10:15:30');

		$this->assertInstanceOf(expected: DateTime::class, actual: $moment);
		$this->assertSame(expected: '2026-12-05 10:15:30', actual: $moment->format(format: 'Y-m-d H:i:s'));
	}//end testStoredStringParsesToItsMoment()

	/**
	 * An ISO 8601 string with an offset keeps its offset.
	 *
	 * @return void
	 */
	public function testIsoStringKeepsItsOffset(): void {
		$moment = $this->read(value: '2026-12-05T10:15:30+02:00');

		$this->assertInstanceOf(expected: DateTime::class, actual: $moment);
		$this->assertSame(expected: '2026-12-05T10:15:30+02:00', actual: $moment->format(format: DATE_ATOM));
	}//end testIsoStringKeepsItsOffset()

	/**
	 * Values that carry no moment.
	 *
	 * @return array<string, array{mixed}>
	 */
	public static function noMomentCases(): array {
		return [
			'null'             => [null],
			'empty string'     => [''],
			'whitespace only'  => ["  \t "],
			'unparsable text'  => ['not a date at all'],
			'integer'          => [1733393730],
			'float'            => [1.5],
			'array'            => [['2026-12-05']],
			'boolean'          => [true],
		];
	}//end noMomentCases()

	/**
	 * A value that is not a DateTime or a parsable, non-blank string gives null.
	 *
	 * @param mixed $value The column value.
	 *
	 * @return void
	 */
	#[DataProvider('noMomentCases')]
	public function testValueWithoutAMomentGivesNull(mixed $value): void {
		$this->assertNull(actual: $this->read(value: $value));
	}//end testValueWithoutAMomentGivesNull()
}//end class
