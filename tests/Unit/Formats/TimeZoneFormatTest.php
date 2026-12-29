<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Formats;

use OCA\OpenRegister\Formats\FormatFactory;
use OCA\OpenRegister\Formats\TimeZoneFormat;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The `time-zone` format accepts an IANA zone name and nothing that only looks like one.
 *
 *
 * @spec openspec/changes/archive/2026-11-30-calendar-time-zone/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Formats\TimeZoneFormat::class)]
#[UsesClass(\OCA\OpenRegister\Formats\FormatFactory::class)]
#[UsesClass(\OCA\OpenRegister\Formats\UserFormat::class)]
#[UsesClass(\OCA\OpenRegister\Formats\IbanFormat::class)]
class TimeZoneFormatTest extends TestCase {

	public function testAnIanaZoneNameIsAccepted(): void {
		$format = new TimeZoneFormat();

		foreach (['Europe/Amsterdam', 'UTC', 'America/Curacao', 'Asia/Kolkata'] as $zone) {
			$this->assertTrue($format->validate($zone), $zone);
		}
	}

	public function testOffsetsAbbreviationsAndNonStringsAreRefused(): void {
		$format = new TimeZoneFormat();

		foreach (['+02:00', 'CET', 'europe/amsterdam', ' Europe/Amsterdam', 'Mars/Olympus', '', 'Europe/'] as $zone) {
			$this->assertFalse($format->validate($zone), $zone);
		}

		$this->assertFalse($format->validate(null));
		$this->assertFalse($format->validate(1));
	}

	public function testTheFormatIsRegisteredAsTimeZone(): void {
		$formats = FormatFactory::customStringFormats($this->createMock(\OCP\IUserManager::class), static fn (string $uid): bool => false);

		$this->assertInstanceOf(TimeZoneFormat::class, $formats['time-zone']);
	}
}
