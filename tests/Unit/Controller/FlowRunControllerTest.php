<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Tests\Unit\Controller\Support\FlowRunControllerFactory;
use OCA\OpenRegister\Controller\FlowRunController;
use OCA\OpenRegister\Db\FlowActivityWindow;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapper;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Db\FlowRunSubjectScope;
use OCA\OpenRegister\Db\FlowRunViewer;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Service\Flow\FlowAccess;
use OCA\OpenRegister\Service\Flow\FlowDeadEnd;
use OCA\OpenRegister\Service\Flow\FlowLifecycleRefused;
use OCA\OpenRegister\Service\Flow\FlowLocator;
use OCA\OpenRegister\Service\Flow\FlowRunnableGuard;
use OCA\OpenRegister\Service\Flow\FlowRunService;
use OCA\OpenRegister\Service\OrganisationService;
use OCP\AppFramework\Http;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class FlowRunControllerTest extends TestCase {

	/**
	 * HTTP request mock.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest&MockObject $request;

	/**
	 * Run mapper mock.
	 *
	 * @var FlowRunMapper&MockObject
	 */
	private FlowRunMapper&MockObject $mapper;

	/**
	 * Run execution service mock.
	 *
	 * @var FlowRunService&MockObject
	 */
	private FlowRunService&MockObject $runner;

	/**
	 * Flow subject resolver mock.
	 *
	 * @var FlowLocator&MockObject
	 */
	private FlowLocator&MockObject $resolvers;

	/**
	 * Organisation service mock.
	 *
	 * @var OrganisationService&MockObject
	 */
	private OrganisationService&MockObject $organisations;

	/**
	 * Flow CRUD surface mock.
	 *
	 * @var \OCA\OpenRegister\Service\Flow\FlowService&MockObject
	 */
	private \OCA\OpenRegister\Service\Flow\FlowService&MockObject $flows;

	/**
	 * Which flows the caller owns, for the history scoping.
	 *
	 * @var \OCA\OpenRegister\Service\Flow\FlowCaller&MockObject
	 */
	private \OCA\OpenRegister\Service\Flow\FlowCaller&MockObject $flowOwnership;

	/**
	 * User session mock.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $userSession;

	/**
	 * Flow action-rights matrix mock (or#3643's guard on `test()`).
	 *
	 * @var FlowAccess&MockObject
	 */
	private FlowAccess&MockObject $access;

	/**
	 * Controller under test.
	 *
	 * @var FlowRunController
	 */
	private FlowRunController $controller;

	protected function setUp(): void {
		parent::setUp();
		$this->request = $this->createMock(IRequest::class);
		$this->mapper = $this->createMock(FlowRunMapper::class);
		$this->runner = $this->createMock(FlowRunService::class);
		$this->resolvers = $this->createMock(FlowLocator::class);
		$this->organisations = $this->createMock(OrganisationService::class);
		$this->flows = $this->createMock(\OCA\OpenRegister\Service\Flow\FlowService::class);
		$this->flowOwnership = $this->createMock(\OCA\OpenRegister\Service\Flow\FlowCaller::class);

		// A session is required for the history read to return anything: the
		// scoping rule is "runs you triggered, plus runs of flows you own", and
		// an unauthenticated caller owns neither half.
		$user = $this->createMock(\OCP\IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->userSession = $this->createMock(IUserSession::class);
		$this->userSession->method('getUser')->willReturn($user);

		// Default: an authorized editor, so every EXISTING test below keeps
		// exercising what it was written to exercise rather than tripping the
		// or#3643 guard added to test(). The refusal itself is covered by
		// dedicated tests further down, which override these two methods.
		$this->access = $this->createMock(FlowAccess::class);
		$this->access->method('currentUser')->willReturn($user);
		$this->access->method('may')->willReturn(true);

		// Named arguments deliberately. This call has now silently mis-bound
		// twice as the constructor grew: first an ArgumentCountError when
		// IUserSession arrived, then $flows landing in the $groupManager slot
		// and failing as a TypeError. Positionally, both look like a correct
		// call right up until the type happens not to match — and a nullable
		// parameter would have accepted the wrong value in silence.
		$this->controller = FlowRunControllerFactory::create(
			appName: 'openregister',
			request: $this->request,
			mapper: $this->mapper,
			runner: $this->runner,
			resolvers: $this->resolvers,
			userSession: $this->userSession,
			organisationService: $this->organisations,
			guard: new FlowRunnableGuard(flows: $this->flows, access: $this->access),
			flowOwnership: $this->flowOwnership
		);
	}//end setUp()

	/**
	 * Make getActiveOrganisation() and activeOrganisationUuid() answer with an organisation of this uuid.
	 *
	 * @param string|null $uuid The organisation uuid, or null for "no active organisation".
	 *
	 * @return void
	 */
	private function activeOrganisation(?string $uuid): void {
		if ($uuid === null) {
			$this->organisations->method('getActiveOrganisation')->willReturn(null);
			$this->organisations->method('activeOrganisationUuid')->willReturn(null);
			return;
		}

		$organisation = new Organisation();
		$organisation->setUuid($uuid);
		$this->organisations->method('getActiveOrganisation')->willReturn($organisation);
		$this->organisations->method('activeOrganisationUuid')->willReturn($uuid);
	}//end activeOrganisation()

	/**
	 * Map a params array onto the request mock's getParam(name, default).
	 *
	 * @param array<string,mixed> $values The params the request should answer.
	 *
	 * @return void
	 */
	private function params(array $values): void {
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $name, $default = null) => $values[$name] ?? $default
		);
	}//end params()

	/**
	 * @return void
	 *
	 * @spec openspec/specs/flow-active-runs/spec.md#requirement-the-live-runs-read-is-strictly-scoped-to-one-organisation
	 */
	public function testActiveWithNoResolvableOrganisationReturnsNothing(): void {
		$this->params([]);
		$this->activeOrganisation(null);

		// The mapper must not be consulted at all: an unscoped read here would
		// put every tenant's runs on the caller's dashboard.
		$this->mapper->expects($this->never())->method('findActive');

		$body = $this->controller->active()->getData();

		$this->assertSame([], $body['results']);
		$this->assertSame(0, $body['total']);
	}//end testActiveWithNoResolvableOrganisationReturnsNothing()

	/**
	 * @return void
	 *
	 * @spec openspec/specs/flow-active-runs/spec.md#requirement-the-live-runs-read-is-strictly-scoped-to-one-organisation
	 */
	public function testActiveScopesToTheCallersOrganisation(): void {
		$this->params([]);
		$this->activeOrganisation('org-a');

		// No `subject` on the request means NO subject predicate reaches the
		// mapper: the org-wide widget's read is bit-identical to before.
		$this->mapper->expects($this->once())->method('findActive')
			->with(new FlowRunSubjectScope(organisation: 'org-a', subject: null), 10)
			->willReturn([]);
		$this->mapper->expects($this->once())->method('countActive')
			->with('org-a', null)
			->willReturn(0);

		$this->controller->active();
	}//end testActiveScopesToTheCallersOrganisation()

	public function testActivePassesTheSubjectToBothTheRowsAndTheTotal(): void {
		$this->params(['subject' => 'case-x']);
		$this->activeOrganisation('org-a');

		// The organisation predicate stays: the subject NARROWS inside it. And
		// the total is counted with the same filter, so a case widget can say
		// "2 running" rather than the tenant-wide number.
		$this->mapper->expects($this->once())->method('findActive')
			->with(new FlowRunSubjectScope(organisation: 'org-a', subject: 'case-x'), 10)
			->willReturn([]);
		$this->mapper->expects($this->once())->method('countActive')
			->with('org-a', 'case-x')
			->willReturn(2);

		$this->assertSame(2, $this->controller->active()->getData()['total']);
	}//end testActivePassesTheSubjectToBothTheRowsAndTheTotal()

	public function testActiveWithASubjectStillReadsNothingWithoutAnOrganisation(): void {
		$this->params(['subject' => 'case-x']);
		$this->activeOrganisation(null);

		// A subject uuid is guessable. It must not become a way to read runs
		// when the tenant scope cannot be established: no query at all.
		$this->mapper->expects($this->never())->method('findActive');
		$this->mapper->expects($this->never())->method('countActive');

		$body = $this->controller->active()->getData();

		$this->assertSame([], $body['results']);
		$this->assertSame(0, $body['total']);
	}//end testActiveWithASubjectStillReadsNothingWithoutAnOrganisation()

	public function testABlankSubjectOnTheLiveReadIsNoFilter(): void {
		$this->params(['subject' => '   ']);
		$this->activeOrganisation('org-a');

		$this->mapper->expects($this->once())->method('findActive')
			->with(new FlowRunSubjectScope(organisation: 'org-a', subject: null), 10)
			->willReturn([]);
		$this->mapper->method('countActive')->willReturn(0);

		$this->controller->active();
	}//end testABlankSubjectOnTheLiveReadIsNoFilter()

	public function testCompletedForSubjectWithoutASubjectIsRefusedNamingTheParameter(): void {
		$this->params([]);
		$this->activeOrganisation('org-a');

		// Refused, not answered widely: there is no org-wide "everything that
		// ever finished" on this path. The history endpoint is that surface,
		// with its own per-caller visibility rule.
		$this->mapper->expects($this->never())->method('findCompletedForSubject');
		$this->mapper->expects($this->never())->method('countCompletedForSubject');

		$response = $this->controller->completedForSubject();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertStringContainsString('subject', $response->getData()['error']);
	}//end testCompletedForSubjectWithoutASubjectIsRefusedNamingTheParameter()

	public function testCompletedForSubjectWithABlankSubjectIsRefused(): void {
		$this->params(['subject' => '  ']);
		$this->activeOrganisation('org-a');

		$this->mapper->expects($this->never())->method('findCompletedForSubject');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller->completedForSubject()->getStatus());
	}//end testCompletedForSubjectWithABlankSubjectIsRefused()

	public function testCompletedForSubjectWithNoResolvableOrganisationReturnsNothing(): void {
		$this->params(['subject' => 'case-x']);
		$this->activeOrganisation(null);

		$this->mapper->expects($this->never())->method('findCompletedForSubject');
		$this->mapper->expects($this->never())->method('countCompletedForSubject');

		$response = $this->controller->completedForSubject();
		$body = $response->getData();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame([], $body['results']);
		$this->assertSame(0, $body['total']);
	}//end testCompletedForSubjectWithNoResolvableOrganisationReturnsNothing()

	public function testCompletedForSubjectScopesToTheOrganisationAndTheSubjectWithACappedLimit(): void {
		$this->params(['subject' => 'case-x', 'limit' => 5000]);
		$this->activeOrganisation('org-a');

		$this->mapper->expects($this->once())->method('findCompletedForSubject')
			->with(new FlowRunSubjectScope(organisation: 'org-a', subject: 'case-x'), 50)
			->willReturn([]);
		$this->mapper->expects($this->once())->method('countCompletedForSubject')
			->with('org-a', 'case-x')
			->willReturn(14);

		$body = $this->controller->completedForSubject()->getData();

		$this->assertSame(50, $body['limit']);
		// The honest total, not the length of the bounded page.
		$this->assertSame(14, $body['total']);
	}//end testCompletedForSubjectScopesToTheOrganisationAndTheSubjectWithACappedLimit()

	public function testBothReadsShareOneRowShapeAndNeverCarryTheMarkingItemsOrLog(): void {
		$this->params(['subject' => 'case-x']);
		$this->activeOrganisation('org-a');

		$live = new FlowRun();
		$live->setUuid('run-live');
		$live->setFlowId('f1');
		$live->setStatus(FlowRun::STATUS_SUSPENDED);
		$live->setMarking(['await-reply' => 1]);
		$live->setItems([['record' => 'the subject\'s own data']]);
		$live->setLog([['step' => 1, 'node' => 'start']]);
		$live->setContext(['secret' => 'x']);
		$live->setCreated(new \DateTime('2026-09-01T10:00:00+00:00'));
		$live->setSubjectUuid('case-x');
		$live->setSubjectRegister('cases');
		$live->setSubjectSchema('case');

		$done = new FlowRun();
		$done->setUuid('run-done');
		$done->setFlowId('f1');
		$done->setStatus(FlowRun::STATUS_FAILED);
		// A finished run has no token anywhere: step must read null, not ''.
		$done->setMarking([]);
		$done->setItems([['record' => 'more subject data']]);
		$done->setLog([['step' => 1], ['step' => 2]]);
		$done->setCreated(new \DateTime('2026-08-30T09:00:00+00:00'));
		$done->setSubjectUuid('case-x');
		$done->setSubjectRegister('cases');
		$done->setSubjectSchema('case');

		$this->mapper->method('findActive')->willReturn([$live]);
		$this->mapper->method('countActive')->willReturn(1);
		$this->mapper->method('findCompletedForSubject')->willReturn([$done]);
		$this->mapper->method('countCompletedForSubject')->willReturn(1);
		$this->resolvers->method('resolveFlow')->with('f1')->willReturn(['id' => 'f1', 'name' => 'Hersteltermijn']);

		$liveRow = $this->controller->active()->getData()['results'][0];
		$doneRow = $this->controller->completedForSubject()->getData()['results'][0];

		// The five widget fields plus the subject block, on both.
		$this->assertSame('run-live', $liveRow['uuid']);
		$this->assertSame('Hersteltermijn', $liveRow['flowName']);
		$this->assertSame('await-reply', $liveRow['step']);
		$this->assertSame(FlowRun::STATUS_SUSPENDED, $liveRow['status']);
		$this->assertSame('2026-09-01T10:00:00+00:00', $liveRow['created']);
		$this->assertSame(['uuid' => 'case-x', 'register' => 'cases', 'schema' => 'case'], $liveRow['subject']);

		$this->assertSame('run-done', $doneRow['uuid']);
		$this->assertSame('Hersteltermijn', $doneRow['flowName']);
		$this->assertNull($doneRow['step']);
		$this->assertSame(FlowRun::STATUS_FAILED, $doneRow['status']);
		$this->assertSame('2026-08-30T09:00:00+00:00', $doneRow['created']);
		$this->assertSame(['uuid' => 'case-x', 'register' => 'cases', 'schema' => 'case'], $doneRow['subject']);

		// One shape: a widget renders live and finished runs as one list.
		$this->assertSame(array_keys($liveRow), array_keys($doneRow));
		$this->assertSame(
			['uuid', 'flowId', 'flowName', 'status', 'trigger', 'startedBy', 'subject', 'step', 'resumeAt', 'created', 'updated'],
			array_keys($liveRow)
		);
		$this->assertNull($liveRow['resumeAt']);
		$this->assertNull($liveRow['updated']);

		// And never the heavy fields: kilobytes per row a list never renders,
		// and items can hold the subject's own record data.
		foreach (['marking', 'items', 'log', 'context', 'error', 'steps'] as $heavy) {
			$this->assertArrayNotHasKey($heavy, $liveRow, "live row leaks '$heavy'");
			$this->assertArrayNotHasKey($heavy, $doneRow, "completed row leaks '$heavy'");
		}
	}//end testBothReadsShareOneRowShapeAndNeverCarryTheMarkingItemsOrLog()

	/**
	 * @return void
	 *
	 * @spec openspec/specs/flow-active-runs/spec.md#requirement-the-live-runs-read-returns-a-bounded-list-and-an-honest-total
	 */
	public function testActiveSummarisesEachRunWithItsFlowNameAndStep(): void {
		$this->params(['limit' => 5]);
		$this->activeOrganisation('org-a');

		$run = new FlowRun();
		$run->setUuid('run-1');
		$run->setFlowId('f1');
		$run->setStatus(FlowRun::STATUS_SUSPENDED);
		$run->setTrigger('object.created');
		$run->setTriggeredBy('alice');
		$run->setMarking(['await-approval' => 1]);
		$run->setSubjectUuid('subj-1');
		$run->setSubjectRegister('hermiq');
		$run->setSubjectSchema('agent');

		$this->mapper->method('findActive')->willReturn([$run]);
		$this->mapper->method('countActive')->willReturn(42);
		$this->resolvers->method('resolveFlow')->with('f1')->willReturn(['id' => 'f1', 'name' => 'Hydra Triage']);

		$body = $this->controller->active()->getData();
		$row = $body['results'][0];

		$this->assertSame('run-1', $row['uuid']);
		$this->assertSame('Hydra Triage', $row['flowName']);
		$this->assertSame(FlowRun::STATUS_SUSPENDED, $row['status']);
		$this->assertSame('await-approval', $row['step']);
		$this->assertSame('alice', $row['startedBy']);
		$this->assertSame('agent', $row['subject']['schema']);
		// The honest total, not the length of the bounded page.
		$this->assertSame(42, $body['total']);
	}//end testActiveSummarisesEachRunWithItsFlowNameAndStep()

	/**
	 * @return void
	 *
	 * @spec openspec/specs/flow-active-runs/spec.md#requirement-a-live-run-row-identifies-its-flow-by-name
	 * @spec openspec/specs/flow-active-runs/spec.md#requirement-a-live-run-row-says-where-the-run-currently-is
	 */
	public function testActiveFallsBackToTheFlowIdWhenTheFlowNoLongerResolves(): void {
		$this->params([]);
		$this->activeOrganisation('org-a');

		$run = new FlowRun();
		$run->setUuid('run-2');
		$run->setFlowId('orphan-flow');
		$run->setStatus(FlowRun::STATUS_QUEUED);

		$this->mapper->method('findActive')->willReturn([$run]);
		$this->mapper->method('countActive')->willReturn(1);
		// The owning app is disabled — no resolver claims the id.
		$this->resolvers->method('resolveFlow')->willReturn(null);

		$row = $this->controller->active()->getData()['results'][0];

		$this->assertSame('orphan-flow', $row['flowName']);
		$this->assertNull($row['step']);
	}//end testActiveFallsBackToTheFlowIdWhenTheFlowNoLongerResolves()

	/**
	 * @return void
	 *
	 * @spec openspec/specs/flow-active-runs/spec.md#requirement-the-live-runs-read-returns-a-bounded-list-and-an-honest-total
	 */
	public function testActiveCapsTheRequestedLimit(): void {
		$this->params(['limit' => 5000]);
		$this->activeOrganisation('org-a');

		$this->mapper->expects($this->once())->method('findActive')
			->with(new FlowRunSubjectScope(organisation: 'org-a', subject: null), 50)
			->willReturn([]);
		$this->mapper->method('countActive')->willReturn(0);

		$this->assertSame(50, $this->controller->active()->getData()['limit']);
	}//end testActiveCapsTheRequestedLimit()

	/**
	 * REGRESSION GUARD. The history read must never be unscoped.
	 *
	 * This scoping has now been lost twice to merge churn, and an unscoped
	 * `index()` returns every tenant's runs — including each run's log, which
	 * records the subject data the flow touched — to any authenticated caller.
	 * The assertion is on the ARGUMENTS reaching the mapper, because that is
	 * the only place the difference is observable: an unscoped query and a
	 * scoped one that happens to match everything return the same rows.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-active-runs/spec.md#requirement-the-run-history-surface-is-unchanged
	 */
	public function testTheHistoryReadIsScopedToTheCaller(): void {
		$this->params([]);
		$this->flowOwnership->method('idsOwnedByCaller')->willReturn(['owned-flow']);

		$this->mapper->expects($this->once())
			->method('findAllRuns')
			->with(
				$this->anything(),
				new FlowRunViewer(requesterUid: 'alice', ownedFlowIds: ['owned-flow'])
			)
			->willReturn([]);

		$this->controller->index();
	}//end testTheHistoryReadIsScopedToTheCaller()

	/**
	 * Positive control for the guard above: with no session there is no caller
	 * to scope to, so nothing comes back rather than everything.
	 *
	 * @return void
	 */
	public function testTheHistoryReadReturnsNothingWithoutASession(): void {
		$this->params([]);

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);

		$controller = FlowRunControllerFactory::create(
			appName: 'openregister',
			request: $this->request,
			mapper: $this->mapper,
			runner: $this->runner,
			resolvers: $this->resolvers,
			userSession: $session,
			organisationService: $this->organisations,
			guard: new FlowRunnableGuard(flows: $this->flows, access: $this->access),
			flowOwnership: $this->flowOwnership
		);

		$this->mapper->expects($this->never())->method('findAllRuns');

		$this->assertSame([], $controller->index()->getData()['results']);
	}//end testTheHistoryReadReturnsNothingWithoutASession()

	public function testTheSummaryIsScopedToTheCallerAndDefaultsToSevenDays(): void {
		$this->params(['flowIds' => 'flow-a, flow-b,,flow-a']);
		$this->flowOwnership->method('idsOwnedByCaller')->willReturn(['flow-a']);

		$this->mapper->expects($this->once())
			->method('countSinceByFlow')
			->willReturnCallback(function (FlowActivityWindow $window, FlowRunViewer $viewer): array {
				[$flowIds, $since] = [$window->flowIds, $window->since];
				$this->assertSame(['flow-a', 'flow-b'], $flowIds);
				$this->assertSame('alice', $viewer->requesterUid);
				$this->assertSame(['flow-a'], $viewer->ownedFlowIds);
				$this->assertEqualsWithDelta((new \DateTime('-7 days'))->getTimestamp(), $since->getTimestamp(), 60);
				return ['flow-a' => 3];
			});
		$this->mapper->method('latestRunsByFlow')->willReturn([]);

		$data = $this->controller->summary()->getData();

		$this->assertSame(3, $data['results']->{'flow-a'}['runsSince']);
	}

	/**
	 * The summary a flow list carries and `GET /api/flow-runs/summary` ask the
	 * same mapper the same question for the same caller, so they cannot disagree.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-run-summary/spec.md
	 */
	public function testTheListSummaryAndTheSummaryRouteAgree(): void {
		$since = new \DateTime('2026-12-07T00:00:00Z');
		$this->params(['flowIds' => 'A,B', 'since' => '2026-12-07T00:00:00Z']);
		$this->flowOwnership->method('idsOwnedByCaller')->willReturn(['A']);

		$seen = [];
		$this->mapper->expects($this->exactly(2))
			->method('countSinceByFlow')
			->willReturnCallback(function (FlowActivityWindow $window, FlowRunViewer $viewer) use (&$seen): array {
				$seen[] = [$window->flowIds, $window->since->getTimestamp(), $viewer->requesterUid, $viewer->ownedFlowIds];
				return ['A' => 3];
			});
		$this->mapper->method('latestRunsByFlow')->willReturn([]);

		$reader    = new \OCA\OpenRegister\Service\Flow\FlowRunSummaryReader(
			$this->mapper,
			$this->userSession,
			$this->createMock(IGroupManager::class),
			$this->flowOwnership
		);
		$fromList  = $reader->summarize(['A', 'B'], $since);
		$fromRoute = (array) $this->controller->summary()->getData()['results'];

		$this->assertSame(3, $fromList['A']['runsSince']);
		$this->assertSame(['lastRun' => null, 'runsSince' => 0], $fromList['B']);
		$this->assertSame($fromList, $fromRoute);
		$this->assertSame($seen[0], $seen[1]);
	}//end testTheListSummaryAndTheSummaryRouteAgree()

	public function testTheSummaryReadsNothingWithoutASession(): void {
		$this->params(['flowIds' => 'flow-a']);

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);

		$controller = FlowRunControllerFactory::create(
			appName: 'openregister',
			request: $this->request,
			mapper: $this->mapper,
			runner: $this->runner,
			resolvers: $this->resolvers,
			userSession: $session,
			organisationService: $this->organisations,
			guard: new FlowRunnableGuard(flows: $this->flows, access: $this->access),
			flowOwnership: $this->flowOwnership
		);

		$this->mapper->expects($this->never())->method('countSinceByFlow');

		$this->assertSame([], (array) $controller->summary()->getData()['results']);
	}

	public function testAnUnreadableSinceIsRefusedOnTheSummaryAndTheHistory(): void {
		$this->params(['since' => 'not-a-date', 'flowIds' => 'flow-a']);

		$this->mapper->expects($this->never())->method('countSinceByFlow');
		$this->mapper->expects($this->never())->method('findAllRuns');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller->summary()->getStatus());
		$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller->index()->getStatus());
	}

	public function testTheHistoryNarrowsToSeveralFlowsAndASinceMoment(): void {
		$this->params(['since' => '2026-10-12T00:00:00+00:00', 'flowIds' => ['flow-a', 'flow-b']]);

		$this->mapper->expects($this->once())
			->method('findAllRuns')
			->willReturnCallback(function (...$args): array {
				$this->assertSame('2026-10-12', $args[0]->filter->since->format('Y-m-d'));
				$this->assertSame(['flow-a', 'flow-b'], $args[0]->filter->flows->flowIds);
				return [];
			});

		$this->controller->index();
	}

	/**
	 * A cross-flow list is served as light rows, with how each run ended.
	 *
	 * A run's log holds every step's full input and output; 200 whole runs of
	 * a synchronization flow exhausted the memory limit and the page stayed
	 * empty. The list asks the mapper for light rows and leaves the working
	 * state out of the response.
	 *
	 * @return void
	 */
	public function testACrossFlowListServesLightRowsWithAnOutcome(): void {
		$this->params(['flowIds' => 'flow-a,flow-b']);

		$stopped = new FlowRun();
		$stopped->setId(7);
		$stopped->setUuid('run-stopped');
		$stopped->setFlowId('flow-a');
		$stopped->setStatus('stopped');
		$failed = new FlowRun();
		$failed->setId(8);
		$failed->setUuid('run-failed');
		$failed->setFlowId('flow-b');
		$failed->setStatus('failed');

		$this->mapper->expects($this->once())
			->method('findAllRuns')
			->willReturnCallback(function (...$args) use ($stopped, $failed): array {
				$this->assertSame(FlowRunMapper::LIGHT_COLUMNS, $args[0]->columns);
				return [$stopped, $failed];
			});
		$this->mapper->expects($this->exactly(2))
			->method('outcomeOf')
			->willReturnCallback(static fn (FlowRun $run): string => $run->getId() === 7 ? 'completed' : (string)$run->getStatus());

		$rows = $this->controller->index()->getData()['results'];

		$this->assertSame(['completed', 'failed'], array_column($rows, 'outcome'));
		foreach (['marking', 'placeItems', 'items', 'context', 'log'] as $heavy) {
			$this->assertArrayNotHasKey($heavy, $rows[0]);
		}
	}//end testACrossFlowListServesLightRowsWithAnOutcome()

	/**
	 * The list of every flow's runs serves light rows: no log and no context.
	 *
	 * A backfill's child runs each carry a whole issue in their log, so 25 whole
	 * runs of the instance exhausted the memory limit and the list answered 500.
	 *
	 * @return void
	 */
	public function testTheListOfEveryFlowsRunsServesLightRows(): void {
		$this->params(['limit' => '25', 'offset' => '0']);

		$run = new FlowRun();
		$run->setId(9);
		$run->setUuid('run-child');
		$run->setFlowId('flow-upsert');
		$run->setStatus('completed');

		$this->mapper->expects($this->once())
			->method('findAllRuns')
			->willReturnCallback(function (...$args) use ($run): array {
				$this->assertSame(FlowRunMapper::LIGHT_COLUMNS, $args[0]->columns);
				return [$run];
			});
		$this->mapper->method('outcomeOf')->willReturn('completed');

		$rows = $this->controller->index()->getData()['results'];

		$this->assertSame('completed', $rows[0]['outcome']);
		foreach (['context', 'log'] as $heavy) {
			$this->assertArrayNotHasKey($heavy, $rows[0]);
		}
	}//end testTheListOfEveryFlowsRunsServesLightRows()

	/**
	 * One flow's history keeps whole runs: its canvas reads their logs.
	 *
	 * @return void
	 */
	public function testOneFlowsHistoryKeepsWholeRuns(): void {
		$this->params(['flowId' => 'flow-a']);

		$run = new FlowRun();
		$run->setUuid('run-1');
		$run->setStatus('completed');
		$run->setLog([['transition' => 'end']]);

		$this->mapper->expects($this->once())
			->method('findAllRuns')
			->willReturnCallback(function (...$args) use ($run): array {
				$this->assertSame(['*'], $args[0]->columns);
				return [$run];
			});
		$this->mapper->expects($this->never())->method('outcomeOf');

		$rows = $this->controller->index()->getData()['results'];

		$this->assertSame([['transition' => 'end']], $rows[0]['log']);
		$this->assertSame('completed', $rows[0]['outcome']);
	}//end testOneFlowsHistoryKeepsWholeRuns()

	/**
	 * A parent run's uuid narrows the history to the runs it started, as light rows.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
	 */
	public function testAParentRunNarrowsTheHistoryToTheRunsItStarted(): void {
		$this->params(['parentRunUuid' => 'parent-1']);

		$this->mapper->expects($this->once())
			->method('findAllRuns')
			->willReturnCallback(function (...$args): array {
				$this->assertSame('parent-1', $args[0]->filter->parentRunUuid);
				$this->assertNull($args[0]->filter->flows->flowId);
				$this->assertSame(FlowRunMapperInterface::LIGHT_COLUMNS, $args[0]->columns);
				return [];
			});

		$this->assertSame([], $this->controller->index()->getData()['results']);
	}//end testAParentRunNarrowsTheHistoryToTheRunsItStarted()

	/**
	 * A `since` with a UTC offset is bound as the UTC instant it names.
	 *
	 * `12:00:00+02:00` is 10:00:00Z; binding the object's own wall clock compared
	 * it as 12:00:00, two hours off, on both the history and the summary.
	 *
	 * @return void
	 */
	public function testASinceWithAnOffsetIsBoundAsUtc(): void {
		$this->params(['since' => '2026-10-19T12:00:00+02:00', 'flowIds' => ['flow-a']]);

		$this->mapper->expects($this->once())
			->method('findAllRuns')
			->willReturnCallback(function (...$args): array {
				$this->assertSame('2026-10-19 10:00:00', $args[0]->filter->since->format('Y-m-d H:i:s'));
				$this->assertSame('UTC', $args[0]->filter->since->getTimezone()->getName());
				return [];
			});
		$this->controller->index();
	}//end testASinceWithAnOffsetIsBoundAsUtc()

	/**
	 * The same normalisation on the summary's `runsSince`.
	 *
	 * @return void
	 */
	public function testTheSummaryBindsAnOffsetSinceAsUtc(): void {
		$this->params(['since' => '2026-10-19T12:00:00+02:00', 'flowIds' => 'flow-a']);
		$this->flowOwnership->method('idsOwnedByCaller')->willReturn([]);

		$this->mapper->expects($this->once())
			->method('countSinceByFlow')
			->willReturnCallback(function (FlowActivityWindow $window): array {
				$this->assertSame('2026-10-19 10:00:00', $window->since->format('Y-m-d H:i:s'));
				return [];
			});
		$this->controller->summary();
	}//end testTheSummaryBindsAnOffsetSinceAsUtc()

	/**
	 * A run read serves the first five items with the exact count; items=full serves every item; the stored run is untouched.
	 *
	 * @return void
	 */
	public function testARunIsReadAsASampleAndWholeOnDemand(): void {
		$items = array_map(static fn (int $i): array => ['json' => ['n' => $i]], range(1, 10000));
		$run = new FlowRun();
		$run->setUuid('run-1');
		$run->setFlowId('flow-1');
		$run->setStatus(FlowRun::STATUS_COMPLETED);
		$run->setItems($items);
		$this->mapper->method('findByUuidVisibleTo')->willReturn($run);

		$sampled = $this->controller->show('run-1')->getData();
		$this->assertSame(array_slice($items, 0, 5), $sampled['items']);
		$this->assertSame(10000, $sampled['itemCount']);
		$this->assertTrue($sampled['itemsTruncated']);

		$full = $this->controller->show('run-1', 'full')->getData();
		$this->assertCount(10000, $full['items']);
		$this->assertCount(10000, $run->getItems(), 'the stored run is unchanged');
	}//end testARunIsReadAsASampleAndWholeOnDemand()


	public function testResumeSignalsTheSuspendedRunWithTheRequestBody(): void {
		$run = new FlowRun();
		$run->setUuid('run-1');
		$run->setFlowId('flow-1');
		$run->setStatus(FlowRun::STATUS_SUSPENDED);

		$signalled = new FlowRun();
		$signalled->setUuid('run-1');
		$signalled->setStatus(FlowRun::STATUS_SUSPENDED);

		$this->mapper->method('findByUuid')->with('run-1')->willReturn($run);
		$this->flows->method('find')->with('flow-1');

		// The routing artefacts must not reach the run as signal payload.
		$this->request->method('getParams')->willReturn(
			['uuid' => 'run-1', '_route' => 'openregister.flowRun.resume', 'approved' => true]
		);

		$this->runner->expects($this->once())
			->method('signal')
			->with($run, ['approved' => true])
			->willReturn($signalled);

		$response = $this->controller->resume('run-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('run-1', $response->getData()['uuid']);
		$this->assertSame(FlowRun::STATUS_SUSPENDED, $response->getData()['status']);
	}//end testResumeSignalsTheSuspendedRunWithTheRequestBody()

	public function testResumeIsNotFoundForAnUnknownRun(): void {
		$this->mapper->method('findByUuid')
			->willThrowException(new \OCP\AppFramework\Db\DoesNotExistException('no such run'));
		$this->runner->expects($this->never())->method('signal');

		$response = $this->controller->resume('nope');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame('No such run', $response->getData()['error']);
	}//end testResumeIsNotFoundForAnUnknownRun()

	public function testResumeIsNotFoundWhenTheCallerMayNotSeeTheFlow(): void {
		$run = new FlowRun();
		$run->setUuid('run-1');
		$run->setFlowId('someone-elses-flow');
		$run->setStatus(FlowRun::STATUS_SUSPENDED);

		$this->mapper->method('findByUuid')->willReturn($run);
		$this->flows->method('find')->willThrowException(new \RuntimeException('not visible'));
		$this->runner->expects($this->never())->method('signal');

		$response = $this->controller->resume('run-1');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertStringContainsString('No such flow', $response->getData()['error']);
	}//end testResumeIsNotFoundWhenTheCallerMayNotSeeTheFlow()

	public function testRetryIsNotFoundForAnUnknownRun(): void {
		$this->mapper->method('findByUuid')
			->willThrowException(new \OCP\AppFramework\Db\DoesNotExistException('no such run'));
		$this->runner->expects($this->never())->method('retry');

		$response = $this->controller->retry('nope');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame('No such run', $response->getData()['error']);
	}//end testRetryIsNotFoundForAnUnknownRun()

	public function testRetryIsNotFoundWhenTheCallerMayNotSeeTheFlow(): void {
		$run = new FlowRun();
		$run->setUuid('run-1');
		$run->setFlowId('someone-elses-flow');
		$run->setStatus(FlowRun::STATUS_FAILED);

		$this->mapper->method('findByUuid')->willReturn($run);
		$this->flows->method('find')->willThrowException(new \RuntimeException('not visible'));
		$this->runner->expects($this->never())->method('retry');

		$response = $this->controller->retry('run-1');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertStringContainsString('No such flow', $response->getData()['error']);
	}//end testRetryIsNotFoundWhenTheCallerMayNotSeeTheFlow()

	/**
	 * A flow whose state refuses a new run answers 409 with the reason.
	 *
	 * Measured live: retrying a run of a never-published flow threw
	 * `FlowLifecycleRefused` out of the controller as an HTML 500.
	 *
	 * @return void
	 */
	public function testRetryOfAnUnpublishedFlowConflictsWithTheReason(): void {
		$this->mapper->method('findByUuid')->willReturn($this->finishedRun());
		$this->runner->method('retry')->willThrowException(new FlowLifecycleRefused(
			reason: FlowLifecycleRefused::REASON_NO_PUBLISHED_VERSION,
			flowId: 'flow-1',
			state: null
		));

		$response = $this->controller->retry('run-1');

		$this->assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		$this->assertSame(FlowLifecycleRefused::REASON_NO_PUBLISHED_VERSION, $response->getData()['reason']);
	}//end testRetryOfAnUnpublishedFlowConflictsWithTheReason()

	public function testRetryOfADeadEndedFlowConflictsNamingTheNode(): void {
		$this->mapper->method('findByUuid')->willReturn($this->finishedRun());
		$this->runner->method('retry')->willThrowException(new FlowDeadEnd(nodeIds: ['loose-end']));

		$response = $this->controller->retry('run-1');

		$this->assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		$this->assertStringContainsString('loose-end', $response->getData()['error']);
	}//end testRetryOfADeadEndedFlowConflictsNamingTheNode()

	/**
	 * The retried run acts as the caller, never as the original's trigger.
	 *
	 * @return void
	 */
	public function testRetryActsAsTheCaller(): void {
		$run = $this->finishedRun();
		$run->setTriggeredBy('owner');
		$this->mapper->method('findByUuid')->willReturn($run);

		$queued = new FlowRun();
		$queued->setUuid('run-2');
		$this->runner->expects($this->once())->method('retry')
			->with($run, 'alice')
			->willReturn($queued);

		$response = $this->controller->retry('run-1');

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
	}//end testRetryActsAsTheCaller()

	/**
	 * A run that has not finished is not retried: the runner queues nothing and the answer names its status.
	 *
	 * @return void
	 */
	public function testRetryOfAnUnfinishedRunConflictsNamingItsStatus(): void {
		$run = $this->finishedRun();
		$run->setStatus(FlowRun::STATUS_RUNNING);
		$this->mapper->method('findByUuid')->willReturn($run);
		$this->runner->method('retry')->willReturn(null);

		$response = $this->controller->retry('run-1');

		$this->assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		$this->assertSame(
			['error' => 'Only a finished run can be retried; this one is '.FlowRun::STATUS_RUNNING.'.'],
			$response->getData()
		);
	}//end testRetryOfAnUnfinishedRunConflictsNamingItsStatus()

	/**
	 * A finished run of flow-1, which the default guard lets the caller run.
	 *
	 * @return FlowRun
	 */
	private function finishedRun(): FlowRun {
		$run = new FlowRun();
		$run->setUuid('run-1');
		$run->setFlowId('flow-1');
		$run->setStatus(FlowRun::STATUS_FAILED);

		return $run;
	}//end finishedRun()

	public function testResumeConflictsWhenTheRunIsNotSuspended(): void {
		$run = new FlowRun();
		$run->setUuid('run-1');
		$run->setFlowId('flow-1');
		$run->setStatus('running');

		$this->mapper->method('findByUuid')->willReturn($run);
		$this->request->method('getParams')->willReturn([]);
		$this->runner->method('signal')->willReturn(null);

		$response = $this->controller->resume('run-1');

		$this->assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		$this->assertStringContainsString('running', $response->getData()['error']);
	}//end testResumeConflictsWhenTheRunIsNotSuspended()

	/**
	 * A step assigned to someone else must not be answerable by the caller.
	 *
	 * THE POINT OF THE WHOLE GUARD. AwaitSignalNode has always recorded an
	 * `assignee` and nothing read it back, so the recorded assignment looked
	 * like authorization and was not: everyone who could run the flow could
	 * approve a step assigned to another person. ADR-098 names this gap.
	 *
	 * @return void
	 */
	public function testResumeRefusesWhenTheStepIsAssignedToSomebodyElse(): void {
		$run = new FlowRun();
		$run->setUuid('run-1');
		$run->setFlowId('flow-1');
		$run->setStatus(FlowRun::STATUS_SUSPENDED);
		$run->setContext([
			'resumeState' => ['approval' => ['askedAt' => '2026-08-27T00:00:00+00:00', 'assignee' => 'bob']],
		]);

		$this->mapper->method('findByUuid')->with('run-1')->willReturn($run);
		$this->flows->method('find')->with('flow-1');

		// It must refuse BEFORE signalling — a 403 that still woke the run
		// would be a refusal in name only.
		$this->runner->expects($this->never())->method('signal');

		$response = $this->controller->resume('run-1');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}//end testResumeRefusesWhenTheStepIsAssignedToSomebodyElse()

	/**
	 * The assignee themselves may answer.
	 *
	 * @return void
	 */
	public function testResumeAllowsTheNamedAssignee(): void {
		$run = new FlowRun();
		$run->setUuid('run-1');
		$run->setFlowId('flow-1');
		$run->setStatus(FlowRun::STATUS_SUSPENDED);
		$run->setContext([
			'resumeState' => ['approval' => ['askedAt' => '2026-08-27T00:00:00+00:00', 'assignee' => 'alice']],
		]);

		$signalled = new FlowRun();
		$signalled->setUuid('run-1');
		$signalled->setStatus(FlowRun::STATUS_SUSPENDED);

		$this->mapper->method('findByUuid')->with('run-1')->willReturn($run);
		$this->flows->method('find')->with('flow-1');
		$this->request->method('getParams')->willReturn(['decision' => 'approved']);
		$this->runner->expects($this->once())->method('signal')->willReturn($signalled);

		$response = $this->controller->resume('run-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}//end testResumeAllowsTheNamedAssignee()

	/**
	 * An unassigned step is unchanged — silence still means anyone.
	 *
	 * Deliberate: a webhook or a child-run signal is not a human decision, and
	 * tightening the unassigned case would break every one of them. Asserted so
	 * that the scope of the guard is visible rather than assumed.
	 *
	 * @return void
	 */
	public function testResumeStillAllowsAnyoneWhenNoAssigneeWasRecorded(): void {
		$run = new FlowRun();
		$run->setUuid('run-1');
		$run->setFlowId('flow-1');
		$run->setStatus(FlowRun::STATUS_SUSPENDED);
		$run->setContext([
			'resumeState' => ['webhook' => ['askedAt' => '2026-08-27T00:00:00+00:00']],
		]);

		$signalled = new FlowRun();
		$signalled->setUuid('run-1');
		$signalled->setStatus(FlowRun::STATUS_SUSPENDED);

		$this->mapper->method('findByUuid')->with('run-1')->willReturn($run);
		$this->flows->method('find')->with('flow-1');
		$this->request->method('getParams')->willReturn(['ok' => true]);
		$this->runner->expects($this->once())->method('signal')->willReturn($signalled);

		$response = $this->controller->resume('run-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}//end testResumeStillAllowsAnyoneWhenNoAssigneeWasRecorded()

	/**
	 * Build a suspended run carrying the given resume slots.
	 *
	 * @param mixed $resumeState The resumeState value to store on the context.
	 *
	 * @return FlowRun The suspended run.
	 */
	private function suspendedRunWithResumeState(mixed $resumeState): FlowRun {
		$run = new FlowRun();
		$run->setUuid('run-1');
		$run->setFlowId('flow-1');
		$run->setStatus(FlowRun::STATUS_SUSPENDED);
		$run->setContext(['resumeState' => $resumeState]);

		return $run;
	}//end suspendedRunWithResumeState()

	/**
	 * Build the controller with a specific session and group manager.
	 *
	 * @param IUserSession       $session      The session to use.
	 * @param IGroupManager|null $groupManager The group manager, or null.
	 *
	 * @return FlowRunController The controller.
	 */
	private function controllerWith(
		IUserSession $session,
		?IGroupManager $groupManager = null,
	): FlowRunController {
		return FlowRunControllerFactory::create(
			appName: 'openregister',
			request: $this->request,
			mapper: $this->mapper,
			runner: $this->runner,
			resolvers: $this->resolvers,
			userSession: $session,
			organisationService: $this->organisations,
			guard: new FlowRunnableGuard(flows: $this->flows, access: $this->access),
			groupManager: $groupManager,
			flowOwnership: $this->flowOwnership
		);
	}//end controllerWith()

	/**
	 * An assigned step is never answerable anonymously.
	 *
	 * This is the fail-CLOSED half of the guard, and it is the half that is
	 * easy to get backwards: the unassigned case deliberately allows anyone
	 * through, so an implementation that treated "no uid" the same way would
	 * pass every other test in this file while leaving an assigned decision
	 * open to an unauthenticated caller.
	 *
	 * @return void
	 */
	public function testResumeRefusesAnAssignedStepWithoutASession(): void {
		$run = $this->suspendedRunWithResumeState(
			['approval' => ['askedAt' => '2026-08-27T00:00:00+00:00', 'assignee' => 'bob']]
		);

		$this->mapper->method('findByUuid')->with('run-1')->willReturn($run);
		$this->flows->method('find')->with('flow-1');
		$this->runner->expects($this->never())->method('signal');

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);

		$response = $this->controllerWith(session: $session)->resume('run-1');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertStringContainsString('sign in', $response->getData()['error']);
	}//end testResumeRefusesAnAssignedStepWithoutASession()

	/**
	 * An assignee may be a GROUP, and a member of it may answer.
	 *
	 * AwaitSignalNode records a single `assignee` string without saying whether
	 * it names a person or a group, so the guard has to try both. Without this
	 * every group-assigned step would refuse its own intended audience — a
	 * regression that reads as "the guard works" because refusing is what a
	 * guard does.
	 *
	 * @return void
	 */
	public function testResumeAllowsAMemberOfAnAssignedGroup(): void {
		$run = $this->suspendedRunWithResumeState(
			['approval' => ['askedAt' => '2026-08-27T00:00:00+00:00', 'assignee' => 'reviewers']]
		);

		$signalled = new FlowRun();
		$signalled->setUuid('run-1');
		$signalled->setStatus(FlowRun::STATUS_SUSPENDED);

		$this->mapper->method('findByUuid')->with('run-1')->willReturn($run);
		$this->flows->method('find')->with('flow-1');
		$this->request->method('getParams')->willReturn(['decision' => 'approved']);
		$this->runner->expects($this->once())->method('signal')->willReturn($signalled);

		$groups = $this->createMock(IGroupManager::class);
		$groups->expects($this->once())
			->method('isInGroup')
			->with('alice', 'reviewers')
			->willReturn(true);

		$response = $this->controllerWith(
			session: $this->userSession,
			groupManager: $groups
		)->resume('run-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}//end testResumeAllowsAMemberOfAnAssignedGroup()

	/**
	 * A non-member of an assigned group is still refused.
	 *
	 * The companion to the test above: it is what makes the group lookup a
	 * check rather than a rubber stamp.
	 *
	 * @return void
	 */
	public function testResumeRefusesANonMemberOfAnAssignedGroup(): void {
		$run = $this->suspendedRunWithResumeState(
			['approval' => ['askedAt' => '2026-08-27T00:00:00+00:00', 'assignee' => 'reviewers']]
		);

		$this->mapper->method('findByUuid')->with('run-1')->willReturn($run);
		$this->flows->method('find')->with('flow-1');
		$this->runner->expects($this->never())->method('signal');

		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isInGroup')->with('alice', 'reviewers')->willReturn(false);

		$response = $this->controllerWith(
			session: $this->userSession,
			groupManager: $groups
		)->resume('run-1');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertStringContainsString('someone else', $response->getData()['error']);
	}//end testResumeRefusesANonMemberOfAnAssignedGroup()

	/**
	 * A slot that has not asked yet does not assign anybody.
	 *
	 * A run accumulates a slot per node across its life. Only a slot that
	 * actually asked (`askedAt`) is awaiting an answer, so an assignee sitting
	 * on a not-yet-asked slot must not gate the step that IS asking — that
	 * would refuse the right person on the strength of a future step.
	 *
	 * @return void
	 */
	public function testAnAssigneeOnASlotThatHasNotAskedDoesNotGate(): void {
		$run = $this->suspendedRunWithResumeState(
			[
				'webhook' => ['askedAt' => '2026-08-27T00:00:00+00:00'],
				'later'   => ['assignee' => 'bob'],
			]
		);

		$signalled = new FlowRun();
		$signalled->setUuid('run-1');
		$signalled->setStatus(FlowRun::STATUS_SUSPENDED);

		$this->mapper->method('findByUuid')->with('run-1')->willReturn($run);
		$this->flows->method('find')->with('flow-1');
		$this->request->method('getParams')->willReturn(['ok' => true]);
		$this->runner->expects($this->once())->method('signal')->willReturn($signalled);

		$response = $this->controller->resume('run-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}//end testAnAssigneeOnASlotThatHasNotAskedDoesNotGate()

	/**
	 * A malformed resumeState is read as unassigned, not as a crash.
	 *
	 * The context is stored JSON that older runs wrote under earlier shapes, so
	 * the guard must survive a scalar or a non-array slot where it expects a
	 * map. Refusing here would strand in-flight runs; throwing would 500 them.
	 *
	 * @return void
	 */
	public function testAMalformedResumeStateIsTreatedAsUnassigned(): void {
		$run = $this->suspendedRunWithResumeState('not-a-map');

		$signalled = new FlowRun();
		$signalled->setUuid('run-1');
		$signalled->setStatus(FlowRun::STATUS_SUSPENDED);

		$this->mapper->method('findByUuid')->with('run-1')->willReturn($run);
		$this->flows->method('find')->with('flow-1');
		$this->request->method('getParams')->willReturn(['ok' => true]);
		$this->runner->expects($this->once())->method('signal')->willReturn($signalled);

		$response = $this->controller->resume('run-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}//end testAMalformedResumeStateIsTreatedAsUnassigned()

	/**
	 * A non-array slot inside a well-formed map is skipped, not read.
	 *
	 * @return void
	 */
	public function testANonArraySlotIsSkipped(): void {
		$run = $this->suspendedRunWithResumeState(
			[
				'legacy'   => 'a bare string a previous shape wrote',
				'approval' => ['askedAt' => '2026-08-27T00:00:00+00:00', 'assignee' => 'alice'],
			]
		);

		$signalled = new FlowRun();
		$signalled->setUuid('run-1');
		$signalled->setStatus(FlowRun::STATUS_SUSPENDED);

		$this->mapper->method('findByUuid')->with('run-1')->willReturn($run);
		$this->flows->method('find')->with('flow-1');
		$this->request->method('getParams')->willReturn(['ok' => true]);
		$this->runner->expects($this->once())->method('signal')->willReturn($signalled);

		$response = $this->controller->resume('run-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}//end testANonArraySlotIsSkipped()

	/**
	 * Set the request up as a test-run POST for one flow.
	 *
	 * @param string $flowId The flow to test-run.
	 *
	 * @return void
	 */
}//end class
