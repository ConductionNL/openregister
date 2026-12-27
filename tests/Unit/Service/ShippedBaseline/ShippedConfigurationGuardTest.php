<?php

/**
 * The guard at the import seam: the first import, the unattended upgrade and
 * the reset that refuses without an actor.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ShippedBaseline
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/schema-import/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ShippedBaseline;

use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Service\ShippedBaseline\DescriptorParts;
use OCA\OpenRegister\Service\ShippedBaseline\DivergenceComparator;
use OCA\OpenRegister\Service\ShippedBaseline\GuardedDescriptorMerge;
use OCA\OpenRegister\Service\ShippedBaseline\ResetRequest;
use OCA\OpenRegister\Service\ShippedBaseline\SchemaUpgrade;
use OCA\OpenRegister\Service\ShippedBaseline\SchemaUpgradeOptions;
use OCA\OpenRegister\Service\ShippedBaseline\ShippedAuthorizationDecision;
use OCA\OpenRegister\Service\ShippedBaseline\ShippedBaselineStore;
use OCA\OpenRegister\Service\ShippedBaseline\ShippedAuditTrail;
use OCA\OpenRegister\Service\ShippedBaseline\ShippedConfigurationGuard;
use OCA\OpenRegister\Service\ShippedBaseline\ShippedPartReset;
use OCA\OpenRegister\Service\ShippedBaseline\ShippedDefinition;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Verifies REQ-LCA-001, the unattended half of REQ-LCA-003 and REQ-LCA-004.
 */
class ShippedConfigurationGuardTest extends TestCase {

	/**
	 * The reset rules built alongside the last guard.
	 *
	 * @var ShippedPartReset|null
	 */
	private ?ShippedPartReset $lastResets = null;

	/**
	 * The audit trail built alongside the last guard.
	 *
	 * @var ShippedAuditTrail|null
	 */
	private ?ShippedAuditTrail $lastTrail = null;

	/**
	 * The reset rules over the same seams as guard().
	 */
	private function resetsOf(?array $baseline, ?IUserSession $session = null, ?ShippedAuthorizationDecision $decision = null, bool $readFails = false): ShippedPartReset {
		$this->guard(baseline: $baseline, session: $session, decision: $decision, readFails: $readFails);
		return $this->lastResets;
	}//end resetsOf()

	/**
	 * The audit trail over the same seams as guard().
	 */
	private function trailOf(?array $baseline, ?IUserSession $session = null, ?ShippedAuthorizationDecision $decision = null, bool $readFails = false): ShippedAuditTrail {
		$this->guard(baseline: $baseline, session: $session, decision: $decision, readFails: $readFails);
		return $this->lastTrail;
	}//end trailOf()

	/**
	 * The audit rows written, in order.
	 *
	 * @var array<int, \OCA\OpenRegister\Db\AuditTrail>
	 */
	private array $auditRows = [];

	/**
	 * The recorded audit rows.
	 *
	 * @var array<int, string>
	 */
	private array $actions = [];

	/**
	 * The baselines the store was asked to record, by subject.
	 *
	 * @var array<int, array{subject: string, definition: array<string, mixed>}>
	 */
	private array $recorded = [];

	/**
	 * A guard over an in-memory baseline store.
	 *
	 * @param array<string, mixed>|null $baseline The stored baseline definition, or null for none.
	 * @param IUserSession|null                 $session  The session.
	 * @param ShippedAuthorizationDecision|null $decision The administrator's decision, when one is in effect.
	 * @param bool                              $readFails Whether reading the baseline throws, so the guard cannot run.
	 *
	 * @return ShippedConfigurationGuard The guard.
	 */
	private function guard(?array $baseline, ?IUserSession $session = null, ?ShippedAuthorizationDecision $decision = null, bool $readFails = false): ShippedConfigurationGuard {
		$store = $this->createMock(ShippedBaselineStore::class);
		$store->method('schemaSubject')->willReturnCallback(
			static fn (string $slug): string => ('schema:' . $slug)
		);
		if ($readFails === true) {
			$store->method('read')->willThrowException(new \RuntimeException('baseline store down'));
		}

		$store->method('read')->willReturn(
			($baseline === null ? null : [
				'definition' => $baseline,
				'app' => 'dossiq',
				'appVersion' => '1.2.0',
				'recordedAt' => '2026-09-01T00:00:00+00:00',
			])
		);
		$store->method('record')->willReturnCallback(
			function (string $subject, ShippedDefinition $shipped): bool {
				$definition = $shipped->definition;
				$this->recorded[] = ['subject' => $subject, 'definition' => $definition];
				return true;
			}
		);

		$parts = new DescriptorParts();
		$comparator = new DivergenceComparator(parts: $parts);

		$audit = $this->createMock(AuditTrailMapper::class);
		$audit->method('insertAuditTrails')->willReturnCallback(
			function (array $entries): array {
				foreach ($entries as $entry) {
					$this->actions[] = (string)$entry->getAction();
					$this->auditRows[] = $entry;
				}

				return $entries;
			}
		);

		if ($session === null) {
			$session = $this->createMock(IUserSession::class);
			$session->method('getUser')->willReturn(null);
		}

		$trail = new ShippedAuditTrail(audit: $audit, session: $session, logger: $this->createMock(LoggerInterface::class));
		$this->lastTrail = $trail;
		$this->lastResets = new ShippedPartReset(baselines: $store, comparator: $comparator, trail: $trail);

		return new ShippedConfigurationGuard(
			baselines: $store,
			merge: new GuardedDescriptorMerge(parts: $parts, comparator: $comparator, decision: $decision),
			comparator: $comparator,
			trail: $trail,
			logger: $this->createMock(LoggerInterface::class)
		);
	}//end guard()

	/**
	 * A session holding one user.
	 *
	 * @param string $uid The user id.
	 *
	 * @return IUserSession The session.
	 */
	private function sessionOf(string $uid): IUserSession {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$user->method('getDisplayName')->willReturn($uid);

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return $session;
	}//end sessionOf()

	/**
	 * 🔴 With no baseline recorded, the import behaves exactly as it does
	 * today: the incoming definition is written unchanged.
	 *
	 * Inventing a baseline from the incoming descriptor would declare every
	 * local edit ever made to be upstream, and overwrite it on the release
	 * after — the failure arriving through the fix.
	 *
	 * @return void
	 */
	public function testWithNoBaselineTheImportIsUnchanged(): void {
		$guard = $this->guard(baseline: null);

		$live = ['properties' => ['wijk' => ['type' => 'string']]];
		$incoming = ['properties' => ['zaaknummer' => ['type' => 'string']]];

		$result = $guard->guardUpgrade(upgrade: new SchemaUpgrade(slug: 'zaak', live: $live, incoming: new ShippedDefinition(definition: $incoming, app: 'dossiq', appVersion: '1.3.0')));

		$this->assertFalse($result['guarded'], 'the guard says plainly that it did not guard this import');
		$this->assertSame($incoming, $result['definition'], 'and the incoming definition is written as it stands');
	}//end testWithNoBaselineTheImportIsUnchanged()

	/**
	 * With a baseline, the local addition survives and the upstream change
	 * lands.
	 *
	 * @return void
	 */
	public function testWithABaselineTheLocalAdditionSurvives(): void {
		$baseline = ['properties' => ['zaaknummer' => ['type' => 'string', 'title' => 'Zaaknummer']]];

		$live = $baseline;
		$live['properties']['wijk'] = ['type' => 'string'];

		$incoming = $baseline;
		$incoming['properties']['zaaknummer']['title'] = 'Zaak-ID';

		$result = $this->guard(baseline: $baseline)->guardUpgrade(upgrade: new SchemaUpgrade(slug: 'zaak', live: $live, incoming: new ShippedDefinition(definition: $incoming, app: 'dossiq', appVersion: '1.3.0')));

		$this->assertTrue($result['guarded']);
		$this->assertArrayHasKey('wijk', $result['definition']['properties']);
		$this->assertSame('Zaak-ID', $result['definition']['properties']['zaaknummer']['title']);
	}//end testWithABaselineTheLocalAdditionSurvives()

	/**
	 * 🔴 An unattended upgrade with conflicts completes, and reports them.
	 *
	 * @return void
	 */
	public function testAnUnattendedUpgradeWithConflictsCompletes(): void {
		$baseline = ['properties' => ['toelichting' => ['maxLength' => 500]]];

		$live = ['properties' => ['toelichting' => ['maxLength' => 2000]]];
		$incoming = ['properties' => ['toelichting' => ['maxLength' => 1000]]];

		$result = $this->guard(baseline: $baseline)->guardUpgrade(upgrade: new SchemaUpgrade(slug: 'zaak', live: $live, incoming: new ShippedDefinition(definition: $incoming, app: 'dossiq', appVersion: '1.3.0')));

		$this->assertCount(1, $result['conflicts'], 'the conflict is reported');
		$this->assertSame(
			2000,
			$result['definition']['properties']['toelichting']['maxLength'],
			'and nothing was applied over it — the upgrade neither chose nor failed'
		);
	}//end testAnUnattendedUpgradeWithConflictsCompletes()

	/**
	 * The divergence report names the app and the version diverged from.
	 *
	 * @return void
	 */
	public function testTheReportNamesTheVersionDivergedFrom(): void {
		$baseline = ['properties' => ['toelichting' => ['maxLength' => 500]]];
		$live = ['properties' => ['toelichting' => ['maxLength' => 2000]]];

		$report = $this->guard(baseline: $baseline)->divergenceFor(slug: 'zaak', live: $live);

		$this->assertTrue($report['baseline']);
		$this->assertSame('dossiq', $report['app']);
		$this->assertSame('1.2.0', $report['appVersion'], 'which release the instance diverged from');
		$this->assertCount(1, $report['divergences']);
	}//end testTheReportNamesTheVersionDivergedFrom()

	/**
	 * With no baseline, the report says so rather than reporting nothing wrong.
	 *
	 * @return void
	 */
	public function testWithNoBaselineTheReportSaysSo(): void {
		$report = $this->guard(baseline: null)->divergenceFor(slug: 'zaak', live: ['properties' => []]);

		$this->assertFalse($report['baseline'], 'no baseline is a different answer from no divergence');
		$this->assertSame([], $report['divergences']);
		$this->assertSame(
			['baseline' => false, 'app' => '', 'appVersion' => '', 'recordedAt' => '', 'divergences' => []],
			$report,
			'the whole no-baseline answer, key for key'
		);
	}//end testWithNoBaselineTheReportSaysSo()

	/**
	 * A reset shows its effect and writes nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schema-import/spec.md#requirement-a-diverged-part-can-be-reset-to-what-was-shipped-req-lca-004
	 */
	public function testAResetShowsItsEffectFirst(): void {
		$baseline = ['properties' => ['toelichting' => ['maxLength' => 500]]];
		$live = ['properties' => ['toelichting' => ['maxLength' => 2000]]];

		$preview = $this->resetsOf(baseline: $baseline)->previewPartReset(request: new ResetRequest(slug: 'zaak', live: $live, path: 'properties.toelichting.maxLength'));

		$this->assertTrue($preview['applicable']);
		$this->assertSame(2000, $preview['from']);
		$this->assertSame(500, $preview['to']);
		$this->assertSame(500, $preview['definition']['properties']['toelichting']['maxLength']);
		$this->assertSame([], $this->actions, 'a preview records nothing');
	}//end testAResetShowsItsEffectFirst()

	/**
	 * 🔴 A reset refuses without an actor, so no unattended path performs one.
	 *
	 * @return void
	 */
	public function testAResetRefusesWithoutAnActor(): void {
		$baseline = ['properties' => ['toelichting' => ['maxLength' => 500]]];
		$live = ['properties' => ['toelichting' => ['maxLength' => 2000]]];

		$result = $this->resetsOf(baseline: $baseline)->resetToBaseline(
			slug: 'zaak',
			live: $live,
			path: 'properties.toelichting.maxLength'
		);

		$this->assertFalse($result['applied'], 'a reset is a deliberate act and there is nobody to attribute it to');
		$this->assertStringContainsString('actor', $result['reason'], 'and the refusal says which');
		$this->assertSame(
			2000,
			$result['definition']['properties']['toelichting']['maxLength'],
			'nothing was changed'
		);
		$this->assertSame([], $this->actions);
	}//end testAResetRefusesWithoutAnActor()

	/**
	 * A reset with an actor applies and is on the record.
	 *
	 * @return void
	 */
	public function testAResetWithAnActorIsAudited(): void {
		$baseline = ['properties' => ['toelichting' => ['maxLength' => 500]]];
		$live = ['properties' => ['toelichting' => ['maxLength' => 2000]]];

		$result = $this->resetsOf(baseline: $baseline, session: $this->sessionOf('beheerder'))->resetToBaseline(
			slug: 'zaak',
			live: $live,
			path: 'properties.toelichting.maxLength'
		);

		$this->assertTrue($result['applied']);
		$this->assertSame(500, $result['definition']['properties']['toelichting']['maxLength']);
		$this->assertSame(
			[ShippedConfigurationGuard::ACTION_RESET],
			$this->actions,
			'the trail carries the reset'
		);
		// The row names the actor and both definitions: the local one taken back and the shipped one restored.
		$this->assertSame('beheerder', $this->auditRows[0]->getUser());
		$this->assertSame(
			['schema' => 'zaak', 'path' => 'properties.toelichting.maxLength', 'from' => 2000, 'to' => 500],
			$this->auditRows[0]->getChanged()
		);
	}//end testAResetWithAnActorIsAudited()

	/**
	 * Resetting a locally ADDED part removes it, because it was never shipped.
	 *
	 * @return void
	 */
	public function testResettingALocallyAddedPartRemovesIt(): void {
		$baseline = ['properties' => ['zaaknummer' => ['type' => 'string']]];
		$live = [
			'properties' => [
				'zaaknummer' => ['type' => 'string'],
				'wijk' => ['type' => 'string'],
			],
		];

		$preview = $this->resetsOf(baseline: $baseline)->previewPartReset(request: new ResetRequest(slug: 'zaak', live: $live, path: 'properties.wijk.type'));

		$this->assertTrue($preview['applicable']);
		$this->assertArrayNotHasKey(
			'wijk',
			$preview['definition']['properties'],
			'going back to a baseline that never had it means removing it'
		);
	}//end testResettingALocallyAddedPartRemovesIt()

	/**
	 * Resetting a part that already matches is refused, with a reason.
	 *
	 * @return void
	 */
	public function testResettingAnUnchangedPartIsRefused(): void {
		$baseline = ['properties' => ['zaaknummer' => ['type' => 'string']]];

		$preview = $this->resetsOf(baseline: $baseline)->previewPartReset(request: new ResetRequest(slug: 'zaak', live: $baseline, path: 'properties.zaaknummer.type'));

		$this->assertFalse($preview['applicable']);
		$this->assertStringContainsString('already matches', $preview['reason']);
	}//end testResettingAnUnchangedPartIsRefused()

	/**
	 * A decision taken during an upgrade is recorded.
	 *
	 * @return void
	 */
	public function testADecisionIsOnTheRecord(): void {
		$baseline = ['properties' => ['toelichting' => ['maxLength' => 500]]];
		$live = ['properties' => ['toelichting' => ['maxLength' => 2000]]];
		$incoming = ['properties' => ['toelichting' => ['maxLength' => 1000]]];

		$result = $this->guard(baseline: $baseline, session: $this->sessionOf('beheerder'))->guardUpgrade(upgrade: new SchemaUpgrade(slug: 'zaak', live: $live, incoming: new ShippedDefinition(definition: $incoming, app: 'dossiq', appVersion: '1.3.0')), options: new SchemaUpgradeOptions(decisions: ['properties.toelichting.maxLength']));

		$this->assertSame(1000, $result['definition']['properties']['toelichting']['maxLength']);
		$this->assertSame(
			[ShippedConfigurationGuard::ACTION_DECIDED],
			$this->actions,
			'the decision names the part and the actor'
		);
	}//end testADecisionIsOnTheRecord()

	/**
	 * 🔴 D11 (learniq live pass, 3 Oct 2026): a shipped property that never
	 * reached the instance is not a local deletion.
	 *
	 * The baseline already named `personalNumber` and `emergencyContacts`
	 * (recorded by an import whose write did not land them), the stored schema
	 * has neither, and the release also edits one leaf of each. The guard read
	 * the absent property as REMOVED LOCALLY, kept the absence, and reported
	 * "2 part(s) changed on both sides" on every upgrade, so the schema stayed
	 * 14 properties short forever. A property absent from the instance as a
	 * whole, which the app still ships, is put back.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schema-import/spec.md#requirement-a-shipped-property-missing-from-the-instance-is-restored-on-upgrade
	 *
	 * @spec openspec/specs/schema-import/spec.md#scenario-an-upgrade-puts-back-properties-an-earlier-import-did-not-land
	 */
	public function testAShippedPropertyMissingFromTheInstanceIsRestored(): void {
		$baseline = [
			'properties' => [
				'firstName' => ['type' => 'string', 'title' => 'Voornaam'],
				'personalNumber' => ['type' => 'string', 'x-notes' => 'BSN or onderwijsnummer'],
				'emergencyContacts' => ['type' => 'array', 'description' => 'Contacts'],
				'allergies' => ['type' => 'string'],
			],
			'required' => ['firstName'],
		];

		// The instance holds only what an earlier import managed to write.
		$live = [
			'properties' => ['firstName' => ['type' => 'string', 'title' => 'Voornaam']],
			'required' => ['firstName'],
		];

		$incoming = $baseline;
		$incoming['properties']['personalNumber']['x-notes'] = 'BSN, onderwijsnummer or a school number';
		$incoming['properties']['emergencyContacts']['description'] = 'Who to call';

		$result = $this->guard(baseline: $baseline)->guardUpgrade(upgrade: new SchemaUpgrade(slug: 'learner-profile', live: $live, incoming: new ShippedDefinition(definition: $incoming, app: 'learniq', appVersion: '0.34.33')));

		$this->assertSame([], $result['conflicts'], 'a property the instance never had is not a conflict');
		// The merge writes parts in path order, as it does for every guarded
		// import; the set is what this test is about.
		$written = array_keys($result['definition']['properties']);
		sort($written);
		$this->assertSame(
			['allergies', 'emergencyContacts', 'firstName', 'personalNumber'],
			$written,
			'every shipped property is in the definition written'
		);
		$this->assertSame($incoming['properties']['personalNumber'], $result['definition']['properties']['personalNumber']);
		$this->assertSame('Who to call', $result['definition']['properties']['emergencyContacts']['description']);
		$this->assertSame(['type' => 'string'], $result['definition']['properties']['allergies'], 'an unchanged missing property too');
	}//end testAShippedPropertyMissingFromTheInstanceIsRestored()

	/**
	 * A property the instance has, with one leaf removed locally, is still a
	 * local change: only a property missing as a whole is put back.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schema-import/spec.md#requirement-a-shipped-property-missing-from-the-instance-is-restored-on-upgrade
	 */
	public function testALeafRemovedLocallyStaysRemoved(): void {
		$baseline = ['properties' => ['toelichting' => ['type' => 'string', 'maxLength' => 500]]];
		$live = ['properties' => ['toelichting' => ['type' => 'string']]];
		$incoming = $baseline;

		$result = $this->guard(baseline: $baseline)->guardUpgrade(upgrade: new SchemaUpgrade(slug: 'zaak', live: $live, incoming: new ShippedDefinition(definition: $incoming, app: 'dossiq', appVersion: '1.3.0')));

		$this->assertSame(['type' => 'string'], $result['definition']['properties']['toelichting']);
		$this->assertContains('properties.toelichting.maxLength', $result['preserved']);
	}//end testALeafRemovedLocallyStaysRemoved()

	/**
	 * 🔴 With `record: false` the guard records nothing and hands the baseline
	 * back, on both paths, so the import can record it after its write.
	 *
	 * The import used to record the baseline BEFORE writing the schema. When
	 * that write was refused, the instance kept its old properties under a
	 * baseline it never ran, and the next import read every old part as a
	 * local edit and kept it (portaliq's portalPage, 0.4.1 with 0.3.0
	 * properties).
	 *
	 * @return void
	 */
	public function testWithRecordFalseTheBaselineIsReturnedNotRecorded(): void {
		$incoming = ['properties' => ['kind' => ['type' => 'string', 'enum' => ['inbox', 'cases']]]];
		$live = ['properties' => ['kind' => ['type' => 'string', 'enum' => ['inbox']]]];

		$first = $this->guard(baseline: null)->guardUpgrade(upgrade: new SchemaUpgrade(slug: 'portalPage', live: $live, incoming: new ShippedDefinition(definition: $incoming, app: 'portaliq', appVersion: '0.56.0')), options: new SchemaUpgradeOptions(record: false));

		$this->assertSame([], $this->recorded, 'nothing is recorded before the schema is written');
		$this->assertSame($incoming, $first['baseline'], 'the first baseline is what the app shipped');

		$second = $this->guard(baseline: $live)->guardUpgrade(upgrade: new SchemaUpgrade(slug: 'portalPage', live: $live, incoming: new ShippedDefinition(definition: $incoming, app: 'portaliq', appVersion: '0.56.1')), options: new SchemaUpgradeOptions(record: false));

		$this->assertSame([], $this->recorded, 'nor on the guarded path');
		$this->assertEqualsCanonicalizing(['inbox', 'cases'], $second['definition']['properties']['kind']['enum'], 'the upstream change lands');
		$this->assertEqualsCanonicalizing(['inbox', 'cases'], $second['baseline']['properties']['kind']['enum'], 'and the baseline to record moves with it');
	}//end testWithRecordFalseTheBaselineIsReturnedNotRecorded()

	/**
	 * By default the guard still records, so the other callers are unchanged.
	 *
	 * @return void
	 */
	public function testByDefaultTheBaselineIsStillRecorded(): void {
		$incoming = ['properties' => ['zaaknummer' => ['type' => 'string']]];

		$this->guard(baseline: null)->guardUpgrade(upgrade: new SchemaUpgrade(slug: 'zaak', live: ['properties' => []], incoming: new ShippedDefinition(definition: $incoming, app: 'dossiq', appVersion: '1.3.0')));

		$this->assertSame([['subject' => 'schema:zaak', 'definition' => $incoming]], $this->recorded);
	}//end testByDefaultTheBaselineIsStillRecorded()

	/**
	 * 🔴 `occ ... --import` IS THE DECISION REQ-LCA-003 WAITS FOR.
	 *
	 * Under the administrator's re-import the file's authorization block is
	 * written whole over the one the instance changed, and the replacement is
	 * on the audit trail with what decided it. Outside it, the same import
	 * keeps the instance's block and reports the conflict.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/reimport-real-register-configuration/specs/register-descriptor-admin/spec.md
	 */
	public function testAnAdministratorsReimportTakesTheShippedAuthorization(): void {
		$baseline = ['authorization' => ['read' => ['authenticated']]];
		$live = ['authorization' => ['read' => ['authenticated'], 'export' => ['authenticated']]];
		$incoming = ['authorization' => ['read' => ['portaliq-medewerkers'], 'export' => ['portaliq-medewerkers']]];

		$unattended = $this->guard(baseline: $baseline)->guardUpgrade(upgrade: new SchemaUpgrade(slug: 'portalAccount', live: $live, incoming: new ShippedDefinition(definition: $incoming, app: 'portaliq', appVersion: '0.97.0')));
		$this->assertEquals($live['authorization'], $unattended['definition']['authorization']);
		$this->assertSame([], $this->actions);

		$decision = new ShippedAuthorizationDecision();
		$guard    = $this->guard(baseline: $baseline, decision: $decision);
		$decided  = $decision->run(
			via: 'occ openregister:descriptors:list --import',
			operation: static fn (): array => $guard->guardUpgrade(upgrade: new SchemaUpgrade(slug: 'portalAccount', live: $live, incoming: new ShippedDefinition(definition: $incoming, app: 'portaliq', appVersion: '0.97.0')))
		);

		$this->assertEquals($incoming['authorization'], $decided['definition']['authorization']);
		$this->assertSame([], $decided['conflicts']);
		$this->assertSame([ShippedConfigurationGuard::ACTION_DECIDED], $this->actions);
		$this->assertSame([['schema' => 'portalAccount', 'path' => 'authorization']], $decision->replaced());
		$this->assertNull($decision->via(), 'the decision ends with the operation');
	}//end testAnAdministratorsReimportTakesTheShippedAuthorization()

	/**
	 * A guard that cannot run still lets the upgrade finish, but never hands the instance's authorization to the shipped one.
	 *
	 * @return void
	 */
	public function testAGuardThatCannotRunKeepsTheInstanceAuthorization(): void {
		$live = [
			'title' => 'T',
			'authorization' => ['read' => ['staff']],
			'properties' => [
				'bsn' => ['type' => 'string', 'authorization' => ['read' => ['staff']]],
				'name' => ['type' => 'string'],
			],
		];
		$incoming = [
			'title' => 'T2',
			'authorization' => ['read' => ['authenticated']],
			'properties' => [
				'bsn' => ['type' => 'string', 'authorization' => ['read' => ['authenticated']]],
				'name' => ['type' => 'string', 'authorization' => ['read' => ['authenticated']]],
				'added' => ['type' => 'string', 'authorization' => ['read' => ['shipped']]],
			],
		];

		$result = $this->guard(baseline: null, readFails: true)->guardUpgrade(upgrade: new SchemaUpgrade(slug: 'person', live: $live, incoming: new ShippedDefinition(definition: $incoming, app: 'dossiq', appVersion: '1.3.0')));

		$this->assertFalse($result['guarded']);
		$this->assertNull($result['baseline']);
		$this->assertSame('T2', $result['definition']['title'], 'the rest of the upgrade still lands');
		$this->assertSame(['read' => ['staff']], $result['definition']['authorization']);
		$this->assertSame(['read' => ['staff']], $result['definition']['properties']['bsn']['authorization']);
		$this->assertArrayNotHasKey('authorization', $result['definition']['properties']['name']);
		$this->assertSame(['read' => ['shipped']], $result['definition']['properties']['added']['authorization'], 'a property the instance lacks brings its shipped block');
	}//end testAGuardThatCannotRunKeepsTheInstanceAuthorization()

	/**
	 * An authorization block taken because only the app changed it is on the audit trail.
	 *
	 * @return void
	 */
	public function testAnAuthorizationBlockTakenFromTheAppIsAudited(): void {
		$block = ['read' => ['authenticated']];
		$result = $this->guard(baseline: ['authorization' => $block])->guardUpgrade(upgrade: new SchemaUpgrade(slug: 'portalAccount', live: ['authorization' => $block], incoming: new ShippedDefinition(definition: ['authorization' => ['read' => ['portaliq-medewerkers']]], app: 'portaliq', appVersion: '0.98.0')));

		$this->assertSame(['read' => ['portaliq-medewerkers']], $result['definition']['authorization']);
		$this->assertSame([ShippedConfigurationGuard::ACTION_DECIDED], $this->actions);
	}//end testAnAuthorizationBlockTakenFromTheAppIsAudited()

	/**
	 * A guarded annotation the instance changed survives, one the app changed lands.
	 *
	 * @return void
	 */
	public function testAnAnnotationChangedLocallySurvivesAndOneChangedUpstreamLands(): void {
		$baseline = ['properties' => [], 'configuration' => ['x-openregister-quota' => ['perOrganisation' => 5], 'x-openregister-list' => ['columns' => ['a']]]];
		$live = ['properties' => [], 'configuration' => ['x-openregister-quota' => ['perOrganisation' => 9], 'x-openregister-list' => ['columns' => ['a']]]];
		$incoming = ['properties' => [], 'configuration' => ['x-openregister-quota' => ['perOrganisation' => 5], 'x-openregister-list' => ['columns' => ['a', 'b']]]];

		$result = $this->guard(baseline: $baseline)->guardUpgrade(upgrade: new SchemaUpgrade(slug: 'zaak', live: $live, incoming: new ShippedDefinition(definition: $incoming, app: 'dossiq', appVersion: '1.3.0')));

		$this->assertTrue($result['guarded']);
		$this->assertSame(9, $result['definition']['configuration']['x-openregister-quota']['perOrganisation'], 'the local quota is kept');
		$this->assertSame(['a', 'b'], $result['definition']['configuration']['x-openregister-list']['columns'], 'the shipped columns land');
	}//end testAnAnnotationChangedLocallySurvivesAndOneChangedUpstreamLands()

	/**
	 * 🔴 A baseline recorded before annotations were guarded does not freeze them.
	 *
	 * Without the seed, every annotation would read as a local addition and the
	 * app's change as a conflict, so no annotation update would land again.
	 *
	 * @return void
	 */
	public function testABaselineWithoutAnnotationsLetsTheShippedAnnotationLand(): void {
		$baseline = ['properties' => ['a' => ['type' => 'string']]];
		$live = ['properties' => ['a' => ['type' => 'string']], 'configuration' => ['x-openregister-quota' => ['perOrganisation' => 5]]];
		$incoming = ['properties' => ['a' => ['type' => 'string']], 'configuration' => ['x-openregister-quota' => ['perOrganisation' => 7]]];

		$result = $this->guard(baseline: $baseline)->guardUpgrade(upgrade: new SchemaUpgrade(slug: 'zaak', live: $live, incoming: new ShippedDefinition(definition: $incoming, app: 'dossiq', appVersion: '1.3.0')));

		$this->assertSame(7, $result['definition']['configuration']['x-openregister-quota']['perOrganisation']);
		$this->assertSame([], $result['conflicts']);
		$this->assertSame(['perOrganisation' => 7], $result['baseline']['configuration']['x-openregister-quota'], 'from now on the baseline is real');
	}//end testABaselineWithoutAnnotationsLetsTheShippedAnnotationLand()

	/**
	 * The report and the reset preview read an old baseline the same way: nothing diverged.
	 *
	 * @return void
	 */
	public function testAnOldBaselineReportsNoAnnotationDivergenceAndRefusesTheirReset(): void {
		$baseline = ['properties' => []];
		$live = ['properties' => [], 'configuration' => ['x-openregister-quota' => ['perOrganisation' => 5]]];
		$guard = $this->guard(baseline: $baseline);

		$this->assertSame([], $guard->divergenceFor(slug: 'zaak', live: $live)['divergences']);
		$preview = $this->lastResets->previewPartReset(request: new ResetRequest(slug: 'zaak', live: $live, path: 'configuration.x-openregister-quota.perOrganisation'));
		$this->assertFalse($preview['applicable'], 'an annotation the instance never changed is not removed by a reset');
	}//end testAnOldBaselineReportsNoAnnotationDivergenceAndRefusesTheirReset()
}//end class
