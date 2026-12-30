<?php

/**
 * Unit tests for ConfidentialityReading.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use DateTimeImmutable;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\ConfidentialityReading;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A reading carries the schema and the stored data, measured now unless set otherwise.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\ConfidentialityReading::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class ConfidentialityReadingTest extends TestCase
{
	/**
	 * A fresh reading is measured against the moment it was made.
	 *
	 * @return void
	 */
	public function testAFreshReadingIsMeasuredNow(): void {
		$before  = new DateTimeImmutable();
		$reading = new ConfidentialityReading(schema: null, stored: ['confidentialityTier' => 'public']);
		$after   = new DateTimeImmutable();

		self::assertNull(actual: $reading->schema);
		self::assertSame(expected: ['confidentialityTier' => 'public'], actual: $reading->stored);
		self::assertGreaterThanOrEqual(expected: $before, actual: $reading->now);
		self::assertLessThanOrEqual(expected: $after, actual: $reading->now);

	}//end testAFreshReadingIsMeasuredNow()

	/**
	 * at() gives a copy at the given moment and leaves the original as it was.
	 *
	 * @return void
	 */
	public function testAtGivesACopyAtTheGivenMoment(): void {
		$schema   = new Schema();
		$moment   = new DateTimeImmutable('2020-01-01T00:00:00+00:00');
		$original = new ConfidentialityReading(schema: $schema, stored: ['title' => 'x']);

		$moved = $original->at(now: $moment);

		self::assertNotSame(expected: $original, actual: $moved);
		self::assertSame(expected: $moment, actual: $moved->now);
		self::assertNotSame(expected: $moment, actual: $original->now);
		self::assertSame(expected: $schema, actual: $moved->schema);
		self::assertSame(expected: ['title' => 'x'], actual: $moved->stored);

	}//end testAtGivesACopyAtTheGivenMoment()
}//end class
