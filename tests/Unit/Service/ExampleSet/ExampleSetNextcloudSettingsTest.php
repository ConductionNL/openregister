<?php

/**
 * Tests for the fixed list of Nextcloud-shipped settings the set's own file may
 * write, through the real catalogue, installer and remover: the first-run
 * wizard and a weather location for every account of the set.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Kernel\Contracts\ExampleSetInstallInput;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetException;

/**
 * @covers \OCA\OpenRegister\Service\ExampleSet\ExampleSetUserPreferences
 * @covers \OCA\OpenRegister\Service\ExampleSet\ExampleSetInstaller
 * @covers \OCA\OpenRegister\Service\ExampleSet\ExampleSetRemover
 * @covers \OCA\OpenRegister\Service\ExampleSet\ExampleSetCatalogue
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetAppConfig
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetChanges
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFiles
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetOwnFilesAccount
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetInstance
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetOrganisationCreator
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetOrder
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetPeople
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetPrerequisites
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetRecord
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetValues
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetEngineKinds
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetEngineRows
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetRowObjects
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentInstall
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetDateRefusals
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetTasks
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
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetTalkConversations
 * @uses \OCA\OpenRegister\Notifications\Service\ExampleSet\ExampleSetTimelineEntries
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetWatchers
 * @uses \OCA\OpenRegister\Service\WriteCause
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetAccessLinks
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFlowRuns
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetGrants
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
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetLinkRowKinds
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetMadeEntry
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetNewAccount
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetOwnRowKinds
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetPeopleRun
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetRecordPart
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetRecordedObject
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
 * @uses \OCA\OpenRegister\Service\ExampleSet\UserPreferenceKey
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetFollowedEntry
 * @covers \OCA\OpenRegister\Service\ExampleSet\ExampleSetCastShape
 * @covers \OCA\OpenRegister\Service\ExampleSet\ExampleSetConfigShape
 * @covers \OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentFile
 * @covers \OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentShape
 * @uses   \OCA\OpenRegister\Event\ExampleSetInstalledEvent
 * @uses   \OCA\OpenRegister\Kernel\Contracts\ExampleSetInstallInput
 * @uses \OCA\OpenRegister\Service\ExampleSet\ExampleSetDeclaredPreference
 * @covers \OCA\OpenRegister\Service\ExampleSet\ExampleSetNextcloudSettings
 * @covers \OCA\OpenRegister\Service\ExampleSet\ExampleSetConfigStore
 */
class ExampleSetNextcloudSettingsTest extends ExampleSetTestCase {

	/**
	 * The cast file with the given app config and preferences as OpenRegister's own declarations.
	 *
	 * @param array<int, array<string, mixed>> $appConfig   The app config entries.
	 * @param array<int, array<string, mixed>> $preferences The user preference entries.
	 *
	 * @return void
	 */
	private function setFile(array $appConfig, array $preferences = []): void {
		$this->app(app: 'openregister', fragment: $this->castFile() + ['appConfig' => $appConfig, 'userPreferences' => $preferences]);
	}

	/**
	 * @return array<string, mixed> The install report.
	 */
	private function install(): array {
		return $this->installer->install(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));
	}

	/**
	 * @spec openspec/changes/example-set-nextcloud-settings/specs/example-sets/spec.md#requirement-the-sets-own-file-may-set-a-fixed-list-of-nextclouds-own-settings-req-exs-029
	 */
	public function testTheFirstRunWizardIsTurnedOffAndBackOn(): void {
		$this->setFile(appConfig: [['app' => 'firstrunwizard', 'key' => 'wizard_enabled', 'value' => false]]);

		$report = $this->install();

		$this->assertTrue($report['ok'], (string) json_encode($report));
		$this->assertSame('0', $this->appValues['firstrunwizard']['wizard_enabled']);
		$this->assertSame('bool', $this->appTypes['firstrunwizard']['wizard_enabled']);
		$this->assertSame(['firstrunwizard/wizard_enabled' => 'created'], $report['appConfig']);

		$again = $this->install();
		$this->assertSame(['firstrunwizard/wizard_enabled' => 'kept'], $again['appConfig'], 'a second install writes nothing');

		$removed = $this->remover->remove(set: 'demo');
		$this->assertSame([], $removed['failed']);
		$this->assertArrayNotHasKey('wizard_enabled', ($this->appValues['firstrunwizard'] ?? []));
	}

	/**
	 * @spec openspec/changes/example-set-nextcloud-settings/specs/example-sets/spec.md#requirement-the-sets-own-file-may-set-a-fixed-list-of-nextclouds-own-settings-req-exs-029
	 */
	public function testAnotherFragmentIsRefused(): void {
		$this->app(app: 'openregister', fragment: $this->castFile());
		$this->app(app: 'alpha', fragment: ['appConfig' => [['app' => 'firstrunwizard', 'key' => 'wizard_enabled', 'value' => false]]]);

		$this->expectException(ExampleSetException::class);
		$this->expectExceptionMessage('app config 0 is for "firstrunwizard"; a fragment sets only its own app\'s config.');
		$this->catalogue->gather(set: 'demo');
	}

	/**
	 * @spec openspec/changes/example-set-nextcloud-settings/specs/example-sets/spec.md#requirement-the-sets-own-file-may-set-a-fixed-list-of-nextclouds-own-settings-req-exs-029
	 */
	public function testAKeyOffTheListIsRefused(): void {
		$this->setFile(appConfig: [['app' => 'theming', 'key' => 'name', 'value' => 'Demo']]);

		$this->expectException(ExampleSetException::class);
		$this->expectExceptionMessage('app config 0 is for "theming"; a fragment sets only its own app\'s config.');
		$this->catalogue->gather(set: 'demo');
	}

	/**
	 * @spec openspec/changes/example-set-nextcloud-settings/specs/example-sets/spec.md#requirement-a-user-preference-may-be-for-every-account-of-the-set-req-exs-030
	 * @spec openspec/changes/example-set-nextcloud-settings/specs/example-sets/spec.md#requirement-the-sets-own-file-may-set-a-fixed-list-of-nextclouds-own-settings-req-exs-029
	 */
	public function testEveryoneExpandsToTheSetsAccounts(): void {
		$this->setFile(appConfig: [], preferences: [['app' => 'weather_status', 'key' => 'lat', 'value' => '51.8133', 'everyone' => true]]);

		$report = $this->install();

		$this->assertTrue($report['ok'], (string) json_encode($report));
		$this->assertSame('51.8133', $this->userValues['sanne.devries']['weather_status']['lat']);
		$this->assertSame('51.8133', $this->userValues['esra.demir']['weather_status']['lat']);
		$this->assertSame(
			['weather_status/sanne.devries/lat' => 'created', 'weather_status/esra.demir/lat' => 'created'],
			$report['userPreferences']
		);

		$again = $this->install();
		$this->assertSame(['kept', 'kept'], array_values($again['userPreferences']), 'a second install writes nothing');

		$removed = $this->remover->remove(set: 'demo');
		$this->assertSame([], $removed['failed']);
		$this->assertSame(2, $removed['removed']['user preferences']);
	}
}
