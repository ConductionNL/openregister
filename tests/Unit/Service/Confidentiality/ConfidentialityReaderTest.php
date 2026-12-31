<?php

/**
 * Tests for ConfidentialityReader: the caller's groups and the moment of a classified read.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Confidentiality;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use OCA\OpenRegister\Service\Confidentiality\ConfidentialityReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Confidentiality\ConfidentialityReader::class)]
final class ConfidentialityReaderTest extends TestCase {

	/**
	 * A reader holds exactly the groups it was given, compared strictly.
	 *
	 * @return void
	 */
	public function testAReaderHoldsOnlyItsOwnGroups(): void {
		$reader = new ConfidentialityReader(groups: ['staff', 'raadsleden'], now: new DateTimeImmutable('2026-06-01T12:00:00+00:00'));

		$this->assertTrue($reader->holds(group: 'raadsleden'));
		$this->assertFalse($reader->holds(group: 'college'));
		$this->assertFalse($reader->holds(group: 'Staff'), 'group ids are case-sensitive');
	}//end testAReaderHoldsOnlyItsOwnGroups()

	/**
	 * A reader without groups holds none, and keeps the moment it was given.
	 *
	 * @return void
	 */
	public function testAReaderWithoutGroupsHoldsNoneAndKeepsItsMoment(): void {
		$now    = new DateTimeImmutable('2026-06-01T12:00:00+00:00');
		$reader = new ConfidentialityReader(groups: [], now: $now);

		$this->assertFalse($reader->holds(group: ''));
		$this->assertSame($now, $reader->now);
	}//end testAReaderWithoutGroupsHoldsNoneAndKeepsItsMoment()
}//end class
