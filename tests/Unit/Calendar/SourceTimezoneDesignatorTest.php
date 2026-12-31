<?php

/**
 * SourceTimezoneDesignator tells a naive source date from a UTC, offset or named-zone one.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Calendar
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/calendar-integration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Calendar;

use OCA\OpenRegister\Calendar\SourceTimezoneDesignator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(SourceTimezoneDesignator::class)]
class SourceTimezoneDesignatorTest extends TestCase {

	/**
	 * @return array<string, array{0: string, 1: string|null}>
	 */
	public static function designators(): array {
		return [
			'naive date time' => ['2026-03-01T10:00:00', null],
			'naive date' => ['2026-03-01', null],
			'zulu' => ['2026-03-01T10:00:00Z', 'utc'],
			'lower case zulu' => ['2026-03-01t10:00:00z', 'utc'],
			'zero offset' => ['2026-03-01T10:00:00+00:00', 'utc'],
			'negative zero offset without colon' => ['2026-03-01T10:00:00-0000', 'utc'],
			'positive offset' => ['2026-03-01T10:00:00+01:00', 'offset'],
			'negative offset without colon' => ['2026-03-01T10:00:00-0500', 'offset'],
			'bracketed olson name' => ['2026-03-01T10:00:00[Europe/Amsterdam]', 'named'],
			'olson name after the time' => ['2026-03-01 10:00:00 Europe/Amsterdam', 'named'],
			'UTC identifier' => ['2026-03-01 10:00:00 UTC', 'utc'],
			'zone abbreviation' => ['2026-03-01 10:00:00 CET', 'offset'],
			'surrounding whitespace' => ["  2026-03-01T10:00:00Z \n", 'utc'],
		];
	}

	#[DataProvider('designators')]
	public function testItClassifiesTheDesignator(string $value, ?string $expected): void {
		$this->assertSame($expected, (new SourceTimezoneDesignator())->classOf($value));
	}
}
