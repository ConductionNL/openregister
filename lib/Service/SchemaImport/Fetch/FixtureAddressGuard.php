<?php

/**
 * OpenRegister Schema Import — the real address guard with its name lookup answered by the fixture manifest.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Fetch
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\SchemaImport\Fetch;

use OCA\OpenRegister\Kernel\Contracts\OutboundAddressesInterface;
use OCA\OpenRegister\Service\Security\SafeFetchUrl;
use Override;

/**
 * The outbound address guard with its name lookups answered by a FixtureManifest.
 *
 * Only the lookup is replaced: classifying an address as internal is left to
 * the app's own guard, so a private address in a fixture is refused as on the network.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
 */
final class FixtureAddressGuard implements OutboundAddressesInterface {

	/**
	 * The app's own guard, which classifies addresses.
	 *
	 * @var OutboundAddressesInterface
	 */
	private readonly OutboundAddressesInterface $classifier;

	/**
	 * Constructor.
	 *
	 * @param FixtureManifest $manifest The checked-in upstream.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SafeFetchUrl::addressGuard is the shared address guard factory.
	 */
	public function __construct(
		private readonly FixtureManifest $manifest,
	) {
		$this->classifier = SafeFetchUrl::addressGuard();
	}//end __construct()

	/**
	 * The host itself when it is a literal address, else the addresses the manifest lists for it.
	 *
	 * @param string $host The host, with or without IPv6 brackets.
	 *
	 * @return array<string> The addresses; empty when the manifest does not list the host.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
	 */
	#[Override]
	public function addressesOf(string $host): array {
		$lookupHost = trim(strtolower($host), '[]');
		if (filter_var($lookupHost, FILTER_VALIDATE_IP) !== false) {
			return [$lookupHost];
		}

		return $this->manifest->addressesOf(host: $lookupHost);
	}//end addressesOf()

	/**
	 * Whether an address is loopback, private or reserved, as the app's own guard decides.
	 *
	 * @param string $ipAddress The address.
	 *
	 * @return bool True when the address must not be fetched.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
	 */
	#[Override]
	public function isInternal(string $ipAddress): bool {
		return $this->classifier->isInternal(ipAddress: $ipAddress);
	}//end isInternal()

}//end class
