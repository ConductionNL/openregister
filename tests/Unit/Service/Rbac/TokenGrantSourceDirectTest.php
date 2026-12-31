<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct test of TokenGrantSource: binding, the current token id (none
 * for an unbound or anonymous grant), running without a grant restores the
 * previous binding even on a throw, and the grant rate limit refuses the
 * call over the limit with the seconds left in the window.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Exception\TokenRateLimitExceededException;
use OCA\OpenRegister\Service\Rbac\TokenGrant;
use OCA\OpenRegister\Service\Rbac\TokenGrantSource;
use OCA\OpenRegister\Service\Rbac\TokenGrantTerms;
use OCP\ICacheFactory;
use OCP\IMemcache;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Rbac\TokenGrantSource::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\TokenGrant::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\TokenGrantRateLimiter::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\TokenGrantTerms::class)]
#[UsesClass(\OCA\OpenRegister\Exception\AuthenticationException::class)]
#[UsesClass(\OCA\OpenRegister\Exception\TokenRateLimitExceededException::class)]
final class TokenGrantSourceDirectTest extends TestCase {

	private function grant(string $tokenId = 'tok-1', ?int $rateLimit = null): TokenGrant {
		return new TokenGrant(['read'], null, new TokenGrantTerms(null, $rateLimit), $tokenId);
	}//end grant()

	private function cacheFactory(): ICacheFactory {
		$counts = [];
		$cache = $this->createMock(IMemcache::class);
		$cache->method('inc')->willReturnCallback(static function (string $key) use (&$counts): int {
			$counts[$key] = (($counts[$key] ?? 0) + 1);
			return $counts[$key];
		});
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isAvailable')->willReturn(true);
		$factory->method('createDistributed')->willReturn($cache);
		return $factory;
	}//end cacheFactory()

	public function testBindingAndTheCurrentTokenId(): void {
		$source = new TokenGrantSource();
		$this->assertFalse($source->isBound());
		$this->assertNull($source->current());
		$this->assertNull($source->currentTokenId());

		$source->bind(null);
		$this->assertTrue($source->isBound());
		$this->assertNull($source->currentTokenId());

		$source->bind($this->grant(''));
		$this->assertNull($source->currentTokenId());

		$grant = $this->grant('tok-9');
		$source->bind($grant);
		$this->assertSame($grant, $source->current());
		$this->assertSame('tok-9', $source->currentTokenId());
	}//end testBindingAndTheCurrentTokenId()

	public function testRunningWithoutAGrantRestoresTheBinding(): void {
		$source = new TokenGrantSource();
		$grant = $this->grant();
		$source->bind($grant);

		$seen = $source->runWithoutGrant(static fn (): array => [$source->current(), $source->isBound()]);
		$this->assertSame([null, false], $seen);
		$this->assertSame($grant, $source->current());
		$this->assertTrue($source->isBound());

		try {
			$source->runWithoutGrant(static function (): void {
				throw new RuntimeException('boom');
			});
		} catch (RuntimeException) {
			// The throw is the point: the binding must survive it.
		}

		$this->assertSame($grant, $source->current());
		$this->assertTrue($source->isBound());

		$unbound = new TokenGrantSource();
		$unbound->runWithoutGrant(static fn () => null);
		$this->assertFalse($unbound->isBound());
	}//end testRunningWithoutAGrantRestoresTheBinding()

	public function testNoLimitNoGrantOrNoCacheNeverRefuses(): void {
		$source = new TokenGrantSource();
		$factory = $this->createMock(ICacheFactory::class);
		$factory->expects($this->never())->method('isAvailable');
		$source->refuseOverGrantLimit(null, $factory, 0);
		$source->refuseOverGrantLimit($this->grant('tok-1', null), $factory, 0);
		$source->refuseOverGrantLimit($this->grant('tok-1', 1), null, 0);
		$this->addToAssertionCount(1);
	}//end testNoLimitNoGrantOrNoCacheNeverRefuses()

	public function testTheCallOverTheLimitIsRefusedWithTheSecondsLeft(): void {
		$source = new TokenGrantSource();
		$factory = $this->cacheFactory();
		$grant = $this->grant('tok-1', 2);
		$now = 1_800_000_015;

		$source->refuseOverGrantLimit($grant, $factory, $now);
		$source->refuseOverGrantLimit($grant, $factory, $now);
		try {
			$source->refuseOverGrantLimit($grant, $factory, $now);
			$this->fail('Expected the third call to be refused.');
		} catch (TokenRateLimitExceededException $e) {
			$this->assertSame('Rate limit exceeded: this token may make 2 calls per 60 seconds', $e->getMessage());
			$this->assertSame(2, $e->getDetails()['limit']);
			$this->assertSame(45, $e->getDetails()['retryAfter']);
		}
	}//end testTheCallOverTheLimitIsRefusedWithTheSecondsLeft()

	public function testAnUnavailableCacheLetsTheCallThrough(): void {
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isAvailable')->willReturn(false);
		$source = new TokenGrantSource();
		for ($i = 0; $i < 3; $i++) {
			$source->refuseOverGrantLimit($this->grant('tok-1', 1), $factory, 100);
		}

		$this->addToAssertionCount(1);
	}//end testAnUnavailableCacheLetsTheCallThrough()
}//end class
