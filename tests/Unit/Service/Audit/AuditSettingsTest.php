<?php

/**
 * AuditSettings answers through the announcer, the registry and the read-event parser.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Kernel\Contracts\Compliance\AuditSettingsInterface;
use OCA\OpenRegister\Service\Audit\AuditSettings;
use OCA\OpenRegister\Service\Audit\ReadEventVisibility;
use OCA\OpenRegister\Service\Audit\SecuritySettingAnnouncer;
use OCA\OpenRegister\Service\Audit\SecuritySettingRegistry;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

final class AuditSettingsTest extends TestCase {

	private function settings(?SecuritySettingAnnouncer $announcer = null): AuditSettings {
		return new AuditSettings(
			$announcer ?? $this->createMock(SecuritySettingAnnouncer::class),
			new SecuritySettingRegistry($this->createMock(IAppConfig::class))
		);
	}//end settings()

	public function testItIsTheAuditSettingsPort(): void {
		$this->assertInstanceOf(AuditSettingsInterface::class, $this->settings());
	}//end testItIsTheAuditSettingsPort()

	public function testTheSnapshotIsTheAnnouncers(): void {
		$announcer = $this->createMock(SecuritySettingAnnouncer::class);
		$announcer->expects($this->once())->method('snapshot')->willReturn(['rbac.enabled' => true]);

		$this->assertSame(['rbac.enabled' => true], $this->settings($announcer)->snapshot());
	}//end testTheSnapshotIsTheAnnouncers()

	public function testTheAnnouncementIsTheAnnouncersWithBothSnapshots(): void {
		$before    = ['rbac.enabled' => true];
		$after     = ['rbac.enabled' => false];
		$announcer = $this->createMock(SecuritySettingAnnouncer::class);
		$announcer->expects($this->once())->method('announce')->with($before, $after)->willReturn(3);

		$this->assertSame(3, $this->settings($announcer)->announce($before, $after));
	}//end testTheAnnouncementIsTheAnnouncersWithBothSnapshots()

	public function testSecretsAndLabelsAreTheRegistrys(): void {
		$registry = new SecuritySettingRegistry($this->createMock(IAppConfig::class));
		$settings = $this->settings();

		foreach (['llm.openaiConfig.apiKey', 'rbac.enabled', 'some.password', 'unknown.path'] as $path) {
			$this->assertSame($registry->isSecret(path: $path), $settings->isSecret($path), $path);
			$this->assertSame($registry->label(path: $path), $settings->label($path), $path);
		}

		$this->assertTrue($settings->isSecret('llm.openaiConfig.apiKey'));
		$this->assertSame('Access control', $settings->label('rbac.enabled'));
		$this->assertSame('unknown.path', $settings->label('unknown.path'));
	}//end testSecretsAndLabelsAreTheRegistrys()

	public function testReadEventGroupsAreParsedAsTheVisibilityCheckParsesThem(): void {
		$settings = $this->settings();

		foreach (['["auditors","", 3, "dpo"]', '[]', 'not json', '"auditors"'] as $raw) {
			$this->assertSame(ReadEventVisibility::groupsFrom(raw: $raw), $settings->readEventGroups($raw), $raw);
		}

		$this->assertSame(['auditors', 'dpo'], $settings->readEventGroups('["auditors","", 3, "dpo"]'));
	}//end testReadEventGroupsAreParsedAsTheVisibilityCheckParsesThem()

	public function testItReadsAssertsAndStoresTheDomainFloor(): void {
		$written = [];
		$config  = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default): string => $key === 'audit.domainRetentionFloor' ? 'P5Y' : ($key === 'audit.domainRetentionFloorReason' ? 'Privacy' : $default)
		);
		$config->method('setValueString')->willReturnCallback(
			static function (string $app, string $key, string $value) use (&$written): bool {
				$written[$key] = $value;
				return true;
			}
		);
		$settings = $this->settings();

		$this->assertSame(['period' => 'P5Y', 'reason' => 'Privacy'], $settings->domainFloor(appConfig: $config));

		$settings->storeDomainFloor(appConfig: $config, period: 'P3Y', reason: 'Shorter by decision');
		$this->assertSame(['audit.domainRetentionFloor' => 'P3Y', 'audit.domainRetentionFloorReason' => 'Shorter by decision'], $written);

		$this->expectException(\InvalidArgumentException::class);
		$settings->assertDomainFloorAllowed(period: 'P3Y', reason: '');
	}//end testItReadsAssertsAndStoresTheDomainFloor()
}//end class
