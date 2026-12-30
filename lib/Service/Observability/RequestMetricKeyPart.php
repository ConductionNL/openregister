<?php

/**
 * The parts of a request-metrics counter key: a duration's bucket and a cleaned label.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Observability
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Observability;

/**
 * Builds the variable parts of the APCu counter keys RequestMetricsRecorder writes.
 *
 * Pure: no state, no collaborators. Kept apart from the recorder so the
 * recorder holds only the recording and flushing path.
 *
 * @spec openspec/specs/production-observability/spec.md
 */
final class RequestMetricKeyPart {

	/**
	 * The duration bucket a request falls in: the first upper bound it does not
	 * exceed, or `inf` past the last one.
	 *
	 * @param int $durationMs The duration in milliseconds.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	public function bucket(int $durationMs): string {
		foreach (RequestMetricsRecorder::DURATION_BUCKETS_MS as $bound) {
			if ($durationMs <= $bound) {
				return (string) $bound;
			}
		}

		return RequestMetricsRecorder::BUCKET_INF;
	}//end bucket()

	/**
	 * A key part without the separator or whitespace, at most 64 characters.
	 *
	 * @param string $value The value.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	public function clean(string $value): string {
		$value = (string) preg_replace('/[|\s]+/', '_', $value);
		if ($value === '') {
			return 'unknown';
		}

		return substr($value, 0, 64);
	}//end clean()
}//end class
