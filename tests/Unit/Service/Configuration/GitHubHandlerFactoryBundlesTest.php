<?php

/**
 * GitHubHandlerFactoryBundlesTest: the two service bundles the GitHub handler factory takes carry what they are given.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/configuration-import/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Service\Configuration\GitHubSettingsStores;
use OCA\OpenRegister\Service\Configuration\GitHubTransport;
use OCP\Http\Client\IClient;
use OCP\IAppConfig;
use OCP\IConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * GitHubTransport and GitHubSettingsStores.
 */
#[CoversClass(GitHubTransport::class)]
#[CoversClass(GitHubSettingsStores::class)]
final class GitHubHandlerFactoryBundlesTest extends TestCase {

	/**
	 * The transport hands out the very client and logger it was built with.
	 *
	 * @return void
	 */
	public function testTheTransportCarriesItsClientAndLogger(): void {
		$client = $this->createMock(IClient::class);
		$logger = $this->createMock(LoggerInterface::class);

		$transport = new GitHubTransport(client: $client, logger: $logger);

		$this->assertSame(expected: $client, actual: $transport->client);
		$this->assertSame(expected: $logger, actual: $transport->logger);
	}//end testTheTransportCarriesItsClientAndLogger()

	/**
	 * The settings bundle hands out the very app and user configuration it was built with.
	 *
	 * @return void
	 */
	public function testTheSettingsCarryTheAppAndUserConfiguration(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$config    = $this->createMock(IConfig::class);

		$settings = new GitHubSettingsStores(appConfig: $appConfig, config: $config);

		$this->assertSame(expected: $appConfig, actual: $settings->appConfig);
		$this->assertSame(expected: $config, actual: $settings->config);
	}//end testTheSettingsCarryTheAppAndUserConfiguration()
}//end class
