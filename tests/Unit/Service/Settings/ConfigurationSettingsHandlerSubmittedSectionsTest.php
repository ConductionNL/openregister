<?php

/**
 * ConfigurationSettingsHandler: the administrative audit retention and a malformed flow section on save.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Settings;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\AdministrativeRetentionPeriod;
use OCA\OpenRegister\Kernel\Contracts\Core\TenancyInterface;
use OCA\OpenRegister\Service\Settings\ConfigurationSettingsHandler;
use OCA\OpenRegister\Service\Settings\ConfigurationSettingsSupport;
use OCA\OpenRegister\Service\Settings\SettingsDirectory;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use OCA\OpenRegister\Service\Audit\AuditSettings;
use OCA\OpenRegister\Service\Audit\SecuritySettingAnnouncer;
use OCA\OpenRegister\Service\Audit\SecuritySettingRegistry;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Settings\ConfigurationSettingsHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Settings\SettingsDirectory::class)]
#[UsesClass(\OCA\OpenRegister\Service\Settings\ConfigurationSettingsSupport::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AdministrativeRetentionPeriod::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AdministrativeRetentionInterval::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditSettings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\SecuritySettingRegistry::class)]
class ConfigurationSettingsHandlerSubmittedSectionsTest extends TestCase {

	/**
	 * Store the submitted sections through the private writer.
	 *
	 * @param IAppConfig&MockObject $appConfig The app config
	 * @param array                 $data      The submitted settings
	 *
	 * @return void
	 */
	private function store(IAppConfig $appConfig, array $data): void {
		$handler = new ConfigurationSettingsHandler(
			$appConfig,
			new SettingsDirectory(
				$this->createMock(IGroupManager::class),
				$this->createMock(IUserManager::class),
				$this->createMock(TenancyInterface::class)
			),
			new ConfigurationSettingsSupport(
				$this->createMock(LoggerInterface::class),
				$this->createMock(IAppManager::class),
				new AuditSettings($this->createMock(SecuritySettingAnnouncer::class), new SecuritySettingRegistry($appConfig))
			)
		);
		(new \ReflectionMethod(ConfigurationSettingsHandler::class, 'storeSubmittedSections'))->invoke($handler, $data);
	}//end store()

	/**
	 * A submitted retention is stored trimmed; a flow section that is no array stores the defaults.
	 *
	 * @return void
	 */
	public function testRetentionIsStoredAndANonArrayFlowStoresDefaults(): void {
		$strings   = [];
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('setValueString')->willReturnCallback(
			static function (string $app, string $key, string $value) use (&$strings): bool {
				$strings[$key] = $value;
				return true;
			}
		);

		$this->store($appConfig, ['audit' => ['administrativeRetention' => ' P5Y '], 'flow' => 'garbage']);

		$this->assertSame('P5Y', $strings[AdministrativeRetentionPeriod::CONFIG_KEY]);
		$this->assertSame('31', $strings['flow_run_retention_days']);
	}//end testRetentionIsStoredAndANonArrayFlowStoresDefaults()

	/**
	 * A retention that is not text is refused before anything is written.
	 *
	 * @return void
	 */
	public function testNonTextRetentionIsRefusedBeforeAnyWrite(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->expects($this->never())->method('setValueString');
		$appConfig->expects($this->never())->method('setValueInt');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The administrative audit retention must be an ISO 8601 duration such as P10Y.');
		$this->store($appConfig, ['audit' => ['administrativeRetention' => 10], 'party' => ['queryCap' => 5]]);
	}//end testNonTextRetentionIsRefusedBeforeAnyWrite()

	/**
	 * A floor below ten years with a reason is stored with it; without a reason nothing is written.
	 *
	 * @return void
	 */
	public function testLoweredFloorIsStoredWithItsReasonOrRefusedBeforeAnyWrite(): void {
		$strings   = [];
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('setValueString')->willReturnCallback(
			static function (string $app, string $key, string $value) use (&$strings): bool {
				$strings[$key] = $value;
				return true;
			}
		);
		$this->store($appConfig, ['audit' => ['domainRetentionFloor' => 'P5Y', 'domainRetentionFloorReason' => 'Privacy review']]);
		$this->assertSame('P5Y', $strings['audit.domainRetentionFloor']);
		$this->assertSame('Privacy review', $strings['audit.domainRetentionFloorReason']);

		$refused = $this->createMock(IAppConfig::class);
		$refused->expects($this->never())->method('setValueString');
		$refused->expects($this->never())->method('setValueInt');
		$this->expectException(InvalidArgumentException::class);
		$this->store($refused, ['audit' => ['domainRetentionFloor' => 'P5Y'], 'party' => ['queryCap' => 5]]);
	}//end testLoweredFloorIsStoredWithItsReasonOrRefusedBeforeAnyWrite()
}//end class
