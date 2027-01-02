<?php

/**
 * Direct tests for ObjectSlugHandler::currentStamp.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md#requirement-objectslugsuffix-must-append-a-utc-date-time-suffix-to-a-colliding-slug
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Service\Object\SaveObject\MetadataHydrationHandler;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugHandler;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The suffix stamp is the clock's moment in UTC as `YmdHis`, whatever zone the clock answers in.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugSource::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugStore::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugLog::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugBatch::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugClientValue::class)]
final class ObjectSlugHandlerCurrentStampDirectTest extends TestCase {
	use BuildsObjectSlugHandler;

	/**
	 * A handler whose clock answers this moment.
	 *
	 * @param DateTimeImmutable|null $now The clock's moment, or null for no clock.
	 *
	 * @return ObjectSlugHandler
	 */
	private function handler(?DateTimeImmutable $now): ObjectSlugHandler {
		$clock = null;
		if ($now !== null) {
			$clock = $this->createMock(ITimeFactory::class);
			$clock->method('now')->willReturn($now);
		}

		return $this->buildSlugHandler(
			magicMapper: $this->createMock(MagicMapper::class),
			hydrator: $this->createMock(MetadataHydrationHandler::class),
			registerMapper: $this->createMock(RegisterMapper::class),
			logger: new NullLogger(),
			timeFactory: $clock
		);
	}//end handler()

	/**
	 * The clock's UTC moment, to the second, as fourteen digits.
	 *
	 * @return void
	 */
	public function testTheStampIsTheClockInUtc(): void {
		$now = new DateTimeImmutable('2026-12-06 09:05:07', new DateTimeZone('UTC'));

		$this->assertSame('20261206090507', $this->handler(now: $now)->source->currentStamp());
	}//end testTheStampIsTheClockInUtc()

	/**
	 * A clock answering in another zone gives the same UTC stamp, across a date boundary.
	 *
	 * @return void
	 */
	public function testAnotherZoneGivesTheUtcStamp(): void {
		$now = new DateTimeImmutable('2027-01-01 00:30:00', new DateTimeZone('Europe/Amsterdam'));

		$this->assertSame('20261231233000', $this->handler(now: $now)->source->currentStamp());
	}//end testAnotherZoneGivesTheUtcStamp()

	/**
	 * Without a clock the stamp is the system time: fourteen digits within the call's own window.
	 *
	 * @return void
	 */
	public function testWithoutAClockTheSystemTimeIsUsed(): void {
		$before = gmdate('YmdHis');
		$stamp  = $this->handler(now: null)->source->currentStamp();
		$after  = gmdate('YmdHis');

		$this->assertMatchesRegularExpression('/^\d{14}$/D', $stamp);
		$this->assertGreaterThanOrEqual($before, $stamp);
		$this->assertLessThanOrEqual($after, $stamp);
	}//end testWithoutAClockTheSystemTimeIsUsed()
}//end class
