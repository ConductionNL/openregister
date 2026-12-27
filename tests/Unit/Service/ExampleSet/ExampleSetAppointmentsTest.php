<?php

/**
 * A fragment may put appointments on its objects: checked before anything is
 * written, the event written to the owner's calendar with its invitees and
 * linked, proved, and taken away on remove.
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
 * @covers \OCA\OpenRegister\Service\ExampleSet\ExampleSetAppointments
 * @covers \OCA\OpenRegister\Service\ExampleSet\ExampleSetEngineKinds
 * @covers \OCA\OpenRegister\Service\ExampleSet\ExampleSetInstaller
 * @covers \OCA\OpenRegister\Service\ExampleSet\ExampleSetRemover
 * @uses \OCA\OpenRegister\Db\CalendarLink
 * @uses \OCA\OpenRegister\Db\ObjectEntity
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetAppConfig
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetArchival
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetAuditEntries
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetCasePlans
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetCatalogue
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
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetNotes
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetOrder
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetParties
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetPaths
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetPeople
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetPrerequisites
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetProof
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetReadStates
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetRecord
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
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetCastShape
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetConfigShape
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentFile
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentShape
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
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFieldRules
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
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetRowShape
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
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetDateValue
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetRunSlot
 * @uses \OCA\OpenRegister\Service\Task\TaskImport
 * @uses \OCA\OpenRegister\Kernel\Contracts\ListQuery
 * @uses \OCA\OpenRegister\Service\OrganisationContext
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetTaskCalendar
 * @uses \OCA\OpenRegister\Service\Task\VtodoCalendarLocator
 * @uses   \OCA\OpenRegister\Event\ExampleSetInstalledEvent
 * @uses   \OCA\OpenRegister\Kernel\Contracts\ExampleSetInstallInput
 * @uses \OCA\OpenRegister\Service\Flow\FlowRunSeeds
 * @uses \OCA\OpenRegister\Service\ObjectLinkSeeds
 * @uses \OCA\OpenRegister\Service\Task\TaskSeeds
 * @uses \OCA\OpenRegister\Service\Task\TaskSeedRows
 * @uses \OCA\OpenRegister\Db\Flow\FlowSelection
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 */
class ExampleSetAppointmentsTest extends ExampleSetTestCase {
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
	 * One case and the appointments given.
	 *
	 * @param array<int, array<string, mixed>> $rows The fragment's appointment rows.
	 *
	 * @return void
	 */
	private function caseWithAppointments(array $rows): void {
		$this->app(app: 'alpha', fragment: [
			'objects'      => [['key' => 'case-1', 'register' => 'cases', 'schema' => 'case', 'data' => ['title' => 'Zaak']]],
			'appointments' => $rows,
		]);
	}//end caseWithAppointments()

	/**
	 * An explanation at the desk.
	 *
	 * @param array<string, mixed> $extra Fields to add or replace.
	 *
	 * @return array<string, mixed>
	 */
	private static function appointment(array $extra = []): array {
		return [...[
			'object'    => '{{object:case-1.id}}',
			'owner'     => 'esra.demir',
			'summary'   => 'Toelichting stukken aan de verzoeker',
			'start'     => '2026-10-14T10:00:00+02:00',
			'end'       => '2026-10-14T10:30:00+02:00',
			'location'  => 'Stadskantoor, balie 3',
			'attendees' => [['name' => 'Sanne de Vries', 'email' => 'sanne@demo.example', 'status' => 'invited']],
		], ...$extra];
	}//end appointment()

	/**
	 * The event goes into the owner's calendar with its invitee, is linked to
	 * the case, kept on a second install, and goes on remove.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-appointments-on-its-objects
	 */
	public function testAnAppointmentIsWrittenLinkedOnceAndTakenAway(): void {
		$this->caseWithAppointments(rows: [['key' => 'toelichting', 'data' => self::appointment()]]);
		$plan = $this->catalogue->gather(set: 'demo');

		$this->assertSame([], $this->installer->check(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()))['refusals']);
		$this->assertSame([], $this->calendarObjects, 'the check writes no event');

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$this->assertTrue($report['ok'], (string) json_encode($report));

		$this->assertSame([1 => ['principal' => 'principals/users/esra.demir', 'uri' => 'personal']], $this->calendars);
		$ics = array_values($this->calendarObjects)[0];
		$this->assertStringContainsString('SUMMARY:Toelichting stukken aan de verzoeker', $ics);
		$this->assertStringContainsString('DTSTART:20261014T080000Z', $ics);
		$this->assertStringContainsString('LOCATION:Stadskantoor\, balie 3', $ics);
		$invitee = 'ATTENDEE;CN="Sanne de Vries";ROLE=REQ-PARTICIPANT;PARTSTAT=NEEDS-ACTION:mailto:sanne@demo.example';
		$this->assertStringContainsString($invitee, $ics);

		$caseId = $this->store->ids(register: 'cases', schema: 'case')[0];
		$link   = array_values($this->calendarLinks)[0];
		$this->assertSame($caseId, $link->getObjectUuid());
		$this->assertSame('personal', $link->getCalendarUri());
		$this->assertSame('Stadskantoor, balie 3', $link->getLocation());
		$this->assertSame('alpha', $link->getLinkedBy());
		$this->assertSame('2026-10-14 08:00 UTC', $link->getDtstart()->format('Y-m-d H:i T'), 'the link holds the moment in UTC');
		$this->assertSame('2026-10-14 08:30 UTC', $link->getDtend()->format('Y-m-d H:i T'));

		$this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$this->assertCount(1, $this->calendarObjects, 'a kept appointment is written once');

		$removed = $this->remover->remove(set: 'demo');
		$this->assertSame([], $removed['failed']);
		$this->assertSame([], $this->calendarObjects);
		$this->assertSame([], $this->calendarLinks);
	}//end testAnAppointmentIsWrittenLinkedOnceAndTakenAway()

	/**
	 * A `public` block puts the words the person the case is about reads on the
	 * link; without one the link carries none and stays internal.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/calendar-link-public-words/specs/calendar-link-public-words/spec.md#requirement-an-example-set-appointment-may-be-public
	 */
	public function testAPublicAppointmentCarriesItsPublicWords(): void {
		$this->caseWithAppointments(rows: [
			['key' => 'public', 'data' => self::appointment(extra: ['public' => ['summary' => 'Identiteitscontrole', 'location' => 'Stadskantoor, balie 3']])],
			['key' => 'internal', 'data' => self::appointment(extra: ['summary' => 'Voorbereiding', 'start' => '2026-10-14T09:00:00+02:00', 'end' => ''])],
		]);
		$plan = $this->catalogue->gather(set: 'demo');
		$this->assertSame([], $this->installer->check(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()))['refusals']);

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$this->assertTrue($report['ok'], (string) json_encode($report));

		$bySummary = [];
		foreach ($this->calendarLinks as $link) {
			$bySummary[$link->getSummary()] = $link;
		}

		$this->assertSame('Identiteitscontrole', $bySummary['Toelichting stukken aan de verzoeker']->getPublicSummary());
		$this->assertSame('Stadskantoor, balie 3', $bySummary['Toelichting stukken aan de verzoeker']->getPublicLocation());
		$this->assertNull($bySummary['Voorbereiding']->getPublicSummary(), 'without a public block the link stays internal');
		$this->assertNull($bySummary['Voorbereiding']->getPublicLocation());
	}//end testAPublicAppointmentCarriesItsPublicWords()

	/**
	 * An existing calendar of the owner is used.
	 *
	 * @return void
	 */
	public function testTheOwnersCalendarIsUsed(): void {
		$this->calendars[7] = ['principal' => 'principals/users/esra.demir', 'uri' => 'personal'];
		$this->caseWithAppointments(rows: [['key' => 'toelichting', 'data' => self::appointment()]]);
		$this->installer->install(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));

		$this->assertCount(1, $this->calendars);
		$this->assertStringStartsWith('7 ', array_keys($this->calendarObjects)[0]);
	}//end testTheOwnersCalendarIsUsed()

	/**
	 * An appointment's moment is relative to the install day, so a refresh writes it again on the new day: the old
	 * event and its link go, the new one is linked.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-appointments-on-its-objects
	 */
	public function testARefreshMovesTheAppointmentToItsNewDay(): void {
		$this->caseWithAppointments(rows: [['key' => 'toelichting', 'data' => ['start' => '{{datetime:3 10:00}}', 'end' => '{{datetime:3 10:30}}'] + self::appointment()]]);
		$plan = $this->catalogue->gather(set: 'demo');
		$this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: ($plan + ['refresh' => true]), today: $this->today()->modify('+5 days')));

		$this->assertTrue($report['ok'], (string) json_encode($report));
		$this->assertSame('refreshed', $report['appointments']['alpha/toelichting']);
		$this->assertCount(1, $this->calendarObjects);
		$this->assertCount(1, $this->calendarLinks);
		$this->assertSame($this->today()->modify('+8 days')->format('Y-m-d'), array_values($this->calendarLinks)[0]->getDtstart()->format('Y-m-d'));
	}//end testARefreshMovesTheAppointmentToItsNewDay()

	/**
	 * An appointment may sit on a task the fragment declares: the link names the task, with the register and schema
	 * of the record the task is on, so the task page's Afspraken card lists it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-appointments-on-its-objects
	 */
	public function testAnAppointmentMaySitOnATask(): void {
		$this->app(app: 'alpha', fragment: [
			'objects'      => [['key' => 'case-1', 'register' => 'cases', 'schema' => 'case', 'data' => ['title' => 'Zaak']]],
			'tasks'        => [['key' => 'hoorzitting', 'data' => [
				'title' => 'Hoorzitting inplannen', 'objectUuid' => '{{object:case-1.id}}', 'state' => 'active', 'assignee' => '{{cast:esra.uid}}',
			]]],
			'appointments' => [['key' => 'hoorzitting', 'data' => ['object' => '{{task:hoorzitting.uuid}}', 'summary' => 'Hoorzitting bezwaar parkeerboete'] + self::appointment()]],
		]);

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));

		$this->assertTrue($report['ok'], (string) json_encode($report));
		$taskUuid = (string) array_key_first($this->engineTasks);
		$link     = array_values($this->calendarLinks)[0];
		$this->assertSame($taskUuid, $link->getObjectUuid());
		$this->assertSame('Hoorzitting bezwaar parkeerboete', $link->getSummary());
	}//end testAnAppointmentMaySitOnATask()

	/**
	 * A faulty appointment is refused at check time and nothing is written.
	 *
	 * @param array<string, mixed> $data   The row's fields.
	 * @param string               $reason A part of the refusal.
	 *
	 * @return void
	 */
	#[DataProvider('refusedAppointments')]
	public function testACheckRefusesAFaultyAppointment(array $data, string $reason): void {
		$this->caseWithAppointments(rows: [['key' => 'bad', 'data' => $data]]);
		$refusals = $this->installer->check(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()))['refusals'];

		$this->assertCount(1, $refusals);
		$this->assertStringContainsString($reason, $refusals[0]);
		$this->assertSame([], $this->calendarObjects);
	}//end testACheckRefusesAFaultyAppointment()

	/**
	 * The faulty appointments and a part of their refusal.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function refusedAppointments(): array {
		return [
			'no start'          => [self::appointment(extra: ['start' => '']), 'needs a start'],
			'a stranger owns it' => [self::appointment(extra: ['owner' => 'nobody']), 'owner "nobody" is not an account'],
			'a bad end'         => [self::appointment(extra: ['end' => 'later']), 'is not a date'],
			'no invitee address' => [self::appointment(extra: ['attendees' => [['name' => 'Sanne']]]), 'needs an e-mail address'],
			'an unknown status' => [self::appointment(extra: ['attendees' => [['email' => 'a@b.nl', 'status' => 'maybe']]]), 'status is one of'],
			'an unknown field'  => [self::appointment(extra: ['rrule' => 'FREQ=DAILY']), 'field "rrule"'],
			'public is a list'  => [self::appointment(extra: ['public' => ['Afspraak']]), '"public" is an object'],
			'public no summary' => [self::appointment(extra: ['public' => ['location' => 'balie 2']]), '"public" needs a "summary"'],
			'public odd field'  => [self::appointment(extra: ['public' => ['summary' => 'A', 'attendees' => []]]), 'unknown field "attendees"'],
			'public odd place'  => [self::appointment(extra: ['public' => ['summary' => 'A', 'location' => 3]]), '"location" is text'],
		];
	}//end refusedAppointments()
}//end class
