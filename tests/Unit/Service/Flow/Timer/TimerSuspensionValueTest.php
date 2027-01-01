<?php

/**
 * Unit tests for the TimerSuspension value object.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Timer
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Timer;

use DateTimeImmutable;
use OCA\OpenRegister\Service\Flow\Timer\TimerSuspension;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A suspension of one timer: why, until when, on what basis. Every constructor argument is carried unchanged.
 */
#[CoversClass(TimerSuspension::class)]
final class TimerSuspensionValueTest extends TestCase {

	/**
	 * Each argument comes back on its own public property, by identity.
	 *
	 * @return void
	 */
	public function testCarriesEveryArgumentUnchanged(): void {
		$uuid = 'timer-1';
		$reason = 'awaiting documents';
		$until = new DateTimeImmutable('2026-10-01T00:00:00+00:00');
		$basis = 'awb-4:15';

		$value = new TimerSuspension(uuid: $uuid, reason: $reason, until: $until, basis: $basis);

		$this->assertSame($uuid, $value->uuid);
		$this->assertSame($reason, $value->reason);
		$this->assertSame($until, $value->until);
		$this->assertSame($basis, $value->basis);

	}//end testCarriesEveryArgumentUnchanged()
}//end class
