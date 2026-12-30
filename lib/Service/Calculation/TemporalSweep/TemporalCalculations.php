<?php

/**
 * OpenRegister TemporalCalculations
 *
 * Reads a schema's materialised calculations and tells whether any of them
 * references the evaluation clock (`now`).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Calculation\TemporalSweep
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/dsar-escalation-and-dpia/specs/dsar-deadline-escalation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Calculation\TemporalSweep;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Calculation\ClockReading;

/**
 * Detect the `now`-dependent materialised calculations of a schema.
 *
 * @spec openspec/changes/dsar-escalation-and-dpia/specs/dsar-deadline-escalation/spec.md
 *   (Requirement: Time-dependent calculated fields re-evaluate without object writes)
 */
final class TemporalCalculations {

	/**
	 * The schema's materialised calculations (empty when none declared).
	 *
	 * @param Schema $schema The schema to inspect.
	 *
	 * @return array<string, mixed> Materialised calculation specs by name.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public function materialised(Schema $schema): array {
		$materialised = [];
		foreach ($this->declaredCalculations(schema: $schema) as $name => $spec) {
			if (is_array($spec) === true && ($spec['materialise'] ?? false) === true) {
				$materialised[(string)$name] = $spec;
			}
		}

		return $materialised;
	}//end materialised()

	/**
	 * The calculations a schema declares, or none when it declares none in a list.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return array<int|string, mixed>
	 */
	private function declaredCalculations(Schema $schema): array {
		$config = ($schema->getConfiguration() ?? []);
		$calcs  = ($config['x-openregister-calculations'] ?? null);
		if (is_array($calcs) === false) {
			return [];
		}

		return $calcs;
	}//end declaredCalculations()

	/**
	 * Whether any calculation's expression references the evaluation clock.
	 *
	 * @param array<string, mixed> $calculations The calculations to inspect.
	 *
	 * @return bool True when at least one expression is time-dependent.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public function anyTemporal(array $calculations): bool {
		foreach ($calculations as $spec) {
			if (is_array($spec) === true && (new ClockReading())->readsClock(expression: ($spec['expression'] ?? null)) === true) {
				return true;
			}
		}

		return false;
	}//end anyTemporal()
}//end class
