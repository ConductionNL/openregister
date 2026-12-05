<?php

/**
 * A history predicate narrows inside the access-filtered search, never around it.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Search
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/search-over-history-and-an-administered-dictionary/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace Unit\Service\Search;

use OCA\OpenRegister\Contract\ObjectSelection;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Service\Object\ContentSearchHandler;
use OCA\OpenRegister\Service\Object\FacetHandler;
use OCA\OpenRegister\Service\Object\PerformanceOptimizationHandler;
use OCA\OpenRegister\Service\Object\QueryHandler;
use OCA\OpenRegister\Service\Object\QueryHandlers;
use OCA\OpenRegister\Service\Object\QueryPlatform;
use OCA\OpenRegister\Service\Object\QueryRefinements;
use OCA\OpenRegister\Service\Object\RenderObject;
use OCA\OpenRegister\Service\Object\SearchQueryHandler;
use OCA\OpenRegister\Service\Search\HistoryNarrowing;
use OCA\OpenRegister\Service\Search\HistoryPredicate;
use OCP\AppFramework\IAppContainer;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The narrowed ids travel into the one mapper search that applies RBAC,
 * multitenancy and the active organisation; narrowing to nothing reads nothing.
 */
class HistoryAccessFilterTest extends TestCase {

	/**
	 * The mapper calls, keyed by parameter name.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $searches = [];

	/**
	 * The id sets the narrowing was asked about.
	 *
	 * @var array<int, array<int, string>|null>
	 */
	private array $narrowed = [];

	/**
	 * The narrowed ids reach the same search that carries the access filter.
	 *
	 * @return void
	 */
	public function testTheNarrowedIdsTravelWithTheAccessFilter(): void {
		$handler = $this->handler(narrowsTo: ['id-2']);

		$handler->searchObjectsPaginatedDatabase(
			query: ['_was_ever' => ['status' => 'bezwaar']],
			_rbac: true,
			_multitenancy: true,
			selection: new ObjectSelection(ids: null, uses: null)
		);

		$this->assertCount(1, $this->searches);
		$this->assertSame(['id-2'], $this->searches[0]['ids']);
		$this->assertTrue($this->searches[0]['_rbac']);
		$this->assertTrue($this->searches[0]['_multitenancy']);
		$this->assertSame('org-1', $this->searches[0]['_activeOrgUuid']);
	}//end testTheNarrowedIdsTravelWithTheAccessFilter()

	/**
	 * An id set the caller already carries is narrowed, not replaced.
	 *
	 * @return void
	 */
	public function testTheCallersIdSetIsHandedToTheNarrowing(): void {
		$handler = $this->handler(narrowsTo: ['id-3']);

		$handler->searchObjectsPaginatedDatabase(
			query: ['_was_ever' => ['status' => 'bezwaar']],
			_rbac: true,
			_multitenancy: false,
			selection: new ObjectSelection(ids: ['id-1', 'id-3'], uses: null)
		);

		$this->assertSame([['id-1', 'id-3']], $this->narrowed);
		$this->assertSame(['id-3'], $this->searches[0]['ids']);
		$this->assertTrue($this->searches[0]['_rbac']);
		$this->assertNull($this->searches[0]['_activeOrgUuid']);
	}//end testTheCallersIdSetIsHandedToTheNarrowing()

	/**
	 * A history that leaves no candidate reads no rows, rather than the whole register.
	 *
	 * @return void
	 */
	public function testNarrowingToNothingReadsNothing(): void {
		$handler = $this->handler(narrowsTo: []);

		$response = $handler->searchObjectsPaginatedDatabase(
			query: ['_was_ever' => ['status' => 'bezwaar']],
			_rbac: true,
			_multitenancy: true,
			selection: new ObjectSelection(ids: null, uses: null)
		);

		$this->assertSame([], $this->searches);
		$this->assertSame([], $response['results']);
		$this->assertSame(0, $response['total']);
	}//end testNarrowingToNothingReadsNothing()

	/**
	 * Without a history filter the narrowing is not consulted and the id set stays open.
	 *
	 * @return void
	 */
	public function testNoHistoryFilterLeavesTheIdSetOpen(): void {
		$handler = $this->handler(narrowsTo: ['never']);

		$handler->searchObjectsPaginatedDatabase(
			query: ['status' => 'bezwaar'],
			_rbac: true,
			_multitenancy: true,
			selection: new ObjectSelection(ids: null, uses: null)
		);

		$this->assertSame([], $this->narrowed);
		$this->assertNull($this->searches[0]['ids']);
		$this->assertTrue($this->searches[0]['_rbac']);
	}//end testNoHistoryFilterLeavesTheIdSetOpen()

	/**
	 * A handler whose mapper and narrowing record what they were asked.
	 *
	 * @param array<int, string> $narrowsTo The ids the narrowing answers
	 *
	 * @return QueryHandler
	 */
	private function handler(array $narrowsTo): QueryHandler {
		$names  = array_map(
			static fn (\ReflectionParameter $p): string => $p->getName(),
			(new ReflectionMethod(MagicMapper::class, 'searchObjectsPaginated'))->getParameters()
		);
		$mapper = $this->createMock(MagicMapper::class);
		$mapper->method('searchObjectsPaginated')->willReturnCallback(
			function (...$args) use ($names): array {
				$named = [];
				foreach ($names as $index => $name) {
					$named[$name] = $args[$index] ?? null;
				}

				$this->searches[] = $named;
				return ['results' => [], 'total' => 0];
			}
		);

		$history = $this->createMock(HistoryNarrowing::class);
		$history->method('narrow')->willReturnCallback(
			function (HistoryPredicate $predicate, ?array $ids = null) use ($narrowsTo): array {
				$this->narrowed[] = $ids;
				return $narrowsTo;
			}
		);

		$performance = $this->createMock(PerformanceOptimizationHandler::class);
		$performance->method('getActiveOrganisationForContext')->willReturn('org-1');

		return new QueryHandler(
			platform: new QueryPlatform(
				objectMapper: $mapper,
				renderHandler: $this->createMock(RenderObject::class),
				container: $this->createMock(IAppContainer::class)
			),
			handlers: new QueryHandlers(
				searchQueryHandler: $this->createMock(SearchQueryHandler::class),
				facetHandler: $this->createMock(FacetHandler::class),
				performanceHandler: $performance,
				contentSearchHandler: $this->createMock(ContentSearchHandler::class)
			),
			refinements: new QueryRefinements(historyNarrowing: $history)
		);
	}//end handler()
}//end class
