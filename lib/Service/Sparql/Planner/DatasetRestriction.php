<?php

/**
 * OpenRegister DatasetRestriction
 *
 * Restricts the dataset to the registers FROM and the route name.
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

use OCA\OpenRegister\Service\Sparql\IriResolver;

/**
 * Restricts the caller's schemas to the dataset a query names (REQ-SPQ-006): `FROM` register IRIs
 * (and `default-graph-uri`, which the protocol passes the same way) keep only their registers, a
 * register-scoped route keeps only its own, and a `FROM` of another register on that route, or an
 * IRI that names no queryable register, is refused as `unknown_graph`.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Planner
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-F.1
 */
final class DatasetRestriction {

	/**
	 * Create the restriction.
	 *
	 * @param IriResolver $iris Turns register IRIs into register slugs.
	 */
	public function __construct(
		private readonly IriResolver $iris,
	) {
	}//end __construct()

	/**
	 * The schemas of the dataset.
	 *
	 * @param list<PlannerSchema>                                     $schemas       The schemas the caller may read.
	 * @param array{default?: list<string>, named?: list<string>} $dataset       The parsed FROM and FROM NAMED IRIs.
	 * @param string|null                                             $routeRegister The register of a register-scoped route.
	 *
	 * @return list<PlannerSchema>
	 *
	 * @throws SparqlPlanningException When a FROM IRI names no queryable register or another register than the route,
	 *                                 or the query has a FROM NAMED, which needs GRAPH patterns (F.3).
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-F.1
	 */
	public function restrict(array $schemas, array $dataset, ?string $routeRegister=null): array {
		self::refuseNamedGraphs(dataset: $dataset);
		$known    = array_map(static fn (PlannerSchema $schema): string => $schema->table->register, $schemas);
		$wanted   = [];
		foreach (($dataset['default'] ?? []) as $iri) {
			$register = $this->iris->resolveRegister(iri: $iri);
			if ($register === null || in_array($register, $known, true) === false) {
				throw new SparqlPlanningException(errorCode: SparqlPlanningException::UNKNOWN_GRAPH, detail: $iri);
			}

			if ($routeRegister !== null && $register !== $routeRegister) {
				throw new SparqlPlanningException(errorCode: SparqlPlanningException::UNKNOWN_GRAPH, detail: $iri);
			}

			$wanted[] = $register;
		}

		if ($wanted === [] && $routeRegister !== null) {
			$wanted[] = $routeRegister;
		}

		if ($wanted === []) {
			return array_values($schemas);
		}

		return array_values(
			array_filter($schemas, static fn (PlannerSchema $schema): bool => in_array($schema->table->register, $wanted, true))
		);
	}//end restrict()

	/**
	 * Refuse FROM NAMED: it only matters to GRAPH patterns (F.3), and without FROM it also empties
	 * the default graph, so reading every register would be a silent wrong answer.
	 *
	 * @param array{default?: list<string>, named?: list<string>} $dataset The parsed FROM and FROM NAMED IRIs.
	 *
	 * @return void
	 *
	 * @throws SparqlPlanningException When the query has a FROM NAMED.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-F.1
	 */
	private static function refuseNamedGraphs(array $dataset): void {
		if (($dataset['named'] ?? []) !== []) {
			throw new SparqlPlanningException(errorCode: SparqlPlanningException::UNSUPPORTED_FEATURE, detail: 'FROM NAMED');
		}
	}//end refuseNamedGraphs()
}//end class
