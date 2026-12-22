<?php

/**
 * OpenRegister ThresholdValueReader
 *
 * Runs the named aggregation a threshold trigger refers to and returns its numeric value.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Aggregation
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

namespace OCA\OpenRegister\Search\Service\Aggregation;

use OCA\OpenRegister\Service\Aggregation\AggregationRunnerInterface;
use OCA\OpenRegister\Service\Aggregation\NamedAggregationOptions;
use OCA\OpenRegister\Service\Aggregation\NamedAggregationRef;

/**
 * Reads the numeric value of the aggregation a threshold trigger names.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
class ThresholdValueReader {
	/**
	 * Wire the aggregation runner.
	 *
	 * @param AggregationRunnerInterface $aggregationRunner Runner that computes aggregation values.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly AggregationRunnerInterface $aggregationRunner,
	) {
	}//end __construct()

	/**
	 * Run the aggregation a trigger names and return its numeric value.
	 *
	 * @param ThresholdRun $run             The schema and the object that just changed.
	 * @param string       $aggregationName Aggregation to run.
	 *
	 * @return int|float|null The numeric value, or null when it is not numeric.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function read(ThresholdRun $run, string $aggregationName): int|float|null {
		$result = $this->aggregationRunner->run(
			ref: new NamedAggregationRef(
				register: (string)$run->object->getRegister(),
				schema: (string)$run->schema->getSlug(),
				name: $aggregationName
			),
			options: new NamedAggregationOptions(bypassRbac: true)
		);
		$value = ($result['value'] ?? null);
		if (is_int($value) === false && is_float($value) === false) {
			return null;
		}

		return $value;
	}//end read()
}//end class
