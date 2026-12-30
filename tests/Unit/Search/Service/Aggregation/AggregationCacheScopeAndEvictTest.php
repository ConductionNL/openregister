<?php

/**
 * AggregationCache: the active organisation scopes a key, and a failing evict is only logged.
 *
 * AggregationCacheTest isolates users but always runs without an active
 * organisation, and never sees the cache backend fail during an evict.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Aggregation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Aggregation;

use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationCache;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationSlot;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationCache::class)]
#[UsesClass(\OCA\OpenRegister\Db\Organisation::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationSlot::class)]
final class AggregationCacheScopeAndEvictTest extends TestCase {

	private function aggregationCache(ICache $cache, ?string $orgUuid, ?LoggerInterface $logger = null): AggregationCache {
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('createDistributed')->willReturn($cache);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('anna');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$organisations = $this->createMock(OrganisationServiceInterface::class);
		$organisation  = null;
		if ($orgUuid !== null) {
			$organisation = new Organisation();
			$organisation->setUuid($orgUuid);
		}

		$organisations->method('getActiveOrganisation')->willReturn($organisation);

		return new AggregationCache($factory, $session, ($logger ?? $this->createMock(LoggerInterface::class)), $organisations);
	}//end aggregationCache()

	/**
	 * The data key a read asks the cache for, for the given active organisation.
	 *
	 * @param string|null $orgUuid The active organisation, null for none.
	 *
	 * @return string
	 */
	private function keyFor(?string $orgUuid): string {
		$asked = [];
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturnCallback(
			static function (string $key) use (&$asked): mixed {
				$asked[] = $key;
				return null;
			}
		);

		$this->aggregationCache(cache: $cache, orgUuid: $orgUuid)
			->get(slot: new AggregationSlot(registerSlug: 'zaken', schemaSlug: 'meldingen', name: 'open', filter: []));

		$data = array_values(array_filter($asked, static fn (string $key): bool => str_starts_with($key, 'agg:')));
		$this->assertCount(1, $data);

		return $data[0];
	}//end keyFor()

	public function testTheActiveOrganisationScopesTheKey(): void {
		$inA = $this->keyFor(orgUuid: 'org-a');

		$this->assertSame($inA, $this->keyFor(orgUuid: 'org-a'));
		$this->assertNotSame($inA, $this->keyFor(orgUuid: 'org-b'));
		$this->assertNotSame($inA, $this->keyFor(orgUuid: null));
		$this->assertStringEndsWith(':' . sha1('anna:org-a'), $inA);
		$this->assertStringEndsWith(':' . sha1('anna:none'), $this->keyFor(orgUuid: null));
	}//end testTheActiveOrganisationScopesTheKey()

	public function testAFailingEvictIsLoggedNotThrown(): void {
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willThrowException(new \RuntimeException('redis gone'));
		$cache->expects($this->never())->method('set');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug')->with('[AggregationCache] evict failed: redis gone');

		$this->aggregationCache(cache: $cache, orgUuid: null, logger: $logger)->evictForSchema(registerSlug: 'zaken', schemaSlug: 'meldingen');
	}//end testAFailingEvictIsLoggedNotThrown()

	public function testAStoredVersionThatIsNotANumberRestartsAtOne(): void {
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->with('aggver:zaken:meldingen')->willReturn('garbage');
		$cache->expects($this->once())->method('set')->with('aggver:zaken:meldingen', 1, (AggregationCache::TTL * 60));

		$this->aggregationCache(cache: $cache, orgUuid: null)->evictForSchema(registerSlug: 'zaken', schemaSlug: 'meldingen');
	}//end testAStoredVersionThatIsNotANumberRestartsAtOne()
}//end class
