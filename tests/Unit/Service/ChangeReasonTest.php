<?php

/**
 * The reason a person gave for a write is held for that write only.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/content-versioning/spec.md#requirement-version-metadata-must-capture-comprehensive-context
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\ChangeReason;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\ChangeReason
 */
class ChangeReasonTest extends TestCase {

	/**
	 * The reason the innermost write in progress carries.
	 *
	 * @return string|null The reason.
	 */
	private static function seen(): ?string {
		return (new ChangeReason())->current();
	}//end seen()

	/**
	 * The reason is trimmed, held during the write and gone after it.
	 *
	 * @return void
	 */
	public function testTheReasonHoldsDuringTheWriteOnly(): void {
		$reasons = new ChangeReason();

		$inside = $reasons->during(reason: '  Typo in the address  ', operation: static fn () => self::seen());

		$this->assertSame(expected: 'Typo in the address', actual: $inside);
		$this->assertNull(actual: $reasons->current());
	}//end testTheReasonHoldsDuringTheWriteOnly()

	/**
	 * A blank, non-string or missing value is no reason.
	 *
	 * @return void
	 */
	public function testABlankOrNonStringReasonIsNoReason(): void {
		$reasons = new ChangeReason();

		$this->assertNull(actual: $reasons->during(reason: '   ', operation: static fn () => self::seen()));
		$this->assertNull(actual: $reasons->during(reason: ['x'], operation: static fn () => self::seen()));
		$this->assertNull(actual: $reasons->during(reason: null, operation: static fn () => self::seen()));
	}//end testABlankOrNonStringReasonIsNoReason()

	/**
	 * A write inside another one, given no reason, does not take the outer write's reason.
	 *
	 * @return void
	 */
	public function testAnInnerWriteWithoutAReasonDoesNotInheritTheOuterOne(): void {
		$reasons = new ChangeReason();

		$seen = $reasons->during(
			reason: 'outer',
			operation: static fn () => [
				(new ChangeReason())->during(reason: null, operation: static fn () => self::seen()),
				self::seen(),
			]
		);

		$this->assertSame(expected: [null, 'outer'], actual: $seen);
	}//end testAnInnerWriteWithoutAReasonDoesNotInheritTheOuterOne()

	/**
	 * A write that throws still takes its reason off.
	 *
	 * @return void
	 */
	public function testTheReasonIsClearedWhenTheWriteThrows(): void {
		$reasons = new ChangeReason();

		try {
			$reasons->during(
				reason: 'failed',
				operation: static function (): void {
					throw new \RuntimeException(message: 'boom');
				}
			);
		} catch (\RuntimeException) {
			// The write failed, as intended.
		}

		$this->assertNull(actual: $reasons->current());
	}//end testTheReasonIsClearedWhenTheWriteThrows()

	/**
	 * A reason longer than the maximum is cut to it.
	 *
	 * @return void
	 */
	public function testALongReasonIsCut(): void {
		$long = str_repeat(string: 'a', times: (ChangeReason::MAX_LENGTH + 50));

		$kept = (new ChangeReason())->during(reason: $long, operation: static fn () => self::seen());

		$this->assertSame(expected: ChangeReason::MAX_LENGTH, actual: mb_strlen(string: $kept));
	}//end testALongReasonIsCut()
}//end class
