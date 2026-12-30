<?php

/**
 * OneUseJobKey: a stored creation moment is read as a date, or as none when it does not parse.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Exchange;

use DateTimeImmutable;
use OCA\OpenRegister\Service\Exchange\OneUseJobKey;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Service\Exchange\OneUseJobKey::class)]
final class OneUseJobKeyParsedTest extends TestCase {

	/**
	 * The creation moment read from stored data.
	 *
	 * @param array<string, mixed>|null $data The stored data.
	 *
	 * @return DateTimeImmutable|null
	 */
	private static function createdAt(?array $data): ?DateTimeImmutable {
		return (new ReflectionMethod(OneUseJobKey::class, 'createdAt'))->invoke(null, $data);
	}//end createdAt()

	/**
	 * A valid date string is read as that moment.
	 *
	 * @return void
	 */
	public function testAValidDateIsRead(): void {
		$moment = self::createdAt(['createdAt' => '2026-11-13T10:00:00+00:00']);

		self::assertNotNull($moment);
		self::assertSame('2026-11-13T10:00:00+00:00', $moment->format(DATE_ATOM));
	}//end testAValidDateIsRead()

	/**
	 * No data, a missing, empty, non-string or unparsable value gives none.
	 *
	 * @return void
	 */
	public function testAnythingElseGivesNone(): void {
		self::assertNull(self::createdAt(null));
		self::assertNull(self::createdAt([]));
		self::assertNull(self::createdAt(['createdAt' => '']));
		self::assertNull(self::createdAt(['createdAt' => 1700000000]));
		self::assertNull(self::createdAt(['createdAt' => 'not a date at all']));
	}//end testAnythingElseGivesNone()
}//end class
