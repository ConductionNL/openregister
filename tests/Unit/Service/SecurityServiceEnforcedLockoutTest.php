<?php

/**
 * The lockout an administrator sets is the one the service publishes and enforces.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Kernel\Contracts\Core\FailedAttempt;
use OCA\OpenRegister\Service\Hardening\HardeningPolicy;
use OCA\OpenRegister\Service\SecurityService;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @spec openspec/specs/instance-hardening/spec.md#scenario-the-published-number-is-the-enforced-number
 */
#[CoversClass(SecurityService::class)]
#[UsesClass(HardeningPolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\AuthFailureRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Hardening\HardeningControlCatalogue::class)]
#[UsesClass(FailedAttempt::class)]
class SecurityServiceEnforcedLockoutTest extends TestCase {

	/**
	 * A service on a real hardening policy that administers a 1800 second lockout and locks after one failure.
	 *
	 * @return SecurityService
	 */
	private function serviceWithAdministeredLockout(): SecurityService {
		$administered = [
			'hardening_auth_lockout_seconds'  => 1800,
			'hardening_auth_attempts_identity' => 1,
		];

		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueInt')->willReturnCallback(
			callback: static fn (string $app, string $key, int $default): int => ($administered[$key] ?? $default)
		);

		$store = [];
		$cache = $this->createMock(originalClassName: ICache::class);
		$cache->method('get')->willReturnCallback(
			callback: static function (string $key) use (&$store): mixed {
				return ($store[$key] ?? null);
			}
		);
		$cache->method('set')->willReturnCallback(
			callback: static function (string $key, mixed $value) use (&$store): bool {
				$store[$key] = $value;
				return true;
			}
		);

		$cacheFactory = $this->createMock(originalClassName: ICacheFactory::class);
		$cacheFactory->method('createDistributed')->willReturn($cache);

		return new SecurityService(
			cacheFactory: $cacheFactory,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			hardeningPolicy: new HardeningPolicy(appConfig: $appConfig)
		);
	}//end serviceWithAdministeredLockout()

	/**
	 * The published ceiling names 1800, and a client that is locked out is locked out for 1800 seconds.
	 *
	 * @return void
	 */
	public function testThePublishedLockoutIsTheEnforcedLockout(): void {
		$service = $this->serviceWithAdministeredLockout();

		$this->assertSame(expected: 1800, actual: $service->describeAuthRateLimit()['lockoutSeconds']);

		$before = time();
		$service->recordFailedAuthAttempt(attempt: new FailedAttempt(subject: 'koppeling', ipAddress: '203.0.113.9', reason: 'bad credentials'));
		$after = time();

		$result = $service->checkAuthRateLimit(identity: 'koppeling', ipAddress: '203.0.113.9');

		$this->assertFalse(condition: $result['allowed']);
		$this->assertGreaterThanOrEqual(expected: $before + 1800, actual: $result['lockout_until']);
		$this->assertLessThanOrEqual(expected: $after + 1800, actual: $result['lockout_until']);
	}//end testThePublishedLockoutIsTheEnforcedLockout()
}//end class
