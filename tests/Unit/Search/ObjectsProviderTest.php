<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search;

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Tests\Unit\Support\OneServiceContainer;
use OCA\OpenRegister\Tests\Support\RealObjectEntity;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Search\ObjectsProvider;
use OCA\OpenRegister\Service\DeepLinkRegistryService;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\Reference\ObjectPreviewFormatter;
use OCA\OpenRegister\Service\Reference\ObjectPreviewSources;
use OCA\OpenRegister\Service\Search\ObjectSearchResultFormatter;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Search\SearchResultDeclarations;
use OCA\OpenRegister\Service\Search\SearchResultDeclaration;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\Search\FilterDefinition;
use OCP\Search\IFilter;
use OCP\Search\ISearchQuery;
use OCP\Search\SearchResult;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Unit tests for ObjectsProvider.
 *
 * The provider now delegates per-result formatting (icon precedence,
 * deep-link URL, subline/excerpt) to ObjectSearchResultFormatter, which in
 * turn uses ObjectPreviewFormatter for schema/register name and icon
 * resolution. This suite builds those two collaborators as REAL instances
 * wired to the same mocked low-level dependencies the old, monolithic
 * provider used directly, so the provider's own, unchanged public behavior
 * is verified end-to-end exactly as before the Task 1 extraction.
 */
class ObjectsProviderTest extends TestCase {
	private ObjectsProvider $provider;
	private IL10N&MockObject $l10n;
	private IURLGenerator&MockObject $urlGenerator;
	private ObjectService&MockObject $objectService;
	private LoggerInterface&MockObject $logger;
	private DeepLinkRegistryService&MockObject $deepLinkRegistry;
	private SchemaMapper&MockObject $schemaMapper;
	private RegisterMapper&MockObject $registerMapper;

	protected function setUp(): void {
		$this->l10n = $this->createMock(IL10N::class);
		$this->l10n->method('t')->willReturnCallback(function (string $text, $args = []) {
			if (is_array($args) && count($args) > 0) {
				return vsprintf($text, $args);
			}
			return $text;
		});

		$this->urlGenerator = $this->createMock(IURLGenerator::class);
		$this->objectService = $this->createMock(ObjectService::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->deepLinkRegistry = $this->createMock(DeepLinkRegistryService::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->registerMapper = $this->createMock(RegisterMapper::class);

		// Default: no schema opts out of search.
		$this->schemaMapper->method('findNonSearchableIds')->willReturn([]);
		$this->schemaMapper->method('findSearchableIds')->willReturn([1, 2, 3]);

		$this->provider = $this->buildProvider($this->schemaMapper, $this->registerMapper);
	}

	/**
	 * Build an ObjectsProvider wired to a real ObjectSearchResultFormatter
	 * (in turn wired to a real ObjectPreviewFormatter), so a caller can
	 * substitute a fresh SchemaMapper/RegisterMapper double per test the
	 * way the pre-refactor tests substituted the provider's own mapper
	 * constructor arguments.
	 *
	 * @param SchemaMapper $schemaMapper Schema mapper double for this provider.
	 * @param RegisterMapper $registerMapper Register mapper double for this provider.
	 * @param ObjectService|null $objectService Object service double, defaults to the shared mock.
	 *
	 * @return ObjectsProvider
	 */
	private function buildProvider(
		SchemaMapper $schemaMapper,
		RegisterMapper $registerMapper,
		?ObjectService $objectService = null,
	): ObjectsProvider {
		$formatter = new ObjectPreviewFormatter(
			$this->urlGenerator,
			$this->l10n,
			new ObjectPreviewSources(
				container: new OneServiceContainer(ObjectOperationsInterface::class, $objectService ?? $this->objectService),
				deepLinkRegistry: $this->deepLinkRegistry,
				schemaMapper: $schemaMapper,
				registerMapper: $registerMapper
			),
			$this->logger
		);

		$resultFormatter = new ObjectSearchResultFormatter(
			new \OCA\OpenRegister\Service\Search\SearchHitLinks($this->urlGenerator, $this->deepLinkRegistry, new \OCA\OpenRegister\Service\Search\SearchHitExcerpt()),
			$formatter
		);

		return new ObjectsProvider(
			new OneServiceContainer(ObjectOperationsInterface::class, $objectService ?? $this->objectService),
			new \OCA\OpenRegister\Db\SchemaCatalog($registerMapper, $schemaMapper, $this->createMock(\OCA\OpenRegister\Db\MagicMapperInterface::class)),
			new \OCA\OpenRegister\Search\ObjectsProviderOutput($this->l10n, $resultFormatter, $this->logger)
		);
	}

	public function testItsIdentityNeverBuildsTheObjectService(): void {
		$container = $this->createMock(\Psr\Container\ContainerInterface::class);
		$container->expects($this->never())->method('get');
		$this->l10n->method('t')->willReturnArgument(0);
		$provider = new ObjectsProvider(
			$container,
			$this->createMock(\OCA\OpenRegister\Db\SchemaCatalogInterface::class),
			new \OCA\OpenRegister\Search\ObjectsProviderOutput(
				$this->l10n,
				new ObjectSearchResultFormatter(new \OCA\OpenRegister\Service\Search\SearchHitLinks($this->urlGenerator, $this->deepLinkRegistry, new \OCA\OpenRegister\Service\Search\SearchHitExcerpt()), $this->createMock(\OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaLabelsInterface::class)),
				$this->logger
			)
		);

		$this->assertSame('openregister_objects', $provider->getId());
		$this->assertSame(10, $provider->getOrder('files.view.index', []));
	}

	/**
	 * Build a mocked ISearchQuery returning the given filters/limit/cursor.
	 *
	 * @param array<string, string> $filters Filter name => value.
	 */
	private function mockQuery(array $filters, int $limit = 25, $cursor = null): ISearchQuery {
		$query = $this->createMock(ISearchQuery::class);
		$query->method('getFilter')->willReturnCallback(function (string $name) use ($filters) {
			if (array_key_exists($name, $filters) === false) {
				return null;
			}
			$filter = $this->createMock(IFilter::class);
			$filter->method('get')->willReturn($filters[$name]);
			return $filter;
		});
		$query->method('getLimit')->willReturn($limit);
		$query->method('getCursor')->willReturn($cursor);
		return $query;
	}

	// --- Provider identity -------------------------------------------------

	public function testGetId(): void {
		$this->assertSame('openregister_objects', $this->provider->getId());
	}

	public function testGetName(): void {
		$this->assertSame('Open Register Objects', $this->provider->getName());
	}

	public function testGetOrder(): void {
		$this->assertSame(10, $this->provider->getOrder('some.route', []));
	}

	public function testGetSupportedFilters(): void {
		$filters = $this->provider->getSupportedFilters();
		$this->assertContains('term', $filters);
		$this->assertContains('since', $filters);
		$this->assertContains('until', $filters);
		$this->assertContains('person', $filters);
		$this->assertContains('register', $filters);
		$this->assertContains('schema', $filters);
	}

	public function testGetAlternateIds(): void {
		$this->assertSame([], $this->provider->getAlternateIds());
	}

	public function testGetCustomFilters(): void {
		$filters = $this->provider->getCustomFilters();
		// `scopes` joined `register` and `schema` in content-search-index.
		// Asserted by NAME rather than by count, because a count tells the
		// next reader nothing about which filter went missing.
		// `provider` (platform-search-provider) is supported but NOT declared:
		// it is Nextcloud's built-in filter, see the next test.
		$this->assertCount(3, $filters);
		foreach ($filters as $filter) {
			$this->assertInstanceOf(FilterDefinition::class, $filter);
		}

		$names = array_map(static fn (FilterDefinition $f): string => $f->name(), $filters);
		$this->assertSame(['register', 'schema', 'scopes'], $names);
		$this->assertContains('provider', $this->provider->getSupportedFilters());
	}

	/**
	 * No custom filter reuses a built-in filter name.
	 *
	 * Nextcloud's search composer throws "Filter name is already used" for one,
	 * while it loads the providers, so the provider list answers 500 and this
	 * provider's search 400 on the whole instance.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function testNoCustomFilterReusesABuiltInFilterName(): void {
		$builtIn = [
			\OCP\Search\IFilter::BUILTIN_TERM,
			\OCP\Search\IFilter::BUILTIN_SINCE,
			\OCP\Search\IFilter::BUILTIN_UNTIL,
			\OCP\Search\IFilter::BUILTIN_TITLE_ONLY,
			\OCP\Search\IFilter::BUILTIN_PERSON,
			\OCP\Search\IFilter::BUILTIN_PLACES,
			\OCP\Search\IFilter::BUILTIN_PROVIDER,
		];
		$names = array_map(static fn (FilterDefinition $f): string => $f->name(), $this->provider->getCustomFilters());

		$this->assertSame([], array_values(array_intersect($names, $builtIn)));
	}

	// --- Empty / short-circuit --------------------------------------------

	public function testSearchWithNoResults(): void {
		$user = $this->createMock(IUser::class);
		$query = $this->mockQuery([]);

		$this->objectService->method('searchObjectsPaginated')
			->willReturn(['results' => [], 'total' => 0]);

		$result = $this->provider->search($user, $query);

		$this->assertInstanceOf(SearchResult::class, $result);
	}

	// --- Delegation / RBAC contract ---------------------------------------

	public function testSearchAlwaysDelegatesWithRbacAndMultitenancyTrue(): void {
		$user = $this->createMock(IUser::class);
		$query = $this->mockQuery(['term' => 'test search']);

		$this->objectService->expects($this->once())
			->method('searchObjectsPaginated')
			->with(
				$this->callback(function (array $q) {
					return $q['_search'] === 'test search' && $q['_limit'] === 25 && $q['_offset'] === 0;
				}),
				$this->isTrue(),  // _rbac MUST always be true
				$this->isTrue()   // _multitenancy MUST always be true
			)
			->willReturn(['results' => [], 'total' => 0]);

		$this->provider->search($user, $query);
	}

	public function testSearchProviderAppliesNoSecondAccessFilter(): void {
		// The provider must pass results through verbatim — it must not
		// drop objects the pipeline returned (no second access filter).
		$user = $this->createMock(IUser::class);
		$query = $this->mockQuery(['term' => 'Jansen']);

		$this->objectService->method('searchObjectsPaginated')->willReturn([
			'results' => [
				['title' => 'Client Jansen', '@self' => ['id' => 'c1', 'register' => 1, 'schema' => 2]],
			],
			'total' => 1,
		]);
		$this->deepLinkRegistry->method('resolveUrl')->willReturn(null);
		$this->deepLinkRegistry->method('resolveIcon')->willReturn(null);
		$this->deepLinkRegistry->method('resolve')->willReturn(null);
		$this->urlGenerator->method('linkToRoute')->willReturn('/objects/c1');

		$result = $this->provider->search($user, $query);
		// The granted client object is present; the pipeline already
		// excluded anything the user may not read.
		$this->assertCount(1, $result->jsonSerialize()['entries']);
	}

	public function testSearchFailsSoftOnPipelineError(): void {
		$user = $this->createMock(IUser::class);
		$query = $this->mockQuery(['term' => 'boom']);

		$this->objectService->method('searchObjectsPaginated')
			->willThrowException(new \RuntimeException('register broken'));

		// Soft on the wire, loud in the log: a pipeline failure is an ERROR
		// (a warning was swallowed into "no results" for a whole instance).
		$this->logger->expects($this->once())
			->method('error')
			->with(
				$this->stringContains('search failed'),
				$this->callback(fn (array $ctx) => $ctx['error'] === 'register broken')
			);

		$result = $this->provider->search($user, $query);
		$this->assertInstanceOf(SearchResult::class, $result);
		$this->assertSame([], $result->jsonSerialize()['entries']);
	}

	public function testSearchWithRegisterAndSchemaFilters(): void {
		$user = $this->createMock(IUser::class);
		$query = $this->mockQuery(['register' => '1', 'schema' => '2']);

		$this->objectService->expects($this->once())
			->method('searchObjectsPaginated')
			->with(
				$this->callback(function (array $q) {
					return ($q['@self']['register'] ?? null) === 1
						&& ($q['@self']['schema'] ?? null) === 2;
				}),
				$this->isTrue(),
				$this->isTrue()
			)
			->willReturn(['results' => [], 'total' => 0]);

		$this->provider->search($user, $query);
	}

	public function testSearchWithDateFilters(): void {
		$user = $this->createMock(IUser::class);
		$query = $this->mockQuery(['since' => '2024-01-01', 'until' => '2024-12-31']);

		$this->objectService->expects($this->once())
			->method('searchObjectsPaginated')
			->with(
				$this->callback(function (array $q) {
					return ($q['@self']['created']['$gte'] ?? null) === '2024-01-01'
						&& ($q['@self']['created']['$lte'] ?? null) === '2024-12-31';
				}),
				$this->isTrue(),
				$this->isTrue()
			)
			->willReturn(['results' => [], 'total' => 0]);

		$this->provider->search($user, $query);
	}

	public function testSearchWithUntilFilterOnly(): void {
		$user = $this->createMock(IUser::class);
		$query = $this->mockQuery(['until' => '2024-12-31']);

		$this->objectService->expects($this->once())
			->method('searchObjectsPaginated')
			->with(
				$this->callback(function (array $q) {
					return ($q['@self']['created']['$lte'] ?? null) === '2024-12-31'
						&& !isset($q['@self']['created']['$gte']);
				}),
				$this->isTrue(),
				$this->isTrue()
			)
			->willReturn(['results' => [], 'total' => 0]);

		$this->provider->search($user, $query);
	}

	// --- Schema searchable opt-out ----------------------------------------

	/**
	 * @spec openspec/specs/unified-search-provider/spec.md#scenario-opted-out-schema-disappears-from-search
	 */
	public function testNonSearchableSchemasConstrainedToAllowList(): void {
		$user = $this->createMock(IUser::class);
		$query = $this->mockQuery(['term' => 'x']);

		// Schema 9 opted out; allow-list is 1,2,3.
		$schemaMapper = $this->createMock(SchemaMapper::class);
		$schemaMapper->method('findNonSearchableIds')->willReturn([9]);
		$schemaMapper->method('findSearchableIds')->willReturn([1, 2, 3]);

		$provider = $this->buildProvider($schemaMapper, $this->registerMapper);

		$this->objectService->expects($this->once())
			->method('searchObjectsPaginated')
			->with(
				$this->callback(function (array $q) {
					return ($q['@self']['schema'] ?? null) === [1, 2, 3];
				}),
				$this->isTrue(),
				$this->isTrue()
			)
			->willReturn(['results' => [], 'total' => 0]);

		$provider->search($user, $query);
	}

	/**
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-schemas-must-control-their-unified-search-exposure-via-the-searchable-flag
	 */
	public function testExplicitSchemaFilterCannotBypassOptOut(): void {
		$user = $this->createMock(IUser::class);
		// Explicitly target schema 17, which is non-searchable.
		$query = $this->mockQuery(['schema' => '17', 'term' => 'reorganisatie']);

		$schemaMapper = $this->createMock(SchemaMapper::class);
		$schemaMapper->method('findNonSearchableIds')->willReturn([17]);
		$schemaMapper->method('findSearchableIds')->willReturn([1, 2]);

		$provider = $this->buildProvider($schemaMapper, $this->registerMapper);

		// Opt-out wins: pipeline must NOT be queried at all.
		$this->objectService->expects($this->never())->method('searchObjectsPaginated');

		$result = $provider->search($user, $query);
		$this->assertSame([], $result->jsonSerialize()['entries']);
	}

	/**
	 * @spec openspec/specs/unified-search-provider/spec.md#scenario-default-schemas-remain-searchable
	 */
	public function testDefaultSchemasRemainSearchable(): void {
		// No opt-out: every searchable schema is queried. The allow-list is
		// still passed, because it is what bounds the fan-out; left out, the
		// pipeline unions every schema table in one statement (the query
		// shape that exhausted the Postgres lock table at 1,272 schemas).
		$user = $this->createMock(IUser::class);
		$query = $this->mockQuery(['term' => 'x']);

		$this->objectService->expects($this->once())
			->method('searchObjectsPaginated')
			->with(
				$this->callback(function (array $q) {
					return ($q['@self']['schema'] ?? null) === [1, 2, 3];
				}),
				$this->isTrue(),
				$this->isTrue()
			)
			->willReturn(['results' => [], 'total' => 0]);

		$this->provider->search($user, $query);
	}

	// --- Labeling matrix ---------------------------------------------------

	/**
	 * @spec openspec/specs/unified-search-provider/spec.md#scenario-claimed-result-carries-the-owning-app-s-label-and-icon
	 */
	public function testClaimedResultCarriesAppLabelAndRoundedIcon(): void {
		$user = $this->createMock(IUser::class);
		$query = $this->mockQuery([]);

		$this->objectService->method('searchObjectsPaginated')->willReturn([
			'results' => [
				['title' => 'Acme', '@self' => ['id' => 'u1', 'register' => 1, 'schema' => 2]],
			],
			'total' => 1,
		]);
		$this->deepLinkRegistry->method('resolveUrl')->willReturn('/apps/pipelinq/#/clients/u1');
		$this->deepLinkRegistry->method('resolveIcon')->willReturn('icon-pipelinq');
		$this->deepLinkRegistry->method('resolve')->willReturn(new \OCA\OpenRegister\Dto\DeepLinkRegistration(appId: 'pipelinq', registerSlug: 'r', schemaSlug: 's', urlTemplate: '', displayName: 'Pipelinq'));

		$result = $this->provider->search($user, $query);
		$entries = $result->jsonSerialize()['entries'];
		$this->assertStringStartsWith('Pipelinq · ', $entries[0]->jsonSerialize()['subline']);
		$this->assertTrue($entries[0]->jsonSerialize()['rounded']);
		$this->assertSame('icon-pipelinq', $entries[0]->jsonSerialize()['icon']);
	}

	/**
	 * @spec openspec/specs/unified-search-provider/spec.md#scenario-display-name-defaults-to-the-app-id
	 */
	public function testDisplayNameDefaultsAreOwnerLabel(): void {
		$user = $this->createMock(IUser::class);
		$query = $this->mockQuery([]);

		$this->objectService->method('searchObjectsPaginated')->willReturn([
			'results' => [
				['title' => 'Case 1', '@self' => ['id' => 'u2', 'register' => 1, 'schema' => 2]],
			],
			'total' => 1,
		]);
		$this->deepLinkRegistry->method('resolveUrl')->willReturn('/apps/procest/#/cases/u2');
		$this->deepLinkRegistry->method('resolveIcon')->willReturn('icon-procest');
		// No displayName set → service returns appId.
		$this->deepLinkRegistry->method('resolve')->willReturn(new \OCA\OpenRegister\Dto\DeepLinkRegistration(appId: 'procest', registerSlug: 'r', schemaSlug: 's', urlTemplate: '', displayName: 'procest'));

		$result = $this->provider->search($user, $query);
		$entries = $result->jsonSerialize()['entries'];
		$this->assertStringStartsWith('procest · ', $entries[0]->jsonSerialize()['subline']);
	}

	/**
	 * @spec openspec/specs/unified-search-provider/spec.md#scenario-unclaimed-result-keeps-the-openregister-label
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#scenario-standalone-install-keeps-working
	 */
	public function testUnclaimedResultKeepsOpenRegisterLabel(): void {
		$user = $this->createMock(IUser::class);
		$query = $this->mockQuery([]);

		$this->objectService->method('searchObjectsPaginated')->willReturn([
			'results' => [
				['title' => 'Audit', '@self' => ['id' => 'u3', 'register' => 1, 'schema' => 5]],
			],
			'total' => 1,
		]);
		$this->deepLinkRegistry->method('resolveUrl')->willReturn(null);
		$this->deepLinkRegistry->method('resolveIcon')->willReturn(null);
		$this->deepLinkRegistry->method('resolve')->willReturn(null);
		$this->urlGenerator->method('linkToRoute')->willReturn('/objects/u3');

		$result = $this->provider->search($user, $query);
		$entries = $result->jsonSerialize()['entries'];
		$serialised = $entries[0]->jsonSerialize();
		$this->assertStringStartsWith('Open Register · ', $serialised['subline']);
		$this->assertSame('icon-openregister', $serialised['icon']);
		$this->assertFalse($serialised['rounded']);
	}

	/**
	 * @spec openspec/specs/unified-search-provider/spec.md#scenario-unclaimed-result-links-to-openregister-s-object-view
	 */
	public function testUnclaimedResultUrlFallsBackToTheObjectPage(): void {
		$user = $this->createMock(IUser::class);
		$query = $this->mockQuery([]);

		$this->objectService->method('searchObjectsPaginated')->willReturn([
			'results' => [
				['title' => 'Audit', '@self' => ['id' => 'u3', 'register' => 1, 'schema' => 5]],
			],
			'total' => 1,
		]);
		$this->deepLinkRegistry->method('resolveUrl')->willReturn(null);
		$this->deepLinkRegistry->method('resolveIcon')->willReturn(null);
		$this->deepLinkRegistry->method('resolve')->willReturn(null);
		$this->urlGenerator->expects($this->once())
			->method('linkToRoute')
			->with('openregister.ui.objectDetail', $this->anything())
			->willReturn('/objects/u3');

		$result = $this->provider->search($user, $query);
		$this->assertCount(1, $result->jsonSerialize()['entries']);
	}

	/**
	 * @spec openspec/specs/unified-search-provider/spec.md#scenario-mixed-result-page-labels-every-entry-by-its-own-owner
	 */
	public function testMixedPageLabelsEachEntryByItsOwner(): void {
		$user = $this->createMock(IUser::class);
		$query = $this->mockQuery([]);

		$this->objectService->method('searchObjectsPaginated')->willReturn([
			'results' => [
				['title' => 'Client', '@self' => ['id' => 'a', 'register' => 1, 'schema' => 2]],
				['title' => 'Case', '@self' => ['id' => 'b', 'register' => 3, 'schema' => 4]],
				['title' => 'Audit', '@self' => ['id' => 'c', 'register' => 3, 'schema' => 5]],
			],
			'total' => 3,
		]);
		$this->deepLinkRegistry->method('resolveUrl')->willReturn(null);
		$this->deepLinkRegistry->method('resolveIcon')->willReturnCallback(function (int $r, int $s) {
			return $s === 5 ? null : 'icon-app';
		});
		$this->deepLinkRegistry->method('resolve')->willReturnCallback(function (int $r, int $s) {
			if ($s === 2) {
				return new \OCA\OpenRegister\Dto\DeepLinkRegistration(appId: 'pipelinq', registerSlug: 'r', schemaSlug: 's', urlTemplate: '', displayName: 'Pipelinq');
			}
			if ($s === 4) {
				return new \OCA\OpenRegister\Dto\DeepLinkRegistration(appId: 'procest', registerSlug: 'r', schemaSlug: 's', urlTemplate: '');
			}
			return null;
		});
		$this->urlGenerator->method('linkToRoute')->willReturn('/objects/x');

		$result = $this->provider->search($user, $query);
		$entries = $result->jsonSerialize()['entries'];
		$this->assertStringStartsWith('Pipelinq · ', $entries[0]->jsonSerialize()['subline']);
		$this->assertStringStartsWith('procest · ', $entries[1]->jsonSerialize()['subline']);
		$this->assertStringStartsWith('Open Register · ', $entries[2]->jsonSerialize()['subline']);
	}

	// --- Excerpts ----------------------------------------------------------

	/**
	 * @spec openspec/specs/unified-search-provider/spec.md#scenario-excerpt-around-the-matched-term
	 */
	public function testExcerptAroundMatchedTerm(): void {
		$user = $this->createMock(IUser::class);
		$query = $this->mockQuery(['term' => 'Jansen']);

		$this->objectService->method('searchObjectsPaginated')->willReturn([
			'results' => [
				[
					'title' => 'Obj',
					'notes' => 'afspraak met mevrouw Jansen over de vergunning volgende week',
					'@self' => ['id' => 'e1', 'register' => 1, 'schema' => 2],
				],
			],
			'total' => 1,
		]);
		$this->deepLinkRegistry->method('resolveUrl')->willReturn(null);
		$this->deepLinkRegistry->method('resolveIcon')->willReturn(null);
		$this->deepLinkRegistry->method('resolve')->willReturn(null);
		$this->urlGenerator->method('linkToRoute')->willReturn('/objects/e1');

		$subline = $this->provider->search($user, $query)->jsonSerialize()['entries'][0]->jsonSerialize()['subline'];
		$this->assertStringContainsString('Jansen', $subline);
	}

	/**
	 * @spec openspec/specs/unified-search-provider/spec.md#scenario-fallback-when-the-match-is-not-in-a-string-field
	 */
	public function testExcerptFallsBackToSummaryWhenMatchNotInString(): void {
		$user = $this->createMock(IUser::class);
		$query = $this->mockQuery(['term' => '42']);

		$this->objectService->method('searchObjectsPaginated')->willReturn([
			'results' => [
				[
					'title' => 'Obj',
					'amount' => 42,
					'summary' => 'Kapvergunning eik Kerkstraat',
					'@self' => ['id' => 'e2', 'register' => 1, 'schema' => 2],
				],
			],
			'total' => 1,
		]);
		$this->deepLinkRegistry->method('resolveUrl')->willReturn(null);
		$this->deepLinkRegistry->method('resolveIcon')->willReturn(null);
		$this->deepLinkRegistry->method('resolve')->willReturn(null);
		$this->urlGenerator->method('linkToRoute')->willReturn('/objects/e2');

		$subline = $this->provider->search($user, $query)->jsonSerialize()['entries'][0]->jsonSerialize()['subline'];
		$this->assertStringEndsWith('Kapvergunning eik Kerkstraat', $subline);
	}

	public function testExcerptMultibyteSafe(): void {
		$user = $this->createMock(IUser::class);
		$query = $this->mockQuery(['term' => 'café']);

		$this->objectService->method('searchObjectsPaginated')->willReturn([
			'results' => [
				[
					'title' => 'Obj',
					'notes' => str_repeat('é', 80) . ' bezoek aan het café in de buurt ' . str_repeat('ü', 80),
					'@self' => ['id' => 'e3', 'register' => 1, 'schema' => 2],
				],
			],
			'total' => 1,
		]);
		$this->deepLinkRegistry->method('resolveUrl')->willReturn(null);
		$this->deepLinkRegistry->method('resolveIcon')->willReturn(null);
		$this->deepLinkRegistry->method('resolve')->willReturn(null);
		$this->urlGenerator->method('linkToRoute')->willReturn('/objects/e3');

		$subline = $this->provider->search($user, $query)->jsonSerialize()['entries'][0]->jsonSerialize()['subline'];
		$this->assertStringContainsString('café', $subline);
		// Ellipsis present on both truncated edges.
		$this->assertStringContainsString('…', $subline);
	}

	// --- Pagination --------------------------------------------------------

	/**
	 * @spec openspec/specs/unified-search-provider/spec.md#scenario-full-first-page-returns-a-cursor
	 */
	public function testFullFirstPageReturnsCursor(): void {
		$user = $this->createMock(IUser::class);
		$query = $this->mockQuery(['term' => 'x'], 25, null);

		$results = [];
		for ($i = 0; $i < 25; $i++) {
			$results[] = ['title' => 'O' . $i, '@self' => ['id' => 'p' . $i, 'register' => 1, 'schema' => 2]];
		}
		$this->objectService->method('searchObjectsPaginated')->willReturn(['results' => $results, 'total' => 60]);
		$this->deepLinkRegistry->method('resolveUrl')->willReturn(null);
		$this->deepLinkRegistry->method('resolveIcon')->willReturn(null);
		$this->deepLinkRegistry->method('resolve')->willReturn(null);
		$this->urlGenerator->method('linkToRoute')->willReturn('/objects/p');

		$serialised = $this->provider->search($user, $query)->jsonSerialize();
		$this->assertCount(25, $serialised['entries']);
		$this->assertSame(25, $serialised['cursor']);
		$this->assertTrue($serialised['isPaginated']);
	}

	/**
	 * @spec openspec/specs/unified-search-provider/spec.md#scenario-requesting-the-next-page-continues-without-duplicates
	 * @spec openspec/specs/zoeken-filteren/spec.md#scenario-pagination-via-isearchquery
	 */
	public function testSecondPageUsesCursorOffset(): void {
		$user = $this->createMock(IUser::class);
		$query = $this->mockQuery(['term' => 'x'], 25, '25');

		$this->objectService->expects($this->once())
			->method('searchObjectsPaginated')
			->with(
				$this->callback(function (array $q) {
					return $q['_offset'] === 25 && $q['_limit'] === 25;
				}),
				$this->isTrue(),
				$this->isTrue()
			)
			->willReturn(['results' => [], 'total' => 60]);

		$this->provider->search($user, $query);
	}

	/**
	 * @spec openspec/specs/unified-search-provider/spec.md#scenario-short-page-completes-the-result
	 */
	public function testShortPageCompletesResult(): void {
		$user = $this->createMock(IUser::class);
		$query = $this->mockQuery(['term' => 'x'], 25, null);

		$results = [
			['title' => 'O1', '@self' => ['id' => 's1', 'register' => 1, 'schema' => 2]],
		];
		$this->objectService->method('searchObjectsPaginated')->willReturn(['results' => $results, 'total' => 1]);
		$this->deepLinkRegistry->method('resolveUrl')->willReturn(null);
		$this->deepLinkRegistry->method('resolveIcon')->willReturn(null);
		$this->deepLinkRegistry->method('resolve')->willReturn(null);
		$this->urlGenerator->method('linkToRoute')->willReturn('/objects/s1');

		$serialised = $this->provider->search($user, $query)->jsonSerialize();
		$this->assertCount(1, $serialised['entries']);
		$this->assertFalse($serialised['isPaginated']);
	}

	// --- ObjectEntity normalisation + title fallbacks ---------------------

	public function testSearchWithObjectEntityResults(): void {
		$user = $this->createMock(IUser::class);
		$query = $this->mockQuery([]);

		$objectEntity = RealObjectEntity::fromSerialised([
			'title' => 'Entity Object',
			'@self' => ['id' => 'uuid-456', 'register' => 1, 'schema' => 2],
		]);

		$this->objectService->method('searchObjectsPaginated')
			->willReturn(['results' => [$objectEntity], 'total' => 1]);

		$this->deepLinkRegistry->method('resolveUrl')->willReturn(null);
		$this->deepLinkRegistry->method('resolveIcon')->willReturn(null);
		$this->deepLinkRegistry->method('resolve')->willReturn(null);
		$this->urlGenerator->method('linkToRoute')->willReturn('/openregister/objects/uuid-456');

		$result = $this->provider->search($user, $query);
		$entries = $result->jsonSerialize()['entries'];
		$this->assertSame('Entity Object', $entries[0]->jsonSerialize()['title']);
	}

	public function testSearchResultWithNameFallback(): void {
		$user = $this->createMock(IUser::class);
		$query = $this->mockQuery([]);

		$this->objectService->method('searchObjectsPaginated')->willReturn([
			'results' => [
				['@self' => ['id' => 'uuid-789', 'register' => 1, 'schema' => 2, 'name' => 'My Object Name']],
			],
			'total' => 1,
		]);

		$this->deepLinkRegistry->method('resolveUrl')->willReturn(null);
		$this->deepLinkRegistry->method('resolveIcon')->willReturn(null);
		$this->deepLinkRegistry->method('resolve')->willReturn(null);
		$this->urlGenerator->method('linkToRoute')->willReturn('/objects/uuid-789');

		$result = $this->provider->search($user, $query);
		$this->assertSame('My Object Name', $result->jsonSerialize()['entries'][0]->jsonSerialize()['title']);
	}

	public function testSearchResultWithUuidFallback(): void {
		$user = $this->createMock(IUser::class);
		$query = $this->mockQuery([]);

		$this->objectService->method('searchObjectsPaginated')->willReturn([
			'results' => [
				['@self' => ['id' => 'uuid-fallback', 'register' => 1, 'schema' => 2]],
			],
			'total' => 1,
		]);

		$this->deepLinkRegistry->method('resolveUrl')->willReturn(null);
		$this->deepLinkRegistry->method('resolveIcon')->willReturn(null);
		$this->deepLinkRegistry->method('resolve')->willReturn(null);
		$this->urlGenerator->method('linkToRoute')->willReturn('/objects/uuid-fallback');

		$result = $this->provider->search($user, $query);
		$this->assertSame('uuid-fallback', $result->jsonSerialize()['entries'][0]->jsonSerialize()['title']);
	}

	/**
	 * The change itself: the provider must ASK for file text.
	 *
	 * Without `_content_search` the pipeline searches object metadata only, so
	 * a term living solely inside an attached PDF finds nothing while
	 * OpenRegister holds it indexed. Asserted on the flag reaching the
	 * pipeline, because that is the whole of the change — the fan-out itself
	 * is ContentSearchHandler's tested behaviour, not the provider's.
	 */
	public function testSearchAsksThePipelineForAttachedFileText(): void {
		$user = $this->createMock(IUser::class);
		$query = $this->mockQuery(['term' => 'aanbesteding']);

		$this->objectService->expects($this->once())
			->method('searchObjectsPaginated')
			->with(
				$this->callback(function (array $q) {
					return ($q['_content_search'] ?? null) === true;
				}),
				$this->isTrue(),
				$this->isTrue()
			)
			->willReturn(['results' => [], 'total' => 0]);

		$this->provider->search($user, $query);
	}

	/**
	 * Widening the MATCH must not widen the ENTITLEMENT.
	 *
	 * `_content_search` is only safe because the chunk fan-out receives the
	 * same `_rbac` / `_multitenancy` flags as the metadata arm — a chunk hit
	 * on an object the caller may not read is filtered by the same pipeline.
	 * If a later edit ever turned content search on while relaxing either
	 * flag, file text would become a side channel around object visibility.
	 * That is the one way this change could become a disclosure, so it is
	 * pinned rather than reasoned about.
	 */
	public function testContentSearchNeverTravelsWithRelaxedGuards(): void {
		$user = $this->createMock(IUser::class);
		$query = $this->mockQuery(['term' => 'aanbesteding']);

		$seen = [];
		$this->objectService->method('searchObjectsPaginated')
			->willReturnCallback(
				function (array $q, bool $rbac = true, bool $multitenancy = true) use (&$seen) {
					$seen = ['content' => ($q['_content_search'] ?? null), 'rbac' => $rbac, 'mt' => $multitenancy];
					return ['results' => [], 'total' => 0];
				}
			);

		$this->provider->search($user, $query);

		$this->assertTrue($seen['content'], 'content search must be on');
		$this->assertTrue($seen['rbac'], 'and RBAC must still be on alongside it');
		$this->assertTrue($seen['mt'], 'and so must multitenancy');
	}

	/**
	 * A schema opted out of search stays opted out with content search on.
	 *
	 * The provider narrows by `searchable = true`. Content search widens the
	 * match, and must not reach around that narrowing — otherwise a schema
	 * excluded from search would still surface through the text of its
	 * attached files.
	 */
	public function testAnOptedOutSchemaIsNotReachableViaFileText(): void {
		// A provider of its own, because setUp() stubs findNonSearchableIds()
		// to [] and a second stub on the same mock does not replace the first.
		$schemaMapper = $this->createMock(SchemaMapper::class);
		$schemaMapper->method('findNonSearchableIds')->willReturn([42]);
		$schemaMapper->method('findSearchableIds')->willReturn([1, 2, 3]);

		$objectService = $this->createMock(ObjectService::class);
		$objectService->expects($this->never())->method('searchObjectsPaginated');

		$provider = $this->buildProvider($schemaMapper, $this->registerMapper, $objectService);

		$result = $provider->search(
			$this->createMock(IUser::class),
			$this->mockQuery(['term' => 'aanbesteding', 'schema' => '42'])
		);

		$this->assertSame([], $result->jsonSerialize()['entries']);
	}

	// --- Access rules live in the pipeline: the provider only switches them on ---

	/**
	 * Build a provider whose pipeline double applies the access rules to a fixed
	 * corpus ONLY when it is called with RBAC and multitenancy on, as the real
	 * pipeline does. Flip either flag in the provider and the double returns
	 * the whole corpus, which the tests below then see.
	 *
	 * @param array<int, array<string, mixed>> $corpus Rows with a `visible` key naming who may see them.
	 * @param callable $visible fn(array $row): bool, the pipeline's access decision.
	 *
	 * @return ObjectsProvider
	 */
	private function buildAccessProvider(array $corpus, callable $visible): ObjectsProvider {
		[$provider] = $this->buildManySchemaProvider(
			2,
			function (array $q, bool $rbac, bool $mt) use ($corpus, $visible) {
				$rows = [];
				foreach ($corpus as $row) {
					if (($rbac === true && $mt === true) === false || $visible($row) === true) {
						$rows[] = $row;
					}
				}

				return ['results' => $rows, 'total' => count($rows)];
			}
		);

		return $provider;
	}

	/**
	 * @spec openspec/specs/unified-search-provider/spec.md#scenario-user-only-sees-objects-they-may-read
	 * @spec openspec/specs/unified-search-provider/spec.md#scenario-published-objects-are-findable-without-an-explicit-grant
	 * @spec openspec/specs/unified-search-provider/spec.md#scenario-unpublished-and-depublished-objects-are-hidden-from-ungranted-users
	 *
	 * @return void
	 */
	public function testTheProviderListsOnlyWhatThePipelineAuthorisesForTheReader(): void {
		$corpus = [
			['title' => 'Client Jansen', 'granted' => true, '@self' => ['id' => 'c1', 'register' => 1, 'schema' => 1]],
			['title' => 'Salary Jansen', 'granted' => false, '@self' => ['id' => 's1', 'register' => 1, 'schema' => 2]],
			['title' => 'Subsidieregeling', 'granted' => false, '@self' => ['id' => 'p1', 'register' => 1, 'schema' => 2, 'published' => '2020-01-01', 'depublished' => null]],
			['title' => 'Draft subsidieregeling', 'granted' => false, '@self' => ['id' => 'p2', 'register' => 1, 'schema' => 2, 'published' => null, 'depublished' => null]],
			['title' => 'Withdrawn subsidieregeling', 'granted' => false, '@self' => ['id' => 'p3', 'register' => 1, 'schema' => 2, 'published' => '2019-01-01', 'depublished' => '2020-01-01']],
		];
		$provider = $this->buildAccessProvider(
			$corpus,
			fn (array $row): bool => $row['granted'] === true
				|| (
					($row['@self']['published'] ?? null) !== null
					&& ($row['@self']['depublished'] ?? null) === null
				)
		);

		$titles = $this->titlesOf($provider->search($this->createMock(IUser::class), $this->mockQuery(['term' => 'Jansen'])));

		$this->assertSame(['Client Jansen', 'Subsidieregeling'], $titles, 'granted and published rows are listed');
		$this->assertNotContains('Salary Jansen', $titles, 'an ungranted schema stays out');
		$this->assertNotContains('Draft subsidieregeling', $titles, 'an unpublished row stays out');
		$this->assertNotContains('Withdrawn subsidieregeling', $titles, 'a depublished row stays out');
	}

	/**
	 * @spec openspec/specs/unified-search-provider/spec.md#scenario-tenant-isolation-in-search-results
	 * @spec openspec/specs/unified-search-provider/spec.md#scenario-soft-deleted-objects-never-appear
	 *
	 * @return void
	 */
	public function testTheProviderNeverWidensToAnotherOrganisationOrToDeletedRows(): void {
		$corpus = [
			['title' => 'Kerkstraat A', 'org' => 'gemeente-a', 'deleted' => false, '@self' => ['id' => 'a1', 'register' => 1, 'schema' => 1]],
			['title' => 'Kerkstraat B', 'org' => 'gemeente-b', 'deleted' => false, '@self' => ['id' => 'b1', 'register' => 1, 'schema' => 1]],
			['title' => 'Kerkstraat A gone', 'org' => 'gemeente-a', 'deleted' => true, '@self' => ['id' => 'a2', 'register' => 1, 'schema' => 1]],
		];
		$provider = $this->buildAccessProvider(
			$corpus,
			fn (array $row): bool => $row['org'] === 'gemeente-a' && $row['deleted'] === false
		);

		$titles = $this->titlesOf($provider->search($this->createMock(IUser::class), $this->mockQuery(['term' => 'kerkstraat'])));

		$this->assertSame(['Kerkstraat A'], $titles, 'only the active organisation, and only live rows');
	}

	// --- Many-schema instances: bounded chunks -----------------------------

	/**
	 * Build a provider over $count searchable schemas (ids 1..$count) and
	 * an ObjectService double answering every chunk through $answer.
	 *
	 * @param int $count Number of searchable schemas.
	 * @param callable $answer fn(array $query): array — the page for one chunk call.
	 *
	 * @return array{0: ObjectsProvider, 1: ObjectService&MockObject}
	 */
	private function buildManySchemaProvider(int $count, callable $answer): array {
		$schemaMapper = $this->createMock(SchemaMapper::class);
		$schemaMapper->method('findNonSearchableIds')->willReturn([]);
		$schemaMapper->method('findSearchableIds')->willReturn(range(1, $count));

		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('searchObjectsPaginated')->willReturnCallback(
			fn (array $q, bool $rbac = true, bool $mt = true) => $answer($q, $rbac, $mt)
		);

		$this->deepLinkRegistry->method('resolveUrl')->willReturn(null);
		$this->deepLinkRegistry->method('resolveIcon')->willReturn(null);
		$this->deepLinkRegistry->method('resolve')->willReturn(null);
		$this->urlGenerator->method('linkToRoute')->willReturn('/objects/x');

		return [$this->buildProvider($schemaMapper, $this->registerMapper, $objectService), $objectService];
	}

	/**
	 * Titles of the entries of a search result, in order.
	 *
	 * @return string[]
	 */
	private function titlesOf(SearchResult $result): array {
		return array_map(
			fn ($entry) => $entry->jsonSerialize()['title'],
			$result->jsonSerialize()['entries']
		);
	}

	/**
	 * A cross-schema search is one UNION over one table per schema, and the
	 * database locks every table and index for the whole statement. 1,272
	 * schemas exhausted Postgres's lock table and the section went blank.
	 * The provider must never let one pipeline call span more than 50.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#scenario-a-many-schema-instance-still-answers
	 * @spec openspec/specs/unified-search-provider/spec.md#scenario-very-high-searchable-schema-count-does-not-trip-db-limits
	 */
	public function testManySchemasAreSearchedInBoundedChunks(): void {
		$calls = [];
		[$provider] = $this->buildManySchemaProvider(120, function (array $q, bool $rbac, bool $mt) use (&$calls) {
			$calls[] = ['schema' => $q['@self']['schema'], 'q' => $q, 'rbac' => $rbac, 'mt' => $mt];
			return ['results' => [], 'total' => 0];
		});

		$provider->search($this->createMock(IUser::class), $this->mockQuery(['term' => 'Dakkapel']));

		$this->assertCount(3, $calls, '120 schemas at 50 per call is three calls');
		$seen = [];
		foreach ($calls as $call) {
			$this->assertLessThanOrEqual(50, count($call['schema']), 'no call spans more than SCHEMA_CHUNK_SIZE schemas');
			$this->assertTrue($call['rbac'], 'every chunk keeps RBAC on');
			$this->assertTrue($call['mt'], 'every chunk keeps multitenancy on');
			$this->assertTrue($call['q']['_content_search'], 'every chunk keeps content search on');
			$this->assertSame('Dakkapel', $call['q']['_search']);
			$this->assertSame(0, $call['q']['_offset'], 'a chunk answers from its own head');
			$this->assertSame(25, $call['q']['_limit'], 'first page: the head is one page long');
			$seen = array_merge($seen, $call['schema']);
		}

		sort($seen);
		$this->assertSame(range(1, 120), $seen, 'the chunks cover every searchable schema exactly once');
	}

	/**
	 * The pipeline orders a cross-schema page by `_search_score DESC,
	 * _uuid ASC`. Chunks arrive in their own order; the merged page must
	 * come out in that same order, then be cut to the page size.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-the-provider-must-bound-the-number-of-schemas-one-pipeline-query-spans
	 * @spec openspec/specs/unified-search-provider/spec.md#scenario-results-are-ordered-and-paginated-across-batches
	 */
	public function testChunkPagesAreMergedInPipelineOrderAndSliced(): void {
		[$provider] = $this->buildManySchemaProvider(60, function (array $q) {
			if (in_array(1, $q['@self']['schema'], true) === true) {
				return [
					'results' => [
						['title' => 'c', '@self' => ['id' => 'c', 'register' => 1, 'schema' => 1]],
						['title' => 'a', '@self' => ['id' => 'a', 'register' => 1, 'schema' => 1]],
						['title' => 'z', '@self' => ['id' => 'z', 'register' => 1, 'schema' => 1, 'relevance' => 90.0]],
					],
					'total' => 3,
				];
			}

			return [
				'results' => [
					['title' => 'b', '@self' => ['id' => 'b', 'register' => 1, 'schema' => 51]],
					['title' => 'd', '@self' => ['id' => 'd', 'register' => 1, 'schema' => 51]],
				],
				'total' => 2,
			];
		});

		$result = $provider->search($this->createMock(IUser::class), $this->mockQuery(['term' => 'x'], 3));
		$serialised = $result->jsonSerialize();

		$this->assertSame(['z', 'a', 'b'], $this->titlesOf($result), 'relevance first, then uuid, cut at the page size');
		$this->assertTrue($serialised['isPaginated'], 'a full page implies more');
		$this->assertSame(3, $serialised['cursor']);
	}

	/**
	 * A later page only exists after the merge, so every chunk must answer
	 * its whole head up to the end of the page, and the page is sliced from
	 * the merged head; no uuid from the first page may reappear.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#scenario-results-are-ordered-and-paginated-across-batches
	 */
	public function testSecondPageAcrossChunksSlicesTheMergedHead(): void {
		$calls = [];
		[$provider] = $this->buildManySchemaProvider(60, function (array $q) use (&$calls) {
			$calls[] = $q;
			$prefix = 'q';
			if (in_array(1, $q['@self']['schema'], true) === true) {
				$prefix = 'p';
			}

			$rows = [];
			for ($i = 0; $i < 30; $i++) {
				$id = sprintf('%s%02d', $prefix, $i);
				$rows[] = ['title' => $id, '@self' => ['id' => $id, 'register' => 1, 'schema' => 1]];
			}

			return ['results' => $rows, 'total' => 30];
		});

		$result = $provider->search($this->createMock(IUser::class), $this->mockQuery(['term' => 'x'], 25, '25'));

		$this->assertCount(2, $calls);
		foreach ($calls as $q) {
			$this->assertSame(50, $q['_limit'], 'each chunk answers everything up to the end of page two');
			$this->assertSame(0, $q['_offset']);
		}

		$titles = $this->titlesOf($result);
		$this->assertCount(25, $titles);
		$this->assertSame('p25', $titles[0], 'page two starts where page one (p00..p24) ended');
		$this->assertSame('q19', $titles[24]);
		$this->assertSame(50, $result->jsonSerialize()['cursor']);
	}

	/**
	 * One chunk failing is an ERROR in the log and a gap in the page, not a
	 * silent empty section: the other chunks still answer.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#scenario-a-failed-chunk-does-not-blank-the-section
	 */
	public function testAFailedChunkIsLoggedAsAnErrorAndTheOthersStillAnswer(): void {
		[$provider] = $this->buildManySchemaProvider(60, function (array $q) {
			if (in_array(1, $q['@self']['schema'], true) === true) {
				throw new \RuntimeException('SQLSTATE[53200]: out of shared memory');
			}

			return [
				'results' => [['title' => 'survivor', '@self' => ['id' => 's', 'register' => 1, 'schema' => 51]]],
				'total' => 1,
			];
		});

		$this->logger->expects($this->once())
			->method('error')
			->with(
				$this->stringContains('schema chunk'),
				$this->callback(function (array $ctx) {
					return $ctx['chunk'] === 1
						&& $ctx['chunks'] === 2
						&& $ctx['schemas'] === range(1, 50)
						&& str_contains($ctx['error'], 'out of shared memory')
						&& $ctx['exception'] instanceof \RuntimeException;
				})
			);

		$result = $provider->search($this->createMock(IUser::class), $this->mockQuery(['term' => 'x']));

		$this->assertSame(['survivor'], $this->titlesOf($result));
		$this->assertFalse($result->jsonSerialize()['isPaginated']);
	}

	/**
	 * A schema that declares an ordering date orders equally relevant hits on
	 * it, newest first; a hit without one comes after, and relevance still
	 * leads. Without declarations the merge is the pipeline's own order.
	 *
	 * @spec openspec/changes/archive/2026-12-05-platform-search-provider/specs/unified-search-provider/spec.md#requirement-a-schema-declares-its-result-title-subline-and-ordering-date-req-psp-002
	 */
	public function testADeclaredOrderingDateBreaksRelevanceTies(): void {
		$declaring = new Schema();
		$declaring->setConfiguration([SearchResultDeclaration::ANNOTATION => ['orderDateProperty' => 'receivedAt']]);
		$schemaMapper = $this->createMock(SchemaMapper::class);
		$schemaMapper->method('findNonSearchableIds')->willReturn([]);
		$schemaMapper->method('findSearchableIds')->willReturn(range(1, 60));
		$schemaMapper->method('find')->willReturnCallback(static fn (int|string $id): Schema => ((int)$id === 1) ? $declaring : new Schema());

		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('searchObjectsPaginated')->willReturnCallback(
			static function (array $q): array {
				if (in_array(1, $q['@self']['schema'], true) === true) {
					return [
						'results' => [
							['title' => 'old', 'receivedAt' => '2026-01-01', '@self' => ['id' => 'a', 'register' => 1, 'schema' => 1]],
							['title' => 'new', 'receivedAt' => '2026-06-01', '@self' => ['id' => 'b', 'register' => 1, 'schema' => 1]],
							['title' => 'undated', '@self' => ['id' => '0', 'register' => 1, 'schema' => 1]],
							['title' => 'relevant', 'receivedAt' => '2020-01-01', '@self' => ['id' => 'y', 'register' => 1, 'schema' => 1, 'relevance' => 5.0]],
						],
						'total' => 4,
					];
				}

				return ['results' => [['title' => 'other', 'receivedAt' => '2027-01-01', '@self' => ['id' => 'c', 'register' => 1, 'schema' => 51]]], 'total' => 1];
			}
		);
		$this->deepLinkRegistry->method('resolveUrl')->willReturn(null);
		$this->deepLinkRegistry->method('resolveIcon')->willReturn(null);
		$this->deepLinkRegistry->method('resolve')->willReturn(null);
		$this->urlGenerator->method('linkToRoute')->willReturn('/objects/x');

		$preview = new ObjectPreviewFormatter(
			$this->urlGenerator,
			$this->l10n,
			new ObjectPreviewSources(container: new OneServiceContainer(ObjectOperationsInterface::class, $objectService), deepLinkRegistry: $this->deepLinkRegistry, schemaMapper: $schemaMapper, registerMapper: $this->registerMapper),
			$this->logger
		);
		$declarations = new SearchResultDeclarations($schemaMapper, $this->logger);
		$provider = fn (?SearchResultDeclarations $with): ObjectsProvider => new ObjectsProvider(
			new OneServiceContainer(ObjectOperationsInterface::class, $objectService),
			new \OCA\OpenRegister\Db\SchemaCatalog($this->registerMapper, $schemaMapper, $this->createMock(\OCA\OpenRegister\Db\MagicMapperInterface::class)),
			new \OCA\OpenRegister\Search\ObjectsProviderOutput($this->l10n, new ObjectSearchResultFormatter(new \OCA\OpenRegister\Service\Search\SearchHitLinks($this->urlGenerator, $this->deepLinkRegistry, new \OCA\OpenRegister\Service\Search\SearchHitExcerpt()), $preview, $with), $this->logger, $with)
		);

		$user = $this->createMock(IUser::class);
		$this->assertSame(['relevant', 'new', 'old', 'undated', 'other'], $this->titlesOf($provider($declarations)->search($user, $this->mockQuery(['term' => 'x'], 10))));
		$this->assertSame(['relevant', 'undated', 'old', 'new', 'other'], $this->titlesOf($provider(null)->search($user, $this->mockQuery(['term' => 'x'], 10))));
	}

	/**
	 * Rows of every shape order the same way across chunks: an entity row is
	 * ordered on its own relevance, uuid and declared date, a row whose
	 * `@self` is not an array or names no numeric schema has no date and
	 * sorts after the dated ones, its uuid read from the row itself.
	 *
	 * @spec openspec/changes/archive/2026-12-05-platform-search-provider/specs/unified-search-provider/spec.md#requirement-a-schema-declares-its-result-title-subline-and-ordering-date-req-psp-002
	 */
	public function testEntityRowsAndRowsWithoutAUsableSelfOrderAcrossChunks(): void {
		$declaring = new Schema();
		$declaring->setConfiguration([SearchResultDeclaration::ANNOTATION => ['orderDateProperty' => 'receivedAt']]);
		$schemaMapper = $this->createMock(SchemaMapper::class);
		$schemaMapper->method('findNonSearchableIds')->willReturn([]);
		$schemaMapper->method('findSearchableIds')->willReturn(range(1, 60));
		$schemaMapper->method('find')->willReturnCallback(static fn (int|string $id): Schema => ((int)$id === 1) ? $declaring : new Schema());

		$entity = static function (string $uuid, string $name, ?string $date, ?float $relevance=null): ObjectEntity {
			$object = new ObjectEntity();
			$object->setUuid($uuid);
			$object->setName($name);
			$object->setSchema('1');
			$object->setRegister('1');
			$object->setObject(array_filter(['title' => $name, 'receivedAt' => $date]));
			if ($relevance !== null) {
				$object->setRelevance($relevance);
			}

			return $object;
		};

		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('searchObjectsPaginated')->willReturnCallback(
			static function (array $q) use ($entity): array {
				if (in_array(1, $q['@self']['schema'], true) === true) {
					return [
						'results' => [
							$entity('e-old', 'entity old', '2026-01-01'),
							$entity('e-new', 'entity new', '2026-06-01'),
							$entity('e-top', 'entity relevant', null, 9.0),
						],
						'total' => 3,
					];
				}

				return [
					'results' => [
						['title' => 'self is text', 'id' => 'b-row', '@self' => 'broken'],
						['title' => 'schema is a slug', 'receivedAt' => '2030-01-01', '@self' => ['id' => 'a-row', 'register' => 1, 'schema' => 'zaak']],
					],
					'total' => 2,
				];
			}
		);
		$this->deepLinkRegistry->method('resolveUrl')->willReturn(null);
		$this->deepLinkRegistry->method('resolveIcon')->willReturn(null);
		$this->deepLinkRegistry->method('resolve')->willReturn(null);
		$this->urlGenerator->method('linkToRoute')->willReturn('/objects/x');

		$preview = new ObjectPreviewFormatter(
			$this->urlGenerator,
			$this->l10n,
			new ObjectPreviewSources(container: new OneServiceContainer(ObjectOperationsInterface::class, $objectService), deepLinkRegistry: $this->deepLinkRegistry, schemaMapper: $schemaMapper, registerMapper: $this->registerMapper),
			$this->logger
		);
		$declarations = new SearchResultDeclarations($schemaMapper, $this->logger);
		$provider = new ObjectsProvider(
			new OneServiceContainer(ObjectOperationsInterface::class, $objectService),
			new \OCA\OpenRegister\Db\SchemaCatalog($this->registerMapper, $schemaMapper, $this->createMock(\OCA\OpenRegister\Db\MagicMapperInterface::class)),
			new \OCA\OpenRegister\Search\ObjectsProviderOutput($this->l10n, new ObjectSearchResultFormatter(new \OCA\OpenRegister\Service\Search\SearchHitLinks($this->urlGenerator, $this->deepLinkRegistry, new \OCA\OpenRegister\Service\Search\SearchHitExcerpt()), $preview, $declarations), $this->logger, $declarations)
		);

		$this->assertSame(
			['entity relevant', 'entity new', 'entity old', 'schema is a slug', 'self is text'],
			$this->titlesOf($provider->search($this->createMock(IUser::class), $this->mockQuery(['term' => 'x'], 10)))
		);
	}

	/**
	 * 🔴 An `app:` scope narrows the schema list BEFORE the chunk loop to the
	 * schemas that app claims in the deep-link registry (content-search-index).
	 *
	 * It used to be parsed and then ignored, so `app:dossiq` searched every
	 * searchable schema.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-the-provider-accepts-scopes-and-advertises-them
	 */
	public function testAnAppScopeSearchesOnlyTheSchemasThatAppClaims(): void {
		$schema = static function (int $id, string $slug): Schema {
			$entity = new Schema();
			$entity->setId($id);
			$entity->setSlug($slug);
			return $entity;
		};
		$register = new \OCA\OpenRegister\Db\Register();
		$register->setSlug('zaken');
		$register->setSchemas([1, 2, 3]);

		$schemaMapper = $this->createMock(SchemaMapper::class);
		$schemaMapper->method('findNonSearchableIds')->willReturn([]);
		$schemaMapper->method('findSearchableIds')->willReturn([1, 2, 3]);
		$schemaMapper->method('findAll')->willReturn([$schema(1, 'case'), $schema(2, 'contact'), $schema(3, 'invoice')]);
		$registerMapper = $this->createMock(RegisterMapper::class);
		$registerMapper->method('findAll')->willReturn([$register]);

		$deepLink = $this->createMock(\OCA\OpenRegister\Kernel\Contracts\Core\AppDeepLinksInterface::class);
		$deepLink->method('registrations')->willReturn(
			[
				new \OCA\OpenRegister\Dto\DeepLinkRegistration(appId: 'dossiq', registerSlug: 'zaken', schemaSlug: 'case', urlTemplate: '/c'),
				new \OCA\OpenRegister\Dto\DeepLinkRegistration(appId: 'dossiq', registerSlug: 'zaken', schemaSlug: 'invoice', urlTemplate: '/i'),
				new \OCA\OpenRegister\Dto\DeepLinkRegistration(appId: 'pipelinq', registerSlug: 'zaken', schemaSlug: 'contact', urlTemplate: '/p'),
			]
		);

		$objectService = $this->createMock(ObjectService::class);
		$asked = [];
		$objectService->method('searchObjectsPaginated')->willReturnCallback(
			function (array $query) use (&$asked): array {
				$asked[] = $query['@self']['schema'] ?? null;
				return ['results' => [], 'total' => 0];
			}
		);

		$catalog = new \OCA\OpenRegister\Db\SchemaCatalog($registerMapper, $schemaMapper, $this->createMock(\OCA\OpenRegister\Db\MagicMapperInterface::class));
		$output = new \OCA\OpenRegister\Search\ObjectsProviderOutput($this->l10n, $this->createMock(\OCA\OpenRegister\Service\Search\ObjectSearchResultFormatterInterface::class), $this->logger);
		$provider = new ObjectsProvider(
			new OneServiceContainer(ObjectOperationsInterface::class, $objectService),
			$catalog,
			$output,
			new \OCA\OpenRegister\Search\ObjectsProviderArms(scopeCatalog: new \OCA\OpenRegister\Search\SearchScopeCatalog(catalog: $catalog, logger: $this->logger, deepLink: $deepLink))
		);

		$provider->search($this->createMock(IUser::class), $this->mockQuery(['term' => 'x', 'scopes' => 'app:dossiq']));

		$this->assertSame([[1, 3]], $asked, 'one chunk, holding only the schemas dossiq claims');
	}

	/**
	 * A provider over three schemas: dossiq claims case and invoice, pipelinq contact, nobody note.
	 *
	 * @param array<int, mixed> $asked Collects the schema filter of every pipeline call.
	 *
	 * @return ObjectsProvider The provider.
	 */
	private function identityProvider(array &$asked): ObjectsProvider {
		$schema = static function (int $id, string $slug): Schema {
			$entity = new Schema();
			$entity->setId($id);
			$entity->setSlug($slug);
			return $entity;
		};
		$register = new \OCA\OpenRegister\Db\Register();
		$register->setSlug('zaken');
		$register->setSchemas([1, 2, 3, 4]);

		$schemaMapper = $this->createMock(SchemaMapper::class);
		$schemaMapper->method('findNonSearchableIds')->willReturn([]);
		$schemaMapper->method('findSearchableIds')->willReturn([1, 2, 3, 4]);
		$schemaMapper->method('findAll')->willReturn([$schema(1, 'case'), $schema(2, 'contact'), $schema(3, 'invoice'), $schema(4, 'note')]);
		$registerMapper = $this->createMock(RegisterMapper::class);
		$registerMapper->method('findAll')->willReturn([$register]);

		$deepLink = $this->createMock(\OCA\OpenRegister\Kernel\Contracts\Core\AppDeepLinksInterface::class);
		$deepLink->method('registrations')->willReturn(
			[
				new \OCA\OpenRegister\Dto\DeepLinkRegistration(appId: 'dossiq', registerSlug: 'zaken', schemaSlug: 'case', urlTemplate: '/c'),
				new \OCA\OpenRegister\Dto\DeepLinkRegistration(appId: 'pipelinq', registerSlug: 'zaken', schemaSlug: 'contact', urlTemplate: '/p'),
				new \OCA\OpenRegister\Dto\DeepLinkRegistration(appId: 'dossiq', registerSlug: 'zaken', schemaSlug: 'invoice', urlTemplate: '/i'),
			]
		);

		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('searchObjectsPaginated')->willReturnCallback(
			function (array $query) use (&$asked): array {
				$asked[] = $query['@self']['schema'] ?? null;
				return ['results' => [], 'total' => 0];
			}
		);

		$catalog = new \OCA\OpenRegister\Db\SchemaCatalog($registerMapper, $schemaMapper, $this->createMock(\OCA\OpenRegister\Db\MagicMapperInterface::class));
		$output = new \OCA\OpenRegister\Search\ObjectsProviderOutput($this->l10n, $this->createMock(\OCA\OpenRegister\Service\Search\ObjectSearchResultFormatterInterface::class), $this->logger);

		return new ObjectsProvider(
			new OneServiceContainer(ObjectOperationsInterface::class, $objectService),
			$catalog,
			$output,
			new \OCA\OpenRegister\Search\ObjectsProviderArms(scopeCatalog: new \OCA\OpenRegister\Search\SearchScopeCatalog(catalog: $catalog, logger: $this->logger, deepLink: $deepLink))
		);
	}

	/**
	 * 🔴 Searching within one app's identity searches only the pairs that app claimed.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-platform-search-provider/specs/unified-search-provider/spec.md#requirement-a-claiming-app-has-its-own-search-provider-identity-req-psp-001
	 */
	public function testSearchingWithinOneIdentityReturnsOnlyThatAppsPairs(): void {
		$asked = [];
		$provider = $this->identityProvider($asked);

		$provider->search($this->createMock(IUser::class), $this->mockQuery(['term' => 'x', 'provider' => 'dossiq']));
		$provider->search($this->createMock(IUser::class), $this->mockQuery(['term' => 'x', 'provider' => 'PipelinQ']));

		$this->assertSame([[1, 3], [2]], $asked, 'dossiq gets case and invoice, pipelinq (case-insensitively) contact');
	}

	/**
	 * 🔴 The unclaimed pair keeps the OpenRegister identity, and a search of everything is unchanged.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-platform-search-provider/specs/unified-search-provider/spec.md#requirement-a-claiming-app-has-its-own-search-provider-identity-req-psp-001
	 */
	public function testAnUnclaimedPairKeepsTheOpenRegisterIdentity(): void {
		$asked = [];
		$provider = $this->identityProvider($asked);

		$provider->search($this->createMock(IUser::class), $this->mockQuery(['term' => 'x', 'provider' => 'openregister']));
		$provider->search($this->createMock(IUser::class), $this->mockQuery(['term' => 'x']));
		$provider->search($this->createMock(IUser::class), $this->mockQuery(['term' => 'x', 'provider' => '']));

		$this->assertSame([[4], [1, 2, 3, 4], [1, 2, 3, 4]], $asked, 'note under OpenRegister; no or an empty filter searches every schema as before');
	}

	/**
	 * An identity that names nothing narrows to nothing rather than widening back to everything.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-platform-search-provider/specs/unified-search-provider/spec.md#requirement-a-claiming-app-has-its-own-search-provider-identity-req-psp-001
	 */
	public function testAnUnknownIdentitySearchesNothing(): void {
		$asked = [];
		$provider = $this->identityProvider($asked);

		$result = $provider->search($this->createMock(IUser::class), $this->mockQuery(['term' => 'x', 'provider' => 'keepiq']));

		$this->assertSame([], $asked, 'the pipeline is not asked at all');
		$this->assertSame([], $result->jsonSerialize()['entries']);
	}

	/**
	 * An explicit schema of another app is not searched within an identity; one of its own is.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-platform-search-provider/specs/unified-search-provider/spec.md#requirement-a-claiming-app-has-its-own-search-provider-identity-req-psp-001
	 */
	public function testAnExplicitSchemaMustBelongToTheIdentity(): void {
		$asked = [];
		$provider = $this->identityProvider($asked);

		$provider->search($this->createMock(IUser::class), $this->mockQuery(['term' => 'x', 'schema' => '2', 'provider' => 'dossiq']));
		$provider->search($this->createMock(IUser::class), $this->mockQuery(['term' => 'x', 'schema' => '3', 'provider' => 'dossiq']));

		$this->assertSame([3], $asked, 'contact belongs to pipelinq, invoice to dossiq');
	}

	/**
	 * Scopes and an identity narrow together: the intersection is searched.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-platform-search-provider/specs/unified-search-provider/spec.md#requirement-a-claiming-app-has-its-own-search-provider-identity-req-psp-001
	 */
	public function testScopesAndAnIdentityNarrowTogether(): void {
		$asked = [];
		$provider = $this->identityProvider($asked);

		$provider->search($this->createMock(IUser::class), $this->mockQuery(['term' => 'x', 'scopes' => 'schema:invoice,schema:contact', 'provider' => 'dossiq']));

		$this->assertSame([[3]], $asked);
	}

	/**
	 * A provider over schemas 1-3 with a file arm and the given index narrowing.
	 *
	 * @param array<int, array{0: mixed, 1: bool, 2: bool}> $asked Collects schema filter, _rbac and _multitenancy per pipeline call.
	 * @param \OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexNarrowing|null $narrowing The narrowing.
	 * @param bool $withFileArm Whether the file arm is wired.
	 *
	 * @return ObjectsProvider The provider.
	 */
	private function indexedProvider(array &$asked, ?\OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexNarrowing $narrowing, bool $withFileArm = true): ObjectsProvider {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('searchObjectsPaginated')->willReturnCallback(
			function (array $query, bool $_rbac = true, bool $_multitenancy = true) use (&$asked): array {
				$asked[] = [$query['@self']['schema'] ?? null, $_rbac, $_multitenancy];
				return ['results' => [], 'total' => 0];
			}
		);

		$catalog = new \OCA\OpenRegister\Db\SchemaCatalog($this->registerMapper, $this->schemaMapper, $this->createMock(\OCA\OpenRegister\Db\MagicMapperInterface::class));
		$output  = new \OCA\OpenRegister\Search\ObjectsProviderOutput($this->l10n, $this->createMock(\OCA\OpenRegister\Service\Search\ObjectSearchResultFormatterInterface::class), $this->logger);
		$fileArm = null;
		if ($withFileArm === true) {
			$fileArm = new \OCA\OpenRegister\Search\FileHitSearch(
				$this->createMock(\OCA\OpenRegister\Kernel\Contracts\ChunkMapperInterface::class),
				$this->createMock(\OCA\OpenRegister\Kernel\Contracts\FileOwnerLookupInterface::class),
				new OneServiceContainer(ObjectOperationsInterface::class, $this->createMock(\OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface::class)),
				$this->logger
			);
		}

		return new ObjectsProvider(
			new OneServiceContainer(ObjectOperationsInterface::class, $objectService),
			$catalog,
			$output,
			new \OCA\OpenRegister\Search\ObjectsProviderArms(
				scopeCatalog: new \OCA\OpenRegister\Search\SearchScopeCatalog(catalog: $catalog, logger: $this->logger),
				fileHits: $fileArm,
				indexNarrowing: $narrowing
			)
		);
	}

	/**
	 * A narrowing whose index covers schemas 1-3 and answers the given candidates.
	 *
	 * @param array<int, int> $candidates The schemas the index says can hit.
	 * @param bool            $enabled    Whether the flag is on.
	 *
	 * @return \OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexNarrowing
	 */
	private function narrowingAnswering(array $candidates, bool $enabled = true): \OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexNarrowing {
		$store = $this->createMock(\OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexStore::class);
		$store->method('supported')->willReturn(true);
		$store->method('candidateSchemas')->willReturn($candidates);
		$state = $this->createMock(\OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexState::class);
		$state->method('enabled')->willReturn($enabled);
		$state->method('coveredSchemas')->willReturn([1, 2, 3]);
		$state->method('cutSchemas')->willReturn([]);

		return new \OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexNarrowing($store, $state, $this->logger);
	}

	/**
	 * With the index on, only the schema the index names is opened, still with RBAC and multitenancy on.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
	 */
	public function testTheIndexNarrowsTheSchemasSearchedAndKeepsRbac(): void {
		$asked    = [];
		$provider = $this->indexedProvider($asked, $this->narrowingAnswering([2]));

		$provider->search($this->createMock(IUser::class), $this->mockQuery(['term' => 'klacht']));

		$this->assertSame([[[2], true, true]], $asked, 'one chunk holding schema 2, read with _rbac and _multitenancy');
	}

	/**
	 * A term the index finds nowhere opens no object table at all.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
	 */
	public function testANoMatchTermOpensNoTable(): void {
		$asked    = [];
		$provider = $this->indexedProvider($asked, $this->narrowingAnswering([]));

		$result = $provider->search($this->createMock(IUser::class), $this->mockQuery(['term' => 'zzzqqq']));

		$this->assertSame([], $asked);
		$this->assertSame([], $result->jsonSerialize()['entries']);
	}

	/**
	 * Index off, or no file arm wired: every searchable schema is searched as before.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
	 */
	public function testFallsBackToEverySchema(): void {
		$asked = [];
		$this->indexedProvider($asked, $this->narrowingAnswering([2], enabled: false))
			->search($this->createMock(IUser::class), $this->mockQuery(['term' => 'klacht']));
		$this->indexedProvider($asked, $this->narrowingAnswering([2]), withFileArm: false)
			->search($this->createMock(IUser::class), $this->mockQuery(['term' => 'klacht']));
		$this->indexedProvider($asked, null)
			->search($this->createMock(IUser::class), $this->mockQuery(['term' => 'klacht']));

		$this->assertSame([[[1, 2, 3], true, true], [[1, 2, 3], true, true], [[1, 2, 3], true, true]], $asked);
	}
	/**
	 * The search bar's term reaches the object search as `_search`, and each hit
	 * comes back as an entry with the object's name, a subline around the term and a URL.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#scenario-objects-appear-in-nc-global-search
	 *
	 * @return void
	 */
	public function testATermFromTheSearchBarComesBackAsEntries(): void {
		$user = $this->createMock(IUser::class);
		$query = $this->mockQuery(['term' => 'overlast']);

		$this->objectService->expects($this->once())
			->method('searchObjectsPaginated')
			->with($this->callback(static fn (array $q): bool => $q['_search'] === 'overlast'), $this->isTrue(), $this->isTrue())
			->willReturn(
				[
					'results' => [['title' => 'Overlast Kerkstraat', 'summary' => 'Geluidsoverlast na middernacht', '@self' => ['id' => 'm1', 'register' => 1, 'schema' => 2]]],
					'total' => 1,
				]
			);
		$this->deepLinkRegistry->method('resolveUrl')->willReturn(null);
		$this->deepLinkRegistry->method('resolveIcon')->willReturn(null);
		$this->deepLinkRegistry->method('resolve')->willReturn(null);
		$this->urlGenerator->method('linkToRoute')->willReturn('/apps/openregister/objects/m1');

		$entries = $this->provider->search($user, $query)->jsonSerialize()['entries'];

		$this->assertCount(1, $entries);
		$entry = $entries[0]->jsonSerialize();
		$this->assertSame('Overlast Kerkstraat', $entry['title']);
		$this->assertStringContainsString('Overlast', $entry['subline'], 'the subline quotes the text around the term');
		$this->assertSame('/apps/openregister/objects/m1', $entry['resourceUrl']);
	}//end testATermFromTheSearchBarComesBackAsEntries()

	/**
	 * A hit in a register and schema a consuming app claimed links to that app's page, not OpenRegister's.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#scenario-deep-linked-search-results
	 *
	 * @return void
	 */
	public function testAClaimedHitLinksToTheConsumingAppsPage(): void {
		$user = $this->createMock(IUser::class);
		$query = $this->mockQuery([]);

		$this->objectService->method('searchObjectsPaginated')->willReturn(
			['results' => [['title' => 'Publicatie', '@self' => ['id' => 'p1', 'register' => 1, 'schema' => 2]]], 'total' => 1]
		);
		$this->deepLinkRegistry->method('resolveUrl')->willReturn('/apps/opencatalogi/#/publications/p1');
		$this->deepLinkRegistry->method('resolveIcon')->willReturn('icon-opencatalogi');
		$this->deepLinkRegistry->method('resolve')->willReturn(new \OCA\OpenRegister\Dto\DeepLinkRegistration(appId: 'opencatalogi', registerSlug: 'r', schemaSlug: 's', urlTemplate: '', displayName: 'OpenCatalogi'));
		$this->urlGenerator->method('linkToRoute')->willReturn('/apps/openregister/objects/p1');

		$entry = $this->provider->search($user, $query)->jsonSerialize()['entries'][0]->jsonSerialize();

		$this->assertStringContainsString('/apps/opencatalogi/#/publications/p1', $entry['resourceUrl']);
		$this->assertStringNotContainsString('/apps/openregister/', $entry['resourceUrl']);
	}//end testAClaimedHitLinksToTheConsumingAppsPage()
}
