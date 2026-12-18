<?php

/**
 * OpenRegister e-Depot Transfer Connections
 *
 * The e-Depot connection as the settings screen uses it: the stored transport
 * configuration, the SIP profiles and a connection test of one transport.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Edepot
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Edepot;

use OCA\OpenRegister\Kernel\Contracts\Compliance\ArchiveTransferConnectionsInterface;
use OCA\OpenRegister\Service\Edepot\Transport\OpenConnectorTransportInterface;
use OCA\OpenRegister\Service\Edepot\Transport\RestApiTransportInterface;
use OCA\OpenRegister\Service\Edepot\Transport\SftpTransportInterface;
use OCA\OpenRegister\Service\Edepot\Transport\TransportInterface;

/**
 * Answers the e-Depot settings screen without it naming a transport.
 *
 * The transport choice is the one the settings controller makes today:
 * `sftp`, `openconnector`, and the REST API for anything else.
 *
 * @spec openspec/specs/edepot-transfer/spec.md#requirement-the-system-must-support-configurable-e-depot-endpoint-settings
 */
class TransferConnections implements ArchiveTransferConnectionsInterface {

	/**
	 * Constructor.
	 *
	 * @param TransferSettings                $settings      The stored transport configuration.
	 * @param SftpTransportInterface          $sftpTransport SFTP transport.
	 * @param RestApiTransportInterface       $restTransport REST API transport.
	 * @param OpenConnectorTransportInterface $ocTransport   OpenConnector transport.
	 */
	public function __construct(
		private readonly TransferSettings $settings,
		private readonly SftpTransportInterface $sftpTransport,
		private readonly RestApiTransportInterface $restTransport,
		private readonly OpenConnectorTransportInterface $ocTransport,
	) {
	}//end __construct()

	/**
	 * The stored transport configuration; an empty credential means not configured.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md#requirement-the-system-must-support-configurable-e-depot-endpoint-settings
	 */
	#[\Override]
	public function getTransportConfig(): array {
		return $this->settings->getTransportConfig();
	}//end getTransportConfig()

	/**
	 * The SIP profiles an operator can pick, by id.
	 *
	 * @return array<string, string> Profile id to display name.
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md#requirement-the-system-must-support-configurable-e-depot-endpoint-settings
	 */
	#[\Override]
	public function getAvailableProfiles(): array {
		return EdepotTransferService::AVAILABLE_PROFILES;
	}//end getAvailableProfiles()

	/**
	 * Whether a SIP profile id is one of the available ones.
	 *
	 * @param string $profile The profile id.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md#requirement-the-system-must-support-configurable-e-depot-endpoint-settings
	 */
	#[\Override]
	public function isValidProfile(string $profile): bool {
		return isset(EdepotTransferService::AVAILABLE_PROFILES[$profile]);
	}//end isValidProfile()

	/**
	 * Test the connection of one transport with a configuration.
	 *
	 * @param string               $transport The transport type: `sftp`, `openconnector`, else the REST API.
	 * @param array<string, mixed> $config    The transport configuration.
	 *
	 * @return array{success: bool, transport: string}
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md#requirement-the-system-must-support-configurable-e-depot-endpoint-settings
	 */
	#[\Override]
	public function testConnection(string $transport, array $config): array {
		$chosen = $this->transport(type: $transport);

		return ['success' => $chosen->testConnection($config), 'transport' => $chosen->getName()];
	}//end testConnection()

	/**
	 * The transport for a type.
	 *
	 * @param string $type The transport type.
	 *
	 * @return TransportInterface
	 */
	private function transport(string $type): TransportInterface {
		return match ($type) {
			'sftp' => $this->sftpTransport,
			'openconnector' => $this->ocTransport,
			default => $this->restTransport,
		};
	}//end transport()
}//end class
