<?php

/**
 * OpenRegister EmailFormat
 *
 * The one e-mail address check of the formats directory.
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
 *
 * @spec openspec/changes/archive/2026-12-05-modelling-type-catalogue-metadata/design.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Formats;

use Opis\JsonSchema\Format;

/**
 * An e-mail address: PHP's own filter must accept it, and so must the check
 * the form clients run (a local part of letters, digits and `._%+-`, a domain
 * of letters, digits, dots and hyphens, and a top-level domain of at least two
 * letters). A value either side refuses is refused, so the API refuses at
 * least what a form client refuses.
 *
 * Registered with the object validator as `email`, in place of the opis
 * built-in, so a form field and a direct API save are judged alike.
 *
 * @spec openspec/changes/archive/2026-12-05-modelling-type-catalogue-metadata/design.md
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-named-formats-must-replace-the-app-local-validator-forks
 */
class EmailFormat implements Format {

	/**
	 * The address check of the form clients (`form-validations.js`), kept verbatim.
	 *
	 * @var string
	 */
	private const CLIENT_PATTERN = '/^[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\\.[a-zA-Z]{2,}$/';

	/**
	 * Whether the data is an e-mail address.
	 *
	 * @param mixed $data The data.
	 *
	 * @return bool True for a string that is an e-mail address.
	 *
	 * @spec openspec/changes/archive/2026-12-05-modelling-type-catalogue-metadata/design.md
	 */
	#[\Override]
	public function validate(mixed $data): bool {
		return is_string($data) === true && self::isValid(value: $data) === true;
	}//end validate()

	/**
	 * Whether a string is an e-mail address.
	 *
	 * @param string $value The string.
	 *
	 * @return bool True when it is.
	 *
	 * @spec openspec/changes/archive/2026-12-05-modelling-type-catalogue-metadata/design.md
	 */
	public static function isValid(string $value): bool {
		if (filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
			return false;
		}

		return preg_match(self::CLIENT_PATTERN, $value) === 1;
	}//end isValid()
}//end class
