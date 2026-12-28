<?php

/**
 * Tests for how a magic-table date property is stored.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use DateTime;
use DateTimeZone;
use OCA\OpenRegister\Db\MagicMapper\MagicPropertyDate;
use OCA\OpenRegister\Service\DateTimeNormalizerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * MagicPropertyDate stores date and date-time values in the database form and leaves the rest alone.
 */
final class MagicPropertyDateTest extends TestCase {

	/**
	 * The class over a container that hands out the given normalizer.
	 *
	 * @param DateTimeNormalizerInterface|null $normalizer The normalizer, or none when it must not be asked.
	 *
	 * @return MagicPropertyDate
	 */
	private function date(?DateTimeNormalizerInterface $normalizer=null): MagicPropertyDate {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		if ($normalizer === null) {
			$container->expects($this->never())->method('get');
		} else {
			$container->method('get')->willReturn($normalizer);
		}

		return new MagicPropertyDate(container: $container);
	}//end date()

	/**
	 * A value of any other format, and a non-string value, come back unchanged.
	 *
	 * @return void
	 */
	public function testOtherFormatsAndValuesPassThrough(): void {
		$date = $this->date();

		self::assertSame(expected: '2026-12-27T10:00:00+01:00', actual: $date->stored(value: '2026-12-27T10:00:00+01:00', format: 'email'));
		self::assertSame(expected: '2026-12-27', actual: $date->stored(value: '2026-12-27', format: null));
		self::assertSame(expected: 42, actual: $date->stored(value: 42, format: 'date-time'));
		self::assertNull(actual: $date->stored(value: null, format: 'date'));
	}//end testOtherFormatsAndValuesPassThrough()

	/**
	 * A date-time moment is moved to UTC; a date keeps its own clock.
	 *
	 * @return void
	 */
	public function testAMomentIsFormattedForTheDatabase(): void {
		$date   = $this->date();
		$moment = new DateTime('2026-12-27 10:30:00', new DateTimeZone('Europe/Amsterdam'));

		self::assertSame(expected: '2026-12-27 09:30:00', actual: $date->stored(value: $moment, format: 'date-time'));
		self::assertSame(expected: '2026-12-27 10:30:00', actual: $date->stored(value: $moment, format: 'date'));
	}//end testAMomentIsFormattedForTheDatabase()

	/**
	 * Text goes through the normalizer, the date or the date-time method by format.
	 *
	 * @return void
	 */
	public function testTextGoesThroughTheNormalizer(): void {
		$normalizer = $this->createMock(originalClassName: DateTimeNormalizerInterface::class);
		$normalizer->expects($this->once())->method('formatDateForDatabase')->with('27-12-2026')->willReturn('2026-12-27');
		$normalizer->expects($this->once())->method('formatForDatabase')->with('2026-12-27T10:30:00+01:00')->willReturn('2026-12-27 09:30:00');
		$date = $this->date(normalizer: $normalizer);

		self::assertSame(expected: '2026-12-27', actual: $date->stored(value: '27-12-2026', format: 'date'));
		self::assertSame(expected: '2026-12-27 09:30:00', actual: $date->stored(value: '2026-12-27T10:30:00+01:00', format: 'date-time'));
	}//end testTextGoesThroughTheNormalizer()
}//end class
