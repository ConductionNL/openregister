<?php

/**
 * Unit tests for the facet response cache in front of a list read's `_facets`.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit doubles and the cache's constructor use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\FacetCacheVersion;
use OCA\OpenRegister\Service\Object\FacetResponseCache;
use OCA\OpenRegister\Service\Object\ListFacetCache;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A list read's facets are computed once per question and served after that until a write moves the scope.
 *
 * @spec openspec/specs/faceting-configuration/spec.md#requirement-multi-layered-facet-caching
 */
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(ListFacetCache::class)]
#[UsesClass(FacetResponseCache::class)]
class ListFacetCacheTest extends TestCase {

	/**
	 * A case list query as the objects controller hands it over.
	 *
	 * @var array<string, mixed>
	 */
	private const QUERY = [
		'@self'        => ['register' => 27, 'schema' => 49],
		'_limit'       => 20,
		'_page'        => 1,
		'isFinalStatus' => 'false',
		'_facets'      => 'extend',
		'_rbac'        => true,
		'_multitenancy' => true,
	];

	/**
	 * What the in-memory cache holds, by key.
	 *
	 * @var array<string, mixed>
	 */
	private array $stored = [];

	/**
	 * The freshness token the version counter answers.
	 *
	 * @var string
	 */
	private string $token = 'v1';

	/**
	 * The caller's group ids.
	 *
	 * @var array<int, string>
	 */
	private array $groups = ['staff'];

	/**
	 * How often the facets were computed.
	 *
	 * @var int
	 */
	private int $computed = 0;

	/**
	 * The cache over an in-memory store, for caller `alice`.
	 *
	 * @return ListFacetCache The cache.
	 */
	private function cache(): ListFacetCache {
		$backend = $this->createMock(ICache::class);
		$backend->method('get')->willReturnCallback(fn (string $key): mixed => ($this->stored[$key] ?? null));
		$backend->method('set')->willReturnCallback(
			function (string $key, mixed $value): bool {
				$this->stored[$key] = $value;
				return true;
			}
		);
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('createDistributed')->willReturn($backend);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$versions = $this->createMock(FacetCacheVersion::class);
		$versions->method('tokenForScope')->willReturnCallback(fn (): string => $this->token);

		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('getUserGroupIds')->willReturnCallback(fn (): array => $this->groups);

		return new ListFacetCache(
			responses: new FacetResponseCache($factory, $session, $versions, $this->createMock(LoggerInterface::class)),
			userSession: $session,
			groupManager: $groupManager
		);
	}//end cache()

	/**
	 * Read the facets of a query, counting the computations.
	 *
	 * @param ListFacetCache       $cache        The cache.
	 * @param array<string, mixed> $query        The list query.
	 * @param string|null          $organisation The active organisation.
	 *
	 * @return array<mixed> The facets.
	 */
	private function read(ListFacetCache $cache, array $query = self::QUERY, ?string $organisation = 'org-a'): array {
		return $cache->facets(
			question: ['query' => $query, 'organisation' => $organisation],
			compute: function (): array {
				$this->computed++;
				return ['status' => ['type' => 'terms', 'buckets' => [['key' => 'open', 'results' => $this->computed]]]];
			}
		);
	}//end read()

	/**
	 * The second read of the same question is served, byte-identical, without computing again.
	 *
	 * @return void
	 */
	public function testTheSameQuestionIsComputedOnceAndServedIdentically(): void {
		$cache = $this->cache();

		$first  = $this->read(cache: $cache);
		$second = $this->read(cache: $cache);

		$this->assertSame(1, $this->computed);
		$this->assertSame($first, $second);
		$this->assertArrayNotHasKey('performance_metadata', $second);
	}//end testTheSameQuestionIsComputedOnceAndServedIdentically()

	/**
	 * Another page of the same list shares the facets; another filter does not.
	 *
	 * @return void
	 */
	public function testPagingSharesTheFacetsAndAFilterDoesNot(): void {
		$cache = $this->cache();

		$this->read(cache: $cache);
		$this->read(cache: $cache, query: ['_page' => 3, '_limit' => 50] + self::QUERY);
		$this->assertSame(1, $this->computed);

		$this->read(cache: $cache, query: ['isFinalStatus' => 'true'] + self::QUERY);
		$this->assertSame(2, $this->computed);
	}//end testPagingSharesTheFacetsAndAFilterDoesNot()

	/**
	 * A write to the scope moves the freshness token, so the next read computes.
	 *
	 * @return void
	 */
	public function testAWriteToTheScopeMakesTheNextReadCompute(): void {
		$cache = $this->cache();

		$this->read(cache: $cache);
		$this->token = 'v2';
		$this->read(cache: $cache);

		$this->assertSame(2, $this->computed);
	}//end testAWriteToTheScopeMakesTheNextReadCompute()

	/**
	 * An anonymous caller is keyed with no groups, and no group lookup is made.
	 *
	 * @return void
	 */
	public function testAnAnonymousCallerIsKeyedWithNoGroups(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->expects($this->never())->method('getUserGroupIds');
		$responses = $this->createMock(FacetResponseCache::class);
		$responses->expects($this->once())->method('keyFor')
			->with(
				['_facets' => ['status'], '_listFacetCaller' => ['groups' => [], 'organisation' => null]],
				['_facets' => ['status']]
			)
			->willReturn('anon-key');

		$cache = new ListFacetCache(responses: $responses, userSession: $session, groupManager: $groupManager);

		$this->assertSame('anon-key', $cache->keyFor(query: ['_facets' => ['status'], '_limit' => 5], organisation: null));
	}//end testAnAnonymousCallerIsKeyedWithNoGroups()

	/**
	 * Another group set or another active organisation is another question: property read rules and multitenancy depend on them.
	 *
	 * @return void
	 */
	public function testTheCallersGroupsAndOrganisationAreInTheKey(): void {
		$cache = $this->cache();

		$this->read(cache: $cache);
		$this->groups = ['staff', 'managers'];
		$this->read(cache: $cache);
		$this->assertSame(2, $this->computed);

		$this->read(cache: $cache, organisation: 'org-b');
		$this->assertSame(3, $this->computed);

		$this->groups = ['managers', 'staff'];
		$this->read(cache: $cache);
		$this->assertSame(3, $this->computed, 'group order does not matter');
	}//end testTheCallersGroupsAndOrganisationAreInTheKey()

	/**
	 * Another facet configuration is another question.
	 *
	 * @return void
	 */
	public function testAnotherFacetConfigurationIsAnotherQuestion(): void {
		$cache = $this->cache();

		$this->read(cache: $cache);
		$this->read(cache: $cache, query: ['_facets' => ['status' => ['type' => 'terms']]] + self::QUERY);

		$this->assertSame(2, $this->computed);
	}//end testAnotherFacetConfigurationIsAnotherQuestion()
}//end class
