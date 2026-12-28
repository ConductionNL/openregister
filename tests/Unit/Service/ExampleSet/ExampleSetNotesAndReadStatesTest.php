<?php

/**
 * A fragment may leave notes of the set's own accounts on its objects and say
 * which objects they opened, and when: checked before anything is written,
 * written once, proved, and taken away on remove.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/example-sets/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Kernel\Contracts\ExampleSetInstallInput;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @covers \OCA\OpenRegister\Service\ExampleSet\ExampleSetNotes
 * @covers \OCA\OpenRegister\Service\ExampleSet\ExampleSetReadStates
 * @covers \OCA\OpenRegister\Service\ExampleSet\ExampleSetEngineKinds
 * @covers \OCA\OpenRegister\Service\ExampleSet\ExampleSetInstaller
 * @covers \OCA\OpenRegister\Service\ExampleSet\ExampleSetRemover
 * @covers \OCA\OpenRegister\Service\ExampleSet\ExampleSetCatalogue
 * @covers \OCA\OpenRegister\Service\ExampleSet\ExampleSetRecord
 * @uses \OCA\OpenRegister\Db\ObjectReadState
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetAppConfig
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetAppointments
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetArchival
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetAuditEntries
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetCasePlans
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetChanges
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetCollectivesPages
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetDeckCards
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetEmailLinks
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetEngineRows
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetRowObjects
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentInstall
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetDateRefusals
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetExportRuns
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFiles
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetOwnFilesAccount
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFlows
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetInstance
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetOrganisationCreator
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetLock
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetOrder
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetParties
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetPaths
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetPeople
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetPrerequisites
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetProof
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetRewriter
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetTalkConversations
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetTasks
 * @uses \OCA\OpenRegister\Notifications\Service\ExampleSet\ExampleSetTimelineEntries
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetUserPreferences
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetValues
 * @uses \OCA\OpenRegister\Search\Service\ExampleSet\ExampleSetViews
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetWatchers
 * @uses \OCA\OpenRegister\Service\WriteCause
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetAccessLinks
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetLinkMint
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFlowRuns
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetGrants
 * @uses \OCA\OpenRegister\Db\Task
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetExternalTask
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetTaskChecklist
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetTaskDates
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetTaskClaim
 * @uses \OCA\OpenRegister\Service\Task\TaskState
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
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetVouchedAccounts
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetWorkRowKinds
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetWrittenValue
 * @uses \OCA\OpenRegister\Service\ExampleSet\FilledRow
 * @uses \OCA\OpenRegister\Service\ExampleSet\FragmentDeclarations
 * @uses \OCA\OpenRegister\Service\ExampleSet\FragmentOrdering
 * @uses \OCA\OpenRegister\Service\ExampleSet\FragmentPart
 * @uses \OCA\OpenRegister\Service\ExampleSet\ObjectCheck
 * @uses \OCA\OpenRegister\Service\ExampleSet\RecordLedger
 * @uses \OCA\OpenRegister\Service\ExampleSet\RowInstallRun
 * @uses \OCA\OpenRegister\Service\ExampleSet\RowInstallStep
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetRunSlot
 * @uses \OCA\OpenRegister\Service\ExampleSet\KeptObjectRewrite
 * @uses \OCA\OpenRegister\Service\ExampleSet\RewriteRun
 * @uses \OCA\OpenRegister\Service\ExampleSet\RewriteTally
 * @uses \OCA\OpenRegister\Service\ExampleSet\RewrittenObject
 * @uses \OCA\OpenRegister\Service\Task\TaskImport
 * @uses \OCA\OpenRegister\Service\OrganisationContext
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetTaskCalendar
 * @uses \OCA\OpenRegister\Service\Task\VtodoCalendarLocator
 * @uses   \OCA\OpenRegister\Event\ExampleSetInstalledEvent
 * @uses   \OCA\OpenRegister\Kernel\Contracts\ExampleSetInstallInput
 * @uses \OCA\OpenRegister\Service\Flow\FlowRunSeeds
 * @uses \OCA\OpenRegister\Service\Task\TaskSeeds
 * @uses \OCA\OpenRegister\Service\Task\TaskSeedRows
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 */
class ExampleSetNotesAndReadStatesTest extends ExampleSetTestCase {
	/**
	 * A case register and the cast.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->store->offer(register: 'cases', schema: 'case');
		$this->app(app: 'openregister', fragment: $this->castFile());
	}

	/**
	 * One case, with the notes and read states given.
	 *
	 * @param array<int, array<string, mixed>> $notes      The fragment's note rows.
	 * @param array<int, array<string, mixed>> $readStates The fragment's read-state rows.
	 *
	 * @return void
	 */
	private function caseWith(array $notes = [], array $readStates = []): void {
		$this->app(app: 'alpha', fragment: [
			'objects'    => [['key' => 'case-1', 'register' => 'cases', 'schema' => 'case', 'data' => ['title' => 'Zaak']]],
			'notes'      => $notes,
			'readStates' => $readStates,
		]);
	}//end caseWith()

	/**
	 * A colleague's note of this afternoon and the case she opened this morning
	 * are written once, at those moments, and taken away on remove.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-leave-notes-of-the-sets-own-accounts-on-its-objects
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-say-which-objects-the-sets-own-accounts-opened-and-when
	 * @spec openspec/specs/example-sets/spec.md#requirement-remove-takes-away-the-notes-and-read-states-a-set-wrote
	 */
	public function testANoteAndAReadStateAreWrittenOnceAtTheirMomentAndTakenAwayOnRemove(): void {
		$this->caseWith(
			notes: [['key' => 'esra-noteert', 'data' => [
				'user' => '{{cast:esra.uid}}', 'objectUuid' => '{{object:case-1.id}}', 'message' => 'Inwoner gebeld.', 'createdAt' => '{{datetime:0 15:40}}',
			]]],
			readStates: [['key' => 'esra-opende', 'data' => [
				'user' => '{{cast:esra.uid}}', 'objectUuid' => '{{object:case-1.id}}', 'register' => 'cases', 'schema' => 'case', 'seenAt' => '{{datetime:0 09:12}}',
			]]]
		);
		$plan = $this->catalogue->gather(set: 'demo');

		$this->assertSame([], $this->installer->check(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()))['refusals']);
		$this->assertSame([], $this->notes, 'the check writes no note');
		$this->assertSame([], $this->readStates, 'the check writes no read state');

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$this->assertTrue($report['ok'], (string) json_encode($report));
		$this->assertSame(['alpha/esra-noteert' => 'created'], $report['notes']);
		$this->assertSame(['alpha/esra-opende' => 'created'], $report['readStates']);

		$caseId = $this->store->ids(register: 'cases', schema: 'case')[0];
		$note   = array_values($this->notes)[0];
		$this->assertSame('esra.demir', $note['user']);
		$this->assertSame($caseId, $note['object']);
		$this->assertSame('Inwoner gebeld.', $note['message']);
		$this->assertSame('2026-10-13 15:40', $this->local(moment: $note['createdAt']));
		$this->assertSame('2026-10-13 09:12', $this->local(moment: $this->readStates['esra.demir '.$caseId]));

		$again = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$this->assertSame(['alpha/esra-noteert' => 'kept'], $again['notes']);
		$this->assertSame(['alpha/esra-opende' => 'kept'], $again['readStates']);
		$this->assertCount(1, $this->notes);

		$removed = $this->remover->remove(set: 'demo');
		$this->assertSame([], $removed['failed']);
		$this->assertSame(1, $removed['removed']['notes']);
		$this->assertSame(1, $removed['removed']['readStates']);
		$this->assertSame([], $this->notes);
		$this->assertSame([], $this->readStates);
	}//end testANoteAndAReadStateAreWrittenOnceAtTheirMomentAndTakenAwayOnRemove()

	/**
	 * A note quotes a task of its fragment by `{{task:key.uuid}}`: a stand-in
	 * passes the check, and the install writes the note on the task written.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-note-or-read-state-may-quote-a-task-of-its-fragment
	 */
	public function testANoteQuotesATaskOfItsFragment(): void {
		$this->app(app: 'alpha', fragment: [
			'objects' => [['key' => 'case-1', 'register' => 'cases', 'schema' => 'case', 'data' => ['title' => 'Zaak']]],
			'tasks'   => [['key' => 'hoorzitting', 'data' => [
				'title' => 'Hoorzitting inplannen', 'objectUuid' => '{{object:case-1.id}}', 'state' => 'active', 'assignee' => '{{cast:esra.uid}}',
			]]],
			'notes'   => [['key' => 'esra-noteert-taak', 'data' => [
				'user'      => '{{cast:esra.uid}}',
				'objectUuid' => '{{task:hoorzitting.uuid}}',
				'message'   => 'Zaal vastgelegd.',
				'createdAt' => '{{datetime:0 11:15}}',
			]]],
		]);
		$plan = $this->catalogue->gather(set: 'demo');

		$this->assertSame([], $this->installer->check(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()))['refusals']);

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$this->assertTrue($report['ok'], (string) json_encode($report));
		$task = array_values($this->engineTasks)[0];
		$this->assertSame($task->getUuid(), array_values($this->notes)[0]['object']);
	}//end testANoteQuotesATaskOfItsFragment()

	/**
	 * A note quoting a task its fragment does not declare is refused at check time.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-note-or-read-state-may-quote-a-task-of-its-fragment
	 */
	public function testANoteQuotingAnUnknownTaskIsRefused(): void {
		$this->caseWith(notes: [['key' => 'n', 'data' => ['user' => '{{cast:esra.uid}}', 'objectUuid' => '{{task:nope.uuid}}', 'message' => 'x']]]);

		$refusals = $this->installer->check(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()))['refusals'];
		$this->assertCount(1, $refusals);
		$this->assertStringContainsString('cannot resolve', $refusals[0]);
	}//end testANoteQuotingAnUnknownTaskIsRefused()

	/**
	 * `--refresh` writes a note and a read state again from today's declaration, once each.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-refresh-rewrites-every-object-the-set-declares
	 */
	public function testARefreshWritesTheNoteAndReadStateAgainForToday(): void {
		$this->caseWith(
			notes: [['key' => 'n', 'data' => ['user' => '{{cast:esra.uid}}', 'objectUuid' => '{{object:case-1.id}}', 'message' => 'Inwoner gebeld.', 'createdAt' => '{{datetime:0 15:40}}']]],
			readStates: [['key' => 'r', 'data' => ['user' => '{{cast:esra.uid}}', 'objectUuid' => '{{object:case-1.id}}', 'register' => 'cases', 'schema' => 'case', 'seenAt' => '{{datetime:0 09:12}}']]]
		);
		$plan = $this->catalogue->gather(set: 'demo');
		$this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));

		$later  = $this->today()->modify('+3 days');
		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: ($plan + ['refresh' => true]), today: $later));

		$this->assertTrue($report['ok'], (string) json_encode($report));
		$this->assertSame(['alpha/n' => 'refreshed'], $report['notes']);
		$this->assertSame(['alpha/r' => 'refreshed'], $report['readStates']);
		$this->assertCount(1, $this->notes);
		$this->assertSame('2026-10-16 15:40', $this->local(moment: array_values($this->notes)[0]['createdAt']));
		$this->assertSame('2026-10-16 09:12', $this->local(moment: array_values($this->readStates)[0]));
	}//end testARefreshWritesTheNoteAndReadStateAgainForToday()

	/**
	 * A note or read state that disappeared is reported missing.
	 *
	 * @return void
	 */
	public function testWhatDisappearedIsReportedMissing(): void {
		$this->caseWith(
			notes: [['key' => 'n', 'data' => ['user' => '{{cast:esra.uid}}', 'objectUuid' => '{{object:case-1.id}}', 'message' => 'x']]],
			readStates: [['key' => 'r', 'data' => ['user' => '{{cast:esra.uid}}', 'objectUuid' => '{{object:case-1.id}}']]]
		);
		$plan = $this->catalogue->gather(set: 'demo');
		$this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));

		$this->notes      = [];
		$this->readStates = [];
		$report           = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));

		$this->assertContains('note alpha/n', $report['missing']);
		$this->assertContains('read state alpha/r', $report['missing']);
		$this->assertFalse($report['ok']);
	}//end testWhatDisappearedIsReportedMissing()

	/**
	 * A faulty note or read state is refused at check time and nothing is written.
	 *
	 * @param string               $part   `notes` or `readStates`.
	 * @param array<string, mixed> $data   The row's fields.
	 * @param string               $reason A part of the refusal.
	 *
	 * @return void
	 */
	#[DataProvider('refusedRows')]
	public function testACheckRefusesAFaultyRowAndWritesNothing(string $part, array $data, string $reason): void {
		$row = [['key' => 'bad', 'data' => $data]];
		if ($part === 'notes') {
			$this->caseWith(notes: $row);
		} else {
			$this->caseWith(readStates: $row);
		}

		$refusals = $this->installer->check(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()))['refusals'];

		$this->assertCount(1, $refusals);
		$this->assertStringContainsString('"bad"', $refusals[0]);
		$this->assertStringContainsString($reason, $refusals[0]);
		$this->assertSame([], $this->notes);
		$this->assertSame([], $this->readStates);
	}//end testACheckRefusesAFaultyRowAndWritesNothing()

	/**
	 * The faulty rows and a part of their refusal.
	 *
	 * @return array<string, array{0: string, 1: array<string, mixed>, 2: string}>
	 */
	public static function refusedRows(): array {
		$on = '{{object:case-1.id}}';
		return [
			'a note by a stranger'      => ['notes', ['user' => 'somebody.else', 'objectUuid' => $on, 'message' => 'x'], 'user "somebody.else"'],
			'a note without a message'  => ['notes', ['user' => '{{cast:esra.uid}}', 'objectUuid' => $on], 'needs a message'],
			'a note on nothing'         => ['notes', ['user' => '{{cast:esra.uid}}', 'message' => 'x'], 'needs the object'],
			'a note at no moment'       => ['notes', ['user' => '{{cast:esra.uid}}', 'objectUuid' => $on, 'message' => 'x', 'createdAt' => 'gisteren'], 'createdAt is a date'],
			'a note with another field' => ['notes', ['user' => '{{cast:esra.uid}}', 'objectUuid' => $on, 'message' => 'x', 'verb' => 'x'], 'field "verb"'],
			'a read state of a stranger' => ['readStates', ['user' => 'somebody.else', 'objectUuid' => $on], 'user "somebody.else"'],
			'a read state of nothing'   => ['readStates', ['user' => '{{cast:esra.uid}}'], 'needs the object'],
			'a read state at no moment' => ['readStates', ['user' => '{{cast:esra.uid}}', 'objectUuid' => $on, 'seenAt' => 'vanochtend'], 'seenAt is a date'],
		];
	}//end refusedRows()
}//end class
