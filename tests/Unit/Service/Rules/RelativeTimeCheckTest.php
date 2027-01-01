<?php

/**
 * Unit tests for RelativeTimeCheck.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rules
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rules;

use DateTimeImmutable;
use Error;
use OCA\OpenRegister\Service\Rules\RelativeTimeCheck;
use OCA\OpenRegister\Service\Rules\RelativeTimeMoment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Service\Rules\RelativeTimeCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\RelativeTimeMoment::class)]
final class RelativeTimeCheckTest extends TestCase {

	/**
	 * The check keeps the document and the moment it is evaluated at.
	 *
	 * @return void
	 */
	public function testItKeepsTheDocumentAndTheMoment(): void {
		$document = ['deadline' => '2027-01-04', 'status' => 'open'];
		$moment   = new RelativeTimeMoment(now: new DateTimeImmutable('2026-12-29T10:00:00Z'), calendar: null);

		$check = new RelativeTimeCheck(document: $document, moment: $moment);

		$this->assertSame($document, $check->document);
		$this->assertSame($moment, $check->moment);
		$this->assertSame('2026-12-29T10:00:00+00:00', $check->moment->now->format(DATE_ATOM));
		$this->assertNull($check->moment->calendar);
	}//end testItKeepsTheDocumentAndTheMoment()

	/**
	 * An empty document is kept as empty.
	 *
	 * @return void
	 */
	public function testAnEmptyDocumentStaysEmpty(): void {
		$check = new RelativeTimeCheck(document: [], moment: new RelativeTimeMoment(now: new DateTimeImmutable(), calendar: null));

		$this->assertSame([], $check->document);
	}//end testAnEmptyDocumentStaysEmpty()

	/**
	 * The document cannot be swapped after the check is built.
	 *
	 * @return void
	 */
	public function testTheDocumentCannotBeReplaced(): void {
		$check = new RelativeTimeCheck(document: ['a' => 1], moment: new RelativeTimeMoment(now: new DateTimeImmutable(), calendar: null));

		$this->expectException(Error::class);
		$this->expectExceptionMessageMatches('/readonly/');

		$check->document = ['a' => 2];
	}//end testTheDocumentCannotBeReplaced()
}//end class
