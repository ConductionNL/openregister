<?php

declare(strict_types=1);

/**
 * A view-scoped search either applies its view or refuses to run.
 *
 * The defect these cover reached anonymous callers on a #[PublicPage] route.
 * AccessLinkReader::readView() searches with `_rbac: false` and
 * `_multitenancy: false`, so the view filter is the ONLY thing bounding the
 * read — and it was silently dropped: ViewMapper::find() ran an RBAC check that
 * denies without a user, and the view merge logged the refusal and carried
 * on with the query unmodified. No RBAC, no multitenancy, no view: up to 200
 * arbitrary objects from any organisation on the instance.
 *
 * The tolerant behaviour is still correct for ordinary callers — an
 * authenticated search whose view has gone should not 500 — so these assert
 * BOTH halves: flagged callers fail closed, unflagged callers are untouched.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use Exception;
use OCA\OpenRegister\Search\Db\View;
use OCA\OpenRegister\Search\Db\ViewMapper;
use OCA\OpenRegister\Search\Service\StoredViewQueries;
use OCA\OpenRegister\Search\Service\ViewService;
use OCA\OpenRegister\Service\Object\ViewBoundIds;
use OCA\OpenRegister\Service\Object\ViewScopeApplier;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Fail-closed tests for ViewScopeApplier::apply().
 */
class ViewScopeApplierTest extends TestCase {
	private ViewMapper $viewMapper;

	protected function setUp(): void {
		$this->viewMapper = $this->createMock(ViewMapper::class);
	}//end setUp()

	private function applier(): ViewScopeApplier {
		return new ViewScopeApplier(
			new \OCA\OpenRegister\Search\Service\StoredViewQueries($this->viewMapper, $this->createMock(\OCA\OpenRegister\Search\Service\ViewService::class)),
			$this->createMock(LoggerInterface::class)
		);
	}//end applier()

	/**
	 * A real View: getQuery() is an Entity magic accessor PHPUnit cannot stub.
	 *
	 * @param array<string, mixed> $query The stored view query.
	 */
	private function view(array $query): View {
		$view = new View();
		$view->setQuery($query);

		return $view;
	}//end view()

	public function testAnUnresolvableViewThrowsWhenTheViewIsTheOnlyBound(): void {
		// THE REGRESSION TEST. Before the fix this returned $query untouched,
		// and the caller ran an unbounded search with RBAC and multitenancy off.
		$this->viewMapper->method('find')->willThrowException(new RuntimeException('denied'));

		$this->expectException(Exception::class);

		$this->applier()->applyRequired(
			query: ['_limit' => 200],
			viewIds: ['view-uuid']
		);
	}//end testAnUnresolvableViewThrowsWhenTheViewIsTheOnlyBound()

	public function testAnUnresolvableViewIsStillToleratedForEveryOtherCaller(): void {
		$this->viewMapper->method('find')->willThrowException(new RuntimeException('denied'));

		$query = $this->applier()->apply(
			query: ['_limit' => 200],
			viewIds: ['view-uuid']
		);

		$this->assertSame(['_limit' => 200], $query);
	}//end testAnUnresolvableViewIsStillToleratedForEveryOtherCaller()

	public function testAViewThatNarrowsNothingThrows(): void {
		// "Applied successfully" and "no bound at all" are the same outcome when
		// the view is the only bound, so an empty view query is a refusal too.
		$this->viewMapper->method('find')->willReturn($this->view([]));

		$this->expectException(Exception::class);

		$this->applier()->applyRequired(
			query: [],
			viewIds: ['view-uuid']
		);
	}//end testAViewThatNarrowsNothingThrows()

	public function testASearchTermOnlyViewThrowsBecauseItSetsNoRegisterOrSchema(): void {
		// It narrows - the terms are merged into _search - but it sets neither
		// register nor schema, so the query reaches the mapper with no context at
		// all. That is inert today only because MagicMapper takes its no-context
		// branch and returns []; "correct outcome reached by accident" is not the
		// contract this class advertises, and the accident is one
		// register-resolution change away from being a real unbounded read.
		$this->viewMapper->method('find')->willReturn($this->view(['searchTerms' => 'invoice']));

		$this->expectException(Exception::class);

		$this->applier()->applyRequired(
			query: [],
			viewIds: ['view-uuid']
		);
	}//end testASearchTermOnlyViewThrowsBecauseItSetsNoRegisterOrSchema()

	public function testASearchTermOnlyViewIsStillAppliedForEveryOtherCaller(): void {
		// Unflagged callers are already bounded by RBAC and their organisation,
		// so a search-term view remains an ordinary convenience there.
		$this->viewMapper->method('find')->willReturn($this->view(['searchTerms' => 'invoice']));

		$query = $this->applier()->apply(query: [], viewIds: ['view-uuid']);

		$this->assertSame('invoice', $query['_search']);
	}//end testASearchTermOnlyViewIsStillAppliedForEveryOtherCaller()

	public function testNoViewAtAllThrowsRatherThanRunningUnbounded(): void {
		$this->expectException(Exception::class);

		$this->applier()->applyRequired(
			query: ['_limit' => 200],
			viewIds: []
		);
	}//end testNoViewAtAllThrowsRatherThanRunningUnbounded()

	public function testAResolvableViewStillNarrowsTheQuery(): void {
		$this->viewMapper->method('find')->willReturn($this->view(['registers' => [7]]));

		$query = $this->applier()->applyRequired(
			query: [],
			viewIds: ['view-uuid']
		);

		$this->assertContains(7, $query['@self']['register']);
	}//end testAResolvableViewStillNarrowsTheQuery()

	public function testAMergedBoundStaysAListEvenWhenTheViewRepeatsAnId(): void {
		// array_unique() PRESERVES keys, so [7, 7, 8] becomes [0 => 7, 2 => 8] —
		// a gapped array. MagicMapper decides between "one id" and "several" by
		// counting, and a gapped bound is exactly the shape that reads wrong
		// there. array_values() in mergeIds() is what keeps it a list.
		$this->viewMapper->method('find')->willReturn($this->view(['registers' => [7, 8]]));

		$query = $this->applier()->applyRequired(
			query: ['@self' => ['register' => 7]],
			viewIds: ['view-uuid']
		);

		$this->assertTrue(array_is_list($query['@self']['register']));
		$this->assertSame([7, 8], $query['@self']['register']);
	}//end testAMergedBoundStaysAListEvenWhenTheViewRepeatsAnId()

	public function testASchemaBoundIsMergedTheSameWay(): void {
		$this->viewMapper->method('find')->willReturn($this->view(['schemas' => [4, 5]]));

		$query = $this->applier()->applyRequired(
			query: ['@self' => ['schema' => 4]],
			viewIds: ['view-uuid']
		);

		$this->assertTrue(array_is_list($query['@self']['schema']));
		$this->assertSame([4, 5], $query['@self']['schema']);
	}//end testASchemaBoundIsMergedTheSameWay()

	public function testTheViewIsResolvedExemptSoAnAnonymousCallerCanOpenTheLink(): void {
		// The link IS the authorization. Exempting RBAC alone is not enough:
		// an anonymous caller has no active organisation, so the tenancy filter
		// appends `1 = 0` and the view would never resolve.
		$this->viewMapper->expects($this->once())
			->method('find')
			->with('view-uuid', false, false)
			->willReturn($this->view(['registers' => [7]]));

		$this->applier()->applyRequired(
			query: [],
			viewIds: ['view-uuid']
		);
	}//end testTheViewIsResolvedExemptSoAnAnonymousCallerCanOpenTheLink()

	/**
	 * An access link's view property filters bound the rows.
	 *
	 * @return void
	 */
	public function testAnAccessLinkViewsPropertyFiltersBoundTheRows(): void {
		// A project's share view stores `filters.project`. Without it the link
		// served every task the minter can read, of every project.
		$this->viewMapper->method('find')->willReturn($this->view(query: ['registers' => [7], 'filters' => ['project' => 'p-1']]));

		$query = $this->applier()->applyRequired(query: ['_limit' => 200], viewIds: ['view-uuid']);

		$this->assertSame(expected: 'p-1', actual: $query['project']);
		$this->assertSame(expected: 200, actual: $query['_limit']);
	}//end testAnAccessLinkViewsPropertyFiltersBoundTheRows()

	/**
	 * A value the caller sends cannot widen the view's filter.
	 *
	 * @return void
	 */
	public function testACallerValueCannotWidenTheViewsFilter(): void {
		$this->viewMapper->method('find')->willReturn($this->view(query: ['registers' => [7], 'filters' => ['project' => 'p-1']]));

		$query = $this->applier()->applyRequired(query: ['project' => 'p-2'], viewIds: ['view-uuid']);

		$this->assertSame(expected: 'p-1', actual: $query['project']);
	}//end testACallerValueCannotWidenTheViewsFilter()

	/**
	 * Two views on one property are OR'ed.
	 *
	 * @return void
	 */
	public function testTwoViewsOnOnePropertyAreOred(): void {
		$this->viewMapper->method('find')->willReturnOnConsecutiveCalls(
			$this->view(query: ['registers' => [7], 'filters' => ['project' => 'p-1']]),
			$this->view(query: ['registers' => [7], 'filters' => ['project' => ['p-2', 'p-1']]])
		);

		$query = $this->applier()->applyRequired(query: [], viewIds: ['view-a', 'view-b']);

		$this->assertSame(expected: ['p-1', 'p-2'], actual: $query['project']);
	}//end testTwoViewsOnOnePropertyAreOred()

	/**
	 * A stored view cannot set a control parameter or an empty filter.
	 *
	 * @return void
	 */
	public function testAStoredViewCannotSetAControlParameter(): void {
		$this->viewMapper->method('find')->willReturn(
			$this->view(query: ['registers' => [7], 'filters' => ['_rbac' => false, '@self' => ['owner' => 'x'], '_unreadFor' => 'bob', 'status' => '']])
		);

		$query = $this->applier()->applyRequired(query: [], viewIds: ['view-uuid']);

		$this->assertArrayNotHasKey(key: '_rbac', array: $query);
		$this->assertArrayNotHasKey(key: '_unreadFor', array: $query);
		$this->assertArrayNotHasKey(key: 'status', array: $query);
		$this->assertArrayNotHasKey(key: 'owner', array: $query['@self']);
	}//end testAStoredViewCannotSetAControlParameter()

	/**
	 * An ordinary search keeps its own property filters, as before.
	 *
	 * @return void
	 */
	public function testAnOrdinarySearchKeepsItsOwnPropertyFilters(): void {
		// Outside the fail-closed path the view's filters are left to the caller.
		$this->viewMapper->method('find')->willReturn($this->view(query: ['registers' => [7], 'filters' => ['project' => 'p-1']]));

		$query = $this->applier()->apply(query: ['project' => 'p-2'], viewIds: ['view-uuid']);

		$this->assertSame(expected: 'p-2', actual: $query['project']);
	}//end testAnOrdinarySearchKeepsItsOwnPropertyFilters()

	/**
	 * A view that names its registers and schemas by slug is read as ids.
	 *
	 * @return void
	 */
	public function testASlugNamedViewIsReadAsIds(): void {
		$bound = $this->createMock(originalClassName: ViewBoundIds::class);
		$bound->expects($this->once())->method('resolve')
			->with(['registers' => ['planninq'], 'schemas' => ['task']])
			->willReturn(['registers' => [27], 'schemas' => [42]]);
		$this->viewMapper->method('find')->willReturn($this->view(query: ['registers' => ['planninq'], 'schemas' => ['task']]));

		$applier = new ViewScopeApplier(
			viewQueries: new StoredViewQueries(
				viewMapper: $this->viewMapper,
				views: $this->createMock(originalClassName: ViewService::class)
			),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			boundIds: $bound
		);
		$query   = $applier->applyRequired(query: [], viewIds: ['view-uuid']);

		$this->assertSame(expected: [27], actual: $query['@self']['register']);
		$this->assertSame(expected: [42], actual: $query['@self']['schema']);
	}//end testASlugNamedViewIsReadAsIds()
}//end class
