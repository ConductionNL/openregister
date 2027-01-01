<?php

/**
 * FlowConsentParking: a parked run whose parking moment is missing or unreadable keeps waiting.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use DateTime;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Service\Flow\ConsentWait;
use OCA\OpenRegister\Service\Flow\FlowConsentParking;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * A run that cannot say when it was parked is never expired: failing it would
 * turn a bookkeeping gap into a refusal nobody gave.
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowConsentParking::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\ConsentWait::class)]
class FlowConsentParkingParkedAtTest extends TestCase {

	/**
	 * Whether a run with this parking context expires after 48 hours.
	 *
	 * @param array<string, mixed> $context The run's context.
	 *
	 * @return string The outcome.
	 */
	private function outcome(array $context): string {
		$parking = (new ReflectionClass(FlowConsentParking::class))->newInstanceWithoutConstructor();
		$run     = new FlowRun();
		$run->setContext($context);

		return (new ReflectionMethod(FlowConsentParking::class, 'expireIfOverdue'))
			->invoke($parking, $run, new ConsentWait(now: new DateTime('2026-12-10T12:00:00Z'), hours: 48));
	}//end outcome()

	/**
	 * No parking moment, or one that is no date, keeps the run waiting.
	 *
	 * @return void
	 */
	public function testAnUnknownParkingMomentKeepsWaiting(): void {
		$this->assertSame('waiting', $this->outcome([]));
		$this->assertSame('waiting', $this->outcome([FlowConsentParking::CONTEXT_KEY => ['since' => '']]));
		$this->assertSame('waiting', $this->outcome([FlowConsentParking::CONTEXT_KEY => ['since' => 'not a moment at all']]));
		$this->assertSame('waiting', $this->outcome([FlowConsentParking::CONTEXT_KEY => ['since' => '2026-12-10T00:00:00Z']]));
	}//end testAnUnknownParkingMomentKeepsWaiting()
}//end class
