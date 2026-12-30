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

use OCA\OpenRegister\Service\Security\OutboundAddressGuard;
use Override;

/**
 * OutboundAddressGuard whose lookups come from a FixtureManifest.
 *
 * Only the lookup is replaced: classifying an address as internal is the
 * guard's own, so a private address in a fixture is refused as on the network.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
 */
final class FixtureAddressGuard extends OutboundAddressGuard {

	/**
	 * Constructor.
	 *
	 * @param FixtureManifest $manifest The checked-in upstream.
	 */
	public function __construct(
		private readonly FixtureManifest $manifest,
	) {
	}//end __construct()

	/**
	 * The addresses the manifest lists for a host.
	 *
	 * @param string $host The host name, without brackets.
	 *
	 * @return array<string> The addresses; empty when the manifest does not list the host.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
	 */
	#[Override]
	protected function resolve(string $host): array {
		return $this->manifest->addressesOf(host: $host);
	}//end resolve()

	/**
	 * No wait between retries: a fixture answers the same every time.
	 *
	 * @param int $retry The retry about to be made, from 1.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
	 */
	#[Override]
	protected function pause(int $retry): void {
	}//end pause()

}//end class
