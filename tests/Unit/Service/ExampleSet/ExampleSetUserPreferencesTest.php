<?php

/**
 * Tests for the per-user preferences a fragment declares, through the real
 * catalogue, installer and remover: the demo staff's tour state in dossiq.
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
use OCA\OpenRegister\Service\ExampleSet\ExampleSetException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetUserPreferences::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetInstaller::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemover::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeopleRemoval::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAppConfig::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChanges::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeTarget::class)]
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
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAccessLinkMint::class)]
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
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeResolver::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetEventIcs::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetLetGo::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeoplePlan::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeopleRefusals::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetSeedShape::class)]
class ExampleSetUserPreferencesTest extends ExampleSetTestCase {
	private const KEY = 'pref_walkthrough_completed_version';

	protected function setUp(): void {
		parent::setUp();
		$this->app(app: 'openregister', fragment: $this->castFile());
	}

	/**
	 * A fragment of app alpha with the given preferences and one service account.
	 *
	 * @param array<int, array<string, mixed>> $preferences The declared preferences.
	 *
	 * @return void
	 */
	private function alpha(array $preferences): void {
		$this->app(app: 'alpha', fragment: [
			'serviceAccounts' => [['key' => 'background', 'uid' => 'demo_background']],
			'userPreferences' => $preferences,
		]);
	}

	/**
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-set-its-own-apps-preferences-for-the-sets-own-accounts-req-exs-024
	 */
	public function testTheStaffSkipTheTourAndRemoveTakesTheValuesAway(): void {
		$this->alpha(preferences: [
			['user' => '{{cast:esra.uid}}', 'key' => self::KEY, 'value' => '1.2.0'],
			['user' => '{{account:background.uid}}', 'app' => 'alpha', 'key' => self::KEY, 'value' => '1.2.0'],
		]);

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));

		$this->assertTrue($report['ok'], (string) json_encode($report));
		$this->assertSame('1.2.0', $this->userValues['esra.demir']['alpha'][self::KEY]);
		$this->assertSame('1.2.0', $this->userValues['demo_background']['alpha'][self::KEY]);
		$this->assertSame(
			['alpha/esra.demir/'.self::KEY => 'created', 'alpha/demo_background/'.self::KEY => 'created'],
			$report['userPreferences']
		);

		$again = $this->installer->install(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));
		$this->assertTrue($again['ok']);
		$this->assertSame(['kept', 'kept'], array_values($again['userPreferences']), 'a second install writes nothing');

		$removed = $this->remover->remove(set: 'demo');
		$this->assertSame([], $removed['failed']);
		$this->assertSame(2, $removed['removed']['user preferences']);
		$this->assertSame([], $this->userValues['esra.demir']['alpha']);
		$this->assertSame([], $this->config, 'the record is gone');
	}

	/**
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-set-its-own-apps-preferences-for-the-sets-own-accounts-req-exs-024
	 */
	public function testAnAdoptedAccountGetsItsOwnValueBackUnlessItChangedSince(): void {
		$this->accounts->users['sanne.devries'] = ['displayName' => 'Sanne', 'email' => '', 'password' => 'theirs'];
		$this->accounts->users['esra.demir']    = ['displayName' => 'Esra', 'email' => '', 'password' => 'theirs'];
		$this->userValues['sanne.devries']['alpha'][self::KEY] = '0.9.0';
		$this->userValues['esra.demir']['alpha'][self::KEY]    = '0.9.0';
		$this->alpha(preferences: [
			['user' => '{{cast:sanne.uid}}', 'key' => self::KEY, 'value' => '1.2.0'],
			['user' => '{{cast:esra.uid}}', 'key' => self::KEY, 'value' => '1.2.0'],
		]);
		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), adopt: ['sanne.devries', 'esra.demir'], today: $this->today()));
		$this->assertTrue($report['ok'], (string) json_encode($report));
		$this->assertSame('1.2.0', $this->userValues['sanne.devries']['alpha'][self::KEY]);

		$this->userValues['esra.demir']['alpha'][self::KEY] = '1.3.0';
		$removed = $this->remover->remove(set: 'demo');

		$this->assertSame('0.9.0', $this->userValues['sanne.devries']['alpha'][self::KEY], 'the old value comes back');
		$this->assertSame('1.3.0', $this->userValues['esra.demir']['alpha'][self::KEY], 'a value changed since stays');
		$this->assertContains('user preference alpha/esra.demir/'.self::KEY.', which somebody changed after the install', $removed['left']);
	}

	/**
	 * An account outside the set, an administrator outside the cast and a secret key are refused before any write.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-set-its-own-apps-preferences-for-the-sets-own-accounts-req-exs-024
	 */
	public function testAnAccountTheSetDoesNotOwnAnAdministratorOutsideTheCastAndASecretAreRefusedBeforeAnyWrite(): void {
		$this->accounts->users['someone'] = ['displayName' => 'Someone', 'email' => '', 'password' => 'x'];
		$this->accounts->users['admin']   = ['displayName' => 'Admin', 'email' => '', 'password' => 'x'];
		$this->accounts->groups['admin']  = ['admin'];
		$this->alpha(preferences: [
			['user' => 'someone', 'key' => self::KEY, 'value' => '1.2.0'],
			['user' => 'admin', 'key' => self::KEY, 'value' => '1.2.0'],
			['user' => '{{cast:esra.uid}}', 'key' => 'api_token', 'value' => 'abc'],
		]);

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));

		$where  = 'alpha/lib/Settings/example-sets/demo.json: user preference ';
		$admins = 'account "admin" is one of Nextcloud\'s administrators and not in the set\'s cast; an example set never changes their preferences';
		$this->assertSame(
			[
				$where.'"'.self::KEY.'": account "someone" is not one the set creates or adopts',
				$where.'"'.self::KEY.'": '.$admins,
				$where.'"api_token": user preference alpha api_token holds a secret; a set never writes one',
			],
			array_values(array_filter($report['refusals'], static fn (string $line): bool => str_contains($line, 'user preference')))
		);
		$this->assertSame([], $this->userValues);
		$this->assertSame(0, $this->accounts->userCreates);
	}

	/**
	 * An administrator the cast declares, here adopted, gets the preference and stays the only administrator.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-set-its-own-apps-preferences-for-the-sets-own-accounts-req-exs-024
	 */
	public function testAnAdministratorTheCastDeclaresGetsThePreference(): void {
		$this->accounts->users['sanne.devries'] = ['displayName' => 'Sanne', 'email' => '', 'password' => 'theirs'];
		$this->accounts->groups['admin']        = ['sanne.devries'];
		$this->alpha(preferences: [['user' => '{{cast:sanne.uid}}', 'key' => self::KEY, 'value' => '1.2.0']]);

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), adopt: ['sanne.devries'], today: $this->today()));

		$this->assertTrue($report['ok'], (string) json_encode($report));
		$this->assertSame('1.2.0', $this->userValues['sanne.devries']['alpha'][self::KEY]);
		$this->assertSame(['sanne.devries'], $this->accounts->groups['admin'], 'the set adds and removes no administrator');
	}

	/**
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-set-its-own-apps-preferences-for-the-sets-own-accounts-req-exs-024
	 */
	public function testAKeyNextcloudKeepsAsSensitiveIsRefused(): void {
		$this->accounts->users['esra.demir'] = ['displayName' => 'Esra', 'email' => '', 'password' => 'theirs'];
		$this->userValues['esra.demir']['alpha']['remote_link']          = 'x';
		$this->sensitiveUserValues['esra.demir']['alpha']['remote_link'] = true;
		$this->alpha(preferences: [['user' => '{{cast:esra.uid}}', 'key' => 'remote_link', 'value' => 'y']]);

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), adopt: ['esra.demir'], today: $this->today()));

		$this->assertSame(['alpha/lib/Settings/example-sets/demo.json: user preference "remote_link": user preference alpha remote_link holds a secret; a set never writes one'], $report['refusals']);
		$this->assertSame('x', $this->userValues['esra.demir']['alpha']['remote_link']);
	}

	/**
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-set-its-own-apps-preferences-for-the-sets-own-accounts-req-exs-024
	 */
	public function testAPreferenceOfAnotherAppRefusesTheSet(): void {
		$this->alpha(preferences: [['user' => '{{cast:esra.uid}}', 'app' => 'beta', 'key' => self::KEY, 'value' => '1.2.0']]);

		$this->expectException(ExampleSetException::class);
		$this->expectExceptionMessage('a fragment sets only its own app\'s preferences');
		$this->catalogue->gather(set: 'demo');
	}
}
