<?php

/**
 * Tests for the release decider value.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts;

use OCA\OpenRegister\Kernel\Contracts\ReleaseDecider;
use OCA\OpenRegister\Kernel\Contracts\ReviewPolicyInterface;
use PHPUnit\Framework\TestCase;

/**
 * The decider carries the deciding user and the review policy unchanged.
 */
final class ReleaseDeciderTest extends TestCase {

	/**
	 * The user and the policy given are the ones read back.
	 *
	 * @return void
	 */
	public function testItCarriesTheUserAndThePolicy(): void {
		$policy  = $this->createMock(originalClassName: ReviewPolicyInterface::class);
		$decider = new ReleaseDecider(actorId: 'chef', policy: $policy);

		self::assertSame(expected: 'chef', actual: $decider->actorId);
		self::assertSame(expected: $policy, actual: $decider->policy);
	}//end testItCarriesTheUserAndThePolicy()
}//end class
