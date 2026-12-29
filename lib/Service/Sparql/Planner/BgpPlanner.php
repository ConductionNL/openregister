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
 * relation column to the related row. A group no schema maps matches nothing, so the whole pattern
 * is empty for this caller and no statement runs: a hidden property has no predicate in the
 * caller's map and cannot be observed.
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

	/**
	 * Groups the triples by subject.
	 *
	 * @var SubjectGroups
	 */
	private readonly SubjectGroups $groups;

	/**
	 * Plans one group's scan in one schema.
	 *
	 * @var ScanPlanner
	 */
	private readonly ScanPlanner $scans;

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
		$this->scans  = new ScanPlanner(iris: $iris);
		$this->joins  = new PatternJoins();
	}//end __construct()

	/**
	 * Plan a basic graph pattern.
	 *
	 * @param list<list<array<string,mixed>>> $triples The triples.
	 * @param list<PlannerSchema>             $schemas The dataset.
	 *
	 * @return PatternPlan|null The plan, or null when a group matches no schema.
	 *
	 * @throws SparqlPlanningException When the pattern needs an engine extension that has not landed.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-F.1
	 */
	public function plan(array $triples, array $schemas): ?PatternPlan {
		$plans = $this->groupPlans(groups: $this->groups->of(triples: $triples), schemas: $schemas);
		if ($plans === null) {
			return null;
		}

		self::refuseJoinedUnions(plans: $plans);

		return $this->joins->joined(first: array_shift($plans), plans: $plans);
	}//end plan()

	/**
	 * Every group's plan, or null when one group matches no schema.
	 *
	 * @param list<SubjectGroup>  $groups  The groups.
	 * @param list<PlannerSchema> $schemas The dataset.
	 *
	 * @return list<PatternPlan>|null
	 */
	private function groupPlans(array $groups, array $schemas): ?array {
		$plans = [];
		foreach ($groups as $group) {
			$plan = $this->groupPlan(group: $group, schemas: $schemas);
			if ($plan === null) {
				return null;
			}

			$plans[] = $plan;
		}

		return $plans;
	}//end groupPlans()

	/**
	 * Refuse a several-schema union joined to another group: join pairs cannot name a union alias yet.
	 *
	 * @param list<PatternPlan> $plans The group plans.
	 *
	 * @return void
	 *
	 * @throws SparqlPlanningException For such a union.
	 */
	private static function refuseJoinedUnions(array $plans): void {
		if (count($plans) < 2) {
			return;
		}

		foreach ($plans as $plan) {
			if ($plan->root instanceof Union) {
				throw new SparqlPlanningException(
					errorCode: SparqlPlanningException::UNSUPPORTED_FEATURE,
					detail: 'a pattern matching several schemas joined to another pattern'
				);
			}
		}
	}//end refuseJoinedUnions()

	/**
	 * The plan of one subject group: a scan, or the union of its candidate scans.
	 *
	 * @param SubjectGroup        $group   The group.
	 * @param list<PlannerSchema> $schemas The dataset.
	 *
	 * @return PatternPlan|null
	 */
	private function groupPlan(SubjectGroup $group, array $schemas): ?PatternPlan {
		$sides = [];
		foreach ($this->candidates(group: $group, schemas: $schemas) as $position => $schema) {
			$candidate = new ScanCandidate(schema: $schema, alias: $group->prefix.'s'.$position);
			$sides[]   = $this->scans->plan(group: $group, candidate: $candidate);
		}

		return match (count($sides)) {
			0 => null,
			1 => $sides[0],
			default => $this->joins->unioned(sides: $sides, alias: $group->prefix.'u'),
		};
	}//end groupPlan()

	/**
	 * The schemas that can hold the group's subject: right type, every predicate mapped, the IRI's own table.
	 *
	 * @param SubjectGroup        $group   The group.
	 * @param list<PlannerSchema> $schemas The dataset.
	 *
	 * @return list<PlannerSchema>
	 */
	private function candidates(SubjectGroup $group, array $schemas): array {
		$matching = array_filter($schemas, static fn (PlannerSchema $schema): bool => self::maps(group: $group, predicates: $schema->predicates));
		if ($group->subject['type'] !== 'iri') {
			return array_values($matching);
		}

		$table = $this->tableOf(iri: (string) $group->subject['value']);

		return array_values(array_filter($matching, static fn (PlannerSchema $schema): bool => self::sameTable(left: $schema->table, right: $table)));
	}//end candidates()

	/**
	 * The table a thing IRI's row lives in, or null for anything else.
	 *
	 * @param string $iri The IRI.
	 *
	 * @return SchemaRef|null
	 */
	private function tableOf(string $iri): ?SchemaRef {
		$target = $this->iris->resolveObject(iri: $iri);
		if ($target === null || $target->isSkolem() === true) {
			return null;
		}

		return $target->object->table;
	}//end tableOf()

	/**
	 * Whether two table references name the same register and schema; never for a missing one.
	 *
	 * @param SchemaRef      $left  One table.
	 * @param SchemaRef|null $right The other.
	 *
	 * @return bool
	 */
	private static function sameTable(SchemaRef $left, ?SchemaRef $right): bool {
		return $right !== null && $left->register === $right->register && $left->schema === $right->schema;
	}//end sameTable()

	/**
	 * Whether a predicate map has the group's type and every one of its predicates.
	 *
	 * @param SubjectGroup $group      The group.
	 * @param PredicateMap $predicates The map.
	 *
	 * @return bool
	 */
	private static function maps(SubjectGroup $group, PredicateMap $predicates): bool {
		foreach ($group->types as $type) {
			if ($type !== $predicates->typeIri()) {
				return false;
			}
		}

		foreach ($group->triples as [$predicate]) {
			if ($predicates->column(predicate: (string) $predicate['value']) === null) {
				return false;
			}
		}

		return true;
	}//end maps()
}//end class
