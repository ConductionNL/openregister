<?php

/**
 * Names the operand a refused lifecycle state condition turned on: the tracer's
 * operand, else the first reference down the failing branch.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

use OCA\OpenRegister\Service\Rules\ConditionDialect;
use OCA\OpenRegister\Service\Rules\ConditionJudgement;
use OCA\OpenRegister\Service\Rules\ConditionTracer;
use OCA\OpenRegister\Service\Rules\RuleVocabulary;

/**
 * The operand of a refused state condition, for StateConditionEvaluator's refusal.
 *
 * @phpstan-import-type StateConditionFailure from StateConditionEvaluator
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class StateRefusalOperand {

	/**
	 * Traces a refused condition to the operand it turned on.
	 *
	 * @var ConditionTracer
	 */
	private readonly ConditionTracer $tracer;

	/**
	 * Constructor. The tracer only reads the dialect, so it is built over the same one.
	 *
	 * @param ConditionDialect $dialect Decides whether a clause holds.
	 */
	public function __construct(
		private readonly ConditionDialect $dialect,
	) {
		$this->tracer = new ConditionTracer(dialect: $dialect);
	}//end __construct()

	/**
	 * The property the clause that refused reads, or null when none is nameable.
	 *
	 * The tracer names the operand for a comparison and for the clauses of
	 * an `and`, but not for the single-argument `{"!!": {"var": "x"}}`
	 * idiom the lifecycle docs themselves use: its walk iterates a list of
	 * arguments, and that shape's argument is one object rather than a
	 * list, so the reference is never reached. Falling back to a local walk
	 * keeps the promise that a refusal names the clause that failed.
	 * Naming it here rather than widening ConditionTracer is deliberate:
	 * that file belongs to the rules engine and is owned by another lane.
	 *
	 * @param array<string, mixed> $failure The failed declaration and its document.
	 *
	 * @phpstan-param StateConditionFailure $failure
	 *
	 * @return string|null The reference path.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function of(array $failure): ?string {
		$trace = $this->tracer->trace(
			judgement: new ConditionJudgement(
				condition: $failure['condition'],
				document: $failure['document'],
				verdict: RuleVocabulary::VERDICT_REFUSED,
				message: $failure['message']
			)
		);

		return ($trace->getOperand() ?? $this->decidingReference(node: $failure['condition'], document: $failure['document']));
	}//end of()

	/**
	 * The property the clause that failed reads, walked locally.
	 *
	 * Only consulted when {@see ConditionTracer} named nothing, which happens
	 * for the single-argument `{"!!": {"var": "x"}}` idiom the lifecycle docs
	 * themselves use: the tracer's walk iterates a LIST of arguments, and that
	 * shape's argument is one object rather than a list.
	 *
	 * An `and` is descended into the first clause that does not hold, because
	 * naming a clause that DID hold is worse than naming nothing: it sends the
	 * reader to a field that is already filled in. An `or` failed in all of its
	 * clauses, so the first one is as good an answer as any.
	 *
	 * @param mixed $node The condition node.
	 * @param array<string, mixed> $document The evaluation document.
	 *
	 * @return string|null The reference path, or null when the condition reads nothing.
	 */
	private function decidingReference(mixed $node, array $document): ?string {
		if (self::isJunction(node: $node) === false) {
			return self::firstReferenceOf(node: $node);
		}

		$found = $this->failingClause(junction: $node, document: $document);
		if ($found === []) {
			return null;
		}

		return $this->decidingReference(node: $found[0], document: $document);
	}//end decidingReference()

	/**
	 * Whether a node is a single `and` or `or` over a list of clauses.
	 *
	 * @param mixed $node The condition node.
	 *
	 * @return bool True when it is.
	 */
	private static function isJunction(mixed $node): bool {
		return is_array($node) === true && count($node) === 1
			&& in_array(array_key_first($node), ['and', 'or'], true) === true
			&& is_array($node[array_key_first($node)]) === true;
	}//end isJunction()

	/**
	 * The clause of a junction to descend into: an `and`'s first clause that does not hold, an `or`'s first.
	 *
	 * @param array<string, array<mixed>> $junction The `and` or `or` node.
	 * @param array<string, mixed>        $document The evaluation document.
	 *
	 * @return array<int, mixed> The clause as a one-item list, or an empty list when there is none.
	 */
	private function failingClause(array $junction, array $document): array {
		$op = array_key_first($junction);
		foreach ($junction[$op] as $clause) {
			if ($op === 'or' || $this->dialect->holds(node: $clause, document: $document) === false) {
				return [$clause];
			}
		}

		return [];
	}//end failingClause()

	/**
	 * The first property a condition reads, by its declared path.
	 *
	 * Both dialects are walked: JSONLogic spells a reference `var`, the JSON
	 * AST spells it `prop`.
	 *
	 * @param mixed $node The condition node.
	 *
	 * @return string|null The reference path, or null when the condition reads nothing.
	 */
	private static function firstReferenceOf(mixed $node): ?string {
		if (is_array($node) === false) {
			return null;
		}

		foreach ($node as $key => $value) {
			$found = self::referenceUnder(key: $key, value: $value);
			if ($found !== null) {
				return $found;
			}
		}

		return null;
	}//end firstReferenceOf()

	/**
	 * The reference one node entry declares, or the first one nested in it.
	 *
	 * A `var` or `prop` entry is a reference, never descended into, even when
	 * its path is unusable.
	 *
	 * @param int|string $key   The entry key.
	 * @param mixed      $value The entry value.
	 *
	 * @return string|null The reference path.
	 */
	private static function referenceUnder(int|string $key, mixed $value): ?string {
		if ($key !== 'var' && $key !== 'prop') {
			return self::firstReferenceOf(node: $value);
		}

		return self::pathOf(value: $value);
	}//end referenceUnder()

	/**
	 * The path a `var` or `prop` names: the value itself, or the first element of its list form; null when empty.
	 *
	 * @param mixed $value The operand of `var` or `prop`.
	 *
	 * @return string|null The path.
	 */
	private static function pathOf(mixed $value): ?string {
		$path = $value;
		if (is_array($value) === true) {
			$path = ($value[0] ?? null);
		}

		if (is_string($path) === false || $path === '') {
			return null;
		}

		return $path;
	}//end pathOf()
}//end class
