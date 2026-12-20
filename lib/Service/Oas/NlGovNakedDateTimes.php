<?php

/**
 * OpenRegister NLGov naked date-time check
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Oas
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Oas;

/**
 * The /core/date-time/timezone check of a probed response body.
 *
 * Built by {@see NlGovResponseProbe} for the collection read: it finds the
 * date-time values that carry no time zone offset and words the finding.
 *
 * @spec openspec/specs/oas-validation/spec.md
 */
final class NlGovNakedDateTimes {

	/**
	 * Which date-time values in a JSON body carry no time zone offset.
	 *
	 * @param string $body The response body.
	 * @param string $path The path read.
	 *
	 * @return list<array{path: string, message: string}>
	 *
	 * @spec openspec/specs/oas-validation/spec.md
	 */
	public function findings(string $body, string $path): array {
		$decoded = json_decode($body, true);
		if (is_array($decoded) === false) {
			return [];
		}

		$naked = $this->nakedDateTimes(decoded: $decoded);
		if ($naked === []) {
			return [];
		}

		$message = sprintf('%d date-time values carry no time zone offset, for example "%s".', count($naked), $naked[0]);
		return [['path' => $path, 'message' => $message]];
	}//end findings()

	/**
	 * The date-time strings anywhere in a decoded body that carry no time zone offset, in document order.
	 *
	 * @param array<array-key, mixed> $decoded The decoded body.
	 *
	 * @return list<string>
	 */
	private function nakedDateTimes(array $decoded): array {
		$naked = [];
		array_walk_recursive(
			$decoded,
			static function (mixed $value) use (&$naked): void {
				if (is_string($value) === true && preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?$/', $value) === 1) {
					$naked[] = $value;
				}
			}
		);

		return $naked;
	}//end nakedDateTimes()

}//end class
