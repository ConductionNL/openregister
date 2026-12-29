<?php

/**
 * OpenRegister BgpPlanner
 *
 * Resolves a basic graph pattern to scans through the predicate map.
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
use OCA\OpenRegister\Db\MagicMapper\Plan\Union;
use OCA\OpenRegister\Db\MagicMapper\PredicateMap;
use OCA\OpenRegister\Service\Sparql\IriResolver;
use OCA\OpenRegister\Service\Sparql\SchemaRef;

/**
 * Resolves a basic graph pattern through the caller's predicate maps (design section 3.1).
 *
 * The triples are grouped by subject: one group is one row of one schema, so two patterns on the
 * same subject are columns of the same scan. `?s a <type>` fixes the schema; without a type, every
 * schema in the dataset that maps all of the group's predicates is a candidate and the candidates'
 * scans are unioned. A variable shared between groups is a join pair: a subject variable reads the
 * row's `_uuid`, an object variable the predicate's column, so `?a ex:rel ?b . ?b ...` joins the
 * relation column to the related row. A bound object is a filter on its column. A group no schema
 * maps matches nothing, so the whole pattern is empty for this caller and no statement runs: a
 * hidden property has no predicate in the caller's map and cannot be observed.
 *
 * What the engine cannot express yet answers `unsupported_feature`: an unbound predicate (the
 * unpivot scan, X4), a property path, a variable `rdf:type` and a candidate union joined to another
 * group (join pairs on a union alias).
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Planner
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-F.1
 */
final class BgpPlanner {

	private const UUID = '_uuid';

	/**
	 * Groups the triples by subject.
	 *
	 * @var SubjectGroups
	 */
	private readonly SubjectGroups $groups;

	/**
	 * Unions and joins the group plans.
	 *
	 * @var PatternJoins
	 */
	private readonly PatternJoins $joins;

	/**
	 * Create the planner.
	 *
	 * @param IriResolver $iris Turns thing IRIs into rows.
	 */
	public function __construct(
		private readonly IriResolver $iris,
	) {
		$this->groups = new SubjectGroups();
		$this->joins  = new PatternJoins();
	}//end __construct()

	/**
	 * Plan a basic graph pattern.
	 *
	 * @param list<list<array<string,mixed>>> $triples The triples.
	 * @param list<PlannerSchema> $schemas The dataset.
	 *
	 * @return PatternPlan|null The plan, or null when a group matches no schema.
	 *
	 * @throws SparqlPlanningException When the pattern needs an engine extension that has not landed.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-F.1
	 */
	public function plan(array $triples, array $schemas): ?PatternPlan {
		$groups = $this->groups->of(triples: $triples);
		$plans  = [];
		foreach (array_values($groups) as $index => $group) {
			$plan = $this->groupPlan(group: $group, schemas: $schemas, index: $index);
			if ($plan === null) {
				return null;
			}

			$plans[] = $plan;
		}

		if (count($plans) > 1) {
			foreach ($plans as $plan) {
				if ($plan->root instanceof Union) {
					throw new SparqlPlanningException(
						errorCode: SparqlPlanningException::UNSUPPORTED_FEATURE,
						detail: 'a pattern matching several schemas joined to another pattern'
					);
				}
			}
		}

		return $this->joins->joined(first: array_shift($plans), plans: $plans);
	}//end plan()

	/**
	 * The plan of one subject group: a scan, or the union of its candidate scans.
	 *
	 * @param array<string,mixed> $group   The group.
	 * @param list<PlannerSchema> $schemas The dataset.
	 * @param int $index   The group's position, for its aliases.
	 *
	 * @return PatternPlan|null
	 */
	private function groupPlan(array $group, array $schemas, int $index): ?PatternPlan {
		$sides = [];
		foreach ($this->candidates(group: $group, schemas: $schemas) as $position => $schema) {
			$sides[] = $this->scanPlan(group: $group, schema: $schema, alias: 'g'.$index.'s'.$position);
		}

		if ($sides === []) {
			return null;
		}

		if (count($sides) === 1) {
			return $sides[0];
		}

		return $this->joins->unioned(sides: $sides, alias: 'g'.$index.'u');
	}//end groupPlan()

	/**
	 * The schemas that can hold the group's subject: right type, every predicate mapped, the IRI's own table.
	 *
	 * @param array<string,mixed> $group   The group.
	 * @param list<PlannerSchema> $schemas The dataset.
	 *
	 * @return list<PlannerSchema>
	 */
	private function candidates(array $group, array $schemas): array {
		$target = null;
		if ($group['subject']['type'] === 'iri') {
			$target = $this->iris->resolveObject(iri: (string) $group['subject']['value']);
			if ($target === null || $target->isSkolem() === true) {
				return [];
			}
		}

		$matching = [];
		foreach ($schemas as $schema) {
			if ($target !== null && self::sameTable(left: $schema->table, right: $target->object->table) === false) {
				continue;
			}

			if (self::maps(group: $group, predicates: $schema->predicates) === true) {
				$matching[] = $schema;
			}
		}

		return $matching;
	}//end candidates()

	/**
	 * Whether two table references name the same register and schema.
	 *
	 * @param SchemaRef $left  One table.
	 * @param SchemaRef $right The other.
	 *
	 * @return bool
	 */
	private static function sameTable(SchemaRef $left, SchemaRef $right): bool {
		return $left->register === $right->register && $left->schema === $right->schema;
	}//end sameTable()

	/**
	 * Whether a predicate map has the group's type and every one of its predicates.
	 *
	 * @param array<string,mixed> $group      The group.
	 * @param PredicateMap $predicates The map.
	 *
	 * @return bool
	 */
	private static function maps(array $group, PredicateMap $predicates): bool {
		foreach ($group['types'] as $type) {
			if ($type !== $predicates->typeIri()) {
				return false;
			}
		}

		foreach ($group['triples'] as [$predicate]) {
			if ($predicates->column(predicate: (string) $predicate['value']) === null) {
				return false;
			}
		}

		return true;
	}//end maps()

	/**
	 * One candidate's scan, with its variables and the filters of its bound terms.
	 *
	 * @param array<string,mixed> $group  The group.
	 * @param PlannerSchema $schema The candidate.
	 * @param string $alias  The scan alias.
	 *
	 * @return PatternPlan
	 *
	 * @throws SparqlPlanningException When one variable names two columns of the same row.
	 */
	private function scanPlan(array $group, PlannerSchema $schema, string $alias): PatternPlan {
		$terms = [[$group['subject'], self::UUID]];
		foreach ($group['triples'] as [$predicate, $object]) {
			$terms[] = [$object, (string) $schema->predicates->column(predicate: (string) $predicate['value'])];
		}

		$variables  = [];
		$conditions = [];
		foreach ($terms as [$term, $column]) {
			$ref = new ColumnRef(alias: $alias, column: $column);
			if (in_array($term['type'], ['var', 'bnode'], true) === true) {
				$key = $this->groups->key(term: $term);
				if (isset($variables[$key]) === true && $variables[$key]->name() !== $ref->name()) {
					throw new SparqlPlanningException(
						errorCode: SparqlPlanningException::UNSUPPORTED_FEATURE,
						detail: 'one variable for two properties of the same subject'
					);
				}

				$variables[$key] = $ref;
				continue;
			}

			$value = $this->boundValue(term: $term);
			if (isset($conditions[$ref->name()]) === true && $conditions[$ref->name()] !== $value) {
				throw new SparqlPlanningException(
					errorCode: SparqlPlanningException::UNSUPPORTED_FEATURE,
					detail: 'two bound values for one property of the same subject'
				);
			}

			$conditions[$ref->name()] = $value;
		}

		$scan = new Scan(target: new ScanTarget(register: $schema->table->register, schema: $schema->table->schema), alias: $alias);

		return new PatternPlan(root: $scan, variables: $variables, conditions: $conditions);
	}//end scanPlan()

	/**
	 * The stored value a bound term is compared with: a thing IRI stands for its row's uuid.
	 *
	 * @param array<string,mixed> $term The IRI or literal.
	 *
	 * @return string
	 */
	private function boundValue(array $term): string {
		if ($term['type'] === 'iri') {
			$target = $this->iris->resolveObject(iri: (string) $term['value']);
			if ($target !== null && $target->isSkolem() === false) {
				return $target->object->uuid;
			}
		}

		return (string) $term['value'];
	}//end boundValue()
}//end class
