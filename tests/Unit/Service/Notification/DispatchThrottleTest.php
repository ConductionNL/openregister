<?php

/**
 * The dispatch throttle passes a delivery through its rate and coalescing gates.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Notification;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Notifications\Service\Notification\CoalesceBucket;
use OCA\OpenRegister\Notifications\Service\Notification\DispatchThrottle;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationCoalescer;
use OCA\OpenRegister\Notifications\Service\Notification\RateLimiter;
use OCA\OpenRegister\Notifications\Service\Notification\RuleFiring;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A missing limiter or coalescer lets every delivery through; a present one
 * decides with the rule id, the recipient and the rule's own override.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
#[CoversClass(DispatchThrottle::class)]
#[UsesClass(RuleFiring::class)]
#[UsesClass(CoalesceBucket::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(Schema::class)]
class DispatchThrottleTest extends TestCase {

	private function firing(?array $rateLimit=null, ?array $coalesce=null): RuleFiring {
		$firing            = new RuleFiring('rule-1', ['subject' => 's'], new ObjectEntity(), new Schema(), [], 'object_created');
		$firing->rateLimit = $rateLimit;
		$firing->coalesce  = $coalesce;

		return $firing;
	}

	public function testWithoutALimiterOrCoalescerEveryDeliveryPasses(): void {
		$throttle = new DispatchThrottle();

		$this->assertTrue($throttle->rateAllows($this->firing(), 'alice'));
		$this->assertTrue($throttle->coalesceAllows($this->firing(), 'alice'));
	}

	public function testTheRateLimiterDecidesWithTheRuleTheRecipientAndTheOverride(): void {
		$override = ['max' => 3];
		$limiter  = $this->createMock(RateLimiter::class);
		$limiter->expects($this->exactly(2))
			->method('tryConsume')
			->with('rule-1', 'alice', $override)
			->willReturnOnConsecutiveCalls(true, false);
		$throttle = new DispatchThrottle(rateLimiter: $limiter);

		$this->assertTrue($throttle->rateAllows($this->firing(rateLimit: $override), 'alice'));
		$this->assertFalse($throttle->rateAllows($this->firing(rateLimit: $override), 'alice'));
	}

	public function testTheCoalescerDecidesWithTheBucketOfTheRuleAndTheRecipient(): void {
		$override  = ['window' => 60];
		$coalescer = $this->createMock(NotificationCoalescer::class);
		$coalescer->expects($this->exactly(2))
			->method('shouldDispatch')
			->with(
				$this->callback(static fn (CoalesceBucket $bucket): bool => $bucket->ruleId === 'rule-1' && $bucket->recipient === 'bob'),
				$override
			)
			->willReturnOnConsecutiveCalls(true, false);
		$throttle = new DispatchThrottle(coalescer: $coalescer);

		$this->assertTrue($throttle->coalesceAllows($this->firing(coalesce: $override), 'bob'));
		$this->assertFalse($throttle->coalesceAllows($this->firing(coalesce: $override), 'bob'));
	}

	public function testTheTwoGatesAreIndependent(): void {
		$limiter = $this->createMock(RateLimiter::class);
		$limiter->expects($this->never())->method('tryConsume');
		$throttle = new DispatchThrottle(rateLimiter: $limiter);

		$this->assertTrue($throttle->coalesceAllows($this->firing(), 'alice'));
	}
}
