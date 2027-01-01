<?php

/**
 * What a lifecycle guard answers: allow, or deny with a reason.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Lifecycle;

use OCA\OpenRegister\Lifecycle\GuardResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * GuardResult is allowed without a message, or denied with one.
 */
#[CoversClass(\OCA\OpenRegister\Lifecycle\GuardResult::class)]
final class GuardResultTest extends TestCase {
	/**
	 * An allowed result carries no message.
	 *
	 * @return void
	 */
	public function testAllowIsAllowedWithoutAMessage(): void {
		$result = GuardResult::allow();

		self::assertTrue($result->isAllowed());
		self::assertNull($result->getMessage());
	}//end testAllowIsAllowedWithoutAMessage()

	/**
	 * A denied result is not allowed and keeps its reason as given.
	 *
	 * @return void
	 */
	public function testDenyIsNotAllowedAndKeepsItsReason(): void {
		$result = GuardResult::deny('The period is not locked yet.');

		self::assertFalse($result->isAllowed());
		self::assertSame('The period is not locked yet.', $result->getMessage());
	}//end testDenyIsNotAllowedAndKeepsItsReason()

	/**
	 * An empty reason is still a denial, never an allow.
	 *
	 * @return void
	 */
	public function testDenyWithAnEmptyReasonIsStillADenial(): void {
		$result = GuardResult::deny('');

		self::assertFalse($result->isAllowed());
		self::assertSame('', $result->getMessage());
	}//end testDenyWithAnEmptyReasonIsStillADenial()
}//end class
