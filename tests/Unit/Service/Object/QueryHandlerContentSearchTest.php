<?php

/**
 * QueryHandlerContentSearchTest
 *
 * Unit tests covering the `_content_search` wiring in
 * QueryHandler::searchObjectsPaginatedDatabase() — the seam that fans out to
 * ContentSearchHandler only when the caller opts in.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Object\ContentSearchHandler;
use OCA\OpenRegister\Service\Object\ContentSearchGuards;
use OCA\OpenRegister\Service\Object\ContentSearchWidening;
use OCA\OpenRegister\Service\Object\FacetHandler;
use OCA\OpenRegister\Service\Object\GetObject;
use OCA\OpenRegister\Service\Object\PerformanceOptimizationHandler;
use OCA\OpenRegister\Service\Object\QueryHandler;
use OCA\OpenRegister\Service\Object\RenderObject;
use OCA\OpenRegister\Service\Object\SearchQueryHandler;
use OCP\AppFramework\IAppContainer;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Service\Object\QueryHandlers;
use OCA\OpenRegister\Service\Object\QueryPlatform;

class QueryHandlerContentSearchTest extends TestCase {
	private MagicMapper&MockObject $objectMapper;
	private ContentSearchHandler&MockObject $contentSearchHandler;
	private QueryHandler $handler;

	/** @var ObjectEntity[] */
	private array $metadataMatchResults;

	protected function setUp(): void {
		parent::setUp();

		$matched = new ObjectEntity();
		$matched->setId(1);
		$this->metadataMatchResults = [$matched];

		$this->objectMapper = $this->createMock(MagicMapper::class);
		$this->objectMapper->method('searchObjectsPaginated')->willReturn(
			[
				'results' => $this->metadataMatchResults,
				'total' => 1,
				'registers' => [],
				'schemas' => [],
				'facets' => [],
				'facetable' => [],
			]
		);

		$this->contentSearchHandler = $this->createMock(ContentSearchHandler::class);

		$this->handler = new QueryHandler(
			platform: new QueryPlatform(
				objectMapper: $this->objectMapper,
				renderHandler: $this->createMock(RenderObject::class),
				container: $this->createMock(IAppContainer::class)
			),
			handlers: new QueryHandlers(
				searchQueryHandler: $this->createMock(SearchQueryHandler::class),
				facetHandler: $this->createMock(FacetHandler::class),
				performanceHandler: $this->createMock(PerformanceOptimizationHandler::class),
				contentSearchHandler: $this->contentSearchHandler
			)
		);
	}//end setUp()

	/**
	 * @spec openspec/specs/zoeken-filteren/spec.md#default-omits-chunk-fan-out
	 *
	 * @return void
	 */
	public function testContentSearchHandlerIsNeverCalledWhenFlagAbsent(): void {
		$this->contentSearchHandler->expects($this->never())->method('widen');

		$result = $this->handler->searchObjectsPaginatedDatabase(
			query: ['_search' => 'quarterly report'],
			_rbac: false,
			_multitenancy: false
		);

		$this->assertSame($this->metadataMatchResults, $result['results']);
		$this->assertSame(1, $result['total']);
	}//end testContentSearchHandlerIsNeverCalledWhenFlagAbsent()

	public function testContentSearchHandlerIsNeverCalledWhenFlagExplicitlyFalse(): void {
		$this->contentSearchHandler->expects($this->never())->method('widen');

		$this->handler->searchObjectsPaginatedDatabase(
			query: ['_search' => 'quarterly report', '_content_search' => false],
			_rbac: false,
			_multitenancy: false
		);
	}//end testContentSearchHandlerIsNeverCalledWhenFlagExplicitlyFalse()

	public function testContentSearchHandlerIsInvokedAndItsResultReplacesResultsAndTotalWhenFlagTrue(): void {
		$chunkMatch = new ObjectEntity();
		$chunkMatch->setId(2);

		$this->contentSearchHandler->expects($this->once())
			->method('widen')
			->with(
				$this->callback(
					fn (ContentSearchWidening $widening): bool => ($widening->query['_content_search'] ?? null) === true
						&& $widening->page->results === $this->metadataMatchResults
						&& $widening->page->total === 1
						&& $widening->page->limit === 20
				),
				$this->callback(static fn (ContentSearchGuards $guards): bool => $guards->rbac === false && $guards->multitenancy === false)
			)
			->willReturn(
				[
					'results' => array_merge($this->metadataMatchResults, [$chunkMatch]),
					'total' => 2,
				]
			);

		$result = $this->handler->searchObjectsPaginatedDatabase(
			query: ['_search' => 'quarterly report', '_content_search' => true, '_limit' => 20],
			_rbac: false,
			_multitenancy: false
		);

		$this->assertCount(2, $result['results']);
		$this->assertSame(2, $result['total']);
	}//end testContentSearchHandlerIsInvokedAndItsResultReplacesResultsAndTotalWhenFlagTrue()

	/**
	 * #4038: the id set the metadata arm ran under reaches the chunk arm; without one, none is passed.
	 *
	 * @return void
	 */
	public function testTheSelectionIdsReachTheChunkArm(): void {
		$seen = [];
		$this->contentSearchHandler->method('widen')->willReturnCallback(
			function (ContentSearchWidening $widening) use (&$seen): array {
				$seen[] = $widening->reach->ids;

				return ['results' => $this->metadataMatchResults, 'total' => 1];
			}
		);

		$this->handler->searchObjectsPaginatedDatabase(
			query: ['_search' => 'quarterly report', '_content_search' => true, '_limit' => 20],
			_rbac: false,
			_multitenancy: false,
			selection: new \OCA\OpenRegister\Contract\ObjectSelection(ids: ['uuid-a', 'uuid-b'])
		);
		$this->handler->searchObjectsPaginatedDatabase(
			query: ['_search' => 'quarterly report', '_content_search' => true, '_limit' => 20],
			_rbac: false,
			_multitenancy: false
		);

		$this->assertSame([['uuid-a', 'uuid-b'], null], $seen);
	}//end testTheSelectionIdsReachTheChunkArm()

	/**
	 * The chunk arm searches what the metadata arm searched: the dictionary's expansion, as groups,
	 * and the overlap probe gets the expanded term (#4038).
	 */
	public function testTheDictionaryExpansionReachesTheChunkArm(): void {
		$provider = $this->createMock(\OCA\OpenRegister\Service\Search\SearchDictionaryProvider::class);
		$provider->method('forLanguage')->willReturn(
			\OCA\OpenRegister\Service\Search\SearchDictionary::fromDeclarations([['prefLabel' => 'fiets', 'altLabel' => ['rijwiel']]], [])
		);
		$provider->method('perGroupCap')->willReturn(5);
		$provider->method('perQueryCap')->willReturn(10);
		$handler = new QueryHandler(
			platform: new QueryPlatform(
				objectMapper: $this->objectMapper,
				renderHandler: $this->createMock(RenderObject::class),
				container: $this->createMock(IAppContainer::class)
			),
			handlers: new QueryHandlers(
				searchQueryHandler: $this->createMock(SearchQueryHandler::class),
				facetHandler: $this->createMock(FacetHandler::class),
				performanceHandler: $this->createMock(PerformanceOptimizationHandler::class),
				contentSearchHandler: $this->contentSearchHandler
			),
			refinements: new \OCA\OpenRegister\Service\Object\QueryRefinements(dictionary: $provider)
		);
		$seen = null;
		$this->contentSearchHandler->method('widen')->willReturnCallback(
			function (ContentSearchWidening $widening) use (&$seen): array {
				$seen = $widening;

				return ['results' => $this->metadataMatchResults, 'total' => 1];
			}
		);

		$handler->searchObjectsPaginatedDatabase(query: ['_search' => 'fiets lamp', '_content_search' => true, '_limit' => 20], _rbac: false, _multitenancy: false);

		$this->assertSame([['fiets', 'rijwiel'], ['lamp']], $seen->termGroups);
		$this->assertSame('(fiets OR rijwiel) lamp', $seen->query['_search']);
	}//end testTheDictionaryExpansionReachesTheChunkArm()

	/**
	 * The handler over a dictionary provider.
	 *
	 * @param \OCA\OpenRegister\Service\Search\SearchDictionaryProvider $provider The provider.
	 *
	 * @return QueryHandler
	 */
	private function handlerWithDictionary(\OCA\OpenRegister\Service\Search\SearchDictionaryProvider $provider): QueryHandler {
		return new QueryHandler(
			platform: new QueryPlatform(
				objectMapper: $this->objectMapper,
				renderHandler: $this->createMock(RenderObject::class),
				container: $this->createMock(IAppContainer::class)
			),
			handlers: new QueryHandlers(
				searchQueryHandler: $this->createMock(SearchQueryHandler::class),
				facetHandler: $this->createMock(FacetHandler::class),
				performanceHandler: $this->createMock(PerformanceOptimizationHandler::class),
				contentSearchHandler: $this->contentSearchHandler
			),
			refinements: new \OCA\OpenRegister\Service\Object\QueryRefinements(dictionary: $provider)
		);
	}//end handlerWithDictionary()

	/**
	 * An empty dictionary leaves the term as typed.
	 */
	public function testAnEmptyDictionaryLeavesTheTermAsTyped(): void {
		$provider = $this->createMock(\OCA\OpenRegister\Service\Search\SearchDictionaryProvider::class);
		$provider->expects($this->once())->method('forLanguage')->willReturn(\OCA\OpenRegister\Service\Search\SearchDictionary::fromDeclarations([], []));
		$provider->expects($this->never())->method('perGroupCap');
		$seen = null;
		$this->contentSearchHandler->method('widen')->willReturnCallback(
			function (ContentSearchWidening $widening) use (&$seen): array {
				$seen = $widening;

				return ['results' => $this->metadataMatchResults, 'total' => 1];
			}
		);

		$this->handlerWithDictionary($provider)->searchObjectsPaginatedDatabase(query: ['_search' => 'fiets lamp', '_content_search' => true], _rbac: false, _multitenancy: false);

		$this->assertSame('fiets lamp', $seen->query['_search']);
	}//end testAnEmptyDictionaryLeavesTheTermAsTyped()

	/**
	 * A term written in search syntax is not expanded: the dictionary is not even read.
	 */
	public function testASearchSyntaxTermIsNotExpanded(): void {
		$provider = $this->createMock(\OCA\OpenRegister\Service\Search\SearchDictionaryProvider::class);
		$provider->expects($this->never())->method('forLanguage');
		$seen = null;
		$this->contentSearchHandler->method('widen')->willReturnCallback(
			function (ContentSearchWidening $widening) use (&$seen): array {
				$seen = $widening;

				return ['results' => $this->metadataMatchResults, 'total' => 1];
			}
		);

		$this->handlerWithDictionary($provider)->searchObjectsPaginatedDatabase(query: ['_search' => '"fiets lamp"', '_content_search' => true], _rbac: false, _multitenancy: false);

		$this->assertSame('"fiets lamp"', $seen->query['_search']);
	}//end testASearchSyntaxTermIsNotExpanded()

	/**
	 * Owners found only in attachment text are counted in the facets too, per chunk-only group.
	 */
	public function testChunkOnlyGroupsAreAddedToTheFacets(): void {
		$facets = $this->createMock(FacetHandler::class);
		$facets->expects($this->exactly(2))->method('getFacetsForObjects')->willReturnOnConsecutiveCalls(
			['facets' => ['status' => ['buckets' => [['key' => 'open', 'results' => 1]]]]],
			['facets' => ['status' => ['buckets' => [['key' => 'open', 'results' => 2]]]]]
		);
		$this->contentSearchHandler->method('widen')->willReturn(
			['results' => $this->metadataMatchResults, 'total' => 1, 'chunkOnlyGroups' => [['fiets']]]
		);
		$this->contentSearchHandler->expects($this->once())->method('chunkArmFacetQuery')
			->with($this->isType('array'), ['fiets'])
			->willReturn(['_facets' => ['status' => ['type' => 'terms']]]);
		$handler = new QueryHandler(
			platform: new QueryPlatform(
				objectMapper: $this->objectMapper,
				renderHandler: $this->createMock(RenderObject::class),
				container: $this->createMock(IAppContainer::class)
			),
			handlers: new QueryHandlers(
				searchQueryHandler: $this->createMock(SearchQueryHandler::class),
				facetHandler: $facets,
				performanceHandler: $this->createMock(PerformanceOptimizationHandler::class),
				contentSearchHandler: $this->contentSearchHandler
			)
		);

		$result = $handler->searchObjectsPaginatedDatabase(
			query: ['_search' => 'fiets', '_content_search' => true, '_facets' => ['status' => ['type' => 'terms']]],
			_rbac: false,
			_multitenancy: false
		);

		$this->assertSame(3, $result['facets']['status']['buckets'][0]['results']);
	}//end testChunkOnlyGroupsAreAddedToTheFacets()

	/**
	 * Regression: HTTP query params arrive as strings; the flag gate must coerce
	 * so `?_content_search=true` fires the handler. Prior to the fix at
	 * QueryHandler.php:419 (`filter_var(..., FILTER_VALIDATE_BOOLEAN)`) the
	 * check was strict-identity against `true` and every string form was
	 * silently ignored — the whole `_content_search` wire was dead from HTTP.
	 */
	#[DataProvider('provideTruthyStringForms')]
	public function testContentSearchHandlerIsInvokedForTruthyStringForms(mixed $flag): void {
		$this->contentSearchHandler->expects($this->once())
			->method('widen')
			->willReturn(['results' => $this->metadataMatchResults, 'total' => 1]);

		$this->handler->searchObjectsPaginatedDatabase(
			query: ['_search' => 'q', '_content_search' => $flag],
			_rbac: false,
			_multitenancy: false
		);
	}//end testContentSearchHandlerIsInvokedForTruthyStringForms()

	/**
	 * Regression: falsy string forms must NOT fire the handler.
	 */
	#[DataProvider('provideFalsyStringForms')]
	public function testContentSearchHandlerIsNotInvokedForFalsyStringForms(mixed $flag): void {
		$this->contentSearchHandler->expects($this->never())->method('widen');

		$this->handler->searchObjectsPaginatedDatabase(
			query: ['_search' => 'q', '_content_search' => $flag],
			_rbac: false,
			_multitenancy: false
		);
	}//end testContentSearchHandlerIsNotInvokedForFalsyStringForms()

	public static function provideTruthyStringForms(): array {
		return [
			'string "true"' => ['true'],
			'string "1"' => ['1'],
			'int 1' => [1],
			'bool true' => [true],
		];
	}//end provideTruthyStringForms()

	public static function provideFalsyStringForms(): array {
		return [
			'string "false"' => ['false'],
			'string "0"' => ['0'],
			'int 0' => [0],
			'bool false' => [false],
			'empty string' => [''],
		];
	}//end provideFalsyStringForms()
}//end class
