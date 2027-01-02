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

use OCA\OpenRegister\Controller\ObjectsController;
use OCA\OpenRegister\Controller\Support\ObjectReadRateLimit;
use OCP\IUser;
use OCP\Security\RateLimiting\ILimiter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Anonymous callers are not counted here; a signed-in caller is counted with the index route's own limit and period,
 * and not at all while index() declares no user limit (it declares one again since 23 Dec 2026, gate 82).
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\ObjectReadRateLimit::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class ObjectReadRateLimitTest extends TestCase {
	public function testAnAnonymousCallerIsNotCounted(): void {
		$limiter = $this->createMock(ILimiter::class);
		$limiter->expects($this->never())->method('registerUserRequest');
		$this->assertNull((new ObjectReadRateLimit($limiter, null))->refusal());
	}

	public function testASignedInCallerIsCountedWithTheIndexRoutesLimit(): void {
		$limit = ObjectReadRateLimit::indexUserRateLimit();
		$this->assertNotNull($limit);
		$user = $this->createMock(IUser::class);
		$limiter = $this->createMock(ILimiter::class);
		$limiter->expects($this->once())->method('registerUserRequest')->with(
			ObjectsController::class . '::index',
			$limit->getLimit(),
			$limit->getPeriod(),
			$user
		);

		$this->assertNull((new ObjectReadRateLimit($limiter, $user))->refusal());
	}
}
