<?php

/**
 * SecurityService
 *
 * Service for inbound-API brute-force protection and its administrator reset.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction.nl <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Kernel\Contracts\Core\RequestSecurityInterface;
use DateTime;
use OCA\OpenRegister\Kernel\Contracts\Core\AuthRateLimitCeilingInterface;
use OCA\OpenRegister\Service\Security\SafeFetchUrl;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Service for handling security measures
 *
 * Brute-force protection for the inbound API (identity + IP lockouts), the
 * administrator reset of stored lockouts, and the shared outbound-URL guard.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)
 * @SuppressWarnings(PHPMD.TooManyPublicMethods) SecurityService covers a single cohesive
 *   security domain (inbound-API brute-force protection and its administrator reset).
 *   Each method is consumed by RateLimitMiddleware or the security settings API.
 */
class SecurityService implements RateLimitResetInterface, InboundAuthRateLimitInterface, RequestSecurityInterface {

	/**
	 * Cache instance for storing rate limit data
	 *
	 * @var ICache
	 */
	private readonly ICache $cache;

	/**
	 * Logger for security events
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Cache key prefixes of the former interactive-login lockouts, which the
	 * administrator reset still clears.
	 */
	private const CACHE_PREFIX_LOGIN_ATTEMPTS = 'openregister_login_attempts_';
	private const CACHE_PREFIX_IP_ATTEMPTS = 'openregister_ip_attempts_';
	private const CACHE_PREFIX_USER_LOCKOUT = 'openregister_user_lockout_';
	private const CACHE_PREFIX_IP_LOCKOUT = 'openregister_ip_lockout_';

	/**
	 * Cache key prefixes for the inbound-API brute-force path.
	 *
	 * Kept separate from the interactive-login prefixes, so the two never
	 * shared counters.
	 */
	private const CACHE_PREFIX_AUTH_ATTEMPTS = 'openregister_auth_attempts_';
	private const CACHE_PREFIX_AUTH_IP_ATTEMPTS = 'openregister_auth_ip_attempts_';
	private const CACHE_PREFIX_AUTH_LOCKOUT = 'openregister_auth_lockout_';

	/**
	 * Security events logged as warnings; every other event is logged as info.
	 *
	 * @var list<string>
	 */
	private const WARNING_EVENTS = ['auth_locked_out'];

	/**
	 * Constructor for SecurityService
	 *
	 * @param ICacheFactory $cacheFactory Factory for creating cache instances
	 * @param LoggerInterface $logger Logger for security event logging
	 * @param AuthRateLimitCeilingInterface $hardeningPolicy Resolves the administered inbound-auth ceiling
	 */
	public function __construct(
		ICacheFactory $cacheFactory,
		LoggerInterface $logger,
		private readonly AuthRateLimitCeilingInterface $hardeningPolicy,
	) {
		$this->cache = $cacheFactory->createDistributed('openregister_security');
		$this->logger = $logger;
	}//end __construct()

	/**
	 * The inbound-API ceiling in force, defaults and administered overrides resolved.
	 *
	 * 🔴 EVERY READ OF THE INBOUND CEILING GOES THROUGH HERE. An administrator
	 * may tighten the four numbers, and the hardening report publishes what they
	 * set. A path that still read a constant would enforce a different number
	 * from the one the report shows, which is the one failure that makes a
	 * hardening report worse than none.
	 *
	 * @return array{attemptsPerIdentity: int, attemptsPerAddress: int, windowSeconds: int, lockoutSeconds: int} The ceiling.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-the-instance-reports-every-control-against-a-declared-floor-and-refuses-a-change-that-weakens-one-req-ihc-006
	 */
	private function authCeiling(): array {
		return $this->hardeningPolicy->authRateLimit();

	}//end authCeiling()

	/**
	 * Assert that a user-supplied URL is safe to fetch server-side (anti-SSRF).
	 *
	 * Validates scheme (http/https only) and resolves EVERY A and AAAA record
	 * for the host, rejecting the request if ANY resolved address is loopback,
	 * private (RFC-1918 / ULA), or reserved/link-local. This is the single
	 * shared guard that every server-side URL fetcher in the app MUST call
	 * before issuing a request (UploadService, FilePropertyHandler,
	 * ConfigurationController, GitHub/GitLab handlers, webhooks).
	 *
	 * Callers that follow redirects MUST re-validate every redirect target,
	 * or disable redirect following entirely, because this check is a
	 * point-in-time DNS resolution and does not pin the connection IP.
	 *
	 * @param string $url The user-supplied URL to validate.
	 *
	 * @return void
	 *
	 * @throws \InvalidArgumentException When the URL is malformed or resolves to a non-public address.
	 *
	 * @spec openspec/specs/apphost-store-plane/spec.md#requirement-every-outbound-registry-url-must-be-ssrf-guarded-and-must-not-follow-redirects
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) The check lives in SafeFetchUrl, a static helper.
	 */
	public static function assertSafeFetchUrl(string $url): void {
		SafeFetchUrl::assert(url: $url);
	}//end assertSafeFetchUrl()

	/**
	 * Add one attempt to a counter and return the new count.
	 *
	 * @param string $key The counter cache key.
	 * @param int    $ttl The counter window in seconds.
	 *
	 * @return mixed The count after this attempt.
	 */
	private function countAttempt(string $key, int $ttl): mixed {
		$attempts = (($this->cache->get($key) ?? 0) + 1);
		$this->cache->set($key, $attempts, $ttl);

		return $attempts;
	}//end countAttempt()

	/**
	 * Clear all rate limits for a specific IP address
	 *
	 * This method allows administrators to unblock an IP that has been
	 * temporarily blocked due to suspicious activity.
	 *
	 * @param string $ipAddress The IP address to unblock
	 *
	 * @return void
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-rate-limiting-must-protect-against-brute-force-attacks-and-api-abuse
	 */
	public function clearIpRateLimits(string $ipAddress): void {
		$ipAddress = $this->sanitizeForCacheKey(input: $ipAddress);

		$ipAttemptsKey = self::CACHE_PREFIX_IP_ATTEMPTS . $ipAddress;
		$this->cache->remove($ipAttemptsKey);

		$ipLockoutKey = self::CACHE_PREFIX_IP_LOCKOUT . $ipAddress;
		$this->cache->remove($ipLockoutKey);

		$this->logSecurityEvent(
			event: 'ip_rate_limits_cleared',
			context: ['ip_address' => $ipAddress]
		);
	}//end clearIpRateLimits()

	/**
	 * Clear all rate limits for a specific user
	 *
	 * This method allows administrators to unblock a user account that has been
	 * temporarily locked due to too many failed login attempts.
	 *
	 * @param string $username The username to unblock
	 *
	 * @return void
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-rate-limiting-must-protect-against-brute-force-attacks-and-api-abuse
	 */
	public function clearUserRateLimits(string $username): void {
		$username = $this->sanitizeForCacheKey(input: $username);

		$userAttemptsKey = self::CACHE_PREFIX_LOGIN_ATTEMPTS . $username;
		$this->cache->remove($userAttemptsKey);

		$userLockoutKey = self::CACHE_PREFIX_USER_LOCKOUT . $username;
		$this->cache->remove($userLockoutKey);

		$this->logSecurityEvent(
			event: 'user_rate_limits_cleared',
			context: ['username' => $username]
		);
	}//end clearUserRateLimits()

	/**
	 * Check whether an inbound-API authentication attempt is allowed.
	 *
	 * This powers the brute-force protection wired into the inbound auth
	 * middleware (issue #1834):
	 *
	 * - Lockout is keyed on a COMPOSITE (identity + IP) so a single bad
	 *   actor on a shared NAT/proxy IP cannot lock out, or reset the
	 *   counter of, other legitimate clients sharing that IP (issue #1834
	 *   item 2). A much higher per-IP ceiling is kept purely as a
	 *   coarse-grained backstop against a high-volume sprayer.
	 * - Thresholds are generous (see HardeningPolicy::CONTROLS) to avoid
	 *   locking out legitimate automated traffic.
	 *
	 * The caller (middleware) MUST fail OPEN: if this method throws, the
	 * request should be allowed through. A bug in the limiter must never
	 * deny service to every client.
	 *
	 * @param string $identity The authentication identity (username/token id) or '' if unknown
	 * @param string $ipAddress The trusted client IP address of the request
	 *
	 * @return array{allowed: bool, lockout_until?: int, reason?: string} Result
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-rate-limiting-must-protect-against-brute-force-attacks-and-api-abuse
	 */
	public function checkAuthRateLimit(string $identity, string $ipAddress): array {
		$compositeKey = $this->buildAuthCompositeKey(identity: $identity, ipAddress: $ipAddress);
		$ipAddress = $this->sanitizeForCacheKey(input: $ipAddress);

		// Composite (identity+IP) lockout — the primary, narrowly-scoped gate.
		$lockoutKey = self::CACHE_PREFIX_AUTH_LOCKOUT . $compositeKey;
		$lockoutUntil = $this->cache->get($lockoutKey);
		if ($lockoutUntil !== null && $lockoutUntil > time()) {
			return [
				'allowed' => false,
				'lockout_until' => $lockoutUntil,
				'reason' => 'Too many failed authentication attempts. Please wait before trying again.',
			];
		}

		return ['allowed' => true];
	}//end checkAuthRateLimit()

	/**
	 * The inbound-API authentication ceiling, as a published shape.
	 *
	 * Reads the very numbers {@see recordFailedAuthAttempt} applies, through
	 * {@see authCeiling()}, so the number an integrator reads out of the
	 * capabilities answer, the number the hardening report shows and the number
	 * that locks them out are one number. Publishing a separately-maintained
	 * copy is how a documented limit quietly stops describing the enforced one.
	 *
	 * Safe to read without a session: it names a ceiling, not a secret, and a
	 * client that knows the ceiling is a client that can back off before
	 * hitting it.
	 *
	 * @return array<string, int> The attempt ceilings, window and lockout, in seconds.
	 *
	 * @spec openspec/specs/api-surface-governance/spec.md
	 */
	public function describeAuthRateLimit(): array {
		return $this->authCeiling();
	}//end describeAuthRateLimit()

	/**
	 * Record a failed inbound-API authentication attempt.
	 *
	 * Increments the composite (identity+IP) counter and a coarse per-IP
	 * counter, applying a lockout when either threshold is crossed. Callers
	 * (the middleware) MUST swallow any exception this throws (fail-open).
	 *
	 * @param FailedAttempt $attempt The identity ('' when unknown), trusted client address and failure reason.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-rate-limiting-must-protect-against-brute-force-attacks-and-api-abuse
	 */
	public function recordFailedAuthAttempt(FailedAttempt $attempt): void {
		$run = new AuthFailureRun(
			compositeKey: $this->buildAuthCompositeKey(identity: $attempt->subject, ipAddress: $attempt->ipAddress),
			who: ['identity' => $attempt->subject, 'ip_address' => $this->sanitizeForCacheKey(input: $attempt->ipAddress)],
			ceiling: $this->authCeiling()
		);

		// Composite (identity+IP) counter — primary gate; coarse per-IP counter — high-ceiling backstop only.
		$counts = [
			'attempts'    => $this->countAttempt(key: self::CACHE_PREFIX_AUTH_ATTEMPTS . $run->compositeKey, ttl: $run->ceiling['windowSeconds']),
			'ip_attempts' => $this->countAttempt(key: self::CACHE_PREFIX_AUTH_IP_ATTEMPTS . $run->who['ip_address'], ttl: $run->ceiling['windowSeconds']),
		];

		$lockoutTriggered = $this->lockOutAuthAtCeiling(run: $run, counts: $counts);
		$this->logSecurityEvent(
			event: 'failed_auth_attempt',
			context: $run->who + ['reason' => $attempt->reason] + $counts + ['lockout_triggered' => $lockoutTriggered]
		);
	}//end recordFailedAuthAttempt()


	/**
	 * Lock the identity+address pair out, and log it, once either counter reached its ceiling.
	 *
	 * @param AuthFailureRun                             $run    The composite key, who it was and the ceiling in force.
	 * @param array{attempts: mixed, ip_attempts: mixed} $counts The counts after this attempt.
	 *
	 * @return bool Whether this attempt triggered the lockout.
	 */
	private function lockOutAuthAtCeiling(AuthFailureRun $run, array $counts): bool {
		$ceiling = $run->ceiling;
		if (($counts['attempts'] >= $ceiling['attemptsPerIdentity'] || $counts['ip_attempts'] >= $ceiling['attemptsPerAddress']) === false) {
			return false;
		}

		$lockoutUntil = (time() + $ceiling['lockoutSeconds']);
		$this->cache->set(self::CACHE_PREFIX_AUTH_LOCKOUT . $run->compositeKey, $lockoutUntil, $ceiling['lockoutSeconds']);
		$this->logSecurityEvent(event: 'auth_locked_out', context: $run->who + $counts + ['lockout_until' => $lockoutUntil]);

		return true;
	}//end lockOutAuthAtCeiling()

	/**
	 * Clear the inbound-API auth rate-limit counters for an identity+IP.
	 *
	 * Called on a successful authenticated request so a single mistyped
	 * credential earlier in the window doesn't accumulate toward a lockout.
	 *
	 * @param string $identity The authentication identity (username/token id)
	 * @param string $ipAddress The trusted client IP address
	 *
	 * @return void
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-rate-limiting-must-protect-against-brute-force-attacks-and-api-abuse
	 */
	public function recordSuccessfulAuth(string $identity, string $ipAddress): void {
		$compositeKey = $this->buildAuthCompositeKey(identity: $identity, ipAddress: $ipAddress);

		$this->cache->remove(self::CACHE_PREFIX_AUTH_ATTEMPTS . $compositeKey);
		$this->cache->remove(self::CACHE_PREFIX_AUTH_LOCKOUT . $compositeKey);
	}//end recordSuccessfulAuth()

	/**
	 * Resolve the trusted client IP address for rate-limiting purposes.
	 *
	 * Defers entirely to the platform's getRemoteAddress(), which only
	 * honours forwarding headers from configured `trusted_proxies`.
	 *
	 * @param IRequest $request The request object
	 *
	 * @return string The trusted client IP address
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-cors-policy-must-be-enforced-per-consumer-and-prevent-csrf
	 */
	public function getTrustedClientIpAddress(IRequest $request): string {
		return $request->getRemoteAddress();
	}//end getTrustedClientIpAddress()

	/**
	 * Build the composite (identity + IP) cache key for inbound-API auth.
	 *
	 * @param string $identity The authentication identity, may be empty
	 * @param string $ipAddress The trusted client IP address
	 *
	 * @return string The sanitized composite cache key
	 */
	private function buildAuthCompositeKey(string $identity, string $ipAddress): string {
		$identityValue = $identity;
		if ($identity === '') {
			$identityValue = 'anonymous';
		}

		$identity = $this->sanitizeForCacheKey(input: $identityValue);
		$ipKey = $this->sanitizeForCacheKey(input: $ipAddress);

		return $identity . '_' . $ipKey;
	}//end buildAuthCompositeKey()

	/**
	 * Sanitize string for safe cache key usage
	 *
	 * @param string $input The input string to sanitize
	 *
	 * @return string Sanitized cache key
	 */
	private function sanitizeForCacheKey(string $input): string {
		$sanitized = preg_replace('/[^a-zA-Z0-9._@-]/', '_', $input);

		return substr($sanitized, 0, 64);
	}//end sanitizeForCacheKey()

	/**
	 * Log security events
	 *
	 * @param string $event The event type
	 * @param array $context Additional context data
	 *
	 * @return void
	 */
	private function logSecurityEvent(string $event, array $context = []): void {
		$context['event'] = $event;
		$context['timestamp'] = (new DateTime())->format('Y-m-d H:i:s');

		$message = "[SecurityService] Security event: {$event}";
		$context = array_merge(['file' => __FILE__, 'line' => __LINE__], $context);
		if (in_array($event, self::WARNING_EVENTS, true) === true) {
			$this->logger->warning(message: $message, context: $context);
			return;
		}

		$this->logger->info(message: $message, context: $context);
	}//end logSecurityEvent()
}//end class
