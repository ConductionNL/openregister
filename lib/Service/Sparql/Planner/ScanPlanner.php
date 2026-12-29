<?php

/**
 * OpenRegister ScanPlanner
 *
 * Plans the scan of one subject group in one candidate schema.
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

use OCA\OpenRegister\Db\MagicMapper\Plan\ColumnRef;
use OCA\OpenRegister\Db\MagicMapper\Plan\Scan;
use OCA\OpenRegister\Db\MagicMapper\Plan\ScanTarget;
use OCA\OpenRegister\Service\Sparql\IriResolver;

/**
 * Plans the scan of one subject group in one candidate schema: the subject reads the row's `_uuid`,
 * each object the column its predicate maps to. A variable or blank node binds to that column; a
 * bound IRI or literal is a condition on it, a thing IRI standing for its row's uuid.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Planner
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-F.1
 */
final class ScanPlanner {

	private const UUID = '_uuid';

	/**
	 * Keys terms.
	 *
	 * @var SubjectGroups
	 */
	private readonly SubjectGroups $groups;

	/**
	 * Create the planner.
	 *
	 * @param IriResolver $iris Turns thing IRIs into rows.
	 */
	public function __construct(
		private readonly IriResolver $iris,
	) {
		$this->groups = new SubjectGroups();
	}//end __construct()

	/**
	 * The scan of a group in a candidate schema, with its bindings.
	 *
	 * @param SubjectGroup  $group     The group.
	 * @param ScanCandidate $candidate The schema and the scan alias.
	 *
	 * @return PatternPlan
	 *
	 * @throws SparqlPlanningException When a variable or a column would be bound twice.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-F.1
	 */
	public function plan(SubjectGroup $group, ScanCandidate $candidate): PatternPlan {
		$bindings = new PatternBindings();
		foreach (self::terms(group: $group, schema: $candidate->schema) as [$term, $column]) {
			$ref = new ColumnRef(alias: $candidate->alias, column: $column);
			if (in_array($term['type'], ['var', 'bnode'], true) === true) {
				$bindings->bindVariable(key: $this->groups->key(term: $term), ref: $ref);
				continue;
			}

			$bindings->requireValue(ref: $ref, value: $this->boundValue(term: $term));
		}

		$table = $candidate->schema->table;
		$scan  = new Scan(target: new ScanTarget(register: $table->register, schema: $table->schema), alias: $candidate->alias);

		return new PatternPlan(root: $scan, bindings: $bindings);
	}//end plan()

	/**
	 * The group's terms with the column each reads: the subject first, then every object.
	 *
	 * @param SubjectGroup  $group  The group.
	 * @param PlannerSchema $schema The candidate schema, which maps every predicate of the group.
	 *
	 * @return list<array{0: array<string,mixed>, 1: string}>
	 */
	private static function terms(SubjectGroup $group, PlannerSchema $schema): array {
		$terms = [[$group->subject, self::UUID]];
		foreach ($group->triples as [$predicate, $object]) {
			$terms[] = [$object, (string) $schema->predicates->column(predicate: (string) $predicate['value'])];
		}

		return $terms;
	}//end terms()

	/**
	 * The stored value a bound term is compared with: a thing IRI stands for its row's uuid.
	 *
	 * @param array<string,mixed> $term The IRI or literal.
	 *
	 * @return string
	 */
	private function boundValue(array $term): string {
		if ($term['type'] !== 'iri') {
			return (string) $term['value'];
		}

		$target = $this->iris->resolveObject(iri: (string) $term['value']);
		if ($target === null || $target->isSkolem() === true) {
			return (string) $term['value'];
		}

		return $target->object->uuid;
	}//end boundValue()
}//end class
