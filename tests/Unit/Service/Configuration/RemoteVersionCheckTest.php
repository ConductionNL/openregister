<?php

/**
 * Unit tests for RemoteVersionCheck.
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
use OCA\OpenRegister\Service\Configuration\RemoteVersionCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

#[CoversClass(RemoteVersionCheck::class)]
class RemoteVersionCheckTest extends TestCase {

	/**
	 * A check whose mapper must never be written and whose container must never be asked.
	 *
	 * @return RemoteVersionCheck The check.
	 */
	private function check(): RemoteVersionCheck {
		$mapper = $this->createMock(ConfigurationMapperInterface::class);
		$mapper->expects($this->never())->method('update');
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');

		return new RemoteVersionCheck(configurationMapper: $mapper, logger: $this->createMock(LoggerInterface::class), container: $container);
	}//end check()

	/**
	 * A configuration with these versions.
	 *
	 * @param string|null $local  The local version.
	 * @param string|null $remote The remote version.
	 *
	 * @return Configuration The configuration.
	 */
	private function configuration(?string $local, ?string $remote): Configuration {
		$configuration = new Configuration();
		$configuration->setLocalVersion($local);
		$configuration->setRemoteVersion($remote);
		return $configuration;
	}//end configuration()

	/**
	 * A newer remote version is an update, with both versions in the message.
	 *
	 * @return void
	 */
	public function testANewerRemoteVersionIsAnUpdate(): void {
		$result = $this->check()->compare(configuration: $this->configuration('1.0.0', '1.2.0'));

		$this->assertSame(['hasUpdate', 'localVersion', 'remoteVersion', 'lastChecked', 'message'], array_keys($result));
		$this->assertTrue($result['hasUpdate']);
		$this->assertSame('Update available: 1.0.0 → 1.2.0', $result['message']);
		$this->assertSame('1.2.0', $result['remoteVersion']);
	}//end testANewerRemoteVersionIsAnUpdate()

	/**
	 * An equal, older or missing version is no update, each with its own message.
	 *
	 * @return void
	 */
	public function testNoUpdateCasesHaveTheirMessages(): void {
		$check = $this->check();

		$this->assertSame('Local version is up to date', $check->compare(configuration: $this->configuration('1.0.0', '1.0.0'))['message']);
		$this->assertSame('Local version is newer than remote version', $check->compare(configuration: $this->configuration('2.0.0', '1.0.0'))['message']);
		$this->assertSame('No local version information available', $check->compare(configuration: $this->configuration(null, '1.0.0'))['message']);
		$noRemote = $check->compare(configuration: $this->configuration('1.0.0', null));
		$this->assertStringStartsWith('No remote version information available', $noRemote['message']);
		$this->assertFalse($check->compare(configuration: $this->configuration('2.0.0', '1.0.0'))['hasUpdate']);
	}//end testNoUpdateCasesHaveTheirMessages()

	/**
	 * A configuration that is not from a remote source is not fetched and yields no version.
	 *
	 * @return void
	 */
	public function testALocalConfigurationIsNotChecked(): void {
		$configuration = $this->configuration('1.0.0', null);
		$configuration->setSourceType('local');

		$this->assertNull($this->check()->check(configuration: $configuration));
	}//end testALocalConfigurationIsNotChecked()

	/**
	 * A document's version is `version`, else `info.version`, else null.
	 *
	 * @return void
	 */
	public function testTheVersionOfADocument(): void {
		$check = $this->check();

		$this->assertSame('2.0.0', $check->versionOf(document: ['version' => '2.0.0', 'info' => ['version' => '1.0.0']]));
		$this->assertSame('1.0.0', $check->versionOf(document: ['info' => ['version' => '1.0.0']]));
		$this->assertNull($check->versionOf(document: ['info' => []]));
	}//end testTheVersionOfADocument()
}//end class
