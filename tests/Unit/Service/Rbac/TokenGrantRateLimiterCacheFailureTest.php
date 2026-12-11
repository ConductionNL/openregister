<?php

/**
 * Tests for the token rate limit when the cache cannot keep the count.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/auth-system/spec.md#scenario-one-runaway-integration-does-not-take-the-balie-down
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Service\Rbac\TokenGrant;
use OCA\OpenRegister\Service\Rbac\TokenGrantRateLimiter;
use OCA\OpenRegister\Service\Rbac\TokenGrantTerms;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IMemcache;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A limit the cache cannot count is not enforced: the call is not counted rather than refused.
 */
#[CoversClass(TokenGrantRateLimiter::class)]
#[UsesClass(TokenGrant::class)]
#[UsesClass(TokenGrantTerms::class)]
final class TokenGrantRateLimiterCacheFailureTest extends TestCase {

	/**
	 * A grant of five calls a minute.
	 *
	 * @return TokenGrant The grant.
	 */
	private static function grant(): TokenGrant {
		return new TokenGrant(
			verbs: ['read'],
			terms: new TokenGrantTerms(expiresAt: new \DateTimeImmutable('+1 year'), rateLimit: 5),
			tokenId: 'consumer-9'
		);
	}//end grant()

	/**
	 * A factory handing out the given cache.
	 *
	 * @param ICache|null $cache The cache.
	 *
	 * @return ICacheFactory The factory.
	 */
	private function factoryOf(?ICache $cache): ICacheFactory {
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isAvailable')->willReturn(true);
		$factory->method('createDistributed')->willReturn($cache);

		return $factory;
	}//end factoryOf()

	/**
	 * A counter that answers no number does not count the call.
	 *
	 * @return void
	 */
	public function testACounterThatAnswersNoNumberIsNotCounted(): void {
		$cache = $this->createMock(IMemcache::class);
		$cache->method('inc')->willReturn(false);
		$cache->expects($this->never())->method('set');

		$this->assertNull((new TokenGrantRateLimiter($this->factoryOf($cache)))->consume(self::grant(), 120));
	}//end testACounterThatAnswersNoNumberIsNotCounted()

	/**
	 * A counter that throws does not count the call, and the exception does not reach the request.
	 *
	 * @return void
	 */
	public function testACounterThatThrowsIsNotCounted(): void {
		$cache = $this->createMock(IMemcache::class);
		$cache->method('inc')->willThrowException(new RuntimeException('redis gone'));

		$this->assertNull((new TokenGrantRateLimiter($this->factoryOf($cache)))->consume(self::grant(), 120));
	}//end testACounterThatThrowsIsNotCounted()

	/**
	 * Only the first call of a window gives the counter its lifetime, one second past the window.
	 *
	 * @return void
	 */
	public function testOnlyTheFirstCallGivesTheWindowItsLifetime(): void {
		$count = 0;
		$cache = $this->createMock(IMemcache::class);
		$cache->method('inc')->willReturnCallback(static function () use (&$count): int {
			return ++$count;
		});
		$cache->expects($this->once())->method('set')->with($this->stringStartsWith('openregister_token_grant_'), 1, 61);
		$limiter = new TokenGrantRateLimiter($this->factoryOf($cache));

		$first = $limiter->consume(self::grant(), 125);
		$limiter->consume(self::grant(), 126);

		$this->assertSame(['allowed' => true, 'limit' => 5, 'remaining' => 4, 'resetAt' => 180], $first);
	}//end testOnlyTheFirstCallGivesTheWindowItsLifetime()

	/**
	 * A distributed cache that cannot count, or a factory that throws, leaves no counter.
	 *
	 * @return void
	 */
	public function testACacheThatCannotCountOrAFactoryThatThrowsLeavesNoCounter(): void {
		$plain = $this->createMock(ICache::class);
		$this->assertNull((new TokenGrantRateLimiter($this->factoryOf($plain)))->consume(self::grant(), 120));

		$broken = $this->createMock(ICacheFactory::class);
		$broken->method('isAvailable')->willThrowException(new RuntimeException('config unreadable'));
		$this->assertNull((new TokenGrantRateLimiter($broken))->consume(self::grant(), 120));
	}//end testACacheThatCannotCountOrAFactoryThatThrowsLeavesNoCounter()
}//end class
