<?php

/**
 * QueryHandlerHistoryChunkArmTest
 *
 * A history predicate that leaves no candidates restricts the chunk arm of
 * `_content_search` to the empty id set, not to no restriction at all.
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
use OCA\OpenRegister\Service\Object\ContentSearchHandler;
use OCA\OpenRegister\Service\Object\ContentSearchWidening;
use OCA\OpenRegister\Service\Object\FacetHandler;
use OCA\OpenRegister\Service\Object\PerformanceOptimizationHandler;
use OCA\OpenRegister\Service\Object\QueryHandler;
use OCA\OpenRegister\Service\Object\QueryHandlers;
use OCA\OpenRegister\Service\Object\QueryPlatform;
use OCA\OpenRegister\Service\Object\QueryRefinements;
use OCA\OpenRegister\Service\Object\RenderObject;
use OCA\OpenRegister\Service\Object\SearchQueryHandler;
use OCA\OpenRegister\Service\Search\HistoryNarrowing;
use OCP\AppFramework\IAppContainer;
use OCA\OpenRegister\Db\MagicMapper\StatisticsScope;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\Object\MetadataArmPage;
use OCA\OpenRegister\Service\Object\SearchPageRun;
use OCA\OpenRegister\Service\Object\SearchPaging;
use OCA\OpenRegister\Service\Object\SearchRenderNeed;
use OCA\OpenRegister\Service\Object\SearchResponseReports;
use OCA\OpenRegister\Service\Search\HistoryPredicate;
use OCA\OpenRegister\Service\Search\SearchTermParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(QueryHandler::class)]
#[UsesClass(SearchTermParser::class)]
#[UsesClass(HistoryPredicate::class)]
#[UsesClass(SearchResponseReports::class)]
#[UsesClass(SearchRenderNeed::class)]
#[UsesClass(SearchPaging::class)]
#[UsesClass(SearchPageRun::class)]
#[UsesClass(QueryRefinements::class)]
#[UsesClass(QueryPlatform::class)]
#[UsesClass(QueryHandlers::class)]
#[UsesClass(MetadataArmPage::class)]
#[UsesClass(ContentSearchWidening::class)]
#[UsesClass(ListQuery::class)]
#[UsesClass(StatisticsScope::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\ContentSearchGuards::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
final class QueryHandlerHistoryChunkArmTest extends TestCase {

	public function testAHistoryThatLeftNothingKeepsTheChunkArmToNoIds(): void {
		$mapper = $this->createMock(MagicMapper::class);
		$mapper->expects($this->never())->method('searchObjectsPaginated');

		$history = $this->createMock(HistoryNarrowing::class);
		$history->method('narrow')->willReturn([]);

		$seen    = 'not called';
		$content = $this->createMock(ContentSearchHandler::class);
		$content->method('widen')->willReturnCallback(
			function (ContentSearchWidening $widening) use (&$seen): array {
				$seen = $widening->reach->ids;
				return ['results' => [], 'total' => 0];
			}
		);

		$handler = new QueryHandler(
			platform: new QueryPlatform(
				objectMapper: $mapper,
				renderHandler: $this->createMock(RenderObject::class),
				container: $this->createMock(IAppContainer::class)
			),
			handlers: new QueryHandlers(
				searchQueryHandler: $this->createMock(SearchQueryHandler::class),
				facetHandler: $this->createMock(FacetHandler::class),
				performanceHandler: $this->createMock(PerformanceOptimizationHandler::class),
				contentSearchHandler: $content
			),
			refinements: new QueryRefinements(historyNarrowing: $history)
		);

		$result = $handler->searchObjectsPaginatedDatabase(
			query: ['_search' => 'bezwaar', '_content_search' => true, '_was_ever' => ['status' => 'open']],
			_rbac: false,
			_multitenancy: false
		);

		$this->assertSame([], $seen);
		$this->assertSame(0, $result['total']);
	}//end testAHistoryThatLeftNothingKeepsTheChunkArmToNoIds()
}//end class
