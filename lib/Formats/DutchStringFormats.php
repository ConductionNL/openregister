<?php

/**
 * DutchStringFormats: the string formats for Dutch identifiers and numbers.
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
 * The custom string formats for Dutch identifiers and numbers: the citizen
 * service number, the licence plate, the IBAN and the phone number.
 *
 * @spec openspec/specs/extended-field-types/spec.md#requirement-the-schema-editor-and-the-openapi-document-know-both-types
 */
final class DutchStringFormats {

	/**
	 * The resolvers by format name.
	 *
	 * @return array{bsn: BsnFormat, license-plate-nl: LicensePlateNlFormat, iban: IbanFormat, nl-phone: NlPhoneFormat}
	 */
	public static function all(): array {
		return [
			'bsn'              => new BsnFormat(),
			'license-plate-nl' => new LicensePlateNlFormat(),
			'iban'             => new IbanFormat(),
			'nl-phone'         => new NlPhoneFormat(),
		];
	}//end all()
}//end class
