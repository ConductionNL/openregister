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
 * IRI that names no queryable register, is refused as `unknown_graph`. `FROM NAMED` only matters
 * to GRAPH (task F.3), and with it the default graph is empty, so it answers `unsupported_feature`
 * until GRAPH lands rather than reading every register.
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
	 * @param PlannerDataset $dataset The caller's dataset.
	 * @param array          $from    The parsed FROM (`default`) and FROM NAMED (`named`) IRIs.
	 *
	 * @return list<PlannerSchema>
	 *
	 * @throws SparqlPlanningException For FROM NAMED, or a FROM IRI that names no allowed register.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-F.1
	 */
	public function restrict(PlannerDataset $dataset, array $from): array {
		if (($from['named'] ?? []) !== []) {
			throw new SparqlPlanningException(errorCode: SparqlPlanningException::UNSUPPORTED_FEATURE, detail: 'FROM NAMED before GRAPH');
		}

		$wanted = $this->wanted(dataset: $dataset, iris: ($from['default'] ?? []));
		if ($wanted === []) {
			return array_values($dataset->schemas);
		}

		return array_values(
			array_filter($dataset->schemas, static fn (PlannerSchema $schema): bool => in_array($schema->table->register, $wanted, true))
		);
	}//end restrict()

	/**
	 * The registers the query keeps: its FROM registers, else the route's, else none (all).
	 *
	 * @param PlannerDataset $dataset The caller's dataset.
	 * @param list<string>   $iris    The FROM IRIs.
	 *
	 * @return list<string>
	 */
	private function wanted(PlannerDataset $dataset, array $iris): array {
		$wanted = array_map(fn (string $iri): string => $this->registerOf(iri: $iri, dataset: $dataset), $iris);
		if ($wanted === [] && $dataset->routeRegister !== null) {
			return [$dataset->routeRegister];
		}

		return $wanted;
	}//end wanted()

	/**
	 * The register a FROM IRI names, refused unless the dataset allows it.
	 *
	 * @param string         $iri     The IRI.
	 * @param PlannerDataset $dataset The caller's dataset.
	 *
	 * @return string
	 *
	 * @throws SparqlPlanningException When it names no allowed register.
	 */
	private function registerOf(string $iri, PlannerDataset $dataset): string {
		$register = $this->iris->resolveRegister(iri: $iri);
		if ($register === null || $dataset->allows(register: $register) === false) {
			throw new SparqlPlanningException(errorCode: SparqlPlanningException::UNKNOWN_GRAPH, detail: $iri);
		}

		return $register;
	}//end registerOf()
}//end class
