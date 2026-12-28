<?php

/**
 * Unit tests for the audit settings section.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Settings;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\AdministrativeRetentionPeriod;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\Compliance\AuditSettingsInterface;
use OCA\OpenRegister\Service\Settings\AuditSettingsSection;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The `audit` settings block: read, validated retention and stored groups.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-read-entries-are-shown-only-to-the-groups-named-for-them
 */
class AuditSettingsSectionTest extends TestCase {
	/** @var IAppConfig&MockObject */
	private IAppConfig $appConfig;

	protected function setUp(): void {
		parent::setUp();
		$this->appConfig = $this->createMock(IAppConfig::class);
	}

	public function testReadReturnsTheGroupsAndTheStoredRetention(): void {
		$this->appConfig->method('getValueString')->willReturnMap([
			[AppIdentity::APP_ID, AuditSettingsInterface::READ_EVENTS_VISIBLE_TO_KEY, '[]', false, '["auditors"]'],
			[AppIdentity::APP_ID, AdministrativeRetentionPeriod::CONFIG_KEY, AdministrativeRetentionPeriod::DEFAULT_PERIOD, false, 'P7Y'],
		]);
		$audit = $this->createMock(AuditSettingsInterface::class);
		$audit->expects($this->once())->method('readEventGroups')->with('["auditors"]')->willReturn(['auditors']);

		$read = (new AuditSettingsSection(appConfig: $this->appConfig, auditSettings: $audit))->read();

		$this->assertSame(['readEventsVisibleTo' => ['auditors'], 'administrativeRetention' => 'P7Y'], $read);
	}

	public function testReadWithoutAnAuditModuleShowsNoGroups(): void {
		$this->appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default): string => $default
		);

		$read = (new AuditSettingsSection(appConfig: $this->appConfig))->read();

		$this->assertSame([], $read['readEventsVisibleTo']);
		$this->assertSame(AdministrativeRetentionPeriod::DEFAULT_PERIOD, $read['administrativeRetention']);
	}

	public function testSubmittedRetentionIsTrimmedAndValidated(): void {
		$section = new AuditSettingsSection(appConfig: $this->appConfig);

		$this->assertSame('P5Y', $section->submittedRetention(audit: ['administrativeRetention' => ' P5Y ']));
	}

	public function testNoRetentionInTheSaveGivesNull(): void {
		$section = new AuditSettingsSection(appConfig: $this->appConfig);

		$this->assertNull($section->submittedRetention(audit: null));
		$this->assertNull($section->submittedRetention(audit: ['readEventsVisibleTo' => []]));
		$this->assertNull($section->submittedRetention(audit: ['administrativeRetention' => null]));
	}

	public function testANonTextRetentionIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);

		(new AuditSettingsSection(appConfig: $this->appConfig))->submittedRetention(audit: ['administrativeRetention' => 10]);
	}

	public function testAMalformedRetentionIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);

		(new AuditSettingsSection(appConfig: $this->appConfig))->submittedRetention(audit: ['administrativeRetention' => 'ten years']);
	}

	public function testStoreRetentionWritesThePeriod(): void {
		$this->appConfig->expects($this->once())->method('setValueString')
			->with(AppIdentity::APP_ID, AdministrativeRetentionPeriod::CONFIG_KEY, 'P3Y');

		(new AuditSettingsSection(appConfig: $this->appConfig))->storeRetention(period: 'P3Y');
	}

	public function testStoreRetentionOfNullWritesNothing(): void {
		$this->appConfig->expects($this->never())->method('setValueString');

		(new AuditSettingsSection(appConfig: $this->appConfig))->storeRetention(period: null);
	}

	public function testStoreReadEventGroupsKeepsEachNamedGroupOnce(): void {
		$this->appConfig->expects($this->once())->method('setValueString')
			->with(AppIdentity::APP_ID, AuditSettingsInterface::READ_EVENTS_VISIBLE_TO_KEY, '["auditors","dpo"]');

		(new AuditSettingsSection(appConfig: $this->appConfig))->storeReadEventGroups(
			audit: ['readEventsVisibleTo' => [' auditors ', '', 7, 'dpo', 'auditors']]
		);
	}

	public function testABlockWithoutAGroupListLeavesTheStoredGroupsAlone(): void {
		$this->appConfig->expects($this->never())->method('setValueString');

		$section = new AuditSettingsSection(appConfig: $this->appConfig);
		$section->storeReadEventGroups(audit: ['administrativeRetention' => 'P1Y']);
		$section->storeReadEventGroups(audit: 'not a block');
	}
}
