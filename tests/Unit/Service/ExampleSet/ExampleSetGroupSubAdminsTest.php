<?php

/**
 * Tests for a group's sub-admins from the cast: made on install, proved,
 * kept on a second install and taken away on remove.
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

/**
 * @covers \OCA\OpenRegister\Service\ExampleSet\ExampleSetPeople
 * @covers \OCA\OpenRegister\Service\ExampleSet\ExampleSetRemover
 * @covers \OCA\OpenRegister\Service\ExampleSet\ExampleSetRecord
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetAppConfig
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetAppointments
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetArchival
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetAuditEntries
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetCasePlans
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetCatalogue
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetChanges
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetCollectivesPages
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetDeckCards
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetEmailLinks
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetEngineKinds
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetEngineRows
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetRowObjects
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentInstall
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetDateRefusals
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetExportRuns
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFiles
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetOwnFilesAccount
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFlows
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetInstaller
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetInstance
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetOrganisationCreator
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetLock
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetNotes
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetOrder
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetParties
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetPrerequisites
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetReadStates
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
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetCastShape
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetConfigShape
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentFile
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentShape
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
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentCheck
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentRows
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentWrite
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetHistoryRowKinds
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetInstallRequest
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetInstallRun
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetInstallerObjects
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetInstallerSetup
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetInstallerWriters
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetLinkRowKinds
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetNewAccount
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetOwnRowKinds
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetPeopleRun
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetRecordPart
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetRemovalRun
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverObjects
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverRows
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverSettings
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetRestorePart
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetRowInstall
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetVouchedAccounts
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetWorkRowKinds
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetWrittenValue
 * @uses \OCA\OpenRegister\Service\ExampleSet\FragmentDeclarations
 * @uses \OCA\OpenRegister\Service\ExampleSet\FragmentOrdering
 * @uses \OCA\OpenRegister\Service\ExampleSet\FragmentPart
 * @uses \OCA\OpenRegister\Service\ExampleSet\RecordLedger
 * @uses \OCA\OpenRegister\Service\ExampleSet\RowInstallRun
 * @uses   \OCA\OpenRegister\Kernel\Contracts\ExampleSetInstallInput
 * @uses   \OCA\OpenRegister\Event\ExampleSetInstalledEvent
 */
class ExampleSetGroupSubAdminsTest extends ExampleSetTestCase {

	/**
	 * A fragment group naming Sanne as its sub-admin, Esra as its member.
	 *
	 * @param array<int, string> $subAdmins The cast keys named as sub-admins.
	 *
	 * @return void
	 */
	private function handlers(array $subAdmins): void {
		$this->app(app: 'openregister', fragment: $this->castFile());
		$this->app(
			app: 'cases',
			fragment: ['groups' => [['group' => 'cases-handlers', 'members' => ['esra'], 'subAdmins' => $subAdmins]]]
		);
	}//end handlers()

	/**
	 * Install makes the sub-admin without making them a member; a second install keeps it; remove takes it away.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-group-may-name-its-sub-admins-from-the-cast
	 */
	public function testASubAdminIsMadeKeptAndTakenAway(): void {
		$this->handlers(subAdmins: ['sanne']);

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));
		$this->assertTrue($report['ok'], (string) json_encode($report));
		$this->assertSame(['cases-handlers / sanne.devries' => 'created'], $report['subAdmins']);
		$this->assertSame(['sanne.devries'], $this->accounts->subAdmins['cases-handlers']);
		$this->assertSame(['esra.demir'], $this->accounts->groups['cases-handlers'], 'a sub-admin is not made a member');

		$again = $this->installer->install(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));
		$this->assertSame(['cases-handlers / sanne.devries' => 'kept'], $again['subAdmins']);
		$this->assertSame(['sanne.devries'], $this->accounts->subAdmins['cases-handlers']);

		$removed = $this->remover->remove(set: 'demo');
		$this->assertSame([], $removed['failed']);
		$this->assertSame([], $this->accounts->subAdmins['cases-handlers']);
	}//end testASubAdminIsMadeKeptAndTakenAway()

	/**
	 * A sub-admin that is no cast person with an account refuses the set before anything is written.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-group-may-name-its-sub-admins-from-the-cast
	 */
	public function testAnUnknownSubAdminRefusesTheSet(): void {
		$this->handlers(subAdmins: ['nobody']);

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));

		$this->assertContains('group "cases-handlers": sub-admin "nobody" is not a cast person with an account', $report['refusals']);
		$this->assertSame(0, $this->accounts->userCreates);
		$this->assertSame([], $this->accounts->subAdmins);
	}//end testAnUnknownSubAdminRefusesTheSet()

	/**
	 * A membership or sub-admin the directory refuses is dropped with its reason, and nothing is added.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-group-may-name-its-sub-admins-from-the-cast
	 */
	public function testARefusedMembershipAndSubAdminAreDroppedWithTheirReason(): void {
		$this->handlers(subAdmins: ['sanne']);
		$this->accounts->refuseAdds = true;

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));

		$this->assertContains('membership cases-handlers / esra.demir: the group or the account is not there', $report['dropped']);
		$this->assertContains('sub-admin cases-handlers / sanne.devries: the group or the account is not there', $report['dropped']);
		$this->assertSame([], ($this->accounts->groups['cases-handlers'] ?? []));
		$this->assertSame([], ($this->accounts->subAdmins['cases-handlers'] ?? []));
		$this->assertNotSame('created', $report['memberships']['cases-handlers / esra.demir']);
		$this->assertNotSame('created', $report['subAdmins']['cases-handlers / sanne.devries']);
	}//end testARefusedMembershipAndSubAdminAreDroppedWithTheirReason()

	/**
	 * A sub-admin on a group that exists and the set did not create is skipped, not granted:
	 * the rest of the set installs and the skipped grant is named under `missing` (decided
	 * 8 Dec 2026; refusing the whole set left dossiq's KvK set uninstallable).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-group-may-name-its-sub-admins-from-the-cast
	 */
	public function testASubAdminOnAGroupTheSetDidNotCreateIsSkipped(): void {
		$this->handlers(subAdmins: ['sanne']);
		$this->accounts->groups['cases-handlers'] = ['someone'];

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));

		$this->assertSame(expected: [], actual: $report['refusals']);
		$this->assertSame(expected: [], actual: ($this->accounts->subAdmins['cases-handlers'] ?? []));
		$this->assertSame(expected: 'skipped', actual: $report['subAdmins']['cases-handlers / sanne.devries']);
		$this->assertContains(
			needle: 'sub-admin cases-handlers / sanne.devries: not granted, the group exists and this set did not create it',
			haystack: $report['missing']
		);
		$this->assertSame(expected: 'created', actual: $report['memberships']['cases-handlers / esra.demir']);
		$this->assertFalse(condition: $report['ok']);
	}//end testASubAdminOnAGroupTheSetDidNotCreateIsSkipped()

	/**
	 * A skipped grant is recorded once, however often the set is installed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-group-may-name-its-sub-admins-from-the-cast
	 */
	public function testASkippedGrantIsRecordedOnce(): void {
		$this->handlers(subAdmins: ['sanne']);
		$this->accounts->groups['cases-handlers'] = ['someone'];

		$this->installer->install(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));
		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));

		$missing = array_filter($report['missing'], static fn (string $line): bool => str_starts_with($line, 'sub-admin cases-handlers'));
		$this->assertCount(expectedCount: 1, haystack: $missing);
	}//end testASkippedGrantIsRecordedOnce()

	/**
	 * Members are still added to a fragment group that exists before the set runs.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	public function testMembersJoinAGroupThatExistedBeforeTheSet(): void {
		$this->handlers(subAdmins: []);
		$this->accounts->groups['cases-handlers'] = ['someone'];

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));

		$this->assertTrue(condition: $report['ok'], message: (string) json_encode($report));
		$this->assertSame(expected: 'created', actual: $report['memberships']['cases-handlers / esra.demir']);
		$this->assertContains(needle: 'esra.demir', haystack: $this->accounts->groups['cases-handlers']);
	}//end testMembersJoinAGroupThatExistedBeforeTheSet()
}//end class
