<?php

/**
 * ObjectReadRateLimit::refusal: a batch read counts against the list route's user rate limit.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use Exception;
use OCA\OpenRegister\Controller\ObjectsController;
use OCA\OpenRegister\Controller\Support\ObjectReadRateLimit;
use OCP\IUser;
use OCP\Security\RateLimiting\ILimiter;
use OCP\Security\RateLimiting\IRateLimitExceededException;
use PHPUnit\Framework\TestCase;

/**
 * Anonymous callers are not counted here; a signed-in caller is counted with the index route's own limit and period.
 *
 * @covers \OCA\OpenRegister\Controller\Support\ObjectReadRateLimit
 */
class ObjectReadRateLimitTest extends TestCase {
	public function testAnAnonymousCallerIsNotCounted(): void {
		$limiter = $this->createMock(ILimiter::class);
		$limiter->expects($this->never())->method('registerUserRequest');
		$this->assertNull((new ObjectReadRateLimit($limiter, null))->refusal());
	}

	public function testASignedInCallerIsCountedWithTheIndexLimit(): void {
		$user    = $this->createMock(IUser::class);
		$limit   = ObjectReadRateLimit::indexUserRateLimit();
		$limiter = $this->createMock(ILimiter::class);
		$limiter->expects($this->once())->method('registerUserRequest')
			->with(ObjectsController::class.'::index', $limit->getLimit(), $limit->getPeriod(), $user);

		$this->assertNull((new ObjectReadRateLimit($limiter, $user))->refusal());
	}

	public function testACallerOverTheLimitIsRefused429(): void {
		$limiter = $this->createMock(ILimiter::class);
		$limiter->method('registerUserRequest')->willThrowException(
			new class('too many') extends Exception implements IRateLimitExceededException {
			}
		);

		$response = (new ObjectReadRateLimit($limiter, $this->createMock(IUser::class)))->refusal();
		$this->assertSame(429, $response->getStatus());
		$this->assertSame(['message' => 'Rate limit exceeded'], $response->getData());
	}
}
