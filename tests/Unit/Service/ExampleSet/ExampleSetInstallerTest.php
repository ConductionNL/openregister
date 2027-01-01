<?php

/**
 * Tests for ExampleSetInstaller and ExampleSetRemover: check before write,
 * idempotency, foreign accounts, adoption, the proof and exact removal.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Kernel\Contracts\ExampleSetInstallInput;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetInstaller::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemover::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeopleRemoval::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRecord::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAppConfig::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChanges::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFiles::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetOwnFilesAccount::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetInstance::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetOrganisationCreator::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetOrder::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPaths::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeople::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPrerequisites::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetProof::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetStore::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetUserPreferences::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetValues::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetEngineKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetEngineRows::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetTasks::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\ExampleSet\ExampleSetViews::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAppointments::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetArchival::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAuditEntries::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetCasePlans::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetCollectivesPages::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetDeckCards::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetEmailLinks::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetExportRuns::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFlows::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetLock::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetNotes::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetParties::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetReadStates::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRewriter::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetTalkConversations::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\ExampleSet\ExampleSetTimelineEntries::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetWatchers::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAccessLinks::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAccessLinkMint::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFlowRuns::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetGrants::class)]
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
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAccountsRemoval::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAppAndHistoryRowKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAppRowKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetCastOrganisations::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeFields::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeFollower::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeReadBack::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetCheckRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetConfigStore::class)]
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
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRecordedObject::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemovalRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverObjects::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverRows::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverSettings::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetResolveScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetResolvedObject::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRestorePart::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRowInstall::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetVouchedAccounts::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetWorkRowKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetWrittenValue::class)]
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
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetMadeEntry::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPathValue::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPlannedTargets::class)]
#[UsesClass(\OCA\OpenRegister\Service\OrganisationContext::class)]
#[UsesClass(\OCA\OpenRegister\Event\ExampleSetInstalledEvent::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ExampleSetInstallInput::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeResolver::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetEntryCompleteness::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetEventIcs::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetLetGo::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeoplePlan::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeopleRefusals::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRowValues::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetSeedShape::class)]
class ExampleSetInstallerTest extends ExampleSetTestCase {
	protected function setUp(): void {
		parent::setUp();
		$this->store->offer(register: 'brp', schema: 'person');
		$this->store->offer(register: 'cases', schema: 'caseType');
		$this->store->offer(register: 'cases', schema: 'case');
		$this->store->seed(register: 'cases', schema: 'caseType', data: ['identifier' => 'woo']);

		$this->app(
			app: 'openregister',
			fragment: $this->castFile(objects: [
				['key' => 'brp-sanne', 'register' => 'brp', 'schema' => 'person',
					'data' => ['bsn' => '{{cast:sanne.bsn}}', 'number' => '{{cast:sanne.address.number}}']],
			])
		);
		$this->app(
			app: 'cases',
			fragment: [
				'objects' => [
					[
						'key'      => 'case-1',
						'register' => 'cases',
						'schema'   => 'case',
						'lookups'  => [
							'type'   => ['schema' => 'caseType', 'where' => ['identifier' => 'woo']],
							'person' => ['register' => 'brp', 'schema' => 'person', 'where' => ['bsn' => '{{cast:sanne.bsn}}']],
						],
						'data'     => ['type' => '{{lookup:type}}', 'applicant' => '{{lookup:person}}', 'start' => '{{date:-2}}'],
					],
					['key' => 'note-1', 'register' => 'cases', 'schema' => 'case', 'data' => ['case' => '{{object:case-1.id}}']],
				],
				'groups'  => [['group' => 'cases-handlers', 'members' => ['esra']]],
			]
		);
	}

	public function testInstallWritesTheCastAndEveryFragmentAndProvesIt(): void {
		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));

		$this->assertSame([], $report['refusals']);
		$this->assertTrue($report['ok'], json_encode($report));
		$this->assertSame(['sanne.devries' => 'created', 'esra.demir' => 'created'], $report['users']);
		$this->assertSame(['sanne.devries' => 'generated-1', 'esra.demir' => 'generated-2'], $report['passwords']);
		$this->assertSame(['demo-staff' => 'created', 'cases-handlers' => 'created'], $report['groups']);
		$this->assertSame(['esra.demir'], $this->accounts->groups['cases-handlers']);
		$this->assertSame(3, $this->store->creates);

		$person = $this->store->find(table: new RegisterSchemaRef(register: 'brp', schema: 'person'), filters: [])[0];
		$this->assertSame(14, $person['number'], 'a whole-value placeholder keeps its type');
		$case = $this->store->find(table: new RegisterSchemaRef(register: 'cases', schema: 'case'), filters: [])[0];
		$this->assertSame($person['id'], $case['applicant'], 'a lookup reaches an object an earlier fragment wrote');
		$this->assertSame('2026-10-11', $case['start']);
		$note = $this->store->find(table: new RegisterSchemaRef(register: 'cases', schema: 'case'), filters: [])[1];
		$this->assertSame($case['id'], $note['case']);

		$stored = json_decode($this->config['example_set_demo'], true);
		$this->assertSame(['openregister/brp-sanne', 'cases/case-1', 'cases/note-1'], array_keys($stored['objects']));
		$this->assertStringNotContainsString('generated-', $this->config['example_set_demo'], 'a password is never in the record');
	}

	/**
	 * A finished install is announced once, naming the set and the apps that brought fragments.
	 *
	 * @return void
	 */
	public function testAFinishedInstallIsAnnouncedOnceWithItsApps(): void {
		$this->installer->install(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));

		$installed = array_values(array: $this->installAnnouncements());
		$this->assertCount(1, $installed);
		$this->assertSame('demo', $installed[0]->getSet());
		$this->assertTrue($installed[0]->isComplete());
		$this->assertNotSame([], $installed[0]->getApps());
		$this->assertTrue($installed[0]->brought(app: $installed[0]->getApps()[0]));
	}

	public function testAReadErrorOnAKeptObjectWritesNothingAndKeepsTheRecordedId(): void {
		$plan = $this->catalogue->gather(set: 'demo');
		$this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$before  = json_decode($this->config['example_set_demo'], true);
		$caseId  = $before['objects']['cases/case-1']['id'];
		$creates = $this->store->creates;

		// The database cannot be read right now: the object is on the instance, but the read says nothing.
		$this->store->unreadable = [$caseId];
		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));

		$this->assertSame($creates, $this->store->creates, 'nothing is written again');
		$after = json_decode($this->config['example_set_demo'], true);
		$this->assertSame($caseId, $after['objects']['cases/case-1']['id'], 'the original stays in the record');
		$this->assertSame($before['objects'], $after['objects']);
		$this->assertFalse($report['ok']);
		$this->assertStringContainsString('could not be read (database is gone)', implode("\n", $report['dropped']));

		// Once it can be read again the next install finds it and writes nothing.
		$this->store->unreadable = [];
		$this->assertTrue($this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()))['ok']);
		$this->assertSame($creates, $this->store->creates);
	}

	public function testTheRecordIsALazyValueAndAnEarlierNonLazyRecordIsStillFound(): void {
		$plan = $this->catalogue->gather(set: 'demo');
		$this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));

		$this->assertTrue($this->lazyKeys['example_set_demo'], 'the record stays out of every request');

		// A record an earlier version stored as a non-lazy value is read, and is lazy again after the next write.
		$this->lazyKeys['example_set_demo'] = false;
		$creates = $this->store->creates;
		$this->assertSame(['sanne.devries' => 'kept', 'esra.demir' => 'kept'], $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()))['users']);
		$this->assertSame($creates, $this->store->creates, 'the old record is found, so nothing is written twice');

		$this->remover->remove(set: 'demo');
		$this->assertSame([], $this->config);
	}

	public function testALookupThatTwoRowsAnswerRefusesTheCheckAndWritesNothing(): void {
		// Another organisation holds a case type with the same business key.
		$this->store->seed(register: 'cases', schema: 'caseType', data: ['identifier' => 'woo']);
		$plan = $this->catalogue->gather(set: 'demo');

		$check = $this->installer->check(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));

		$this->assertCount(1, $check['refusals']);
		$this->assertStringContainsString('2 cases caseType rows with identifier "woo"; a lookup needs exactly one', $check['refusals'][0]);

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$this->assertCount(1, $report['refusals']);
		$this->assertSame(0, $this->store->creates, 'a refused set writes nothing');
		$this->assertSame([], $this->installAnnouncements(), 'a refused set is not announced');
	}

	public function testASecondInstallWritesNothingAndSaysAlreadyThere(): void {
		$plan = $this->catalogue->gather(set: 'demo');
		$this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$creates = $this->store->creates;
		$users   = $this->accounts->userCreates;

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));

		$this->assertTrue($report['ok']);
		$this->assertSame($creates, $this->store->creates);
		$this->assertSame($users, $this->accounts->userCreates);
		$this->assertSame([], $report['passwords']);
		$this->assertSame(['sanne.devries' => 'kept', 'esra.demir' => 'kept'], $report['users']);
		$this->assertSame(['declared' => 2, 'created' => 0, 'kept' => 2, 'arrived' => 2], $report['types']['cases case']);
	}

	/**
	 * `--refresh` rewrites every object the set declares to today's values, keeps a field the declaration does not
	 * name, and leaves an object the set did not write alone.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-refresh-rewrites-every-object-the-set-declares
	 */
	/**
	 * Every object an install or a refresh writes is caused by the set, as an import with the set as its run, so a
	 * history can tell the set's upkeep from a person's change and the audit trail can find one load as a whole.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-example-sets-writes-are-caused-as-an-import-of-that-set
	 */
	public function testEveryWriteOfAnInstallAndARefreshIsCausedByTheSet(): void {
		$plan = $this->catalogue->gather(set: 'demo');
		$this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$this->installer->install(input: new ExampleSetInstallInput(plan: ($plan + ['refresh' => true]), today: $this->today()->modify('+5 days')));

		$this->assertGreaterThan(3, count($this->store->causes));
		foreach ($this->store->causes as $cause) {
			$this->assertSame(['cause' => 'import', 'run' => 'example-set:demo'], $cause);
		}

		$this->assertSame('person', (new \OCA\OpenRegister\Service\WriteCause())->current()['cause'], 'the cause ends with the run');
	}//end testEveryWriteOfAnInstallAndARefreshIsCausedByTheSet()

	public function testARefreshRewritesTheDeclaredObjectsToTodaysValues(): void {
		$plan = $this->catalogue->gather(set: 'demo');
		$this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));

		$case   = $this->store->find(table: new RegisterSchemaRef(register: 'cases', schema: 'case'), filters: ['start' => '2026-10-11'])[0];
		$extra  = ($case + ['remark' => 'added on the instance']);
		$this->store->update(ref: new ObjectRef(register: 'cases', schema: 'case', id: $case['id']), data: $extra);
		$type    = $this->store->find(table: new RegisterSchemaRef(register: 'cases', schema: 'caseType'), filters: [])[0];
		$updates = $this->store->updates;

		$later  = $this->today()->modify('+5 days');
		$plain  = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $later));
		$this->assertSame('2026-10-11', $this->store->row(ref: new ObjectRef(register: 'cases', schema: 'case', id: $case['id']))['start'], 'a plain install keeps the stored value');

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: ($plan + ['refresh' => true]), today: $later));

		$this->assertTrue($report['ok'], (string) json_encode($report));
		$this->assertTrue($plain['ok']);
		$refreshed = $this->store->row(ref: new ObjectRef(register: 'cases', schema: 'case', id: $case['id']));
		$this->assertSame('2026-10-16', $refreshed['start'], 'the date is resolved against the new day');
		$this->assertSame('added on the instance', $refreshed['remark'], 'a field the declaration does not name stays');
		// The case whose dates moved is written; the one whose declaration resolves as stored is not.
		$this->assertSame(1, $report['types']['cases case']['refreshed']);
		$this->assertSame(1, $report['types']['cases case']['unchanged']);
		$this->assertSame($type, $this->store->find(table: new RegisterSchemaRef(register: 'cases', schema: 'caseType'), filters: [])[0], 'an object the set did not write is untouched');
		$this->assertGreaterThan($updates, $this->store->updates);
	}//end testARefreshRewritesTheDeclaredObjectsToTodaysValues()

	public function testAForeignAccountRefusesTheInstallBeforeAnyWrite(): void {
		$this->accounts->users['sanne.devries'] = ['displayName' => 'Somebody', 'email' => '', 'password' => 'theirs'];

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));

		$this->assertCount(1, $report['refusals']);
		$this->assertStringContainsString('"sanne.devries" exists and this set did not create it', $report['refusals'][0]);
		$this->assertSame(0, $this->store->creates);
		$this->assertSame(0, $this->accounts->userCreates);
		$this->assertSame([], $this->accounts->groups);
		$this->assertSame([], $this->config);
	}

	public function testAnAdoptedAccountIsUsedAndSurvivesRemove(): void {
		$this->accounts->users['sanne.devries'] = ['displayName' => 'Sanne', 'email' => '', 'password' => 'theirs'];
		$plan = $this->catalogue->gather(set: 'demo');

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, adopt: ['sanne.devries'], today: $this->today()));
		$this->assertTrue($report['ok']);
		$this->assertSame('adopted', $report['users']['sanne.devries']);

		$removed = $this->remover->remove(set: 'demo');
		$this->assertSame(['sanne.devries'], $removed['left']);
		$this->assertSame('theirs', $this->accounts->users['sanne.devries']['password']);
		$this->assertArrayNotHasKey('esra.demir', $this->accounts->users);
	}

	public function testAnUnresolvedPlaceholderNamesFileKeyAndPlaceholderAndWritesNothing(): void {
		$this->app(app: 'cases', fragment: ['objects' => [['key' => 'case-9', 'register' => 'cases', 'schema' => 'case', 'data' => ['who' => '{{cast:nobody.uid}}']]]]);

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));

		$this->assertSame(
			['cases/lib/Settings/example-sets/demo.json: object "case-9" (cases case): cannot resolve {{cast:nobody.uid}}'],
			$report['refusals']
		);
		$this->assertSame(0, $this->store->creates);
	}

	public function testAValueTheSchemaRefusesFailsTheCheckAndWritesNothing(): void {
		$this->store->refusedFields['cases case'] = ['start'];

		$result = $this->installer->check(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));

		$this->assertSame(['brp person' => 1, 'cases case' => 2], $result['checked']);
		$this->assertSame([], $result['checkedChanges']);
		$this->assertSame(['cases/lib/Settings/example-sets/demo.json: object "case-1" (cases case): The property start is not allowed'], $result['refusals']);
		$this->assertSame(0, $this->store->creates);
		$this->assertSame(3, $this->store->validations, 'the check validates every object, hard validation or not');
	}

	public function testABadBsnIsRefused(): void {
		$file = $this->castFile();
		$file['cast']['people'][0]['bsn'] = '123456789';
		$this->app(app: 'openregister', fragment: $file);

		$result = $this->installer->check(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));

		$this->assertStringContainsString('BSN 123456789 fails the eleven test', implode("\n", $result['refusals']));
	}

	public function testAnObjectThatCannotBeReadBackIsNamedWithTheReadsError(): void {
		// Written, but every read of the type fails: the report says why, not just "not there".
		$this->store->unreadableTypes = ['brp person'];

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));

		$this->assertFalse($report['ok']);
		$this->assertSame(['brp person openregister/brp-sanne (the read failed: the row cannot be rendered)'], $report['missing']);
	}

	public function testAKeyTheSchemaDoesNotKeepIsNamedAsLost(): void {
		$this->store->droppedFields['brp person'] = ['number'];

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));

		$this->assertFalse($report['ok']);
		$this->assertSame(['brp person openregister/brp-sanne: number'], $report['lost']);
	}

	public function testRemoveDeletesExactlyWhatTheInstallMade(): void {
		$foreign = $this->store->seed(register: 'cases', schema: 'case', data: ['title' => 'not ours']);
		$this->accounts->groups['cases-handlers'] = ['someone'];
		$this->accounts->users['someone']         = ['displayName' => 'Someone', 'email' => '', 'password' => 'x'];
		$this->installer->install(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));

		$report = $this->remover->remove(set: 'demo');

		$this->assertSame([], $report['failed']);
		$this->assertSame(
			[
				'files'            => 0,
				'objects'          => 3,
				'changes'          => 0,
				'app config'       => 0,
				'user preferences' => 0,
				'tasks'            => 0,
				'views'            => 0,
				'watchers'         => 0,
				'parties'          => 0,
				'notes'            => 0,
				'readStates'       => 0,
				'flows'            => 0,
				'memberships'      => 2,
				'groups'           => 1,
				'accounts'         => 2,
				'register imports' => 0,
				'organisations'    => 0,
			],
			$report['removed']
		);
		$this->assertSame([$foreign], $this->store->ids(register: 'cases', schema: 'case'));
		$this->assertSame([], $this->store->ids(register: 'brp', schema: 'person'));
		$this->assertSame(['someone'], $this->accounts->groups['cases-handlers'], 'a group that existed before stays, with its own members');
		$this->assertArrayNotHasKey('demo-staff', $this->accounts->groups);
		$this->assertSame(['someone'], array_keys($this->accounts->users));
		$this->assertSame([], $this->config, 'the record is gone');
	}

	public function testWhatRemoveCannotDeleteStaysInTheRecord(): void {
		$this->installer->install(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));
		$stuck                     = $this->store->ids(register: 'brp', schema: 'person')[0];
		$this->store->undeletable  = [$stuck];

		$report = $this->remover->remove(set: 'demo');

		$this->assertSame(['brp person openregister/brp-sanne ('.$stuck.'): the register refused it'], $report['failed']);
		$this->assertSame(['openregister/brp-sanne'], array_keys($this->record->read(set: 'demo')['objects']));
	}

	/**
	 * A catalogue fragment whose publication looks up a theme in an app the instance may not have.
	 *
	 * @param bool   $optional Whether the publication is marked optional.
	 * @param string $register The register the lookup reads.
	 *
	 * @return void
	 */
	private function publicationFragment(bool $optional, string $register = 'catalogi'): void {
		$publication = [
			'key'      => 'publication-1',
			'register' => 'cases',
			'schema'   => 'case',
			'lookups'  => ['theme' => ['register' => $register, 'schema' => 'theme', 'where' => ['slug' => 'wonen']]],
			'data'     => ['type' => '{{lookup:theme}}'],
		];
		if ($optional === true) {
			$publication['optional'] = true;
		}

		$this->app(app: 'catalogue', fragment: ['objects' => [$publication]]);
	}//end publicationFragment()

	/**
	 * A change in one fragment on an object an earlier fragment of the same install creates passes the check on a
	 * fresh instance, and the install makes it.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-set-may-change-an-object-it-did-not-create-and-undo-exactly-that-req-exs-011
	 */
	public function testAChangeOnAnObjectAnEarlierFragmentCreatesPassesTheCheckAndIsMade(): void {
		$this->app(app: 'events', fragment: ['objects' => [['key' => 'event-1', 'register' => 'cases', 'schema' => 'case', 'data' => ['title' => 'Warmtenet Oost']]]]);
		$this->app(app: 'portal', fragment: ['changes' => [
			['key' => 'bind-form', 'register' => 'cases', 'schema' => 'case', 'where' => ['title' => 'Warmtenet Oost'], 'set' => ['formBinding' => 'form-7']],
		]]);
		$plan = $this->catalogue->gather(set: 'demo');

		$check = $this->installer->check(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$this->assertSame([], $check['refusals']);
		$this->assertSame(1, $check['checkedChanges']['cases case']);

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$this->assertTrue($report['ok'], json_encode($report));
		$rows = $this->store->rowsMatching(table: new RegisterSchemaRef(register: 'cases', schema: 'case'), where: ['title' => 'Warmtenet Oost']);
		$this->assertCount(1, $rows);
		$this->assertSame('form-7', $rows[0]['formBinding']);
	}

	/**
	 * An object reference does not cross fragments: the `cases` fragment
	 * declares case-1, and the `portal` fragment's object names
	 * `{{object:case-1.id}}`. The check refuses the placeholder (the portal
	 * fragment must look the case up on a business key instead), and a refused
	 * set writes nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#scenario-an-object-reference-does-not-cross-fragments
	 */
	public function testAnObjectReferenceToAnotherFragmentIsRefused(): void {
		$this->app(app: 'portal', fragment: ['objects' => [['key' => 'p-1', 'register' => 'cases', 'schema' => 'case', 'data' => ['case' => '{{object:case-1.id}}']]]]);
		$plan = $this->catalogue->gather(set: 'demo');

		$check = $this->installer->check(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));

		$this->assertCount(1, $check['refusals']);
		$this->assertStringContainsString('{{object:case-1.id}}', $check['refusals'][0]);

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$this->assertNotSame([], $report['refusals']);
		$this->assertSame(0, $this->store->creates, 'a refused set writes nothing');
	}

	/**
	 * A change does not raise the object count: a fragment with ten
	 * `cases case` objects and two changes on `cases case` is checked as its
	 * objects plus 2 change(s), and installed as its objects declared; the two
	 * changes are counted apart and never as objects. (The base fixture's
	 * `cases` fragment declares two `cases case` objects of its own, so the
	 * objects count is 10 + 2.)
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#scenario-a-change-does-not-raise-the-object-count
	 */
	public function testAChangeDoesNotRaiseTheObjectCount(): void {
		$objects = [];
		foreach (range(1, 10) as $n) {
			$objects[] = ['key' => 'dossier-' . $n, 'register' => 'cases', 'schema' => 'case', 'data' => ['title' => 'Dossier ' . $n]];
		}

		$this->app(app: 'dossiq', fragment: [
			'objects' => $objects,
			'changes' => [
				['key' => 'close-1', 'register' => 'cases', 'schema' => 'case', 'object' => 'dossier-1', 'set' => ['status' => 'closed']],
				['key' => 'close-2', 'register' => 'cases', 'schema' => 'case', 'object' => 'dossier-2', 'set' => ['status' => 'closed']],
			],
		]);
		$plan = $this->catalogue->gather(set: 'demo');

		$check = $this->installer->check(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$this->assertSame([], $check['refusals']);
		$this->assertSame(12, $check['checked']['cases case']);
		$this->assertSame(2, $check['checkedChanges']['cases case']);

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$this->assertTrue($report['ok'], (string)json_encode($report));
		$this->assertSame(12, $report['types']['cases case']['declared']);
	}

	/**
	 * A set that creates an object as a draft and moves it on with its own change.
	 *
	 * @return void
	 */
	private function draftThenActivatedFragment(): void {
		$this->app(app: 'contracts', fragment: [
			'objects' => [['key' => 'contract-1', 'register' => 'cases', 'schema' => 'case', 'data' => ['title' => 'Support light', 'status' => 'draft']]],
			'changes' => [['key' => 'activate-1', 'register' => 'cases', 'schema' => 'case', 'object' => 'contract-1', 'set' => ['status' => 'active']]],
		]);
	}//end draftThenActivatedFragment()

	/**
	 * A field the set's own change wrote after the object was created is not reported as lost.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/example-set-proof-skips-changed-paths/specs/example-sets/spec.md#requirement-the-read-back-leaves-a-field-to-the-change-that-wrote-it-req-exs-006a
	 */
	public function testAFieldTheSetsOwnChangeWroteIsNotReportedLost(): void {
		$this->draftThenActivatedFragment();

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));

		$this->assertSame([], $report['lost'], (string) json_encode($report));
		$this->assertTrue($report['ok'], (string) json_encode($report));
		$rows = $this->store->rowsMatching(table: new RegisterSchemaRef(register: 'cases', schema: 'case'), where: ['title' => 'Support light']);
		$this->assertSame('active', $rows[0]['status']);
	}

	/**
	 * When the change's value is not kept, its own read-back still reports the path.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/example-set-proof-skips-changed-paths/specs/example-sets/spec.md#requirement-the-read-back-leaves-a-field-to-the-change-that-wrote-it-req-exs-006a
	 */
	public function testAChangedFieldThatIsNotKeptIsStillReportedThroughTheChange(): void {
		$this->draftThenActivatedFragment();
		// The register keeps the draft and turns the activation into another state, so the change is not kept.
		$this->store->storedAs['cases case']['status'] = static fn (mixed $value): mixed => ($value === 'active' ? 'pending' : $value);

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));

		$this->assertFalse($report['ok']);
		$byChange = array_filter($report['lost'], static fn (string $line): bool => str_starts_with($line, 'change ') && str_ends_with($line, ': status'));
		$byObject = array_filter($report['lost'], static fn (string $line): bool => str_starts_with($line, 'cases case contracts/contract-1'));
		$this->assertNotSame([], $byChange, (string) json_encode($report['lost']));
		$this->assertSame([], $byObject, 'the object line does not repeat the change\'s path');
	}

	/**
	 * A declared field no change touched is still checked.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/example-set-proof-skips-changed-paths/specs/example-sets/spec.md#requirement-the-read-back-leaves-a-field-to-the-change-that-wrote-it-req-exs-006a
	 */
	public function testAFieldNoChangeTouchedIsStillReportedLost(): void {
		$this->draftThenActivatedFragment();
		$this->store->droppedFields['cases case'] = ['title'];

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));

		$this->assertFalse($report['ok']);
		$this->assertContains('cases case contracts/contract-1: title', $report['lost'], (string) json_encode($report['lost']));
	}

	public function testAChangeOnAnObjectNoFragmentDeclaresStillRefusesTheCheck(): void {
		$this->app(app: 'portal', fragment: ['changes' => [
			['key' => 'bind-form', 'register' => 'cases', 'schema' => 'case', 'where' => ['title' => 'Warmtenet Oost'], 'set' => ['formBinding' => 'form-7']],
		]]);

		$check = $this->installer->check(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));

		$this->assertCount(1, $check['refusals']);
		$this->assertStringContainsString('no cases case with {"title":"Warmtenet Oost"} to change', $check['refusals'][0]);
	}

	/**
	 * A fragment whose change on an event an earlier fragment creates looks up a client in another app.
	 *
	 * @param bool $optional Whether the change is marked optional.
	 *
	 * @return void
	 */
	private function changeWithLookupFragment(bool $optional): void {
		$this->app(app: 'events', fragment: ['objects' => [['key' => 'event-1', 'register' => 'cases', 'schema' => 'case', 'data' => ['title' => 'Warmtenet Oost']]]]);
		$change = [
			'key'      => 'link-client',
			'register' => 'cases',
			'schema'   => 'case',
			'where'    => ['title' => 'Warmtenet Oost'],
			'lookups'  => ['client' => ['register' => 'crm', 'schema' => 'client', 'where' => ['customerNumber' => 'K-1']]],
			'set'      => ['externalReference' => '{{lookup:client}}'],
		];
		if ($optional === true) {
			$change['optional'] = true;
		}

		$this->app(app: 'invoices', fragment: ['changes' => [$change]]);
	}//end changeWithLookupFragment()

	/**
	 * A change fills a value from an object another app holds, found by its lookup.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-set-may-change-an-object-it-did-not-create-and-undo-exactly-that-req-exs-011
	 */
	public function testAChangeFillsAValueFromAnotherAppsObject(): void {
		$this->store->offer(register: 'crm', schema: 'client');
		$client = $this->store->seed(register: 'crm', schema: 'client', data: ['customerNumber' => 'K-1']);
		$this->changeWithLookupFragment(optional: false);
		$plan = $this->catalogue->gather(set: 'demo');

		$check = $this->installer->check(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$this->assertSame([], $check['refusals']);

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$this->assertTrue($report['ok'], (string) json_encode($report));
		$rows = $this->store->rowsMatching(table: new RegisterSchemaRef(register: 'cases', schema: 'case'), where: ['title' => 'Warmtenet Oost']);
		$this->assertSame($client, $rows[0]['externalReference']);
	}

	/**
	 * An optional change whose lookup finds nothing is left out, and the rest of the set installs.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-set-may-change-an-object-it-did-not-create-and-undo-exactly-that-req-exs-011
	 */
	public function testAnOptionalChangeWhoseLookupFindsNothingIsLeftOut(): void {
		$this->changeWithLookupFragment(optional: true);
		$plan = $this->catalogue->gather(set: 'demo');

		$check = $this->installer->check(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$this->assertSame([], $check['refusals']);
		$this->assertCount(1, $check['skipped']);
		$this->assertStringContainsString('lookup "client" found no crm client', $check['skipped'][0]);

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$this->assertTrue($report['ok'], (string) json_encode($report));
		$this->assertCount(1, $report['skipped']);
		$this->assertStringContainsString('change "link-client"', $report['skipped'][0]);
		$rows = $this->store->rowsMatching(table: new RegisterSchemaRef(register: 'cases', schema: 'case'), where: ['title' => 'Warmtenet Oost']);
		$this->assertArrayNotHasKey('externalReference', $rows[0]);
	}

	/**
	 * An optional change that names an object of its own fragment is left out too when its lookup finds nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-set-may-change-an-object-it-did-not-create-and-undo-exactly-that-req-exs-011
	 */
	public function testAnOptionalChangeOnItsOwnFragmentsObjectWhoseLookupFindsNothingIsLeftOut(): void {
		$this->app(app: 'invoices', fragment: [
			'objects' => [['key' => 'customer-1', 'register' => 'cases', 'schema' => 'case', 'data' => ['title' => 'Noorderwaard']]],
			'changes' => [[
				'key'      => 'link-client',
				'optional' => true,
				'register' => 'cases',
				'schema'   => 'case',
				'object'   => 'customer-1',
				'lookups'  => ['client' => ['register' => 'crm', 'schema' => 'client', 'where' => ['customerNumber' => 'K-1']]],
				'set'      => ['externalReference' => '{{lookup:client}}'],
			]],
		]);
		$plan = $this->catalogue->gather(set: 'demo');

		$check = $this->installer->check(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$this->assertSame([], $check['refusals']);
		$this->assertCount(1, $check['skipped']);

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$this->assertTrue($report['ok'], (string) json_encode($report));
		$rows = $this->store->rowsMatching(table: new RegisterSchemaRef(register: 'cases', schema: 'case'), where: ['title' => 'Noorderwaard']);
		$this->assertCount(1, $rows, 'the customer itself is written');
		$this->assertArrayNotHasKey('externalReference', $rows[0]);
	}

	/**
	 * A change whose lookup finds nothing still refuses the set when it is not optional.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-set-may-change-an-object-it-did-not-create-and-undo-exactly-that-req-exs-011
	 */
	public function testAChangeWhoseLookupFindsNothingRefusesWhenNotOptional(): void {
		$this->changeWithLookupFragment(optional: false);

		$check = $this->installer->check(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));

		$this->assertSame([], $check['skipped']);
		$this->assertCount(1, $check['refusals']);
		$this->assertStringContainsString('lookup "client" found no crm client', $check['refusals'][0]);
	}

	public function testAnOptionalEntryWhoseAppIsAbsentIsSkippedAndTheSetInstalls(): void {
		$this->publicationFragment(optional: true);
		$plan = $this->catalogue->gather(set: 'demo');

		$check = $this->installer->check(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$this->assertSame([], $check['refusals']);
		$this->assertCount(1, $check['skipped']);
		$this->assertStringContainsString('lookup "theme" found no catalogi theme with slug "wonen"', $check['skipped'][0]);

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$this->assertTrue($report['ok'], json_encode($report));
		$this->assertSame(3, $this->store->creates, 'the rest of the set is written, the skipped entry is not');
		$this->assertCount(1, $report['skipped']);
		$this->assertStringContainsString('object "publication-1"', $report['skipped'][0]);
		$this->assertArrayNotHasKey('catalogue/publication-1', json_decode($this->config['example_set_demo'], true)['objects']);
	}

	public function testAnOptionalEntryWhoseLookupFindsNothingIsSkipped(): void {
		$this->store->offer(register: 'catalogi', schema: 'theme');
		$this->publicationFragment(optional: true);

		$check = $this->installer->check(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));

		$this->assertSame([], $check['refusals']);
		$this->assertCount(1, $check['skipped']);
	}

	public function testAnEntryNotMarkedOptionalStillRefusesTheSet(): void {
		$this->publicationFragment(optional: false);
		$plan = $this->catalogue->gather(set: 'demo');

		$check = $this->installer->check(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));

		$this->assertSame([], $check['skipped']);
		$this->assertCount(1, $check['refusals']);
		$this->assertStringContainsString('lookup "theme" found no catalogi theme with slug "wonen"', $check['refusals'][0]);
		$this->assertFalse($this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()))['ok']);
		$this->assertSame(0, $this->store->creates, 'a refused check writes nothing');
	}

	public function testAnOptionalEntryWithTwoMatchesIsStillRefused(): void {
		// Optional covers "nothing there", not "more than one there": an ambiguous lookup still refuses.
		$this->store->offer(register: 'catalogi', schema: 'theme');
		$this->store->seed(register: 'catalogi', schema: 'theme', data: ['slug' => 'wonen']);
		$this->store->seed(register: 'catalogi', schema: 'theme', data: ['slug' => 'wonen']);
		$this->publicationFragment(optional: true);

		$check = $this->installer->check(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));

		$this->assertSame([], $check['skipped']);
		$this->assertCount(1, $check['refusals']);
		$this->assertStringContainsString('a lookup needs exactly one', $check['refusals'][0]);
	}

	public function testAnOptionalObjectWhoseRegisterIsAbsentIsSkippedAndTheSetInstalls(): void {
		$this->app(app: 'forms', fragment: ['objects' => [
			['key' => 'form-1', 'register' => 'formbuilder', 'schema' => 'form', 'optional' => true, 'data' => ['name' => 'Buurtfeest']],
		]]);
		$plan = $this->catalogue->gather(set: 'demo');

		$check = $this->installer->check(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$this->assertSame([], $check['refusals']);
		$this->assertCount(1, $check['skipped']);
		$this->assertStringContainsString('this instance has no schema "form" in a register "formbuilder"', $check['skipped'][0]);

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$this->assertTrue($report['ok'], json_encode($report));
		$this->assertCount(1, $report['skipped']);
		$this->assertStringContainsString('object "form-1"', $report['skipped'][0]);
	}

	public function testAnObjectNotMarkedOptionalWhoseRegisterIsAbsentStillRefuses(): void {
		$this->app(app: 'forms', fragment: ['objects' => [
			['key' => 'form-1', 'register' => 'formbuilder', 'schema' => 'form', 'data' => ['name' => 'Buurtfeest']],
		]]);

		$check = $this->installer->check(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));

		$this->assertSame([], $check['skipped']);
		$this->assertCount(1, $check['refusals']);
		$this->assertStringContainsString('this instance has no schema "form" in a register "formbuilder"', $check['refusals'][0]);
	}

	public function testAnOptionalChangeWhoseObjectIsAbsentIsSkippedAndTheSetInstalls(): void {
		$this->app(app: 'portal', fragment: ['changes' => [
			['key' => 'bind-form', 'register' => 'cases', 'schema' => 'case', 'optional' => true, 'where' => ['title' => 'Warmtenet Oost'], 'set' => ['formBinding' => 'form-7']],
		]]);
		$plan = $this->catalogue->gather(set: 'demo');

		$check = $this->installer->check(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$this->assertSame([], $check['refusals']);
		$this->assertCount(1, $check['skipped']);
		$this->assertStringContainsString('no cases case with {"title":"Warmtenet Oost"} to change', $check['skipped'][0]);

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$this->assertTrue($report['ok'], json_encode($report));
		$this->assertCount(1, $report['skipped']);
		$this->assertStringContainsString('change "bind-form"', $report['skipped'][0]);
		$this->assertArrayNotHasKey('portal/bind-form', $report['changes']);
	}

	public function testAnOptionalChangeWithTwoMatchesIsStillRefused(): void {
		$this->store->seed(register: 'cases', schema: 'case', data: ['title' => 'Warmtenet Oost']);
		$this->store->seed(register: 'cases', schema: 'case', data: ['title' => 'Warmtenet Oost']);
		$this->app(app: 'portal', fragment: ['changes' => [
			['key' => 'bind-form', 'register' => 'cases', 'schema' => 'case', 'optional' => true, 'where' => ['title' => 'Warmtenet Oost'], 'set' => ['formBinding' => 'form-7']],
		]]);

		$check = $this->installer->check(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));

		$this->assertSame([], $check['skipped']);
		$this->assertCount(1, $check['refusals']);
	}

	/**
	 * The install announcements among the dispatched events.
	 *
	 * @return array<int, \OCA\OpenRegister\Event\ExampleSetInstalledEvent>
	 */
	private function installAnnouncements(): array {
		return array_filter(
			array: $this->dispatched,
			callback: static fn (object $event): bool => $event instanceof \OCA\OpenRegister\Event\ExampleSetInstalledEvent
		);
	}
}
