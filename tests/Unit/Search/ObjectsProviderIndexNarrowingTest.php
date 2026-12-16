<?php

/**
 * ObjectsProviderIndexNarrowingTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Search;

use OCA\OpenRegister\Tests\Unit\Support\OneServiceContainer;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\ChunkMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\FileOwnerLookupInterface;
use OCA\OpenRegister\Kernel\Contracts\KeywordChunkSearch;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Search\FileHitSearch;
use OCA\OpenRegister\Search\ObjectsProvider;
use OCA\OpenRegister\Search\ObjectsProviderOutput;
use OCA\OpenRegister\Search\SearchScopeCatalog;
use OCA\OpenRegister\Service\Search\ObjectSearchResultFormatterInterface;
use OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexNarrowing;
use OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexState;
use OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexStore;
use OCP\IL10N;
use OCP\IUser;
use OCP\Search\IFilter;
use OCP\Search\ISearchQuery;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * With the search index on, the object arm opens only the schemas the index names;
 * the file arm still searches every searchable schema.
 *
 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
 */
class ObjectsProviderIndexNarrowingTest extends TestCase {

	/**
	 * The pipeline queries the object arm made.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $objectQueries = [];

	/**
	 * The schema ids the file arm was asked about.
	 *
	 * @var list<list<int>>
	 */
	private array $fileSchemas = [];

	/**
	 * The provider over searchable schemas 5, 6 and 7, an index naming $candidates among the covered ones.
	 *
	 * @param array<int, int> $candidates  The schemas the index says can hold a hit.
	 * @param bool            $withFileArm Whether the file arm is wired.
	 * @param bool            $enabled     The index flag.
	 *
	 * @return ObjectsProvider The provider.
	 */
	private function provider(array $candidates, bool $withFileArm=true, bool $enabled=true): ObjectsProvider {
		$objectService = $this->createMock(ObjectOperationsInterface::class);
		$objectService->method('searchObjectsPaginated')->willReturnCallback(
			function (array $query): array {
				$this->objectQueries[] = $query;
				return ['results' => [], 'total' => 0];
			}
		);

		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('findNonSearchableIds')->willReturn([]);
		$schemas->method('findSearchableIds')->willReturn([5, 6, 7]);
		$schemas->method('findAll')->willReturn([]);
		$catalog = new SchemaCatalog($this->createMock(RegisterMapper::class), $schemas, $this->createMock(MagicMapperInterface::class));

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$logger = new NullLogger();

		$fileArm = null;
		if ($withFileArm === true) {
			$chunks = $this->createMock(ChunkMapperInterface::class);
			$chunks->method('searchByKeyword')->willReturnCallback(
				function (KeywordChunkSearch $search): array {
					return [];
				}
			);
			$fileArm = new FileHitSearch($chunks, $this->createMock(FileOwnerLookupInterface::class), new OneServiceContainer(ObjectOperationsInterface::class, $objectService), $logger);
		}

		$state = $this->createMock(SearchIndexState::class);
		$state->method('enabled')->willReturn($enabled);
		$state->method('coveredSchemas')->willReturn([5, 6, 7]);
		$store = $this->createMock(SearchIndexStore::class);
		$store->method('supported')->willReturn(true);
		$store->method('candidateSchemas')->willReturn($candidates);

		return new ObjectsProvider(
			new OneServiceContainer(ObjectOperationsInterface::class, $objectService),
			$catalog,
			new ObjectsProviderOutput($l10n, $this->createMock(ObjectSearchResultFormatterInterface::class), $logger),
			new \OCA\OpenRegister\Search\ObjectsProviderArms(
				scopeCatalog: new SearchScopeCatalog(catalog: $catalog, logger: $logger),
				fileHits: $fileArm,
				indexNarrowing: new SearchIndexNarrowing($store, $state, $logger)
			)
		);
	}

	/**
	 * A query for the term.
	 *
	 * @param string $term The term.
	 *
	 * @return ISearchQuery The query.
	 */
	private function query(string $term): ISearchQuery {
		$query = $this->createMock(ISearchQuery::class);
		$query->method('getTerm')->willReturn($term);
		$query->method('getLimit')->willReturn(25);
		$query->method('getCursor')->willReturn(null);
		$query->method('getFilter')->willReturnCallback(
			function (string $name) use ($term): ?IFilter {
				if ($name !== 'term') {
					return null;
				}

				$filter = $this->createMock(IFilter::class);
				$filter->method('get')->willReturn($term);
				return $filter;
			}
		);

		return $query;
	}

	public function testTheObjectArmOpensOnlyTheSchemasTheIndexNames(): void {
		$this->provider(candidates: [6])->search($this->createMock(IUser::class), $this->query('kapvergunning'));

		$this->assertCount(1, $this->objectQueries);
		$this->assertSame([6], $this->objectQueries[0]['@self']['schema']);
	}

	public function testATermNoSchemaHoldsOpensNoTable(): void {
		$result = $this->provider(candidates: [])->search($this->createMock(IUser::class), $this->query('zzzqqq'));

		$this->assertSame([], $this->objectQueries);
		$this->assertSame([], $result->jsonSerialize()['entries']);
	}

	public function testWithoutTheFileArmNothingIsNarrowed(): void {
		$this->provider(candidates: [6], withFileArm: false)->search($this->createMock(IUser::class), $this->query('kapvergunning'));

		$this->assertSame([5, 6, 7], $this->objectQueries[0]['@self']['schema']);
	}

	public function testTheFlagOffOpensEverySchema(): void {
		$this->provider(candidates: [6], enabled: false)->search($this->createMock(IUser::class), $this->query('kapvergunning'));

		$this->assertSame([5, 6, 7], $this->objectQueries[0]['@self']['schema']);
	}

	public function testAQueryWithoutATermFilterIsNotNarrowed(): void {
		$query = $this->createMock(ISearchQuery::class);
		$query->method('getTerm')->willReturn('kapvergunning');
		$query->method('getLimit')->willReturn(25);
		$query->method('getCursor')->willReturn(null);
		$query->method('getFilter')->willReturn(null);

		$this->provider(candidates: [6])->search($this->createMock(IUser::class), $query);

		$this->assertSame([5, 6, 7], $this->objectQueries[0]['@self']['schema']);
	}
}
