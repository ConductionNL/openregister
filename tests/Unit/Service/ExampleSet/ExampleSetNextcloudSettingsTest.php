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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetUserPreferences::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetInstaller::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemover::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAppConfig::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChanges::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFiles::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetOwnFilesAccount::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetInstance::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetOrganisationCreator::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetOrder::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeople::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPrerequisites::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRecord::class)]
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
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetTalkConversations::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\ExampleSet\ExampleSetTimelineEntries::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetWatchers::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAccessLinks::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFlowRuns::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetGrants::class)]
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
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeopleRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRecordPart::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRecordedObject::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemovalRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverObjects::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverRows::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverSettings::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRestorePart::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRowInstall::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetVouchedAccounts::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetWorkRowKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetWrittenValue::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\FragmentDeclarations::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\FragmentOrdering::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\FragmentPart::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\RecordLedger::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\RowInstallRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\UserPreferenceKey::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFollowedEntry::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetCastShape::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetConfigShape::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentFile::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentShape::class)]
#[UsesClass(\OCA\OpenRegister\Event\ExampleSetInstalledEvent::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ExampleSetInstallInput::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetDeclaredPreference::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetNextcloudSettings::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetConfigStore::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeResolver::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeTarget::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetConfigKey::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetConfigValue::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetEntryMark::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetEventIcs::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetLetGo::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeoplePlan::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeopleRefusals::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeopleRemoval::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetSecretFollow::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetSeedShape::class)]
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

	/**
	 * @spec openspec/changes/zuiddrecht-set-names-and-language/specs/example-sets/spec.md#requirement-the-sets-own-file-may-set-a-fixed-list-of-nextclouds-own-settings-req-exs-029
	 */
	public function testEveryoneInTheSetReadsTheWorkplaceInTheLanguageTheSetNames(): void {
		$this->setFile(appConfig: [], preferences: [
			['app' => 'core', 'key' => 'lang', 'value' => 'nl', 'everyone' => true],
			['app' => 'core', 'key' => 'locale', 'value' => 'nl_NL', 'everyone' => true],
		]);

		$report = $this->install();

		$this->assertTrue($report['ok'], (string) json_encode($report));
		foreach (['sanne.devries', 'esra.demir'] as $uid) {
			$this->assertSame('nl', $this->userValues[$uid]['core']['lang'], $uid);
			$this->assertSame('nl_NL', $this->userValues[$uid]['core']['locale'], $uid);
		}

		$removed = $this->remover->remove(set: 'demo');
		$this->assertSame([], $removed['failed']);
		$this->assertSame(4, $removed['removed']['user preferences']);
	}

	/**
	 * @spec openspec/changes/zuiddrecht-set-names-and-language/specs/example-sets/spec.md#requirement-the-sets-own-file-may-set-a-fixed-list-of-nextclouds-own-settings-req-exs-029
	 */
	public function testAnotherKeyOfTheCoreAppIsRefused(): void {
		$this->setFile(appConfig: [], preferences: [['app' => 'core', 'key' => 'timezone', 'value' => 'UTC', 'everyone' => true]]);

		$this->expectException(ExampleSetException::class);
		$this->expectExceptionMessage('user preference 0 is for "core"; a fragment sets only its own app\'s preferences.');
		$this->catalogue->gather(set: 'demo');
	}
}
