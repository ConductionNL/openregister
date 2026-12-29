<?php

/**
 * OpenRegister PlannerDataset
 *
 * The schemas the caller may read and the route register.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Planner
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-F.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sparql\Planner;

/**
 * The caller's dataset before FROM narrows it: the schemas the caller may read, each with its
 * caller-filtered predicate map, and the register of a register-scoped route, if any.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Planner
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-F.1
 */
final class PlannerDataset {

	/**
	 * Create the dataset.
	 *
	 * @param list<PlannerSchema> $schemas       The schemas the caller may read.
	 * @param string|null         $routeRegister The register of a register-scoped route.
	 */
	public function __construct(
		public readonly array $schemas,
		public readonly ?string $routeRegister=null,
	) {
	}//end __construct()

	/**
	 * Whether a register is in the dataset and allowed on the route.
	 *
	 * @param string $register The register slug.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-F.1
	 */
	public function allows(string $register): bool {
		if ($this->routeRegister !== null && $register !== $this->routeRegister) {
			return false;
		}

		return in_array($register, $this->registers(), true);
	}//end allows()

	/**
	 * The registers of the schemas.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-F.1
	 */
	public function registers(): array {
		return array_map(static fn (PlannerSchema $schema): string => $schema->table->register, $this->schemas);
	}//end registers()
}//end class
