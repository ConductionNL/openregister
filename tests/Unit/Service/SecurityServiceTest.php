<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\FailedAttempt;
use OCA\OpenRegister\Service\Hardening\HardeningPolicy;
use OCA\OpenRegister\Service\SecurityService;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class SecurityServiceTest extends TestCase {
	private SecurityService $service;
	private ICache&MockObject $cache;
	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		$this->cache = $this->createMock(ICache::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$cacheFactory = $this->createMock(ICacheFactory::class);
		$cacheFactory->method('createDistributed')->willReturn($this->cache);

		$this->service = new SecurityService($cacheFactory, $this->logger, $this->policy());
	}

	/**
	 * A hardening policy over an app configuration that stores the values given.
	 *
	 * @param array<string, int> $stored The administered overrides.
	 *
	 * @return HardeningPolicy The policy.
	 */
	private function policy(array $stored = []): HardeningPolicy {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueInt')->willReturnCallback(
			static fn (string $app, string $key, int $default): int => ($stored[$key] ?? $default)
		);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default): string => $default
		);

		return new HardeningPolicy($appConfig);
	}

	/**
	 * A service whose inbound ceiling has been administered.
	 *
	 * @param array<string, int> $stored The administered overrides.
	 *
	 * @return SecurityService The service.
	 */
	private function serviceWith(array $stored): SecurityService {
		$cacheFactory = $this->createMock(ICacheFactory::class);
		$cacheFactory->method('createDistributed')->willReturn($this->cache);

		return new SecurityService($cacheFactory, $this->logger, $this->policy($stored));
	}

	// ── checkLoginRateLimit ──

	public function testCheckLoginRateLimitAllowsWhenNoAttempts(): void {
		$this->cache->method('get')->willReturn(null);

		$result = $this->service->checkLoginRateLimit('user1', '1.2.3.4');

		$this->assertTrue($result['allowed']);
	}

	public function testCheckLoginRateLimitBlocksLockedOutUser(): void {
		// User lockout returns future timestamp.
		$this->cache->method('get')->willReturnCallback(function (string $key) {
			if (str_contains($key, 'user_lockout')) {
				return time() + 3600;
			}
			return null;
		});

		$result = $this->service->checkLoginRateLimit('user1', '1.2.3.4');

		$this->assertFalse($result['allowed']);
		$this->assertArrayHasKey('lockout_until', $result);
	}

	public function testCheckLoginRateLimitBlocksLockedOutIp(): void {
		$this->cache->method('get')->willReturnCallback(function (string $key) {
			if (str_contains($key, 'ip_lockout')) {
				return time() + 3600;
			}
			return null;
		});

		$result = $this->service->checkLoginRateLimit('user1', '1.2.3.4');

		$this->assertFalse($result['allowed']);
		$this->assertStringContainsString('IP address', $result['reason']);
	}

	public function testCheckLoginRateLimitBlocksWhenTooManyAttempts(): void {
		$this->cache->method('get')->willReturnCallback(function (string $key) {
			if (str_contains($key, 'login_attempts')) {
				return 5;
			}
			if (str_contains($key, 'ip_attempts')) {
				return 0;
			}
			return null;
		});

		$result = $this->service->checkLoginRateLimit('user1', '1.2.3.4');

		$this->assertFalse($result['allowed']);
		$this->assertArrayHasKey('delay', $result);
	}

	public function testCheckLoginRateLimitAllowsExpiredLockout(): void {
		$this->cache->method('get')->willReturnCallback(function (string $key) {
			if (str_contains($key, 'user_lockout')) {
				return time() - 1; // Expired.
			}
			return null;
		});

		$result = $this->service->checkLoginRateLimit('user1', '1.2.3.4');

		$this->assertTrue($result['allowed']);
	}

	// ── recordFailedLoginAttempt ──

	public function testRecordFailedLoginAttemptIncrementsCounter(): void {
		$this->cache->method('get')->willReturn(0);
		$this->cache->expects($this->atLeastOnce())->method('set');

		$this->service->recordFailedLoginAttempt(new FailedAttempt('user1', '1.2.3.4', 'invalid_credentials'));
	}

	public function testRecordFailedLoginAttemptLocksOutAfterThreshold(): void {
		// Return 4 (will become 5, triggering lockout).
		$this->cache->method('get')->willReturn(4);

		$setCalls = [];
		$this->cache->method('set')->willReturnCallback(function ($key, $value, $ttl) use (&$setCalls) {
			$setCalls[] = $key;
		});

		$this->service->recordFailedLoginAttempt(new FailedAttempt('user1', '1.2.3.4', 'invalid_credentials'));

		// Should set both user lockout and ip lockout.
		$lockoutKeys = array_filter($setCalls, fn ($k) => str_contains($k, 'lockout'));
		$this->assertNotEmpty($lockoutKeys);
	}

	// ── recordSuccessfulLogin ──

	public function testRecordSuccessfulLoginClearsRateLimits(): void {
		$removedKeys = [];
		$this->cache->method('remove')->willReturnCallback(function ($key) use (&$removedKeys) {
			$removedKeys[] = $key;
			return true;
		});

		$this->service->recordSuccessfulLogin('user1', '1.2.3.4');

		// Should remove at least user attempts, user lockout, ip attempts, ip lockout, progressive delay.
		$this->assertGreaterThanOrEqual(5, count($removedKeys));
	}

	// ── clearIpRateLimits ──

	public function testClearIpRateLimitsRemovesIpKeys(): void {
		$removedKeys = [];
		$this->cache->method('remove')->willReturnCallback(function ($key) use (&$removedKeys) {
			$removedKeys[] = $key;
			return true;
		});

		$this->service->clearIpRateLimits('1.2.3.4');

		$this->assertCount(2, $removedKeys);
	}

	// ── clearUserRateLimits ──

	public function testClearUserRateLimitsRemovesUserKeys(): void {
		$removedKeys = [];
		$this->cache->method('remove')->willReturnCallback(function ($key) use (&$removedKeys) {
			$removedKeys[] = $key;
			return true;
		});

		$this->service->clearUserRateLimits('user1');

		$this->assertCount(2, $removedKeys);
	}

	// ── sanitizeInput ──

	public function testSanitizeInputTrimsStrings(): void {
		$this->assertSame('hello', $this->service->sanitizeInput('  hello  '));
	}

	public function testSanitizeInputTruncatesLongStrings(): void {
		$longString = str_repeat('a', 300);
		$result = $this->service->sanitizeInput($longString, 10);
		$this->assertSame(10, strlen($result));
	}

	public function testSanitizeInputRemovesNullBytes(): void {
		$result = $this->service->sanitizeInput("hel\0lo");
		$this->assertStringNotContainsString("\0", $result);
	}

	public function testSanitizeInputEscapesHtml(): void {
		$result = $this->service->sanitizeInput('<b>bold</b>');
		$this->assertStringNotContainsString('<b>', $result);
	}

	public function testSanitizeInputReturnsNonStringsUnchanged(): void {
		$this->assertSame(42, $this->service->sanitizeInput(42));
		$this->assertNull($this->service->sanitizeInput(null));
		$this->assertTrue($this->service->sanitizeInput(true));
	}

	public function testSanitizeInputProcessesArraysRecursively(): void {
		$result = $this->service->sanitizeInput(['  hello  ', '<script>alert(1)</script>']);
		$this->assertIsArray($result);
		$this->assertSame('hello', $result[0]);
	}

	// ── validateLoginCredentials ──

	public function testValidateLoginCredentialsRejectsEmptyUsername(): void {
		$result = $this->service->validateLoginCredentials(['username' => '', 'password' => 'pass']);
		$this->assertFalse($result['valid']);
	}

	public function testValidateLoginCredentialsRejectsEmptyPassword(): void {
		$result = $this->service->validateLoginCredentials(['username' => 'user', 'password' => '']);
		$this->assertFalse($result['valid']);
	}

	public function testValidateLoginCredentialsRejectsShortUsername(): void {
		$result = $this->service->validateLoginCredentials(['username' => 'a', 'password' => 'password123']);
		$this->assertFalse($result['valid']);
	}

	public function testValidateLoginCredentialsRejectsInvalidChars(): void {
		// The sanitizer escapes < and > before the regex check runs,
		// so use / which survives sanitization and matches the regex.
		$result = $this->service->validateLoginCredentials(['username' => 'user/name', 'password' => 'password123']);
		$this->assertFalse($result['valid']);
	}

	public function testValidateLoginCredentialsRejectsTooLongPassword(): void {
		$result = $this->service->validateLoginCredentials([
			'username' => 'validuser',
			'password' => str_repeat('a', 1001),
		]);
		$this->assertFalse($result['valid']);
	}

	public function testValidateLoginCredentialsAcceptsValidInput(): void {
		$result = $this->service->validateLoginCredentials([
			'username' => 'validuser',
			'password' => 'password123',
		]);
		$this->assertTrue($result['valid']);
		$this->assertSame('validuser', $result['credentials']['username']);
	}

	// ── addSecurityHeaders ──

	public function testAddSecurityHeadersReturnsResponse(): void {
		// JSONResponse requires OC class in unit tests, so we use a mock.
		$response = $this->createMock(JSONResponse::class);
		$headerCount = 0;
		$response->method('addHeader')->willReturnCallback(
			function () use ($response, &$headerCount) {
				$headerCount++;
				return $response;
			}
		);

		$result = $this->service->addSecurityHeaders($response);
		$this->assertSame($response, $result);
		// Should add at least 5 security headers.
		$this->assertGreaterThanOrEqual(5, $headerCount);
	}

	// ── getClientIpAddress ──

	public function testGetClientIpAddressReturnsRemoteAddress(): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getRemoteAddress')->willReturn('192.168.1.1');
		$request->method('getHeader')->willReturn('');

		$result = $this->service->getClientIpAddress($request);
		$this->assertSame('192.168.1.1', $result);
	}

	public function testGetClientIpAddressIgnoresSpoofedForwardedHeader(): void {
		// SEC-SVC-11: client-supplied forwarding headers (X-Forwarded-For,
		// X-Real-IP, CF-Connecting-IP) are no longer trusted. The resolver must
		// defer to IRequest::getRemoteAddress(), which is trusted-proxy aware,
		// so a spoofed CF-Connecting-IP cannot bypass per-IP rate limiting.
		$request = $this->createMock(IRequest::class);
		$request->method('getRemoteAddress')->willReturn('192.168.1.1');
		$request->method('getHeader')->willReturnCallback(function (string $header) {
			if ($header === 'HTTP_CF_CONNECTING_IP') {
				return '8.8.8.8';
			}
			return '';
		});

		$result = $this->service->getClientIpAddress($request);
		// The spoofed 8.8.8.8 must be ignored; the platform remote address wins.
		$this->assertSame('192.168.1.1', $result);
	}

	public function testGetClientIpAddressIgnoresPrivateForwardedIps(): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getRemoteAddress')->willReturn('10.0.0.1');
		$request->method('getHeader')->willReturnCallback(function (string $header) {
			if ($header === 'HTTP_X_FORWARDED_FOR') {
				return '192.168.1.100';
			}
			return '';
		});

		$result = $this->service->getClientIpAddress($request);
		// Private IP in forwarded header is rejected, falls back to remote address.
		$this->assertSame('10.0.0.1', $result);
	}

	// ── getTrustedClientIpAddress (issue #1834 item 3) ──

	public function testGetTrustedClientIpAddressUsesPlatformRemoteAddress(): void {
		$request = $this->createMock(IRequest::class);
		// Even if a spoofed forwarding header is present, the trusted resolver
		// must defer entirely to getRemoteAddress() (which is trusted-proxy aware).
		$request->method('getRemoteAddress')->willReturn('203.0.113.7');
		$request->expects($this->never())->method('getHeader');

		$result = $this->service->getTrustedClientIpAddress($request);
		$this->assertSame('203.0.113.7', $result);
	}

	// ── checkAuthRateLimit (issue #1834 item 1 + 2) ──

	public function testCheckAuthRateLimitAllowsWhenNoLockout(): void {
		$this->cache->method('get')->willReturn(null);

		$result = $this->service->checkAuthRateLimit('user1', '1.2.3.4');

		$this->assertTrue($result['allowed']);
	}

	public function testCheckAuthRateLimitBlocksLockedOutCompositeKey(): void {
		$this->cache->method('get')->willReturnCallback(function (string $key) {
			if (str_contains($key, 'auth_lockout')) {
				return time() + 900;
			}
			return null;
		});

		$result = $this->service->checkAuthRateLimit('user1', '1.2.3.4');

		$this->assertFalse($result['allowed']);
		$this->assertArrayHasKey('lockout_until', $result);
	}

	public function testCheckAuthRateLimitAllowsExpiredLockout(): void {
		$this->cache->method('get')->willReturnCallback(function (string $key) {
			if (str_contains($key, 'auth_lockout')) {
				return time() - 1;
			}
			return null;
		});

		$result = $this->service->checkAuthRateLimit('user1', '1.2.3.4');

		$this->assertTrue($result['allowed']);
	}

	public function testCheckAuthRateLimitIsolatesCompositeKeysPerIdentity(): void {
		// A lockout set for user1@ip must NOT be returned for user2@ip
		// (shared-IP isolation — issue #1834 item 2). The composite key
		// includes the sanitized identity, so a key built for a different
		// identity simply won't match the lockout entry.
		$this->cache->method('get')->willReturnCallback(function (string $key) {
			// Only user1's composite lockout exists.
			if (str_contains($key, 'auth_lockout') && str_contains($key, 'user1')) {
				return time() + 900;
			}
			return null;
		});

		$this->assertFalse($this->service->checkAuthRateLimit('user1', '1.2.3.4')['allowed']);
		$this->assertTrue($this->service->checkAuthRateLimit('user2', '1.2.3.4')['allowed']);
	}

	// ── recordFailedAuthAttempt ──

	public function testRecordFailedAuthAttemptIncrementsCounters(): void {
		$this->cache->method('get')->willReturn(0);
		$setCalls = [];
		$this->cache->method('set')->willReturnCallback(function ($key) use (&$setCalls) {
			$setCalls[] = $key;
		});

		$this->service->recordFailedAuthAttempt(new FailedAttempt('user1', '1.2.3.4', 'inbound_auth_failed'));

		// Both the composite and per-IP counters are written.
		$this->assertNotEmpty(array_filter($setCalls, fn ($k) => str_contains($k, 'auth_attempts')));
		$this->assertNotEmpty(array_filter($setCalls, fn ($k) => str_contains($k, 'auth_ip_attempts')));
	}

	public function testRecordFailedAuthAttemptLocksOutAtCompositeThreshold(): void {
		// 19 -> becomes 20, crossing AUTH_RATE_LIMIT_ATTEMPTS.
		$this->cache->method('get')->willReturnCallback(function (string $key) {
			if (str_contains($key, 'auth_attempts') && str_contains($key, 'auth_ip_attempts') === false) {
				return 19;
			}
			return 0;
		});

		$setCalls = [];
		$this->cache->method('set')->willReturnCallback(function ($key) use (&$setCalls) {
			$setCalls[] = $key;
		});

		$this->service->recordFailedAuthAttempt(new FailedAttempt('user1', '1.2.3.4', 'inbound_auth_failed'));

		$this->assertNotEmpty(array_filter($setCalls, fn ($k) => str_contains($k, 'auth_lockout')));
	}

	public function testRecordFailedAuthAttemptDoesNotLockBelowThreshold(): void {
		$this->cache->method('get')->willReturn(1);

		$setCalls = [];
		$this->cache->method('set')->willReturnCallback(function ($key) use (&$setCalls) {
			$setCalls[] = $key;
		});

		$this->service->recordFailedAuthAttempt(new FailedAttempt('user1', '1.2.3.4', 'inbound_auth_failed'));

		$this->assertEmpty(array_filter($setCalls, fn ($k) => str_contains($k, 'auth_lockout')));
	}

	// ── recordSuccessfulAuth ──

	public function testRecordSuccessfulAuthClearsCompositeCounters(): void {
		$removedKeys = [];
		$this->cache->method('remove')->willReturnCallback(function ($key) use (&$removedKeys) {
			$removedKeys[] = $key;
			return true;
		});

		$this->service->recordSuccessfulAuth('user1', '1.2.3.4');

		// Clears the composite attempts + composite lockout.
		$this->assertCount(2, $removedKeys);
		$this->assertNotEmpty(array_filter($removedKeys, fn ($k) => str_contains($k, 'auth_attempts')));
		$this->assertNotEmpty(array_filter($removedKeys, fn ($k) => str_contains($k, 'auth_lockout')));
	}

	// -- the published ceiling is the enforced ceiling --

	public function testDescribeAuthRateLimitNamesTheShippedDefaults(): void {
		$described = $this->service->describeAuthRateLimit();

		$this->assertSame(20, $described['attemptsPerIdentity']);
		$this->assertSame(100, $described['attemptsPerAddress']);
		$this->assertSame(900, $described['windowSeconds']);
		$this->assertSame(900, $described['lockoutSeconds']);
	}

	public function testAnAdministeredCeilingIsBothPublishedAndEnforced(): void {
		$service = $this->serviceWith(
			[
				'hardening_auth_attempts_identity' => 3,
				'hardening_auth_lockout_seconds' => 1800,
			]
		);

		// Published.
		$this->assertSame(3, $service->describeAuthRateLimit()['attemptsPerIdentity']);
		$this->assertSame(1800, $service->describeAuthRateLimit()['lockoutSeconds']);

		// Enforced: the third failure crosses the administered ceiling of 3,
		// which the shipped default of 20 would have let through.
		$this->cache->method('get')->willReturnCallback(function (string $key) {
			if (str_contains($key, 'auth_attempts') && str_contains($key, 'auth_ip_attempts') === false) {
				return 2;
			}
			return 0;
		});

		$ttls = [];
		$this->cache->method('set')->willReturnCallback(function ($key, $value, $ttl = 0) use (&$ttls) {
			$ttls[$key] = $ttl;
		});

		$service->recordFailedAuthAttempt(new FailedAttempt('user1', '1.2.3.4', 'inbound_auth_failed'));

		$lockoutKeys = array_filter(array_keys($ttls), fn ($k) => str_contains($k, 'auth_lockout'));
		$this->assertNotEmpty($lockoutKeys, 'The administered ceiling of 3 did not lock the identity out.');
		$this->assertSame(1800, $ttls[array_values($lockoutKeys)[0]]);
	}

	/**
	 * Internal addresses in forms the fetch guard must refuse.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function internalFetchUrls(): array {
		return [
			'ipv4-mapped loopback'     => ['http://[::ffff:127.0.0.1]/data.json'],
			'ipv4-mapped metadata hex' => ['http://[::ffff:a9fe:a9fe]/latest/'],
			'ipv4-compatible private'  => ['http://[::10.0.0.1]/data.json'],
			'shared address space'     => ['http://100.64.0.1/data.json'],
			'benchmarking range'       => ['http://198.18.0.1/data.json'],
			'ietf protocol range'      => ['http://192.0.0.1/data.json'],
		];
	}

	/**
	 * The fetch guard refuses an internal address in any notation.
	 *
	 *
	 * @param string $url The URL to check.
	 *
	 * @return void
	 */
	#[DataProvider('internalFetchUrls')]
	public function testAssertSafeFetchUrlRefusesInternalAddressInAnyForm(string $url): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('non-public address');

		SecurityService::assertSafeFetchUrl($url);
	}

	/**
	 * A host that does not resolve is refused.
	 *
	 * @return void
	 */
	public function testAssertSafeFetchUrlRefusesAnUnresolvableHost(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('could not be resolved');

		SecurityService::assertSafeFetchUrl('https://no-such-host.invalid/data.json');
	}

	/**
	 * A public address literal passes.
	 *
	 * @return void
	 */
	public function testAssertSafeFetchUrlAcceptsAPublicAddress(): void {
		SecurityService::assertSafeFetchUrl('https://203.0.113.10/data.json');
		SecurityService::assertSafeFetchUrl('https://[2606:4700::1]/data.json');
		$this->addToAssertionCount(1);
	}
}
