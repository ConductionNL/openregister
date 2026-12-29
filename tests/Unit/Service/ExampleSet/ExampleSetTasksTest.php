<?php

/**
 * A fragment may put tasks on its objects: checked before anything is
 * written, written once through the engine's trusted path, proved, and
 * deleted on remove before the objects they are on.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-tasks-on-its-objects
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Kernel\Contracts\ExampleSetInstallInput;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @covers \OCA\OpenRegister\Service\ExampleSet\ExampleSetTasks
 * @covers \OCA\OpenRegister\Service\ExampleSet\ExampleSetExternalTask
 * @covers \OCA\OpenRegister\Service\ExampleSet\ExampleSetTaskDates
 * @covers \OCA\OpenRegister\Service\ExampleSet\ExampleSetInstaller
 * @covers \OCA\OpenRegister\Service\ExampleSet\ExampleSetRemover
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetPeopleRemoval
 * @covers \OCA\OpenRegister\Service\ExampleSet\ExampleSetCatalogue
 * @covers \OCA\OpenRegister\Service\ExampleSet\ExampleSetRecord
 * @uses \OCA\OpenRegister\Db\Task
 * @uses \OCA\OpenRegister\Db\TaskAudit
 * @uses \OCA\OpenRegister\Service\Task\TaskState
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetChanges
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeTarget
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFiles
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetOwnFilesAccount
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetAppConfig
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetInstance
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetOrganisationCreator
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetOrder
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetPaths
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetPeople
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetPrerequisites
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetProof
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetUserPreferences
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetValues
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetEngineKinds
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetEngineRows
 * @uses \OCA\OpenRegister\Search\Service\ExampleSet\ExampleSetViews
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetAppointments
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetArchival
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetAuditEntries
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetCasePlans
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetCollectivesPages
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetDeckCards
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetEmailLinks
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetExportRuns
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFlows
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetLock
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetNotes
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetParties
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetReadStates
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetRewriter
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetTalkConversations
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetTaskChecklist
 * @uses \OCA\OpenRegister\Notifications\Service\ExampleSet\ExampleSetTimelineEntries
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetWatchers
 * @uses \OCA\OpenRegister\Service\WriteCause
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetAccessLinks
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetAccessLinkMint
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFlowRuns
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetGrants
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetTaskClaim
 * @covers \OCA\OpenRegister\Service\ExampleSet\ExampleSetCastShape
 * @covers \OCA\OpenRegister\Service\ExampleSet\ExampleSetConfigShape
 * @covers \OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentFile
 * @covers \OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentShape
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetProofPlace
 * @uses \OCA\OpenRegister\Kernel\Contracts\ObjectRef
 * @uses \OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef
 * @uses \OCA\OpenRegister\Service\CauseFrame
 * @uses \OCA\OpenRegister\Service\ExampleSet\CastOrganisationsRun
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetAccountTerms
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetAccountsInstall
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetAccountsRemoval
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetAppAndHistoryRowKinds
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetAppRowKinds
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetCastOrganisations
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeFields
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeFollower
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeReadBack
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetCheckRun
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetConfigStore
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetDateValue
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFillRun
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFillScope
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentCheck
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentRows
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentWrite
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetHistoryRowKinds
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetInstallRequest
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetInstallRun
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetInstallerObjects
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetInstallerSetup
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetInstallerWriters
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetKeptObject
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetLinkRowKinds
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetMoment
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetNewAccount
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetOwnRowKinds
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetPeopleRun
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetRecordPart
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetRecordedObject
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetRemovalRun
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverObjects
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverRows
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverSettings
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetResolveScope
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetResolvedObject
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetRestorePart
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetRow
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetRowInstall
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetRunSlot
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetVouchedAccounts
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetWorkRowKinds
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetWrittenValue
 * @uses \OCA\OpenRegister\Service\ExampleSet\FilledRow
 * @uses \OCA\OpenRegister\Service\ExampleSet\FragmentDeclarations
 * @uses \OCA\OpenRegister\Service\ExampleSet\FragmentOrdering
 * @uses \OCA\OpenRegister\Service\ExampleSet\FragmentPart
 * @uses \OCA\OpenRegister\Service\ExampleSet\KeptObjectRewrite
 * @uses \OCA\OpenRegister\Service\ExampleSet\ObjectCheck
 * @uses \OCA\OpenRegister\Service\ExampleSet\RecordLedger
 * @uses \OCA\OpenRegister\Service\ExampleSet\RewriteRun
 * @uses \OCA\OpenRegister\Service\ExampleSet\RewriteTally
 * @uses \OCA\OpenRegister\Service\ExampleSet\RewrittenObject
 * @uses \OCA\OpenRegister\Service\ExampleSet\RowInstallRun
 * @uses \OCA\OpenRegister\Service\ExampleSet\RowInstallStep
 * @uses \OCA\OpenRegister\Service\Task\TaskImport
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetTaskCalendar
 * @uses \OCA\OpenRegister\Service\OrganisationContext
 * @uses \OCA\OpenRegister\Service\Task\VtodoCalendarLocator
 * @uses   \OCA\OpenRegister\Event\ExampleSetInstalledEvent
 * @uses   \OCA\OpenRegister\Kernel\Contracts\ExampleSetInstallInput
 * @uses \OCA\OpenRegister\Service\Flow\FlowRunSeeds
 * @uses \OCA\OpenRegister\Service\Task\TaskSeeds
 * @uses \OCA\OpenRegister\Service\Task\TaskSeedRows
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 * @uses   \OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeResolver
 */
class ExampleSetTasksTest extends ExampleSetTestCase {
	protected function setUp(): void {
		parent::setUp();
		$this->store->offer(register: 'cases', schema: 'case');
		$this->app(app: 'openregister', fragment: $this->castFile());
	}

	/**
	 * A fragment with a case and the given tasks on it.
	 *
	 * @param array<int, array<string, mixed>> $tasks The tasks.
	 *
	 * @return void
	 */
	private function caseWithTasks(array $tasks): void {
		$this->app(app: 'alpha', fragment: [
			'objects' => [['key' => 'case-1', 'register' => 'cases', 'schema' => 'case', 'data' => ['title' => 'Zaak']]],
			'tasks'   => $tasks,
		]);
	}

	public function testOpenAndFinishedTasksAreWrittenOnceOnTheirObjectAndRemovedFirst(): void {
		$this->caseWithTasks([
			['key' => 'beoordelen', 'data' => [
				'title' => 'Documenten beoordelen', 'objectUuid' => '{{object:case-1.id}}', 'state' => 'active',
				'assignee' => '{{cast:esra.uid}}', 'dueAt' => '{{date:5}}', 'priority' => 'high',
			]],
			['key' => 'ontvangst', 'data' => [
				'title' => 'Ontvangst bevestigen', 'objectUuid' => '{{object:case-1.id}}', 'state' => 'completed',
				'assignee' => '{{cast:esra.uid}}', 'completedAt' => '{{datetime:-13 10:00}}', 'completedBy' => '{{cast:esra.uid}}',
			]],
		]);
		$plan = $this->catalogue->gather(set: 'demo');

		$this->assertSame([], $this->installer->check(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()))['refusals']);
		$this->assertSame([], $this->engineTasks, 'the check writes no task');

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));

		$this->assertTrue($report['ok'], (string) json_encode($report));
		$this->assertSame(['alpha/beoordelen' => 'created', 'alpha/ontvangst' => 'created'], $report['tasks']);
		$caseId = $this->store->ids(register: 'cases', schema: 'case')[0];
		$this->assertCount(2, $this->engineTasks);
		foreach ($this->engineTasks as $task) {
			$this->assertSame($caseId, $task->getObjectUuid());
			$this->assertSame('esra.demir', $task->getAssignee());
		}

		$this->assertSame('example-set:alpha/beoordelen', $this->taskImports[0]['data']['key']);
		$this->assertSame('alpha', $this->taskImports[0]['data']['appId']);
		$this->assertArrayNotHasKey('completedAt', $this->taskImports[1]['data']);
		$done = $this->engineTasks['task-2'];
		$this->assertSame('completed', $done->getState());
		$this->assertSame('2026-09-30 10:00', $this->local(moment: $done->getCompletedAt()));
		$this->assertSame('esra.demir', $done->getCompletedBy());

		$again = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$this->assertSame(['alpha/beoordelen' => 'kept', 'alpha/ontvangst' => 'kept'], $again['tasks']);
		$this->assertCount(2, $this->taskImports, 'a second install writes nothing');

		$removed = $this->remover->remove(set: 'demo');
		$this->assertSame([], $removed['failed']);
		$this->assertSame(2, $removed['removed']['tasks']);
		$this->assertSame([], $this->engineTasks);
		$this->assertEqualsCanonicalizing(['task-1', 'task-2'], $this->unprojectedTasks, 'each task leaves its assignee\'s calendar too');
		$this->assertSame([], $this->store->ids(register: 'cases', schema: 'case'));
	}

	/**
	 * An external task reaches the engine addressed to its party, with its
	 * upload rules as metadata.upload, raised by the fragment's app.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-give-a-resident-a-portal-task
	 */
	public function testAnExternalTaskIsWrittenForItsPartyWithItsUploadRules(): void {
		$this->caseWithTasks(tasks: [
			['key' => 'id-kopie', 'data' => [
				'title' => 'Stuur een kopie van uw ID-bewijs', 'objectUuid' => '{{object:case-1.id}}',
				'performerType' => 'external', 'assignee' => 'party:{{cast:sanne.uid}}', 'dueAt' => '{{date:7}}',
				'uploadRules' => ['required' => true, 'maxFiles' => 2],
			]],
		]);
		$plan = $this->catalogue->gather(set: 'demo');

		$this->assertSame([], $this->installer->check(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()))['refusals']);
		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));

		$this->assertTrue($report['ok'], (string) json_encode($report));
		$import = $this->taskImports[0];
		$this->assertSame('external', $import['data']['performerType']);
		$this->assertSame('party:sanne.devries', $import['data']['assignee']);
		$this->assertSame(['upload' => ['required' => true, 'maxFiles' => 2]], $import['data']['metadata']);
		$this->assertArrayNotHasKey('uploadRules', $import['data']);
		$this->assertSame('alpha', $import['actor'], 'the app raises the task, not the party');
	}

	/**
	 * A task's checklist reaches the engine as it is declared, ticked items included.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-give-a-task-its-checklist
	 */
	public function testATaskIsWrittenWithItsChecklist(): void {
		$checklist = [
			['id' => 'datum', 'label' => 'Datum afstemmen', 'checked' => true],
			['id' => 'zaal', 'label' => 'Zaal reserveren', 'checked' => false],
		];
		$this->caseWithTasks(tasks: [
			['key' => 'hoorzitting', 'data' => [
				'title' => 'Hoorzitting inplannen', 'objectUuid' => '{{object:case-1.id}}', 'priority' => 'high',
				'checklist' => $checklist,
			]],
		]);
		$plan = $this->catalogue->gather(set: 'demo');

		$this->assertSame([], $this->installer->check(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()))['refusals']);
		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));

		$this->assertTrue($report['ok'], (string) json_encode($report));
		$this->assertSame($checklist, $this->taskImports[0]['data']['checklist']);
		$this->assertSame('high', $this->taskImports[0]['data']['priority']);
	}

	/**
	 * A task may carry the engine key and organisation an app reads it by, such as a tenant's onboarding step.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-give-a-task-its-engine-key-and-organisation
	 */
	public function testATaskKeepsTheKeyAndOrganisationItDeclares(): void {
		$this->caseWithTasks(tasks: [
			['key' => 'stap-contract', 'data' => [
				'title' => 'Contract', 'objectUuid' => '{{object:case-1.id}}', 'kind' => 'dossiq.onboarding',
				'taskKey' => 'contract', 'organisation' => '{{object:case-1.id}}', 'state' => 'completed',
			]],
			['key' => 'gewoon', 'data' => ['title' => 'Gewoon', 'objectUuid' => '{{object:case-1.id}}']],
		]);
		$plan = $this->catalogue->gather(set: 'demo');

		$this->assertSame([], $this->installer->check(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()))['refusals']);
		$this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));

		$caseId = $this->store->ids(register: 'cases', schema: 'case')[0];
		$this->assertSame('contract', $this->taskImports[0]['data']['key']);
		$this->assertSame($caseId, $this->taskImports[0]['data']['organisation']);
		$this->assertArrayNotHasKey('taskKey', $this->taskImports[0]['data']);
		$this->assertSame('example-set:alpha/gewoon', $this->taskImports[1]['data']['key'], 'without taskKey the set names it');
	}//end testATaskKeepsTheKeyAndOrganisationItDeclares()

	/**
	 * A task may name who asked for it and when it expires: the requester is one of the set's people, the expiry a
	 * date the loader resolves from the install day.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-give-a-task-its-requester-and-expiry
	 */
	public function testATaskKeepsItsRequesterAndExpiry(): void {
		$this->caseWithTasks(tasks: [
			['key' => 'hoorzitting', 'data' => [
				'title' => 'Hoorzitting inplannen', 'objectUuid' => '{{object:case-1.id}}', 'assignee' => '{{cast:esra.uid}}',
				'requester' => '{{cast:sanne.uid}}', 'dueAt' => '{{date:5}}', 'expiresAt' => '{{datetime:9 17:00}}',
			]],
		]);
		$plan = $this->catalogue->gather(set: 'demo');

		$this->assertSame([], $this->installer->check(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()))['refusals']);
		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));

		$this->assertTrue($report['ok'], (string) json_encode($report));
		$import = $this->taskImports[0]['data'];
		$this->assertSame('sanne.devries', $import['requester']);
		$this->assertSame('2026-10-22 17:00', $this->local(moment: new \DateTime($import['expiresAt'])));
	}//end testATaskKeepsItsRequesterAndExpiry()

	/**
	 * A task's createdAt goes to the engine as the moment of its creation, not as a field.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragments-task-may-carry-the-moment-it-was-created
	 */
	public function testATaskIsWrittenWithTheMomentItWasCreated(): void {
		$this->caseWithTasks(tasks: [
			['key' => 'hoorzitting', 'data' => [
				'title' => 'Hoorzitting inplannen', 'objectUuid' => '{{object:case-1.id}}', 'assignee' => '{{cast:esra.uid}}',
				'createdAt' => '{{datetime:-2 16:20}}', 'claimedBy' => '{{cast:esra.uid}}', 'claimedAt' => '{{datetime:-1 09:05}}',
			]],
		]);
		$plan = $this->catalogue->gather(set: 'demo');

		$this->assertSame([], $this->installer->check(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()))['refusals']);
		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));

		$this->assertTrue($report['ok'], (string) json_encode($report));
		$at = $this->taskImports[0]['at'];
		$this->assertInstanceOf(\DateTime::class, $at);
		$this->assertSame('2026-10-11T14:20:00+00:00', $at->setTimezone(new \DateTimeZone('UTC'))->format('c'));
		$this->assertArrayNotHasKey('createdAt', $this->taskImports[0]['data']);
	}//end testATaskIsWrittenWithTheMomentItWasCreated()

	/**
	 * A task without createdAt leaves its creation moment to the engine.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragments-task-may-carry-the-moment-it-was-created
	 */
	public function testATaskWithoutCreatedAtIsStampedByTheEngine(): void {
		$this->caseWithTasks(tasks: [['key' => 't', 'data' => ['title' => 'Taak', 'objectUuid' => '{{object:case-1.id}}']]]);
		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));

		$this->assertTrue($report['ok'], (string) json_encode($report));
		$this->assertNull($this->taskImports[0]['at']);
	}//end testATaskWithoutCreatedAtIsStampedByTheEngine()

	public function testATaskThatDisappearedIsReportedMissing(): void {
		$this->caseWithTasks([['key' => 't', 'data' => ['title' => 'Taak', 'objectUuid' => '{{object:case-1.id}}']]]);
		$plan = $this->catalogue->gather(set: 'demo');
		$this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));

		$this->engineTasks = [];
		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));

		$this->assertContains('task alpha/t', $report['missing']);
		$this->assertFalse($report['ok']);
	}

	/**
	 * A refresh that finds the recorded task gone but a task with the same key in the engine adopts that task and
	 * points the record at it, instead of writing a second task with the key.
	 *
	 * @return void
	 */
	public function testARefreshAdoptsTheTaskThatHoldsTheKey(): void {
		$this->caseWithTasks(tasks: [['key' => 't', 'data' => ['title' => 'Taak', 'objectUuid' => '{{object:case-1.id}}']]]);
		$plan = $this->catalogue->gather(set: 'demo');
		$this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$task = array_values($this->engineTasks)[0];
		$task->setUuid('task-elsewhere');
		$this->engineTasks = ['task-elsewhere' => $task];

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: ($plan + ['refresh' => true]), today: $this->today()));

		$this->assertTrue($report['ok'], (string) json_encode($report));
		$this->assertSame(['task-elsewhere'], array_keys($this->engineTasks), 'no second task with the key');
		$this->assertCount(1, $this->taskImports);
		$this->assertNotContains('task alpha/t', $report['missing']);
	}//end testARefreshAdoptsTheTaskThatHoldsTheKey()

	/**
	 *
	 * @param array<string, mixed> $data   The task's fields.
	 * @param string               $reason A part of the refusal.
	 */
	#[DataProvider('refusedTasks')]
	public function testACheckRefusesAFaultyTaskAndWritesNothing(array $data, string $reason): void {
		$this->caseWithTasks([['key' => 'bad', 'data' => $data]]);

		$refusals = $this->installer->check(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()))['refusals'];

		$this->assertCount(1, $refusals);
		$this->assertStringContainsString('task "bad"', $refusals[0]);
		$this->assertStringContainsString($reason, $refusals[0]);
		$this->assertSame([], $this->engineTasks);
	}

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function refusedTasks(): array {
		$on = '{{object:case-1.id}}';
		return [
			'no title'         => [['objectUuid' => $on], 'needs a title'],
			'no object'        => [['title' => 'T'], 'needs the object'],
			'a stranger'       => [['title' => 'T', 'objectUuid' => $on, 'assignee' => 'somebody.else'], 'assignee "somebody.else"'],
			'an unknown state' => [['title' => 'T', 'objectUuid' => $on, 'state' => 'half-done'], "Unmapped task status 'half-done'"],
			'not a date'       => [['title' => 'T', 'objectUuid' => $on, 'dueAt' => 'soon'], 'dueAt "soon" is not a date'],
			'another field'    => [['title' => 'T', 'objectUuid' => $on, 'sequenceUuid' => 'x'], 'field "sequenceUuid"'],
			'a stranger asked for it' => [['title' => 'T', 'objectUuid' => $on, 'requester' => 'somebody.else'], 'requester "somebody.else"'],
			'an unknown requester' => [['title' => 'T', 'objectUuid' => $on, 'requester' => '{{cast:nobody.uid}}'], 'cannot resolve'],
			'an expiry that is not a date' => [['title' => 'T', 'objectUuid' => $on, 'expiresAt' => 'later'], 'expiresAt "later" is not a date'],
			'a malformed expiry token' => [['title' => 'T', 'objectUuid' => $on, 'expiresAt' => '{{datetime:9}}'], 'cannot resolve'],
			'an expiry before the due date' => [
				['title' => 'T', 'objectUuid' => $on, 'dueAt' => '{{date:9}}', 'expiresAt' => '{{date:5}}'],
				'expiresAt lies before dueAt',
			],
			'an unknown object' => [['title' => 'T', 'objectUuid' => '{{object:nope.id}}'], 'cannot resolve'],
			'an external task for an account' => [
				['title' => 'T', 'objectUuid' => $on, 'performerType' => 'external', 'assignee' => '{{cast:sanne.uid}}'],
				'assigned to a party',
			],
			'an external task marked done' => [
				['title' => 'T', 'objectUuid' => $on, 'performerType' => 'external', 'assignee' => 'party:x', 'completedBy' => '{{cast:esra.uid}}'],
				'completed by its party',
			],
			'upload rules on an internal task' => [
				['title' => 'T', 'objectUuid' => $on, 'uploadRules' => ['maxFiles' => 1]],
				'external task only',
			],
			'a checklist that is not a list' => [['title' => 'T', 'objectUuid' => $on, 'checklist' => 'bel de commissie'], 'checklist must be a list'],
			'a checklist item without a label' => [['title' => 'T', 'objectUuid' => $on, 'checklist' => [['id' => 'a']]], 'an id and a label'],
			'a checklist item id used twice' => [
				['title' => 'T', 'objectUuid' => $on, 'checklist' => [['id' => 'a', 'label' => 'A'], ['id' => 'a', 'label' => 'B']]],
				'id "a" is used twice',
			],
			'a checklist item checked as text' => [
				['title' => 'T', 'objectUuid' => $on, 'checklist' => [['id' => 'a', 'label' => 'A', 'checked' => 'yes']]],
				'checked is true or false',
			],
			'a creation moment that is not a date' => [['title' => 'T', 'objectUuid' => $on, 'createdAt' => 'once'], 'createdAt "once" is not a date'],
			'a creation moment in the future' => [['title' => 'T', 'objectUuid' => $on, 'createdAt' => date('c', strtotime('+10 years'))], 'lies in the future'],
			'a claim before the task existed' => [
				['title' => 'T', 'objectUuid' => $on, 'createdAt' => '{{datetime:-2 16:20}}', 'claimedAt' => '{{datetime:-3 09:05}}'],
				'claimedAt lies before createdAt',
			],
			'a completion before the task existed' => [
				['title' => 'T', 'objectUuid' => $on, 'state' => 'completed', 'createdAt' => '{{datetime:-2 16:20}}', 'completedAt' => '{{datetime:-2 16:19}}'],
				'completedAt lies before createdAt',
			],
			'an unknown upload rule' => [
				['title' => 'T', 'objectUuid' => $on, 'performerType' => 'external', 'assignee' => 'party:x', 'uploadRules' => ['virusScan' => true]],
				'upload rule "virusScan"',
			],
		];
	}

	public function testATaskKeyUsedTwiceRefusesTheFragment(): void {
		$task = ['key' => 'same', 'data' => ['title' => 'T', 'objectUuid' => '{{object:case-1.id}}']];
		$this->caseWithTasks([$task, $task]);

		$this->expectExceptionMessage('task key "same" is used twice');
		$this->catalogue->gather(set: 'demo');
	}
}//end class
