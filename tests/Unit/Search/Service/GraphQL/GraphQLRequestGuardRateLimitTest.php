<?php

/**
 * Unit tests for GraphQLRequestGuard's counting rate limit (the APCu path).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Search\Service\GraphQL
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Service\GraphQL;

use GraphQL\Error\Error;
use OCA\OpenRegister\Search\Service\GraphQL\GraphQLRequestGuard;
use OCP\IAppConfig;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * With APCu available the guard counts requests per signed-in user, else per address,
 * and refuses with a RATE_LIMITED error once the window's limit is reached.
 */
#[CoversClass(GraphQLRequestGuard::class)]
final class GraphQLRequestGuardRateLimitTest extends TestCase {

	protected function setUp(): void {
		if (function_exists('apcu_enabled') === false || apcu_enabled() === false) {
			$this->markTestSkipped('APCu is not enabled here (run with -d apc.enable_cli=1); GraphQLRequestGuardTest covers the path without it.');
		}

		// Only the guard's own counters: other tests may keep their own APCu entries.
		apcu_delete(new \APCUIterator('/^openregister_graphql_rate_/'));
	}//end setUp()

	/**
	 * A guard with a request limit over a caller.
	 *
	 * @param string      $limit  The graphql_rate_limit setting.
	 * @param string|null $uid    The signed-in user, or null.
	 * @param string      $remote The caller's address.
	 *
	 * @return GraphQLRequestGuard
	 */
	private function guard(string $limit, ?string $uid = null, string $remote = ''): GraphQLRequestGuard {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => match ($key) {
				'graphql_rate_limit' => $limit,
				default => $default,
			}
		);

		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$request = $this->createMock(IRequest::class);
		$request->method('getRemoteAddress')->willReturn($remote);

		return new GraphQLRequestGuard(appConfig: $config, userSession: $session, request: $request);
	}//end guard()

	/**
	 * Run checkRateLimit and return the refusal, or null when it passed.
	 *
	 * @param GraphQLRequestGuard $guard The guard.
	 *
	 * @return Error|null
	 */
	private function attemptCall(GraphQLRequestGuard $guard): ?Error {
		try {
			$guard->checkRateLimit();
		} catch (Error $error) {
			return $error;
		}

		return null;
	}//end attemptCall()

	public function testASignedInUserIsCountedUnderASanitisedKeyAndRefusedAtTheLimit(): void {
		$guard = $this->guard(limit: '2', uid: 'anna@example.org', remote: '203.0.113.7');

		$this->assertNull($this->attemptCall($guard));
		$this->assertSame(1, apcu_fetch('openregister_graphql_rate_user_anna_example_org'));
		$this->assertFalse(apcu_exists('openregister_graphql_rate_ip_203.0.113.7'), 'a signed-in user is not counted by address');

		$this->assertNull($this->attemptCall($guard));
		$this->assertSame(2, apcu_fetch('openregister_graphql_rate_user_anna_example_org'));

		$refusal = $this->attemptCall($guard);
		$this->assertInstanceOf(Error::class, $refusal);
		$this->assertSame('Rate limit exceeded. Retry after 1 seconds.', $refusal->getMessage());
		$this->assertSame(['code' => 'RATE_LIMITED', 'retryAfter' => 1], $refusal->getExtensions());
	}//end testASignedInUserIsCountedUnderASanitisedKeyAndRefusedAtTheLimit()

	public function testTheRetryDelayDoublesAndStopsAtThirtyTwoSeconds(): void {
		apcu_store('openregister_graphql_rate_user_bob', 3, 60);
		$this->assertSame(['code' => 'RATE_LIMITED', 'retryAfter' => 4], $this->attemptCall($this->guard(limit: '1', uid: 'bob'))->getExtensions());

		apcu_store('openregister_graphql_rate_user_bob', 50, 60);
		$this->assertSame(['code' => 'RATE_LIMITED', 'retryAfter' => 32], $this->attemptCall($this->guard(limit: '1', uid: 'bob'))->getExtensions());
	}//end testTheRetryDelayDoublesAndStopsAtThirtyTwoSeconds()

	public function testAnAnonymousCallerIsCountedByAddress(): void {
		$guard = $this->guard(limit: '1', remote: '2001:db8::1');

		$this->assertNull($this->attemptCall($guard));
		$this->assertSame(1, apcu_fetch('openregister_graphql_rate_ip_2001_db8__1'));
		$this->assertInstanceOf(Error::class, $this->attemptCall($guard));
	}//end testAnAnonymousCallerIsCountedByAddress()

	public function testACallerWithoutUserOrAddressIsNotCounted(): void {
		$guard = $this->guard(limit: '1');

		$this->assertNull($this->attemptCall($guard));
		$this->assertNull($this->attemptCall($guard));
		$this->assertSame([], iterator_to_array(new \APCUIterator('/^openregister_graphql_rate_/')));
	}//end testACallerWithoutUserOrAddressIsNotCounted()

	public function testTheHundredthRequestPassesAndTheNextIsRefused(): void {
		apcu_store('openregister_graphql_rate_user_carol', 99, 60);
		$guard = $this->guard(limit: '100', uid: 'carol');
		$this->assertNull($this->attemptCall($guard));
		$this->assertInstanceOf(Error::class, $this->attemptCall($guard));
	}//end testTheHundredthRequestPassesAndTheNextIsRefused()
}//end class
