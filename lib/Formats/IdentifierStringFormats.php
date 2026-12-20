<?php

/**
 * IdentifierStringFormats: The identifier string formats: `bsn`, `license-plate-nl` and `iban`.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Formats
 * @package  OCA\OpenRegister\Formats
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

namespace OCA\OpenRegister\Formats;

/**
 * The identifier string formats: `bsn`, `license-plate-nl` and `iban`.
 *
 * @spec openspec/specs/extended-field-types/spec.md#REQ-EFT-005
 */
final class IdentifierStringFormats {
	/**
	 * The formats of this group, in the order FormatFactory lists them.
	 *
	 * @return array<string, object> The resolvers by format.
	 *
	 * @spec openspec/specs/extended-field-types/spec.md#REQ-EFT-005
	 */
	public function byName(): array {
		return [
			'bsn'              => new BsnFormat(),
			'license-plate-nl' => new LicensePlateNlFormat(),
			'iban'             => new IbanFormat(),
		];
	}//end byName()
}//end class
