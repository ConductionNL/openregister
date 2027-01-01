<?php

/**
 * AuthRateLimitExceededExceptionTest: the refusal an exceeded authentication rate limit raises.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-rate-limiting-must-protect-against-brute-force-attacks-and-api-abuse
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Middleware;

use Exception;
use OCA\OpenRegister\Middleware\AuthRateLimitExceededException;
use OCP\AppFramework\Http;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AuthRateLimitExceededException::class)]
class AuthRateLimitExceededExceptionTest extends TestCase {

	public function testItCarriesTheMessageAndTheTooManyRequestsCode(): void {
		$exception = new AuthRateLimitExceededException(message: 'Too many attempts');

		$this->assertSame('Too many attempts', $exception->getMessage());
		$this->assertSame(Http::STATUS_TOO_MANY_REQUESTS, $exception->getCode());
		$this->assertInstanceOf(Exception::class, $exception);
	}//end testItCarriesTheMessageAndTheTooManyRequestsCode()

	public function testItReportsWhenTheLockoutEnds(): void {
		$exception = new AuthRateLimitExceededException(message: 'Locked', lockoutUntil: 1798750000);

		$this->assertSame(1798750000, $exception->getLockoutUntil());
	}//end testItReportsWhenTheLockoutEnds()

	public function testTheLockoutEndIsZeroWhenUnknown(): void {
		$exception = new AuthRateLimitExceededException(message: 'Locked');

		$this->assertSame(0, $exception->getLockoutUntil());
	}//end testTheLockoutEndIsZeroWhenUnknown()
}//end class
