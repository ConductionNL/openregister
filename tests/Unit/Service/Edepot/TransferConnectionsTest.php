<?php

/**
 * Unit tests for TransferConnections.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Edepot
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Edepot;

use OCA\OpenRegister\Kernel\Contracts\Compliance\ArchiveTransferConnectionsInterface;
use OCA\OpenRegister\Service\Edepot\EdepotTransferService;
use OCA\OpenRegister\Service\Edepot\TransferConnections;
use OCA\OpenRegister\Service\Edepot\TransferSettings;
use OCA\OpenRegister\Service\Edepot\Transport\OpenConnectorTransportInterface;
use OCA\OpenRegister\Service\Edepot\Transport\RestApiTransportInterface;
use OCA\OpenRegister\Service\Edepot\Transport\SftpTransportInterface;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The e-Depot connection port answers as the settings controller does today.
 */
class TransferConnectionsTest extends TestCase {

	/**
	 * The sftp.
	 *
	 * @var SftpTransportInterface&MockObject
	 */
	private SftpTransportInterface&MockObject $sftp;

	/**
	 * The rest.
	 *
	 * @var RestApiTransportInterface&MockObject
	 */
	private RestApiTransportInterface&MockObject $rest;

	/**
	 * The oc.
	 *
	 * @var OpenConnectorTransportInterface&MockObject
	 */
	private OpenConnectorTransportInterface&MockObject $oc;

	/**
	 * The settings.
	 *
	 * @var TransferSettings
	 */
	private TransferSettings $settings;

	/**
	 * The connections.
	 *
	 * @var TransferConnections
	 */
	private TransferConnections $connections;

	/**
	 * Build the port over a real settings reader and mocked transports.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => match ($key) {
				'edepot_endpoint_url' => 'https://edepot.example/api',
				'edepot_transport' => 'sftp',
				default => $default,
			}
		);
		$this->settings = new TransferSettings($appConfig, $this->createMock(LoggerInterface::class));
		$this->sftp = $this->createMock(SftpTransportInterface::class);
		$this->rest = $this->createMock(RestApiTransportInterface::class);
		$this->oc = $this->createMock(OpenConnectorTransportInterface::class);
		$this->sftp->method('getName')->willReturn('sftp');
		$this->rest->method('getName')->willReturn('rest_api');
		$this->oc->method('getName')->willReturn('openconnector');
		$this->connections = new TransferConnections($this->settings, $this->sftp, $this->rest, $this->oc);
	}

	/**
	 * It is the compliance port.
	 *
	 * @return void
	 */
	public function testItIsTheCompliancePort(): void {
		$this->assertInstanceOf(ArchiveTransferConnectionsInterface::class, $this->connections);
	}

	/**
	 * The configuration is the stored transport configuration.
	 *
	 * @return void
	 */
	public function testTheConfigurationIsTheStoredTransportConfiguration(): void {
		$this->assertSame($this->settings->getTransportConfig(), $this->connections->getTransportConfig());
	}

	/**
	 * The profiles are the transfer service profiles.
	 *
	 * @return void
	 */
	public function testTheProfilesAreTheTransferServiceProfiles(): void {
		$this->assertSame(EdepotTransferService::AVAILABLE_PROFILES, $this->connections->getAvailableProfiles());
		$this->assertTrue($this->connections->isValidProfile('nationaal-archief-v2'));
		$this->assertFalse($this->connections->isValidProfile('unknown-profile'));
	}

	/**
	 * Sftp is tested over sftp.
	 *
	 * @return void
	 */
	public function testSftpIsTestedOverSftp(): void {
		$config = ['transport' => 'sftp'];
		$this->sftp->expects($this->once())->method('testConnection')->with($config)->willReturn(true);
		$this->rest->expects($this->never())->method('testConnection');

		$this->assertSame(['success' => true, 'transport' => 'sftp'], $this->connections->testConnection('sftp', $config));
	}

	/**
	 * Open connector is tested over open connector.
	 *
	 * @return void
	 */
	public function testOpenConnectorIsTestedOverOpenConnector(): void {
		$this->oc->expects($this->once())->method('testConnection')->willReturn(false);

		$this->assertSame(['success' => false, 'transport' => 'openconnector'], $this->connections->testConnection('openconnector', []));
	}

	/**
	 * Any other type is tested over the rest api.
	 *
	 * @return void
	 */
	public function testAnyOtherTypeIsTestedOverTheRestApi(): void {
		$this->rest->expects($this->exactly(2))->method('testConnection')->willReturn(true);

		$this->assertSame('rest_api', $this->connections->testConnection('rest_api', [])['transport']);
		$this->assertSame('rest_api', $this->connections->testConnection('something-else', [])['transport']);
	}
}
