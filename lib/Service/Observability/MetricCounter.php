<?php

/**
 * One taken APCu counter of the request metrics, split into its kind and label parts.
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
 *
 * @spec openspec/specs/production-observability/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Observability;

/**
 * A counter taken out of APCu by the flush: its key, its value, and the key read back.
 *
 * A key is `<prefix><kind>|<label>|<label>...`; the kind says which store row the
 * counter folds into and how many labels it must carry.
 *
 * @spec openspec/specs/production-observability/spec.md
 */
final class MetricCounter {

	/**
	 * The counter kind: r, t, b, c, e, q, qt, qb or qs.
	 *
	 * @var string
	 */
	public readonly string $kind;

	/**
	 * The labels after the kind.
	 *
	 * @var array<int, string>
	 */
	public readonly array $parts;

	/**
	 * Read the key back into its kind and labels.
	 *
	 * @param string $key   The APCu key, prefix included.
	 * @param int    $value The taken value.
	 */
	public function __construct(
		public readonly string $key,
		public readonly int $value,
	) {
		$parts       = explode('|', substr($key, strlen(RequestMetricsRecorder::PREFIX)));
		$this->kind  = (string) array_shift($parts);
		$this->parts = $parts;
	}//end __construct()

	/**
	 * The id of the store row a single-counter row gets: the kind and its labels.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	public function counterId(): string {
		return $this->kind.'|'.implode('|', $this->parts);
	}//end counterId()
}//end class
