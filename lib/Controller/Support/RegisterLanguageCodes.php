<?php

/**
 * OpenRegister RegisterLanguageCodes
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

/**
 * Checks the language codes a register create or update submits.
 *
 * @spec openspec/specs/register-i18n/spec.md#scenario-validate-language-codes
 */
final class RegisterLanguageCodes {

	/**
	 * The language codes that are not a BCP 47 tag of the shape the register accepts.
	 *
	 * @param mixed $languages The submitted languages; anything but a list is ignored.
	 *
	 * @return array<string> The invalid codes, in the order given.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-validate-language-codes
	 */
	public function invalidCodes(mixed $languages): array {
		if (is_array($languages) === false) {
			return [];
		}

		$invalid = [];
		foreach ($languages as $code) {
			$problem = $this->problemWith(code: $code);
			if ($problem !== null) {
				$invalid[] = $problem;
			}
		}

		return $invalid;
	}//end invalidCodes()

	/**
	 * What to report for a code that is not valid, or null when it is valid.
	 *
	 * @param mixed $code One entry of the languages list.
	 *
	 * @return string|null The offending code (or its type), or null
	 */
	private function problemWith(mixed $code): ?string {
		if (is_string($code) === false) {
			return gettype($code);
		}

		if (preg_match('/^[a-z]{2,3}(-[a-zA-Z0-9]{2,8})*$/', $code) !== 1) {
			return $code;
		}

		return null;
	}//end problemWith()
}//end class
