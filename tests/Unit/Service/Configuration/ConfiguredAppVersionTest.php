<?php

/**
 * Unit tests for ConfiguredAppVersion.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\ConfigurationMapperInterface;
use OCA\OpenRegister\Service\Configuration\ConfiguredAppVersion;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(ConfiguredAppVersion::class)]
class ConfiguredAppVersionTest extends TestCase {

	/**
	 * A configuration with this version.
	 *
	 * @param string|null $version The version.
	 *
	 * @return Configuration The configuration.
	 */
	private function configuration(?string $version): Configuration {
		$configuration = new Configuration();
		$configuration->setVersion($version);
		return $configuration;
	}//end configuration()

	/**
	 * The most recent configuration's version wins over the legacy key.
	 *
	 * @return void
	 */
	public function testTheConfigurationVersionWins(): void {
		$mapper = $this->createMock(ConfigurationMapperInterface::class);
		$mapper->method('findByApp')->with('myapp')->willReturn([$this->configuration('2.1.0'), $this->configuration('1.0.0')]);
		$config = $this->createMock(IAppConfig::class);
		$config->expects($this->never())->method('getValueString');

		$versions = new ConfiguredAppVersion(configurationMapper: $mapper, appConfig: $config, logger: $this->createMock(LoggerInterface::class));

		$this->assertSame('2.1.0', $versions->get(appId: 'myapp'));
	}//end testTheConfigurationVersionWins()

	/**
	 * Without a configuration version the legacy key answers, and an empty key is null.
	 *
	 * @return void
	 */
	public function testTheLegacyKeyIsTheFallback(): void {
		$mapper = $this->createMock(ConfigurationMapperInterface::class);
		$mapper->method('findByApp')->willReturn([$this->configuration('')]);
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnMap([
			['openregister', 'myapp_config_version', '', false, '1.5.0'],
			['openregister', 'other_config_version', '', false, ''],
		]);

		$versions = new ConfiguredAppVersion(configurationMapper: $mapper, appConfig: $config, logger: $this->createMock(LoggerInterface::class));

		$this->assertSame('1.5.0', $versions->get(appId: 'myapp'));
		$this->assertNull($versions->get(appId: 'other'));
	}//end testTheLegacyKeyIsTheFallback()

	/**
	 * Set stores under the legacy key; a failure on read or write is logged, not thrown.
	 *
	 * @return void
	 */
	public function testSetStoresAndFailuresAreLogged(): void {
		$mapper = $this->createMock(ConfigurationMapperInterface::class);
		$mapper->method('findByApp')->willThrowException(new RuntimeException('db gone'));
		$config = $this->createMock(IAppConfig::class);
		$config->expects($this->exactly(2))->method('setValueString')->with('openregister', 'myapp_config_version', '3.0.0')
			->willReturnOnConsecutiveCalls(true, $this->throwException(new RuntimeException('config gone')));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->exactly(2))->method('error');

		$versions = new ConfiguredAppVersion(configurationMapper: $mapper, appConfig: $config, logger: $logger);

		$this->assertNull($versions->get(appId: 'myapp'));
		$versions->set(appId: 'myapp', version: '3.0.0');
		$versions->set(appId: 'myapp', version: '3.0.0');
	}//end testSetStoresAndFailuresAreLogged()
}//end class
