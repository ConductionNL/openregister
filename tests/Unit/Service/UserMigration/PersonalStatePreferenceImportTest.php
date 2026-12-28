<?php

/**
 * A notification preference from an export is restored only under a known key, and never over the account's own setting.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\UserMigration
 *
 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\UserMigration;

use OCA\OpenRegister\Service\UserMigration\ImportReport;
use OCA\OpenRegister\Service\UserMigration\ImportTarget;
use OCA\OpenRegister\Service\UserMigration\PersonalStatePreferenceImport;
use OCA\OpenRegister\Service\UserMigration\PersonalStateReader;
use OCP\IConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * REQ-PUM-001: restoring notification preferences.
 */
#[CoversClass(\OCA\OpenRegister\Service\UserMigration\PersonalStatePreferenceImport::class)]
#[UsesClass(\OCA\OpenRegister\Service\UserMigration\ImportReport::class)]
#[UsesClass(\OCA\OpenRegister\Service\UserMigration\ImportTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\UserMigration\PreferenceKey::class)]
final class PersonalStatePreferenceImportTest extends TestCase {

	private ImportReport $report;

	protected function setUp(): void {
		$this->report = new ImportReport();
	}//end setUp()

	private function target(): ImportTarget {
		return new ImportTarget(userId: 'alice', report: $this->report);
	}//end target()

	public function testAPreferenceIsStoredCleaned(): void {
		$config = $this->createMock(IConfig::class);
		$config->method('getUserValue')->willReturn('');
		$config->expects($this->once())->method('setUserValue')->with(
			'alice',
			PersonalStateReader::PREFERENCES_APP,
			'notification_pref/zaak',
			'{"enabled":false,"channels":["mail","push"]}'
		);

		(new PersonalStatePreferenceImport(config: $config))->restorePreference(
			data: ['key' => 'notification_pref/zaak', 'value' => ['enabled' => 0, 'channels' => ['mail', '', 3, 'push'], 'extra' => 'x']],
			target: $this->target()
		);

		$this->assertSame([], $this->report->notRestored());
	}//end testAPreferenceIsStoredCleaned()

	public function testTheAccountsOwnSettingIsKept(): void {
		$config = $this->createMock(IConfig::class);
		$config->method('getUserValue')->willReturn('{"enabled":true}');
		$config->expects($this->never())->method('setUserValue');

		(new PersonalStatePreferenceImport(config: $config))->restorePreference(
			data: ['key' => 'notification_pref/zaak', 'value' => ['enabled' => false]],
			target: $this->target()
		);

		$this->assertSame(
			['notification preference "notification_pref/zaak": this account already has its own setting for it, which is kept'],
			$this->report->notRestored()
		);
	}//end testTheAccountsOwnSettingIsKept()

	public function testAnUnknownKeyIsSkipped(): void {
		$config = $this->createMock(IConfig::class);
		$config->expects($this->never())->method('setUserValue');

		(new PersonalStatePreferenceImport(config: $config))->restorePreference(
			data: ['key' => 'theme', 'value' => ['enabled' => true]],
			target: $this->target()
		);

		$this->assertSame(
			['notification preference "theme": it is not a notification preference this instance reads'],
			$this->report->notRestored()
		);
	}//end testAnUnknownKeyIsSkipped()

	public function testAValueThatIsNoObjectIsSkipped(): void {
		(new PersonalStatePreferenceImport(config: null))->restorePreference(
			data: ['key' => 'notification_pref/zaak', 'value' => 'on'],
			target: $this->target()
		);

		$this->assertCount(1, $this->report->notRestored());
	}//end testAValueThatIsNoObjectIsSkipped()

	public function testWithoutConfigNothingIsStored(): void {
		(new PersonalStatePreferenceImport(config: null))->restorePreference(
			data: ['key' => 'notification_pref/zaak', 'value' => ['enabled' => true]],
			target: $this->target()
		);

		$this->assertSame(
			['notification preference "notification_pref/zaak": preferences cannot be stored on this instance'],
			$this->report->notRestored()
		);
	}//end testWithoutConfigNothingIsStored()
}//end class
