<?php

/**
 * Golden test: what SecurityService allows and refuses, and the trace it leaves.
 *
 * Pins, on the code as it was before the A21 refactor, every allowed AND
 * refused outcome of the inbound-auth rate limit, the order of the cache
 * reads and writes behind it, the security events it logs and at which
 * level, the administrator reset, and the URL checks. A refactor that keeps
 * this green has not changed what is allowed or refused.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Service\FailedAttempt;
use OCA\OpenRegister\Service\Hardening\HardeningPolicy;
use OCA\OpenRegister\Service\SecurityService;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\OpenRegister\Service\SecurityService
 * @uses \OCA\OpenRegister\Service\AuthFailureRun
 * @uses \OCA\OpenRegister\Service\FailedAttempt
 * @uses \OCA\OpenRegister\Service\Security\OutboundAddressGuard
 * @uses \OCA\OpenRegister\Service\Security\SafeFetchUrl
 */
final class SecurityServiceGoldenTest extends TestCase {

	/**
	 * Far-future lockout timestamp: always active, never time-dependent.
	 */
	private const FOREVER = PHP_INT_MAX;

	/**
	 * Cache contents.
	 *
	 * @var array<string, mixed>
	 */
	private array $store = [];

	/**
	 * Every cache call, in order: [op, key, value?, ttl?].
	 *
	 * @var list<array<int, mixed>>
	 */
	private array $trace = [];

	/**
	 * Every log call, in order: [level, message, context without file/line/timestamp].
	 *
	 * @var list<array<int, mixed>>
	 */
	private array $logs = [];

	/**
	 * The service under test.
	 *
	 * @var SecurityService
	 */
	private SecurityService $service;

	/**
	 * Build the service over an in-memory cache and a recording logger.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturnCallback(function (string $key) {
			$this->trace[] = ['get', $key];
			return $this->store[$key] ?? null;
		});
		$cache->method('set')->willReturnCallback(function (string $key, $value, int $ttl = 0) {
			$this->trace[] = ['set', $key, $value, $ttl];
			$this->store[$key] = $value;
			return true;
		});
		$cache->method('remove')->willReturnCallback(function (string $key) {
			$this->trace[] = ['remove', $key];
			unset($this->store[$key]);
			return true;
		});
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('createDistributed')->willReturn($cache);

		$logger = $this->createMock(LoggerInterface::class);
		foreach (['warning', 'info'] as $level) {
			$logger->method($level)->willReturnCallback(function ($message, array $context = []) use ($level) {
				unset($context['file'], $context['line'], $context['timestamp']);
				$this->logs[] = [$level, $message, $context];
			});
		}

		$policy = $this->createMock(HardeningPolicy::class);
		$policy->method('authRateLimit')->willReturn(
			['attemptsPerIdentity' => 3, 'attemptsPerAddress' => 10, 'windowSeconds' => 300, 'lockoutSeconds' => 600]
		);

		$this->service = new SecurityService($factory, $logger, $policy);
	}//end setUp()

	/**
	 * The inbound-auth lockout refuses while active and allows once expired.
	 *
	 * @return void
	 */
	public function testTheAuthLockoutRefusesWhileActive(): void {
		$this->store['openregister_auth_lockout_anonymous_1.2.3.4'] = self::FOREVER;
		$this->assertSame(
			[
				'allowed' => false,
				'lockout_until' => self::FOREVER,
				'reason' => 'Too many failed authentication attempts. Please wait before trying again.',
			],
			$this->service->checkAuthRateLimit('', '1.2.3.4')
		);
		$this->store['openregister_auth_lockout_anonymous_1.2.3.4'] = 1;
		$this->assertSame(['allowed' => true], $this->service->checkAuthRateLimit('', '1.2.3.4'));
		$this->assertSame(['allowed' => true], $this->service->checkAuthRateLimit('tok', '1.2.3.4'));
	}//end testTheAuthLockoutRefusesWhileActive()

	/**
	 * An inbound-auth failure below the ceiling counts without locking out.
	 *
	 * @return void
	 */
	public function testAnAuthFailureBelowTheCeilingCountsOnly(): void {
		$this->service->recordFailedAuthAttempt(new FailedAttempt('tok', '1.2.3.4', 'inbound_auth_failed'));
		$this->assertSame(
			[
				['get', 'openregister_auth_attempts_tok_1.2.3.4'],
				['set', 'openregister_auth_attempts_tok_1.2.3.4', 1, 300],
				['get', 'openregister_auth_ip_attempts_1.2.3.4'],
				['set', 'openregister_auth_ip_attempts_1.2.3.4', 1, 300],
			],
			$this->trace
		);
		$this->assertSame(
			[[
				'info',
				'[SecurityService] Security event: failed_auth_attempt',
				['identity' => 'tok', 'ip_address' => '1.2.3.4', 'reason' => 'inbound_auth_failed', 'attempts' => 1, 'ip_attempts' => 1, 'lockout_triggered' => false, 'event' => 'failed_auth_attempt'],
			]],
			$this->logs
		);
	}//end testAnAuthFailureBelowTheCeilingCountsOnly()

	/**
	 * Crossing the per-identity ceiling locks the identity+address pair out.
	 *
	 * @return void
	 */
	public function testCrossingTheIdentityCeilingLocksOut(): void {
		$this->store['openregister_auth_attempts_tok_1.2.3.4'] = 2;
		$this->service->recordFailedAuthAttempt(new FailedAttempt('tok', '1.2.3.4', 'r'));
		$until = $this->store['openregister_auth_lockout_tok_1.2.3.4'];
		$this->assertSame(['set', 'openregister_auth_lockout_tok_1.2.3.4', $until, 600], $this->trace[4]);
		$this->assertSame(
			[
				'warning',
				'[SecurityService] Security event: auth_locked_out',
				['identity' => 'tok', 'ip_address' => '1.2.3.4', 'attempts' => 3, 'ip_attempts' => 1, 'lockout_until' => $until, 'event' => 'auth_locked_out'],
			],
			$this->logs[0]
		);
		$this->assertTrue($this->logs[1][2]['lockout_triggered']);
	}//end testCrossingTheIdentityCeilingLocksOut()

	/**
	 * Crossing the per-address ceiling locks the pair out too.
	 *
	 * @return void
	 */
	public function testCrossingTheAddressCeilingLocksOut(): void {
		$this->store['openregister_auth_ip_attempts_1.2.3.4'] = 9;
		$this->service->recordFailedAuthAttempt(new FailedAttempt('other', '1.2.3.4', 'inbound_auth_failed'));
		$this->assertArrayHasKey('openregister_auth_lockout_other_1.2.3.4', $this->store);
		$this->assertSame(
			['remove', 'openregister_auth_attempts_other_1.2.3.4'],
			$this->traceOf(fn () => $this->service->recordSuccessfulAuth('other', '1.2.3.4'))[0]
		);
	}//end testCrossingTheAddressCeilingLocksOut()

	/**
	 * Clearing user and IP limits removes their keys and logs at info.
	 *
	 * @return void
	 */
	public function testClearingLimitsRemovesTheirKeys(): void {
		$this->service->clearIpRateLimits('1.2.3.4');
		$this->service->clearUserRateLimits('bob');
		$this->assertSame(
			[
				['remove', 'openregister_ip_attempts_1.2.3.4'],
				['remove', 'openregister_ip_lockout_1.2.3.4'],
				['remove', 'openregister_login_attempts_bob'],
				['remove', 'openregister_user_lockout_bob'],
			],
			$this->trace
		);
		$this->assertSame(['ip_rate_limits_cleared', 'user_rate_limits_cleared'], array_map(static fn (array $l): string => $l[2]['event'], $this->logs));
	}//end testClearingLimitsRemovesTheirKeys()

	/**
	 * The fetch guard refuses malformed, non-http and internal-address URLs without DNS.
	 *
	 * @return void
	 */
	public function testAssertSafeFetchUrlRefusals(): void {
		$cases = [
			'not a url'               => 'Invalid URL.',
			'/relative/path'          => 'Invalid URL.',
			'ftp://example.org/x'     => 'Only http and https URLs are allowed.',
			'http://127.0.0.1/x'      => 'URL resolves to a non-public address and cannot be fetched.',
			'https://[::1]/x'         => 'URL resolves to a non-public address and cannot be fetched.',
			'HTTP://10.1.2.3/'        => 'URL resolves to a non-public address and cannot be fetched.',
		];
		foreach ($cases as $url => $message) {
			try {
				SecurityService::assertSafeFetchUrl($url);
				$this->fail($url . ' was allowed');
			} catch (InvalidArgumentException $e) {
				$this->assertSame($message, $e->getMessage(), $url);
			}
		}

		SecurityService::assertSafeFetchUrl('https://93.184.216.34/ok');
		$this->addToAssertionCount(1);
	}//end testAssertSafeFetchUrlRefusals()

	/**
	 * The cache trace one call leaves.
	 *
	 * @param callable $call The call.
	 *
	 * @return list<array<int, mixed>>
	 */
	private function traceOf(callable $call): array {
		$this->trace = [];
		$call();
		return $this->trace;
	}//end traceOf()
}//end class
