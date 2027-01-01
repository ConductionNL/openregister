<?php
/**
 * ArchiveTransferConnectionsInterface: the e-Depot connection as the settings screen uses it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Compliance
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Compliance;

/**
 * The e-Depot transport settings, the SIP profiles and the connection test.
 *
 * The e-Depot settings controller asks this port instead of naming the
 * transfer service and picking a transport itself; Compliance owns both.
 *
 * @spec openspec/specs/edepot-transfer/spec.md#requirement-the-system-must-support-configurable-e-depot-endpoint-settings
 */
interface ArchiveTransferConnectionsInterface {

	/**
	 * The stored transport configuration; an empty credential means not configured.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md#requirement-the-system-must-support-configurable-e-depot-endpoint-settings
	 */
	public function getTransportConfig(): array;

	/**
	 * The SIP profiles an operator can pick, by id.
	 *
	 * @return array<string, string> Profile id to display name.
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md#requirement-the-system-must-support-configurable-e-depot-endpoint-settings
	 */
	public function getAvailableProfiles(): array;

	/**
	 * Whether a SIP profile id is one of the available ones.
	 *
	 * @param string $profile The profile id.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md#requirement-the-system-must-support-configurable-e-depot-endpoint-settings
	 */
	public function isValidProfile(string $profile): bool;

	/**
	 * Test the connection of one transport (`sftp`, `openconnector`, else REST API) with a configuration.
	 *
	 * @param string               $transport The transport type.
	 * @param array<string, mixed> $config    The transport configuration.
	 *
	 * @return array{success: bool, transport: string} Whether it answered, and the name of the transport tested.
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md#requirement-the-system-must-support-configurable-e-depot-endpoint-settings
	 */
	public function testConnection(string $transport, array $config): array;
}//end interface
