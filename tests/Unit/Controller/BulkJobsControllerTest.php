<?php

/**
 * Unit tests for BulkJobsController — the HTTP surface of a bulk act.
 *
 * Covers the contract a consumer reads: the action catalogue with its
 * guards and the instance ceiling, the caller's own jobs, one job's
 * per-object outcomes, the outcome file, and the refusals. A job the caller
 * does not own answers 404 rather than 403, so the id space never says
 * which jobs exist.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/bulk-action-jobs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Tests\Unit\Controller\Support\BulkJobsControllerFactory;
use OCA\OpenRegister\Controller\BulkJobsController;
use OCA\OpenRegister\Db\BulkJob;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Db\BulkJobMapper;
use OCA\OpenRegister\Db\BulkJobMember;
use OCA\OpenRegister\Exception\BulkJobRefusedException;
use OCA\OpenRegister\Service\BulkActionRegistry;
use OCA\OpenRegister\Service\BulkJob\BulkJobReversal;
use OCA\OpenRegister\Service\BulkJob\BulkJobActionCall;
use OCA\OpenRegister\Service\BulkJob\BulkJobRequest;
use OCA\OpenRegister\Service\BulkJob\BulkJobSelection;
use OCA\OpenRegister\Service\BulkJob\BulkJobService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use OCA\OpenRegister\Service\BulkJob\ReversalRequest;

final class BulkJobsControllerTest extends TestCase {

	/**
	 * The lifecycle service the controller delegates to.
	 *
	 * @var BulkJobService
	 */
	private BulkJobService $service;

	/**
	 * The inverse of a reversible job.
	 *
	 * @var BulkJobReversal
	 */
	private BulkJobReversal $reversal;

	/**
	 * Job persistence.
	 *
	 * @var BulkJobMapper
	 */
	private BulkJobMapper $jobMapper;

	/**
	 * The action catalogue.
	 *
	 * @var BulkActionRegistry
	 */
	private BulkActionRegistry $registry;

	/**
	 * The current-user session.
	 *
	 * @var IUserSession
	 */
	private IUserSession $userSession;

	/**
	 * The group manager, for the administrator branch.
	 *
	 * @var IGroupManager
	 */
	private IGroupManager $groupManager;

	/**
	 * The request, whose parameters each test sets.
	 *
	 * @var IRequest
	 */
	private IRequest $request;

	/**
	 * The request parameters for the test in hand.
	 *
	 * @var array<string, mixed>
	 */
	private array $params = [];

	protected function setUp(): void {
		parent::setUp();

		$this->params = [];
		$this->service = $this->createMock(BulkJobService::class);
		$this->service->method('actionCall')->willReturnCallback(
			static fn (string $actionId, array $parameters): BulkJobActionCall => new BulkJobActionCall($actionId, $parameters)
		);
		$this->service->method('selection')->willReturnCallback(
			static fn (array $criteria, ?int $registerId, ?int $schemaId): BulkJobSelection => new BulkJobSelection($criteria, $registerId, $schemaId)
		);
		$this->reversal = $this->createMock(BulkJobReversal::class);
		$this->jobMapper = $this->createMock(BulkJobMapper::class);
		$this->registry = $this->createMock(BulkActionRegistry::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->request = $this->createMock(IRequest::class);

		$this->request->method('getParam')->willReturnCallback(
			function (string $key, $default = null) {
				return ($this->params[$key] ?? $default);
			}
		);
	}

	private function signIn(?string $uid, bool $admin = false): void {
		if ($uid === null) {
			$this->userSession->method('getUser')->willReturn(null);

			return;
		}

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$this->userSession->method('getUser')->willReturn($user);
		$this->groupManager->method('isAdmin')->willReturn($admin);
	}

	private function controller(): BulkJobsController {
		return BulkJobsControllerFactory::create(
			'openregister',
			$this->request,
			$this->service,
			$this->reversal,
			$this->jobMapper,
			$this->registry,
			$this->userSession,
			$this->groupManager
		);
	}

	private function job(string $owner = 'coordinator'): BulkJob {
		$job = new BulkJob();
		$job->setId(5);
		$job->setUuid('job-uuid');
		$job->setAction('openregister:assign');
		$job->setState(BulkJob::STATE_PREVIEWED);
		$job->setStartedBy($owner);
		$job->setTotal(2);

		return $job;
	}

	private function member(string $uuid, string $outcome, ?string $reason): BulkJobMember {
		$member = new BulkJobMember();
		$member->setId(1);
		$member->setJobId(5);
		$member->setObjectUuid($uuid);
		$member->setOutcome($outcome);
		$member->setReason($reason);

		return $member;
	}

	public function testTheActionCatalogueCarriesTheGuardsAndTheCeiling(): void {
		$this->signIn('coordinator');
		$this->registry->method('describe')->willReturn(
			[
				[
					'id' => 'openregister:assign',
					'label' => 'Hand over to a handler',
					'description' => 'Names one handler.',
					'requiresJustification' => true,
					'guards' => [],
				],
			]
		);
		$this->service->method('getCeiling')->willReturn(1000);

		$response = $this->controller()->actions();
		$data = $response->getData();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame('openregister:assign', $data['results'][0]['id']);
		$this->assertTrue($data['results'][0]['requiresJustification']);
		$this->assertSame(1000, $data['ceiling']);
	}

	public function testTheActionCatalogueRefusesAnAnonymousCaller(): void {
		$this->signIn(null);

		$this->assertSame(401, $this->controller()->actions()->getStatus());
	}

	public function testTheListingReturnsTheCallersOwnJobs(): void {
		$this->signIn('coordinator');
		$this->jobMapper->expects($this->once())
			->method('findJobsOf')
			->with('coordinator', $this->callback(static fn (ListQuery $query): bool => $query->limit === 50))
			->willReturn([$this->job()]);
		$this->jobMapper->expects($this->never())->method('findJobs');

		$data = $this->controller()->index()->getData();

		$this->assertCount(1, $data['results']);
		$this->assertSame('job-uuid', $data['results'][0]['uuid']);
	}

	public function testAnAdministratorCanAskForEveryJob(): void {
		$this->signIn('root', true);
		$this->params['all'] = 'true';
		$this->jobMapper->expects($this->once())
			->method('findJobs')
			->willReturn([$this->job()]);

		$this->assertCount(1, $this->controller()->index()->getData()['results']);
	}

	public function testAJobBelongingToSomebodyElseIsNotFoundRatherThanForbidden(): void {
		$this->signIn('someone-else');
		$this->jobMapper->method('find')->willReturn($this->job('coordinator'));

		$response = $this->controller()->show(5);

		$this->assertSame(404, $response->getStatus());
		$this->assertSame('No such bulk job', $response->getData()['error']);
	}

	public function testAMissingJobIsNotFound(): void {
		$this->signIn('coordinator');
		$this->jobMapper->method('find')->willThrowException(new DoesNotExistException('gone'));

		$this->assertSame(404, $this->controller()->show(5)->getStatus());
	}

	public function testTheMembersRouteCarriesTheOutcomeAndItsReason(): void {
		$this->signIn('coordinator');
		$this->jobMapper->method('find')->willReturn($this->job());
		$this->params['outcome'] = 'skipped';
		$this->service->method('members')->willReturn(
			[$this->member('zaak-1', BulkJobMember::OUTCOME_SKIPPED, 'the object already carries these values')]
		);

		$data = $this->controller()->members(5)->getData();

		$this->assertSame(2, $data['total']);
		$this->assertSame('skipped', $data['results'][0]['outcome']);
		$this->assertSame('the object already carries these values', $data['results'][0]['reason']);
	}

	public function testACompletedReversalListsEachSkippedMemberWithItsReason(): void {
		$this->signIn('coordinator');
		$reversal = $this->job();
		$reversal->setAction('openregister:restore-prior-values');
		$reversal->setState(BulkJob::STATE_COMPLETED);
		$reversal->setReversesJobId(4);
		$this->jobMapper->method('find')->willReturn($reversal);
		$this->params['outcome'] = 'skipped';
		$this->service->method('members')->willReturn(
			[
				$this->member('zaak-7', BulkJobMember::OUTCOME_SKIPPED, 'not reversible: status was changed after the original job'),
				$this->member('zaak-9', BulkJobMember::OUTCOME_SKIPPED, 'the original job never wrote this object'),
			]
		);

		$data = $this->controller()->members(5)->getData();

		$this->assertSame(['zaak-7', 'zaak-9'], array_column($data['results'], 'objectUuid'));
		$this->assertSame(['skipped', 'skipped'], array_column($data['results'], 'outcome'));
		$this->assertSame(
			['not reversible: status was changed after the original job', 'the original job never wrote this object'],
			array_column($data['results'], 'reason')
		);
	}

	public function testTheOutcomeFileNamesEveryMemberAndItsReason(): void {
		$this->signIn('coordinator');
		$this->jobMapper->method('find')->willReturn($this->job());
		$this->service->method('members')->willReturn(
			[
				$this->member('zaak-1', BulkJobMember::OUTCOME_APPLIED, null),
				$this->member('zaak-2', BulkJobMember::OUTCOME_REFUSED, 'the update rule does not include you'),
			]
		);

		$response = $this->controller()->download(5);

		$this->assertInstanceOf(DataDownloadResponse::class, $response);

		$csv = $response->render();
		$this->assertStringContainsString('object,outcome,reason', $csv);
		$this->assertStringContainsString('"zaak-1","applied"', $csv);
		$this->assertStringContainsString('"the update rule does not include you"', $csv);
	}

	public function testOnlyAPreviewedJobCanBeCommitted(): void {
		$this->signIn('coordinator');
		$job = $this->job();
		$job->setState(BulkJob::STATE_RUNNING);
		$this->jobMapper->method('find')->willReturn($job);
		$this->service->expects($this->never())->method('commit');

		$response = $this->controller()->commit(5);

		$this->assertSame(409, $response->getStatus());
		$this->assertSame('running', $response->getData()['state']);
	}

	public function testARefusalCarriesItsReasonCodeAndItsNumbers(): void {
		$this->signIn('coordinator');
		$this->jobMapper->method('find')->willReturn($this->job());
		$this->service->method('commit')->willThrowException(
			new BulkJobRefusedException(
				'The action openregister:assign cannot be committed without a written reason.',
				'justification-required',
				['action' => 'openregister:assign']
			)
		);

		$response = $this->controller()->commit(5);

		$this->assertSame(422, $response->getStatus());
		$this->assertSame('justification-required', $response->getData()['reason']);
		$this->assertSame(['action' => 'openregister:assign'], $response->getData()['details']);
	}

	public function testAMalformedCreateAnswersFourHundred(): void {
		$this->signIn('coordinator');
		$this->params['action'] = 'openregister:assign';
		$this->service->method('createFromRequest')->willThrowException(
			new \InvalidArgumentException('A bulk job needs both a register and a schema.')
		);

		$response = $this->controller()->create();

		$this->assertSame(400, $response->getStatus());
		$this->assertStringContainsString('register and a schema', $response->getData()['error']);
	}

	public function testCancelAndRetryReachTheService(): void {
		$this->signIn('coordinator');
		$job = $this->job();
		$this->jobMapper->method('find')->willReturn($job);
		$this->service->expects($this->once())->method('cancel')->willReturn($job);

		$this->assertInstanceOf(JSONResponse::class, $this->controller()->cancel(5));

		$this->service->method('retry')->willReturn($job);
		$this->assertSame(202, $this->controller()->retry(5)->getStatus());
	}

	/**
	 * The console's two new verbs reach the service and answer the wire.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-a-run-is-started-again-from-the-console-once-req-aoc-002
	 *
	 * @return void
	 */
	public function testPauseAndResumeReachTheService(): void {
		$this->signIn('coordinator');
		$job = $this->job();
		$this->jobMapper->method('find')->willReturn($job);

		$this->service->expects($this->once())->method('pause')->willReturn($job);
		$this->assertSame(200, $this->controller()->pause(5)->getStatus());

		$this->service->expects($this->once())->method('resume')->willReturn($job);
		$this->assertSame(202, $this->controller()->resume(5)->getStatus());
	}

	/**
	 * Pausing somebody else's job is refused the same way reading it is.
	 *
	 * The interesting half is that it never reaches the service: an
	 * ownership check that ran after the act would stop nothing.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-a-run-is-started-again-from-the-console-once-req-aoc-002
	 *
	 * @return void
	 */
	public function testAnotherUsersJobCannotBePausedOrResumed(): void {
		$this->signIn('handler', false);
		$this->jobMapper->method('find')->willReturn($this->job('coordinator'));
		$this->service->expects($this->never())->method('pause');
		$this->service->expects($this->never())->method('resume');

		$this->assertSame(404, $this->controller()->pause(5)->getStatus());
		$this->assertSame(404, $this->controller()->resume(5)->getStatus());
	}

	/**
	 * Another user's job reads as missing on every route that acts on it, and the service is never asked.
	 *
	 * @return void
	 */
	public function testAnotherUsersJobIsNotFoundOnEveryRoute(): void {
		$this->signIn('handler', false);
		$this->jobMapper->method('find')->willReturn($this->job('coordinator'));
		foreach (['commit', 'cancel', 'retry', 'members'] as $verb) {
			$this->service->expects($this->never())->method($verb);
		}

		$controller = $this->controller();
		foreach (['commit', 'cancel', 'retry', 'members', 'download'] as $route) {
			$response = $controller->$route(5);
			$this->assertSame(404, $response->getStatus(), $route);
			$this->assertSame('No such bulk job', $response->getData()['error'], $route);
		}
	}//end testAnotherUsersJobIsNotFoundOnEveryRoute()

	/**
	 * The members page is between one and five hundred rows, a hundred by default; the offset is never capped.
	 *
	 * @return void
	 */
	public function testTheMembersPageIsBoundedAndTheOffsetIsNot(): void {
		$this->signIn('coordinator');
		$this->jobMapper->method('find')->willReturn($this->job());
		$asked = [];
		$this->service->method('members')->willReturnCallback(
			static function (BulkJob $job, \OCA\OpenRegister\Db\OutcomeFilter $filter) use (&$asked): array {
				$asked[] = $filter;
				return [];
			}
		);

		foreach ([['limit' => '100000', 'offset' => '2000'], ['limit' => '0', 'offset' => '-5'], ['limit' => 'many', 'offset' => 'far']] as $params) {
			$this->params = $params;
			$this->controller()->members(5);
		}

		$page = static fn (int $limit, int $offset): \OCA\OpenRegister\Db\OutcomeFilter => new \OCA\OpenRegister\Db\OutcomeFilter(
			outcome: null,
			page: new \OCA\OpenRegister\Db\QueryPage(limit: $limit, offset: $offset)
		);
		$this->assertEquals([$page(500, 2000), $page(1, 0), $page(100, 0)], $asked);
	}//end testTheMembersPageIsBoundedAndTheOffsetIsNot()

	/**
	 * An administrator drives the console over anybody's job.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-a-run-is-started-again-from-the-console-once-req-aoc-002
	 *
	 * @return void
	 */
	public function testAnAdministratorMayPauseSomebodyElsesJob(): void {
		$this->signIn('admin', true);
		$job = $this->job('coordinator');
		$this->jobMapper->method('find')->willReturn($job);
		$this->service->expects($this->once())->method('pause')->willReturn($job);

		$this->assertSame(200, $this->controller()->pause(5)->getStatus());
	}

	/**
	 * A refusal from the state machine reaches the caller as a 422 with its code.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-a-run-is-started-again-from-the-console-once-req-aoc-002
	 *
	 * @return void
	 */
	public function testPausingAJobThatIsNotRunningAnswersTheRefusal(): void {
		$this->signIn('coordinator');
		$this->jobMapper->method('find')->willReturn($this->job());
		$this->service->method('pause')->willThrowException(
			new BulkJobRefusedException(
				message: 'Only a running job can be paused. This one is completed.',
				reason: 'not-pausable',
				details: ['state' => BulkJob::STATE_COMPLETED]
			)
		);

		$response = $this->controller()->pause(5);

		$this->assertSame(422, $response->getStatus());
		$this->assertSame('not-pausable', $response->getData()['reason']);
	}

	public function testTheReversalRunsAsThePersonAskingForItNotTheOriginalActor(): void {
		// The original was created by an administrator. Fatima asks to undo
		// it, and the reversal must be authorised for HER: the per-object
		// write rules are re-checked against the uid handed to the service,
		// never inherited from the job being undone.
		$this->signIn('fatima', true);
		$original = $this->job('administrator');
		$this->jobMapper->method('find')->willReturn($original);
		$this->params['justification'] = 'De filter stond verkeerd.';

		$seen = [];
		$this->reversal->expects($this->once())
			->method('reverse')
			->willReturnCallback(
				function (ReversalRequest $request) use (&$seen): BulkJob {
					$seen = ['actor' => $request->actorUid, 'reason' => $request->justification];

					return $this->job('fatima');
				}
			);

		$response = $this->controller()->reverse(5);

		$this->assertSame(201, $response->getStatus());
		$this->assertSame('fatima', $seen['actor']);
		$this->assertSame('De filter stond verkeerd.', $seen['reason']);
	}

	public function testACallerWhoCannotReadTheJobCannotUndoIt(): void {
		// Not 403: a job the caller may not read must not be distinguishable
		// from one that does not exist, and nothing is written either way.
		$this->signIn('fatima');
		$this->jobMapper->method('find')->willReturn($this->job('administrator'));
		$this->reversal->expects($this->never())->method('reverse');

		$this->assertSame(404, $this->controller()->reverse(5)->getStatus());
	}

	public function testAReversalRefusedByTheServiceCarriesItsReasonAndNumbers(): void {
		$this->signIn('coordinator');
		$this->jobMapper->method('find')->willReturn($this->job());
		$this->reversal->method('reverse')->willThrowException(
			new BulkJobRefusedException(
				'The action openregister:assign is not reversible.',
				'not-reversible',
				['action' => 'openregister:assign']
			)
		);

		$response = $this->controller()->reverse(5);

		$this->assertSame(422, $response->getStatus());
		$this->assertSame('not-reversible', $response->getData()['reason']);
		$this->assertSame('openregister:assign', $response->getData()['details']['action']);
	}

	public function testAMissingJobCannotBeUndone(): void {
		$this->signIn('coordinator');
		$this->jobMapper->method('find')->willThrowException(new DoesNotExistException('gone'));

		$this->assertSame(404, $this->controller()->reverse(5)->getStatus());
	}

	public function testTheOwnerReadsTheirJob(): void {
		$this->signIn('coordinator');
		$this->jobMapper->method('find')->willReturn($this->job());

		$response = $this->controller()->show(5);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame('job-uuid', $response->getData()['uuid']);
	}

	public function testAnAnonymousCallerCannotListOrCreate(): void {
		$this->signIn(null);
		$this->jobMapper->expects($this->never())->method('findJobsOf');
		$this->service->expects($this->never())->method('createFromRequest');

		$this->assertSame(401, $this->controller()->index()->getStatus());
		$this->assertSame(401, $this->controller()->create()->getStatus());
	}

	public function testACreatedJobAnswers201WithTheJobAndARefusedOneItsReason(): void {
		$this->signIn('coordinator');
		$this->params = ['action' => 'openregister:assign', 'register' => '3', 'schema' => '4', 'justification' => '  ', 'parameters' => ['to' => 'bram']];
		$seen = null;
		$this->service->method('createFromRequest')->willReturnCallback(
			function (BulkJobRequest $request) use (&$seen): BulkJob {
				$seen = $request;
				if ($seen->call->parameters === []) {
					throw new BulkJobRefusedException('Too many objects for one job.', 'over-ceiling', ['ceiling' => 500]);
				}

				return $this->job();
			}
		);

		$created = $this->controller()->create();
		$this->assertSame(201, $created->getStatus());
		$this->assertSame('coordinator', $seen->actorUid);
		$this->assertSame('  ', $seen->justification, 'passed as sent; BulkJobGuards trims before judging it');
		$this->assertSame([3, 4], [$seen->selection->registerId, $seen->selection->schemaId]);

		$this->params['parameters'] = 'not a map';
		$refused = $this->controller()->create();
		$this->assertSame(422, $refused->getStatus());
		$this->assertSame('over-ceiling', $refused->getData()['reason']);
	}

	public function testACommittedJobAnswers202(): void {
		$this->signIn('coordinator');
		$job = $this->job();
		$this->jobMapper->method('find')->willReturn($job);
		$this->service->expects($this->once())->method('commit')->with($job, null)->willReturn($job);

		$this->assertSame(202, $this->controller()->commit(5)->getStatus());
	}

	public function testARefusedRetryOrResumeCarriesItsReason(): void {
		$this->signIn('coordinator');
		$this->jobMapper->method('find')->willReturn($this->job());
		$refusal = new BulkJobRefusedException('Nothing failed, nothing to retry.', 'nothing-to-retry', []);
		$this->service->method('retry')->willThrowException($refusal);
		$this->service->method('resume')->willThrowException($refusal);

		$retry  = $this->controller()->retry(5);
		$resume = $this->controller()->resume(5);

		$this->assertSame([422, 'nothing-to-retry'], [$retry->getStatus(), $retry->getData()['reason']]);
		$this->assertSame([422, 'nothing-to-retry'], [$resume->getStatus(), $resume->getData()['reason']]);
	}

	public function testAMalformedReversalAnswers400(): void {
		$this->signIn('coordinator');
		$this->jobMapper->method('find')->willReturn($this->job());
		$this->reversal->method('reverse')->willThrowException(new \InvalidArgumentException('A reversal needs a finished job.'));

		$response = $this->controller()->reverse(5);

		$this->assertSame([400, ['error' => 'A reversal needs a finished job.']], [$response->getStatus(), $response->getData()]);
	}

	public function testAMemberTheCommitAddedIsMarkedInTheOutcomeFile(): void {
		$this->signIn('coordinator');
		$this->jobMapper->method('find')->willReturn($this->job());
		$grown = $this->member('zaak-3', BulkJobMember::OUTCOME_APPLIED, null);
		$grown->setAddedAtCommit(true);
		$this->service->method('members')->willReturn([$grown]);

		$csv = $this->controller()->download(5)->render();

		$this->assertMatchesRegularExpression('/"zaak-3","applied".*"yes"/', $csv);
	}

	public function testAJobRouteWithoutASessionIs401(): void {
		$this->signIn(null);
		$this->jobMapper->expects($this->never())->method('find');

		$this->assertSame(401, $this->controller()->download(5)->getStatus());
	}

	public function testTheOutcomeFileReadsAFullPageAgainAndQuotesEveryCell(): void {
		$this->signIn('coordinator');
		$this->jobMapper->method('find')->willReturn($this->job());
		$full = array_fill(0, 500, $this->member('zaak-1', BulkJobMember::OUTCOME_APPLIED, 'a "quoted" reason'));
		$this->service->expects($this->exactly(2))->method('members')
			->willReturnOnConsecutiveCalls($full, []);

		$response = $this->controller()->download(5);
		$lines = explode("\n", $response->render());

		$this->assertStringContainsString('bulk-job-job-uuid.csv', $response->getHeaders()['Content-Disposition']);
		$this->assertCount(502, $lines);
		$this->assertSame('', $lines[501]);
		$this->assertSame('"zaak-1","applied","a ""quoted"" reason","","no"', $lines[1]);
	}
}
