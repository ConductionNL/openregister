<?php

/**
 * OpenRegister IsoDurationValue
 *
 * Whether a declared archival retention value is an ISO-8601 duration.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/archival-annotation-vocabulary/spec.md#scenario-non-iso-8601-retention-default-is-rejected
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

use DateInterval;
use Exception;

/**
 * A declared value checked against the ISO-8601 duration grammar.
 *
 * @spec openspec/specs/archival-annotation-vocabulary/spec.md#scenario-non-iso-8601-retention-default-is-rejected
 */
final class IsoDurationValue {
	/**
	 * Return true when $value is a string parseable as ISO-8601 duration.
	 *
	 * Delegates to PHP's `\DateInterval` constructor which accepts the
	 * full ISO-8601 grammar (P[n]Y[n]M[n]DT[n]H[n]M[n]S). Rejects empty
	 * strings and non-string types up-front so the constructor only sees
	 * shape-positive input.
	 *
	 * @param mixed $value Candidate value.
	 *
	 * @return bool True when the value parses as a duration.
	 *
	 * @spec openspec/specs/archival-annotation-vocabulary/spec.md#scenario-non-iso-8601-retention-default-is-rejected
	 */
	public function accepts(mixed $value): bool {
		if (is_string($value) === true && $value !== '') {
			return $this->parses(duration: $value);
		}

		return false;
	}//end accepts()

	/**
	 * Whether DateInterval reads a non-empty string as a duration.
	 *
	 * @param string $duration The candidate duration.
	 *
	 * @return bool True when it parses.
	 */
	private function parses(string $duration): bool {
		try {
			new DateInterval($duration);
		} catch (Exception $unused) {
			return false;
		}

		return true;
	}//end parses()
}//end class
