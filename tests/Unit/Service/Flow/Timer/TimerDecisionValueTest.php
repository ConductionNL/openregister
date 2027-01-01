<?php

/**
 * Unit tests for the TimerDecision value object.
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

use OCA\OpenRegister\Service\Flow\Timer\TimerDecision;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Which timer a lifecycle decision is about, and why. Every constructor argument is carried unchanged.
 */
#[CoversClass(TimerDecision::class)]
final class TimerDecisionValueTest extends TestCase {

	/**
	 * Each argument comes back on its own public property, by identity.
	 *
	 * @return void
	 */
	public function testCarriesEveryArgumentUnchanged(): void {
		$uuid = 'timer-1';
		$reason = 'paused by clerk';

		$value = new TimerDecision(uuid: $uuid, reason: $reason);

		$this->assertSame($uuid, $value->uuid);
		$this->assertSame($reason, $value->reason);

	}//end testCarriesEveryArgumentUnchanged()
}//end class
