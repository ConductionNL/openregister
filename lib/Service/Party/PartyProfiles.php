<?php

/**
 * The party profiles OpenRegister ships, one JSON file each.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Party
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/organisation-register-profile/specs/party-model/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Party;

/**
 * Finds a shipped profile by name in `lib/Settings/party-profiles/<name>.json`.
 *
 * @spec openspec/changes/organisation-register-profile/specs/party-model/spec.md#requirement-a-party-schema-may-declare-a-shipped-profile
 */
final class PartyProfiles {

	/**
	 * Constructor.
	 *
	 * @param string $directory The directory the profiles live in.
	 */
	public function __construct(
		private readonly string $directory=__DIR__.'/../../Settings/party-profiles',
	) {
	}//end __construct()

	/**
	 * A shipped profile by name.
	 *
	 * @param string $name The profile's name, lowercase words joined by hyphens.
	 *
	 * @return PartyProfile|null The profile, null when none ships by that name.
	 *
	 * @spec openspec/changes/organisation-register-profile/specs/party-model/spec.md#requirement-a-party-schema-may-declare-a-shipped-profile
	 */
	public function find(string $name): PartyProfile|null {
		if (preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $name) !== 1) {
			return null;
		}

		$path = $this->directory.'/'.$name.'.json';
		if (is_file($path) === false) {
			return null;
		}

		$decoded = json_decode((string) file_get_contents($path), true);
		if (is_array($decoded) === false || is_array(($decoded['properties'] ?? null)) === false) {
			return null;
		}

		return new PartyProfile(name: $name, properties: $decoded['properties']);
	}//end find()
}//end class
