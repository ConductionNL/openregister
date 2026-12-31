<?php

/**
 * A fragment's flow may carry a run that waits on a user-task step, and a
 * fragment's task may name that run and carry its claim.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/example-sets/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Kernel\Contracts\ExampleSetInstallInput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFlows::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFlowRuns::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetTaskClaim::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetTasks::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetValues::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetEngineKinds::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetInstaller::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemover::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeopleRemoval::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\Task::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskAudit::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAccessLinks::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAccessLinkMint::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAppConfig::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAppointments::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetArchival::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAuditEntries::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetCasePlans::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChanges::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetCollectivesPages::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetDeckCards::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetEmailLinks::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetEngineRows::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetExportRuns::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetExternalTask::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFiles::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetOwnFilesAccount::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetGrants::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetInstance::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetOrganisationCreator::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetLock::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetNotes::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetOrder::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetParties::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPaths::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeople::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPrerequisites::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetProof::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetReadStates::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRecord::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRewriter::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetTalkConversations::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetTaskChecklist::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetTaskDates::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\ExampleSet\ExampleSetTimelineEntries::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetUserPreferences::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\ExampleSet\ExampleSetViews::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetWatchers::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskState::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetCastShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetConfigShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentFile::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetProofPlace::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ObjectRef::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef::class)]
#[UsesClass(\OCA\OpenRegister\Service\CauseFrame::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\CastOrganisationsRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAccountTerms::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAccountsInstall::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAppAndHistoryRowKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAppRowKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetCastOrganisations::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeFields::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeFollower::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeReadBack::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetCheckRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetConfigStore::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetDateValue::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFillRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFillScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentRows::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentWrite::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetHistoryRowKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetInstallRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetInstallRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetInstallerObjects::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetInstallerSetup::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetInstallerWriters::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetKeptObject::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetLinkRowKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetMoment::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetNewAccount::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetOwnRowKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeopleRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRecordPart::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverObjects::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverRows::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverSettings::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetResolveScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetResolvedObject::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRow::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRowInstall::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRunSlot::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRunsWrite::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetVouchedAccounts::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetWorkRowKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetWrittenValue::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\FilledRow::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\FragmentDeclarations::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\FragmentOrdering::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\FragmentPart::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\KeptObjectRewrite::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ObjectCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\RecordLedger::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\RewriteRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\RewriteTally::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\RewrittenObject::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\RowInstallRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\RowInstallStep::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowPublishOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskImport::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAccountsRemoval::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRecordedObject::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemovalRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRestorePart::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFlowRunCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetTaskCalendar::class)]
#[UsesClass(\OCA\OpenRegister\Service\OrganisationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\VtodoCalendarLocator::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowVersion::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow\FlowSelection::class)]
#[UsesClass(\OCA\OpenRegister\Event\ExampleSetInstalledEvent::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ExampleSetInstallInput::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunSeeds::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskSeeds::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskSeedRows::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowDefinitions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowDefinitionVersions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNewOwnership::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow\FlowJson::class)]
#[UsesClass(\OCA\OpenRegister\Db\TypedFieldsJson::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\FlowRun\FlowRunSharedValues::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeResolver::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetEntryCompleteness::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetEventIcs::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetLetGo::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeoplePlan::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeopleRefusals::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetSeedShape::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetTaskFieldChecks::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Task\TaskCarryOver::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Support\NameList::class)]
class ExampleSetFlowRunsTest extends ExampleSetTestCase {
	/**
	 * The cast and a case schema.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->store->offer(register: 'cases', schema: 'case');
		$this->app(app: 'openregister', fragment: $this->castFile());
	}

	/**
	 * The bezwaar flow: start, the hearing step that asks a person, end.
	 *
	 * @param array<int, array<string, mixed>> $runs The flow's runs.
	 *
	 * @return array<string, mixed>
	 */
	private static function bezwaar(array $runs): array {
		return [
			'name'    => 'Bezwaar',
			'trigger' => 'manual',
			'nodes'   => [
				['id' => 'start', 'type' => 'openregister.trigger-manual'],
				['id' => 'hoorzitting', 'type' => 'openregister.user-task', 'name' => 'Hoorzitting', 'config' => ['title' => 'Hoorzitting inplannen']],
				['id' => 'bericht', 'type' => 'dossiq.askPerson'],
				['id' => 'end', 'type' => 'openregister.end'],
			],
			'edges'   => [['from' => 'start', 'to' => 'hoorzitting'], ['from' => 'hoorzitting', 'to' => 'bericht'], ['from' => 'bericht', 'to' => 'end']],
			'runs'    => $runs,
		];
	}//end bezwaar()

	/**
	 * A waiting run on the hearing step.
	 *
	 * @param array<string, mixed> $extra Fields to add or replace.
	 *
	 * @return array<string, mixed>
	 */
	private static function waitingRun(array $extra = []): array {
		return [...[
			'key'         => 'wacht',
			'status'      => 'suspended',
			'node'        => 'hoorzitting',
			'subject'     => '{{object:case-1.id}}',
			'triggeredBy' => '{{cast:esra.uid}}',
			'created'     => '{{datetime:-2 16:20}}',
		], ...$extra];
	}//end waitingRun()

	/**
	 * The hearing task, waiting in the run and claimed by its assignee.
	 *
	 * @param array<string, mixed> $extra Fields to add or replace.
	 *
	 * @return array<string, mixed>
	 */
	private static function hearingTask(array $extra = []): array {
		return [...[
			'title'      => 'Hoorzitting inplannen',
			'objectUuid' => '{{object:case-1.id}}',
			'state'      => 'active',
			'assignee'   => '{{cast:esra.uid}}',
			'runUuid'    => '{{flow:bezwaar.runs.wacht}}',
			'nodeId'     => 'hoorzitting',
			'claimedBy'  => '{{cast:esra.uid}}',
			'claimedAt'  => '{{datetime:-1 09:05}}',
		], ...$extra];
	}//end hearingTask()

	/**
	 * A fragment with a case, the flow and the tasks.
	 *
	 * @param array<int, array<string, mixed>> $runs  The flow's runs.
	 * @param array<int, array<string, mixed>> $tasks The tasks, as fields.
	 *
	 * @return void
	 */
	private function fragment(array $runs, array $tasks): void {
		$rows = [];
		foreach ($tasks as $index => $task) {
			$rows[] = ['key' => 'taak-'.$index, 'data' => $task];
		}

		$this->app(app: 'alpha', fragment: [
			'objects' => [['key' => 'case-1', 'register' => 'cases', 'schema' => 'case', 'data' => ['title' => 'Bezwaar parkeerboete']]],
			'flows'   => [['key' => 'bezwaar', 'data' => self::bezwaar(runs: $runs)]],
			'tasks'   => $rows,
		]);
	}//end fragment()

	/**
	 * The run is written as a live user-task wait, the task fills its slot,
	 * the claim lands in the task's audit, and remove takes task, run and flow.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragments-flow-may-carry-a-run-that-waits-on-a-task
	 */
	public function testAWaitingRunIsWrittenAsALiveWaitAndItsTaskFillsTheSlot(): void {
		$this->fragment(runs: [self::waitingRun()], tasks: [self::hearingTask()]);
		$plan = $this->catalogue->gather(set: 'demo');

		$this->assertSame([], $this->installer->check(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()))['refusals']);
		$this->assertSame([], $this->flowRuns, 'the check writes no run');

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$this->assertTrue($report['ok'], (string) json_encode($report));

		$flow = array_values($this->flows)[0];
		$this->assertCount(1, $this->flowRuns);
		$run = array_values($this->flowRuns)[0];
		$this->assertSame(FlowRun::STATUS_SUSPENDED, $run->getStatus());
		$this->assertSame($flow->getUuid(), $run->getFlowId());
		$this->assertSame(['hoorzitting' => 1], $run->getMarking());
		$this->assertCount(1, (array) $run->getPlaceItems()['hoorzitting']);
		$this->assertCount(1, (array) $run->getItems());
		$this->assertSame('esra.demir', $run->getTriggeredBy());

		$task = array_values($this->engineTasks)[0];
		$this->assertSame($run->getUuid(), $task->getRunUuid());
		$this->assertSame('hoorzitting', $task->getNodeId());

		$context = (array) $run->getContext();
		$this->assertSame($run->getUuid(), $context['runUuid']);
		$this->assertSame($flow->getUuid(), $context['flowId']);
		$this->assertSame($task->getUuid(), $context['resumeState']['hoorzitting']['taskUuid']);
		$this->assertNotNull($run->getResumeAt(), 'a filled wait has a heartbeat, so the reaper never takes it');
		$this->assertGreaterThan(new \DateTime(), $run->getResumeAt());

		$this->assertCount(1, $this->taskAudits);
		$claim = $this->taskAudits[0];
		$this->assertSame('claim', $claim->getAction());
		$this->assertSame('esra.demir', $claim->getActor());
		$this->assertSame((int) $task->getId(), $claim->getTaskId());
		$this->assertSame('2026-10-12 09:05', $this->local(moment: $claim->getCreated()));

		$again = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$this->assertTrue($again['ok'], (string) json_encode($again));
		$this->assertCount(1, $this->flowRuns, 'a kept flow writes its run once');
		$this->assertCount(1, $this->taskAudits, 'a kept task is claimed once');

		$removed = $this->remover->remove(set: 'demo');
		$this->assertSame([], $removed['failed']);
		$this->assertSame([], $this->engineTasks);
		$this->assertSame([], $this->flowRuns);
		$this->assertSame([], $this->flows);
	}//end testAWaitingRunIsWrittenAsALiveWaitAndItsTaskFillsTheSlot()

	/**
	 * A refresh keeps the waiting run and the task keeps naming it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragments-flow-may-carry-a-run-that-waits-on-a-task
	 */
	public function testARefreshKeepsTheWaitingRun(): void {
		$this->fragment(runs: [self::waitingRun()], tasks: [self::hearingTask()]);
		$this->installer->install(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));
		$run = array_key_first($this->flowRuns);

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: ($this->catalogue->gather(set: 'demo') + ['refresh' => true]), today: $this->today()));
		$this->assertTrue($report['ok'], (string) json_encode($report));
		$this->assertSame([$run], array_keys($this->flowRuns));
		$this->assertSame($run, array_values($this->engineTasks)[0]->getRunUuid());
	}//end testARefreshKeepsTheWaitingRun()

	/**
	 * A faulty wait or claim is refused at check time and nothing is written.
	 *
	 * @param array<int, array<string, mixed>> $runs   The flow's runs.
	 * @param array<int, array<string, mixed>> $tasks  The tasks.
	 * @param string                           $reason A part of the refusal.
	 *
	 * @return void
	 */
	#[DataProvider('refusedWaits')]
	public function testACheckRefusesAFaultyWaitAndWritesNothing(array $runs, array $tasks, string $reason): void {
		$this->fragment(runs: $runs, tasks: $tasks);
		$refusals = $this->installer->check(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()))['refusals'];

		$this->assertNotSame([], $refusals);
		$this->assertStringContainsString($reason, implode("\n", $refusals));
		$this->assertSame([], $this->flowRuns);
		$this->assertSame([], $this->engineTasks);
		$this->assertSame([], $this->taskAudits);
	}//end testACheckRefusesAFaultyWaitAndWritesNothing()

	/**
	 * The faulty waits and claims, and a part of their refusal.
	 *
	 * @return array<string, array{0: array<int, array<string, mixed>>, 1: array<int, array<string, mixed>>, 2: string}>
	 */
	public static function refusedWaits(): array {
		$plain = self::hearingTask(extra: ['runUuid' => null, 'nodeId' => null]);
		unset($plain['runUuid'], $plain['nodeId']);

		$wait  = [self::waitingRun()];
		$plain = [$plain];

		return [
			'a waiting run no task names'     => [$wait, $plain, 'no task of its fragment names it'],
			'a wait on an app step'           => [
				[self::waitingRun(extra: ['node' => 'bericht'])],
				[self::hearingTask(extra: ['nodeId' => 'bericht'])],
				'openregister.user-task',
			],
			'a wait on no step'               => [[self::waitingRun(extra: ['node' => 'ghost'])], [self::hearingTask()], 'openregister.user-task'],
			'a waiting run with no key'       => [[self::waitingRun(extra: ['key' => null])], $plain, 'a waiting run needs a key'],
			'a queued run'                    => [[self::waitingRun(extra: ['status' => 'queued'])], $plain, 'a run is finished'],
			'an unknown run'                  => [$wait, [self::hearingTask(extra: ['runUuid' => '{{flow:bezwaar.runs.nope}}'])], 'cannot resolve'],
			'a run and no step'               => [$wait, [self::hearingTask(extra: ['nodeId' => null])], 'runUuid and nodeId go together'],
			'a step the run does not wait on' => [$wait, [self::hearingTask(extra: ['nodeId' => 'bericht'])], 'is not the step run'],
			'a claim by someone else'         => [$wait, [self::hearingTask(extra: ['claimedBy' => '{{cast:sanne.uid}}'])], 'claimedBy is the assignee'],
			'a claim in the future'           => [
				$wait,
				[self::hearingTask(extra: ['claimedAt' => date('c', strtotime('+10 years'))])],
				'claimedAt lies in the future',
			],
			'a claim that is no date'         => [$wait, [self::hearingTask(extra: ['claimedAt' => 'gisteren'])], 'claimedAt "gisteren" is not a date'],
		];
	}//end refusedWaits()
}//end class
