<?php

/**
 * OpenRegister DescriptorVersion
 *
 * The version a register descriptor's import is gated on, read from the descriptor itself.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Repair
 * @package  OCA\OpenRegister\Repair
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

namespace OCA\OpenRegister\Repair;

/**
 * Reads `info.version` from a decoded register descriptor.
 *
 * The importer's version gate re-imports a descriptor only when this version
 * rises. A second copy of it in the repair step drifted from the descriptor,
 * so a descriptor change never reached an existing instance (#3452); the
 * descriptor is now the only place the version is written.
 */
final class DescriptorVersion {

	/**
	 * The descriptor's `info.version`, or the fallback when it names none.
	 *
	 * @param array<mixed> $data     The decoded descriptor.
	 * @param string       $fallback The version to use when the descriptor carries none.
	 *
	 * @return string The version to gate the import on.
	 */
	public static function of(array $data, string $fallback='1.0.0'): string {
		$version = ($data['info']['version'] ?? null);
		if (is_string($version) === true && trim($version) !== '') {
			return trim($version);
		}

		return $fallback;
	}//end of()
}//end class
