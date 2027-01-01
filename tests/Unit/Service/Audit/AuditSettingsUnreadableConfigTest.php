<?php

/**
 * AuditSinkStatus and SecuritySettingRegistry answer their defaults when the app config cannot be read.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

use OCA\OpenRegister\Service\Audit\AuditSinkStatus;
use OCA\OpenRegister\Service\Audit\SecuritySettingRegistry;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(AuditSinkStatus::class)]
#[CoversClass(SecuritySettingRegistry::class)]
final class AuditSettingsUnreadableConfigTest extends TestCase {

	private function unreadable(): IAppConfig {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willThrowException(new RuntimeException('config table locked'));
		$config->method('getValueBool')->willThrowException(new RuntimeException('config table locked'));

		return $config;
	}

	public function testAnUnreadableSinkStatusReadsAsHealthyAndEmpty(): void {
		$this->assertSame(
			['healthy' => true, 'lastSuccessAt' => null, 'lastFailureAt' => null, 'lastError' => null, 'unshipped' => 0, 'acknowledgedAt' => null],
			(new AuditSinkStatus($this->unreadable()))->read()
		);
	}

	public function testAnUnreadableSettingSnapshotsAsItsDefault(): void {
		$snapshot = (new SecuritySettingRegistry($this->unreadable()))->snapshot();

		foreach (SecuritySettingRegistry::SETTINGS as $path => $setting) {
			$this->assertSame($setting['default'], $snapshot[$path], $path);
		}
	}
}
