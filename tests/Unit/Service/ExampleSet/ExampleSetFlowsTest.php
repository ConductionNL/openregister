<?php

/**
 * A fragment may ship flows of its app: checked before anything is written,
 * stored switched off and published once, proved, and taken away on remove.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/example-sets/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Kernel\Contracts\ExampleSetInstallInput;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFlows::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetEngineKinds::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetInstaller::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemover::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeopleRemoval::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetCatalogue::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRecord::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAppConfig::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAppointments::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetArchival::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAuditEntries::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetCasePlans::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChanges::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetCollectivesPages::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetDeckCards::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetEmailLinks::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetEngineRows::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetExportRuns::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFiles::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetOwnFilesAccount::class)]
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
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetStore::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetTalkConversations::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetTasks::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\ExampleSet\ExampleSetTimelineEntries::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetUserPreferences::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetValues::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\ExampleSet\ExampleSetViews::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetWatchers::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAccessLinks::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAccessLinkMint::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFlowRuns::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetGrants::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetCastShape::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetConfigShape::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentFile::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetProofPlace::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFlowRunCheck::class)]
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
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetLinkRowKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetMadeEntry::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetNewAccount::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetOwnRowKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPathValue::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeopleRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRecordPart::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemovalRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverObjects::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverRows::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverSettings::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetResolveScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetResolvedObject::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRestorePart::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRow::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRowInstall::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRunsWrite::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetVouchedAccounts::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetWorkRowKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetWrittenValue::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\FilledRow::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\FragmentDeclarations::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\FragmentOrdering::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\FragmentPart::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ObjectCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\RecordLedger::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\RowInstallRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\RowInstallStep::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowPublishOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow\FlowSelection::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\OrganisationContext::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowVersion::class)]
#[UsesClass(\OCA\OpenRegister\Event\ExampleSetInstalledEvent::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ExampleSetInstallInput::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow\FlowJson::class)]
#[UsesClass(\OCA\OpenRegister\Db\TypedFieldsJson::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowDefinitions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowDefinitionVersions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNewOwnership::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunSeeds::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeResolver::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetEntryCompleteness::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetEventIcs::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetLetGo::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeoplePlan::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeopleRefusals::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetSeedShape::class)]
class ExampleSetFlowsTest extends ExampleSetTestCase {
	/**
	 * The cast, no objects.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->app(app: 'openregister', fragment: $this->castFile());
	}

	/**
	 * A case type flow of three steps with their places on the canvas.
	 *
	 * @param array<string, mixed> $extra Fields to add or replace.
	 *
	 * @return array<string, mixed>
	 */
	private static function flow(array $extra = []): array {
		return [...[
			'name'    => 'Omgevingsvergunning regulier',
			'trigger' => 'manual',
			'nodes'   => [
				['id' => 'start', 'type' => 'openregister.trigger-manual', 'name' => 'Zaak aangemaakt', 'position' => ['x' => 30, 'y' => 30]],
				['id' => 'status', 'type' => 'dossiq.setStatus', 'name' => 'Status: ontvangen', 'position' => ['x' => 30, 'y' => 130]],
				['id' => 'end', 'type' => 'openregister.end', 'position' => ['x' => 30, 'y' => 230]],
			],
			'edges'   => [['from' => 'start', 'to' => 'status'], ['from' => 'status', 'to' => 'end']],
		], ...$extra];
	}//end flow()

	/**
	 * The flow is the shipping app's, switched off, published, written once and
	 * taken away on remove.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-flows
	 */
	public function testAFlowIsWrittenOnceSwitchedOffAndPublishedAndTakenAwayOnRemove(): void {
		$this->app(app: 'alpha', fragment: ['flows' => [['key' => 'omgevingsvergunning', 'data' => self::flow()]]]);
		$plan = $this->catalogue->gather(set: 'demo');

		$this->assertSame([], $this->installer->check(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()))['refusals']);
		$this->assertSame([], $this->flows, 'the check writes no flow');

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$this->assertTrue($report['ok'], (string) json_encode($report));
		$this->assertSame(['alpha/omgevingsvergunning' => 'created'], $report['flows']);

		$flow = array_values($this->flows)[0];
		$this->assertSame('alpha', $flow->getApp());
		$this->assertSame('Omgevingsvergunning regulier', $flow->getName());
		$this->assertFalse((bool) $flow->getEnabled(), 'an example flow does not run until adopted');
		$this->assertSame('org-1', $flow->getOrganisation());
		$this->assertSame(['x' => 30, 'y' => 130], $flow->getNodes()[1]['position']);
		$this->assertSame([$flow->getUuid()], $this->publishedFlows);

		$again = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$this->assertSame(['alpha/omgevingsvergunning' => 'kept'], $again['flows']);
		$this->assertCount(1, $this->flows);

		$removed = $this->remover->remove(set: 'demo');
		$this->assertSame([], $removed['failed']);
		$this->assertSame(1, $removed['removed']['flows']);
		$this->assertSame([], $this->flows);
	}//end testAFlowIsWrittenOnceSwitchedOffAndPublishedAndTakenAwayOnRemove()

	/**
	 * A change quotes a flow of its fragment by `{{flow:key.uuid}}`: the flow is
	 * written before the changes, so a type can list the flows a handler may
	 * start; a stand-in passes the check.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-change-may-quote-a-flow-of-its-fragment
	 */
	public function testAChangeQuotesAFlowOfItsFragment(): void {
		$this->store->offer(register: 'cases', schema: 'caseType');
		$this->app(app: 'alpha', fragment: [
			'objects' => [['key' => 'woo', 'register' => 'cases', 'schema' => 'caseType', 'data' => ['title' => 'Woo-verzoek']]],
			'flows'   => [['key' => 'zienswijze', 'data' => self::flow(extra: ['name' => 'Zienswijze derde vragen'])]],
			'changes' => [[
				'key'    => 'woo-startbaar',
				'register' => 'cases',
				'schema' => 'caseType',
				'object' => 'woo',
				'set'    => ['startableFlows' => ['{{flow:zienswijze.uuid}}']],
			]],
		]);
		$plan = $this->catalogue->gather(set: 'demo');

		$this->assertSame([], $this->installer->check(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()))['refusals']);

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$this->assertTrue($report['ok'], (string) json_encode($report));
		$flow = array_values($this->flows)[0];
		$type = $this->store->find(table: new RegisterSchemaRef(register: 'cases', schema: 'caseType'), filters: [])[0];
		$this->assertSame([$flow->getUuid()], $type['startableFlows']);
	}//end testAChangeQuotesAFlowOfItsFragment()

	/**
	 * A change quoting a flow its fragment does not declare is refused at check time.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-change-may-quote-a-flow-of-its-fragment
	 */
	public function testAChangeQuotingAnUnknownFlowIsRefused(): void {
		$this->store->offer(register: 'cases', schema: 'caseType');
		$this->app(app: 'alpha', fragment: [
			'objects' => [['key' => 'woo', 'register' => 'cases', 'schema' => 'caseType', 'data' => ['title' => 'Woo-verzoek']]],
			'changes' => [[
				'key'      => 'c',
				'register' => 'cases',
				'schema'   => 'caseType',
				'object'   => 'woo',
				'set'      => ['startableFlows' => ['{{flow:nope.uuid}}']],
			]],
		]);

		$refusals = $this->installer->check(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()))['refusals'];
		$this->assertCount(1, $refusals);
		$this->assertStringContainsString('cannot resolve', $refusals[0]);
	}//end testAChangeQuotingAnUnknownFlowIsRefused()

	/**
	 * A flow carries finished runs on a case: each is stored in the flow's
	 * organisation, anchored to its subject, and goes with the flow on remove.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-flow-may-carry-finished-runs
	 */
	public function testAFlowCarriesFinishedRunsThatGoWithIt(): void {
		$runs = [
			['status' => 'completed', 'subject' => 'case-1', 'subjectRegister' => 'cases', 'subjectSchema' => 'case', 'triggeredBy' => 'pieter', 'created' => '2026-10-03T14:32:00+02:00'],
			['status' => 'failed', 'subject' => 'case-1', 'error' => 'Berichtenbox niet bereikbaar', 'created' => '2026-10-04T09:12:00+02:00'],
		];
		$this->app(app: 'alpha', fragment: ['flows' => [['key' => 'bevestiging', 'data' => self::flow(extra: ['runs' => $runs])]]]);
		$plan = $this->catalogue->gather(set: 'demo');

		$this->assertSame([], $this->installer->check(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()))['refusals']);
		$this->assertSame([], $this->flowRuns, 'the check writes no run');

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$this->assertTrue($report['ok'], (string) json_encode($report));

		$flow   = array_values($this->flows)[0];
		$stored = array_values($this->flowRuns);
		$this->assertCount(2, $stored);
		$this->assertSame($flow->getUuid(), $stored[0]->getFlowId());
		$this->assertSame('completed', $stored[0]->getStatus());
		$this->assertSame('case-1', $stored[0]->getSubjectUuid());
		$this->assertSame('org-1', $stored[0]->getOrganisation());
		$this->assertSame('pieter', $stored[0]->getTriggeredBy());
		$this->assertSame('2026-10-03 14:32', $stored[0]->getCreated()->format('Y-m-d H:i'));
		$this->assertSame('Berichtenbox niet bereikbaar', $stored[1]->getError());

		$this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$this->assertCount(2, $this->flowRuns, 'a kept flow writes its runs once');

		$this->remover->remove(set: 'demo');
		$this->assertSame([], $this->flowRuns);
	}//end testAFlowCarriesFinishedRunsThatGoWithIt()

	/**
	 * A flow that says not to be published stays a draft; one that
	 * disappeared is reported missing.
	 *
	 * @return void
	 */
	public function testADraftFlowIsNotPublishedAndALostOneIsReportedMissing(): void {
		$this->app(app: 'alpha', fragment: ['flows' => [['key' => 'concept', 'data' => self::flow(extra: ['publish' => false])]]]);
		$plan = $this->catalogue->gather(set: 'demo');
		$this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$this->assertSame([], $this->publishedFlows);

		$this->flows = [];
		$report      = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$this->assertContains('flow alpha/concept', $report['missing']);
		$this->assertFalse($report['ok']);
	}//end testADraftFlowIsNotPublishedAndALostOneIsReportedMissing()

	/**
	 * A refresh updates a held flow where it is: the same uuid, the declared
	 * graph, published again when it changed and not when it did not, switched
	 * on or off as it was. A flow that is gone is written again.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-refresh-updates-a-held-flow-to-its-declaration
	 */
	public function testARefreshUpdatesAHeldFlowWhereItIs(): void {
		$this->app(app: 'alpha', fragment: ['flows' => [['key' => 'omgevingsvergunning', 'data' => self::flow()]]]);
		$this->installer->install(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));
		$uuid = array_key_first($this->flows);
		$this->flows[$uuid]->setEnabled(true);

		$this->app(app: 'alpha', fragment: ['flows' => [['key' => 'omgevingsvergunning', 'data' => self::flow(extra: [
			'name'  => 'Regulier',
			'nodes' => [
				['id' => 'start', 'type' => 'openregister.trigger-manual', 'name' => 'Zaak aangemaakt', 'position' => ['x' => 40, 'y' => 260]],
				['id' => 'status', 'type' => 'dossiq.setStatus', 'name' => 'Status: ontvangen', 'position' => ['x' => 196, 'y' => 260]],
				['id' => 'end', 'type' => 'openregister.end', 'position' => ['x' => 352, 'y' => 260]],
			],
		])]]]);
		$plan   = ($this->catalogue->gather(set: 'demo') + ['refresh' => true]);
		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));

		$this->assertSame(['alpha/omgevingsvergunning' => 'refreshed'], $report['flows']);
		$this->assertSame([$uuid], array_keys($this->flows), 'the flow keeps its uuid');
		$this->assertSame('Regulier', $this->flows[$uuid]->getName());
		$this->assertSame(['x' => 196, 'y' => 260], $this->flows[$uuid]->getNodes()[1]['position']);
		$this->assertTrue((bool) $this->flows[$uuid]->getEnabled(), 'a refresh leaves the flow on or off');
		$this->assertSame([$uuid, $uuid], $this->publishedFlows, 'the changed flow is published again');

		$this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$this->assertSame([$uuid, $uuid], $this->publishedFlows, 'an unchanged flow is not published again');

		$this->flows = [];
		$this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$this->assertCount(1, $this->flows, 'a flow that is gone is written again');
	}//end testARefreshUpdatesAHeldFlowWhereItIs()

	/**
	 * A faulty flow is refused at check time and nothing is written.
	 *
	 * @param array<string, mixed> $data   The row's fields.
	 * @param string               $reason A part of the refusal.
	 *
	 * @return void
	 */
	#[DataProvider('refusedFlows')]
	public function testACheckRefusesAFaultyFlowAndWritesNothing(array $data, string $reason): void {
		$this->app(app: 'alpha', fragment: ['flows' => [['key' => 'bad', 'data' => $data]]]);
		$refusals = $this->installer->check(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()))['refusals'];

		$this->assertCount(1, $refusals);
		$this->assertStringContainsString('"bad"', $refusals[0]);
		$this->assertStringContainsString($reason, $refusals[0]);
		$this->assertSame([], $this->flows);
	}//end testACheckRefusesAFaultyFlowAndWritesNothing()

	/**
	 * A flow may name the application it belongs to and be switched on: it is published first, then switched on.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragments-flow-may-name-its-application-and-be-switched-on
	 */
	public function testAFlowMayNameItsApplicationAndBeSwitchedOn(): void {
		$this->app(app: 'alpha', fragment: ['flows' => [[
			'key'  => 'kwartaal',
			'data' => self::flow(
				extra: ['trigger' => 'schedule', 'cron' => '0 0 1 */3 *', 'applicationSlug' => 'dossiq-planned-follow-up', 'enabled' => true]
			),
		]]]);
		$plan = $this->catalogue->gather(set: 'demo');

		$this->assertSame([], $this->installer->check(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()))['refusals']);
		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));

		$this->assertTrue($report['ok'], (string) json_encode($report));
		$flow = array_values($this->flows)[0];
		$this->assertSame('dossiq-planned-follow-up', $flow->getApplicationSlug());
		$this->assertTrue((bool) $flow->getEnabled());
		$this->assertSame(
			[['uuid' => (string) $flow->getUuid(), 'enabled' => true, 'published' => true]],
			$this->flowUpdates,
			'switched on once, after it was published'
		);
	}//end testAFlowMayNameItsApplicationAndBeSwitchedOn()

	/**
	 * A flow that does not say it is on stays off, and is saved once.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragments-flow-may-name-its-application-and-be-switched-on
	 */
	public function testAFlowThatDoesNotSayItIsOnStaysOff(): void {
		$this->app(app: 'alpha', fragment: ['flows' => [['key' => 'k', 'data' => self::flow(extra: ['enabled' => false])]]]);
		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));

		$this->assertTrue($report['ok'], (string) json_encode($report));
		$this->assertFalse((bool) array_values($this->flows)[0]->getEnabled());
		$this->assertSame([], $this->flowUpdates);
	}//end testAFlowThatDoesNotSayItIsOnStaysOff()

	/**
	 * A flow's own steps may quote its uuid, as `{{flow:self}}` or `{{flow:self.uuid}}`: the written flow carries it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragments-flow-may-quote-its-own-uuid
	 */
	public function testAFlowQuotesItsOwnUuid(): void {
		$nodes    = self::flow()['nodes'];
		$nodes[1] = [
			'id'     => 'status',
			'type'   => 'dossiq.openCase',
			'config' => ['handoffSource' => 'planned-series:{{flow:self.uuid}}', 'series' => '{{flow:self}}'],
		];
		$this->app(app: 'alpha', fragment: ['flows' => [['key' => 'reeks', 'data' => self::flow(extra: ['nodes' => $nodes])]]]);
		$plan = $this->catalogue->gather(set: 'demo');

		$this->assertSame([], $this->installer->check(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()))['refusals']);
		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));

		$this->assertTrue($report['ok'], (string) json_encode($report));
		$flow = array_values($this->flows)[0];
		$uuid = (string) $flow->getUuid();
		$this->assertSame(['handoffSource' => 'planned-series:'.$uuid, 'series' => $uuid], $flow->getNodes()[1]['config']);

		$this->installer->install(input: new ExampleSetInstallInput(plan: ($plan + ['refresh' => true]), today: $this->today()));
		$refreshed = $this->flows[$uuid]->getNodes()[1]['config']['handoffSource'];
		$this->assertSame('planned-series:'.$uuid, $refreshed, 'a refresh keeps it');
		$this->assertSame([$uuid], $this->publishedFlows, 'the refresh found nothing changed');
	}//end testAFlowQuotesItsOwnUuid()

	/**
	 * Outside a flow, `{{flow:self}}` names no flow, so the row is refused.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragments-flow-may-quote-its-own-uuid
	 */
	public function testSelfOutsideAFlowIsRefused(): void {
		$this->store->offer(register: 'cases', schema: 'caseType');
		$this->app(app: 'alpha', fragment: [
			'objects' => [['key' => 'woo', 'register' => 'cases', 'schema' => 'caseType', 'data' => ['title' => 'Woo-verzoek']]],
			'flows'   => [['key' => 'zienswijze', 'data' => self::flow()]],
			'changes' => [['key' => 'c', 'register' => 'cases', 'schema' => 'caseType', 'object' => 'woo', 'set' => ['startableFlows' => ['{{flow:self}}']]]],
		]);

		$refusals = $this->installer->check(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()))['refusals'];

		$this->assertCount(1, $refusals);
		$this->assertStringContainsString('cannot resolve {{flow:self}}', $refusals[0]);
	}//end testSelfOutsideAFlowIsRefused()

	/**
	 * The faulty flows and a part of their refusal.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function refusedFlows(): array {
		return [
			'no name'             => [self::flow(extra: ['name' => '']), 'needs a name'],
			'no steps'            => [self::flow(extra: ['nodes' => []]), 'needs its steps'],
			'a step with no type' => [self::flow(extra: ['nodes' => [['id' => 'a']]]), 'an id and a type'],
			'a line to nowhere'   => [self::flow(extra: ['edges' => [['from' => 'start', 'to' => 'ghost']]]), 'from one step'],
			'an owner'            => [self::flow(extra: ['owner' => 'admin']), 'field "owner"'],
			'a queued run'        => [self::flow(extra: ['runs' => [['status' => 'queued', 'subject' => 'case-1']]]), 'a run is finished'],
			'a waiting run, no key' => [self::flow(extra: ['runs' => [['status' => 'suspended', 'subject' => 'case-1']]]), 'a waiting run needs a key'],
			'a run on nothing'    => [self::flow(extra: ['runs' => [['status' => 'completed']]]), 'needs the object it ran on'],
			'a run field'         => [self::flow(extra: ['runs' => [['status' => 'completed', 'subject' => 'c', 'marking' => []]]]), 'field "marking"'],
			'publish as a word'   => [self::flow(extra: ['publish' => 'ja']), 'publish is true or false'],
			'enabled as a word'   => [self::flow(extra: ['enabled' => 'ja']), 'enabled is true or false'],
			'on but not published' => [self::flow(extra: ['enabled' => true, 'publish' => false]), 'a flow that is switched on is published'],
			'a slug that is not text' => [self::flow(extra: ['applicationSlug' => 7]), 'applicationSlug is text'],
		];
	}//end refusedFlows()
}//end class
