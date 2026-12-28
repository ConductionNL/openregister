<?php

/**
 * OpenRegister RelativeTimeSweep
 *
 * Selects the objects of a schema for which a `$age` condition holds, with
 * one indexed comparison instead of a per-object evaluation.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rules
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/rules-compose-read-transitions-and-time/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rules;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Object\AccessFlags;

/**
 * The query half of a relative-time rule (task 3.3b).
 *
 * {@see RelativeTimeEvaluation::comparisonFor()} compiles the condition into
 * one property, one operator and one instant; this class hands that to the
 * object search as an operator filter, so the database selects the due
 * objects (`WHERE <column> <= ?`) and nothing walks the schema in PHP.
 *
 * One call covers ONE organisation: a business-unit condition counts in the
 * organisation's calendar, so objects of two organisations can have two
 * thresholds. The organisation is therefore always part of the query
 * (`IS NULL` for objects without one), and a caller sweeping a schema asks
 * once per organisation.
 *
 * Selecting is all this does. What a due object then triggers (an automatic
 * transition, a notification) runs through its own engine, with that
 * engine's checks.
 *
 * @spec openspec/changes/rules-compose-read-transitions-and-time/specs/flow-engine/spec.md
 */
final class RelativeTimeSweep {

	/**
	 * The search operator each compiled comparison maps to.
	 *
	 * @var array<string, string>
	 */
	public const SEARCH_OPERATORS = ['<=' => 'lte', '>' => 'gt'];

	/**
	 * Constructor.
	 *
	 * @param RelativeTimeEvaluation    $evaluation The clock, the calendar and the compiled comparison.
	 * @param ObjectOperationsInterface $objects    The object search.
	 */
	public function __construct(
		private readonly RelativeTimeEvaluation $evaluation,
		private readonly ObjectOperationsInterface $objects,
	) {
	}//end __construct()

	/**
	 * The search query selecting the due objects of one schema and organisation.
	 *
	 * @param RelativeTimeSweepTarget $target The register, schema, organisation and further filters.
	 * @param mixed                   $node   The `$age` node.
	 *
	 * @return array<string, mixed>|null The query, or null when the node is not a `$age` node.
	 *
	 * @throws ConditionRefusedException When the condition or its calendar cannot be read.
	 * @throws InvalidArgumentException  When a further filter already constrains the compared property or `@self`.
	 *
	 * @spec openspec/changes/rules-compose-read-transitions-and-time/specs/flow-engine/spec.md
	 */
	public function query(RelativeTimeSweepTarget $target, mixed $node): ?array {
		$comparison = $this->evaluation->comparisonFor(node: $node, organisation: $target->organisation);
		if ($comparison === null) {
			return null;
		}

		$property = $comparison['property'];
		self::assertFiltersLeaveReservedKeys(filters: $target->filters, property: $property);

		$query = $target->filters;
		$query['@self']   = self::selfFilter(target: $target);
		$query[$property] = [self::SEARCH_OPERATORS[$comparison['operator']] => self::utc(instant: $comparison['value'])];

		return $query;
	}//end query()

	/**
	 * Refuse a further filter on the compared property or on `@self`, which the sweep sets itself.
	 *
	 * @param array<string, mixed> $filters  The further filters.
	 * @param string               $property The compared property.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a further filter constrains the compared property or `@self`.
	 *
	 * @spec openspec/changes/rules-compose-read-transitions-and-time/specs/flow-engine/spec.md
	 */
	private static function assertFiltersLeaveReservedKeys(array $filters, string $property): void {
		foreach ([$property, '@self'] as $reserved) {
			if (array_key_exists($reserved, $filters) === true) {
				throw new InvalidArgumentException(
					sprintf('A relative-time sweep sets "%s" itself; a further filter may not constrain it', $reserved)
				);
			}
		}
	}//end assertFiltersLeaveReservedKeys()

	/**
	 * The `@self` filter: the target's register and schema, and its organisation or `IS NULL` for objects without one.
	 *
	 * @param RelativeTimeSweepTarget $target The schema, register, organisation and further filters.
	 *
	 * @return array{register: string, schema: string, organisation: string}
	 *
	 * @spec openspec/changes/rules-compose-read-transitions-and-time/specs/flow-engine/spec.md
	 */
	private static function selfFilter(RelativeTimeSweepTarget $target): array {
		$organisation = 'IS NULL';
		if ($target->organisation !== null && $target->organisation !== '') {
			$organisation = $target->organisation;
		}

		return [
			'register' => (string)$target->register,
			'schema' => (string)$target->schema,
			'organisation' => $organisation,
		];
	}//end selfFilter()

	/**
	 * The due objects of one schema and organisation, as a request-bound caller sees them.
	 *
	 * The caller's RBAC and multitenancy both apply.
	 *
	 * @param RelativeTimeSweepTarget $target The register, schema, organisation and further filters.
	 * @param mixed                   $node   The `$age` node.
	 *
	 * @return array<int, mixed> The due objects; none when the node is not a `$age` node.
	 *
	 * @throws ConditionRefusedException When the condition or its calendar cannot be read.
	 * @throws InvalidArgumentException  When a further filter constrains the compared property or `@self`.
	 *
	 * @spec openspec/changes/rules-compose-read-transitions-and-time/specs/flow-engine/spec.md
	 */
	public function dueObjects(RelativeTimeSweepTarget $target, mixed $node): array {
		return $this->found(query: $this->query(target: $target, node: $node), access: new AccessFlags(rbac: true, multitenancy: true));
	}//end dueObjects()

	/**
	 * The due objects of one schema and organisation, for a background sweep.
	 *
	 * A background sweep has no request user, so neither RBAC nor multitenancy applies;
	 * the target's organisation still narrows the search.
	 *
	 * @param RelativeTimeSweepTarget $target The register, schema, organisation and further filters.
	 * @param mixed                   $node   The `$age` node.
	 *
	 * @return array<int, mixed> The due objects; none when the node is not a `$age` node.
	 *
	 * @throws ConditionRefusedException When the condition or its calendar cannot be read.
	 * @throws InvalidArgumentException  When a further filter constrains the compared property or `@self`.
	 *
	 * @spec openspec/changes/rules-compose-read-transitions-and-time/specs/flow-engine/spec.md
	 */
	public function dueObjectsUnscoped(RelativeTimeSweepTarget $target, mixed $node): array {
		return $this->found(query: $this->query(target: $target, node: $node), access: new AccessFlags(rbac: false, multitenancy: false));
	}//end dueObjectsUnscoped()

	/**
	 * The objects a compiled query finds, with these access checks.
	 *
	 * @param array<string, mixed>|null $query  The compiled query; null selects nothing.
	 * @param AccessFlags               $access Whether RBAC and multitenancy apply.
	 *
	 * @return array<int, mixed> The found objects, as a list; none for a count answer.
	 */
	private function found(?array $query, AccessFlags $access): array {
		if ($query === null) {
			return [];
		}

		$found = $this->objects->searchObjects(query: $query, _rbac: $access->rbac, _multitenancy: $access->multitenancy);
		if (is_array($found) === false) {
			return [];
		}

		return array_values($found);
	}//end found()

	/**
	 * The compiled instant in UTC, so stored values and the threshold share one offset.
	 *
	 * @param string $instant The compiled instant (ATOM).
	 *
	 * @return string The same instant, in UTC (ATOM).
	 */
	private static function utc(string $instant): string {
		return (new DateTimeImmutable($instant))->setTimezone(new DateTimeZone('UTC'))->format(DATE_ATOM);
	}//end utc()
}//end class
