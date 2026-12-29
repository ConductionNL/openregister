<?php

/**
 * OpenRegister SubjectGroups
 *
 * Groups the triples of a basic graph pattern by subject.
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

use OCA\OpenRegister\Db\MagicMapper\PredicateMap;

/**
 * The triples of a basic graph pattern grouped by subject: one group is one row of one schema.
 * `rdf:type` triples become the group's types; an unbound predicate, a property path and a
 * variable type answer `unsupported_feature` until the unpivot scan (X4) lands.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Planner
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-F.1
 */
final class SubjectGroups {
	/**
	 * The triples grouped by subject, in first-seen order.
	 *
	 * @param list<list<array<string,mixed>>> $triples The triples.
	 *
	 * @return array<string, array<string,mixed>>
	 *
	 * @throws SparqlPlanningException For a predicate the engine cannot resolve yet.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-F.1
	 */
	public function of(array $triples): array {
		$groups = [];
		foreach ($triples as [$subject, $predicate, $object]) {
			$key = $this->key(term: $subject);
			$groups[$key] ??= ['subject' => $subject, 'types' => [], 'triples' => []];
			if (($predicate['type'] ?? '') !== 'iri') {
				throw new SparqlPlanningException(
					errorCode: SparqlPlanningException::UNSUPPORTED_FEATURE,
					detail: 'an unbound predicate or a property path'
				);
			}

			if ($predicate['value'] === PredicateMap::RDF_TYPE) {
				if (($object['type'] ?? '') !== 'iri') {
					throw new SparqlPlanningException(errorCode: SparqlPlanningException::UNSUPPORTED_FEATURE, detail: 'a variable rdf:type');
				}

				$groups[$key]['types'][] = (string) $object['value'];
				continue;
			}

			$groups[$key]['triples'][] = [$predicate, $object];
		}

		return $groups;
	}//end of()

	/**
	 * A stable key for a term: `?name` for a variable, `_:label` for a blank node, `<iri>` for an IRI.
	 *
	 * @param array<string,mixed> $term The term.
	 *
	 * @return string
	 *
	 * @throws SparqlPlanningException For a literal in subject position.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-F.1
	 */
	public function key(array $term): string {
		return match ($term['type'] ?? '') {
			'var' => '?'.$term['value'],
			'bnode' => '_:'.$term['value'],
			'iri' => '<'.$term['value'].'>',
			default => throw new SparqlPlanningException(
				errorCode: SparqlPlanningException::UNSUPPORTED_FEATURE,
				detail: 'a literal subject'
			),
		};
	}//end key()
}//end class
