<?php

/**
 * Evaluating a condition that references other conditions by name.
 *
 * 🔴 AN UNRESOLVABLE REFERENCE THROWS. It does not return false. A rules
 * engine that answers false for what it could not resolve fails OPEN one
 * negation later: `{"not": {"$condition": "spoedeisend"}}` with `spoedeisend`
 * missing would evaluate to TRUE and the rule would fire on everything. That is
 * the shape ADR-005 is written against — "a rule that cannot be evaluated is a
 * refusal, never a silent pass" — and a `bool` return has nowhere to put it, so
 * the refusal travels as {@see ConditionRefusedException} and the caller
 * records it in the run log.
 *
 * 🔑 THE REFERENCE IS RESOLVED, NOT SPLICED. The referenced expression is
 * evaluated in its own right, so a correction to the named condition reaches
 * every rule that names it without any rule being rewritten (D-1).
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rules
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rules;

/**
 * Evaluates a condition, resolving `$condition` references as it goes.
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
class NamedConditionEvaluator {

	/**
	 * Constructor.
	 *
	 * @param ConditionDialect      $dialect The evaluator both dialects go through.
	 * @param NamedConditionLibraryInterface $library The vocabulary and its walk.
	 * @param RelativeTimeEvaluation|null $time The `$age` evaluation; without it a `$age` node refuses.
	 */
	public function __construct(
		private readonly ConditionDialect $dialect,
		private readonly NamedConditionLibraryInterface $library,
		private readonly ?RelativeTimeEvaluation $time = null,
	) {
	}//end __construct()

	/**
	 * Whether a condition holds, resolving named references.
	 *
	 * @param mixed               $node       The condition node.
	 * @param ConditionEvaluation $evaluation The document, the named conditions in scope and the composition depth so far.
	 *
	 * @return bool True when it holds.
	 *
	 * @throws ConditionRefusedException When a reference cannot be resolved.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function holds(mixed $node, ConditionEvaluation $evaluation): bool {
		return $this->evaluate(node: $node, evaluation: $evaluation);
	}//end holds()

	/**
	 * Whether a condition holds, counting an unresolvable named reference as holding.
	 *
	 * For a restriction (a hidden, frozen or required field) an unresolvable
	 * condition keeps the restriction on rather than quietly lifting it.
	 *
	 * @param mixed               $node       The condition node.
	 * @param ConditionEvaluation $evaluation The document, the named conditions in scope and the composition depth so far.
	 *
	 * @return bool True when it holds, or when a named condition in it cannot be resolved.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function holdsOrUnresolved(mixed $node, ConditionEvaluation $evaluation): bool {
		try {
			return $this->evaluate(node: $node, evaluation: $evaluation);
		} catch (ConditionRefusedException) {
			return true;
		}
	}//end holdsOrUnresolved()

	/**
	 * Whether a condition holds within one evaluation.
	 *
	 * @param mixed               $node       The condition node.
	 * @param ConditionEvaluation $evaluation The document, library and depth.
	 *
	 * @return bool True when it holds.
	 *
	 * @throws ConditionRefusedException When a reference cannot be resolved.
	 */
	private function evaluate(mixed $node, ConditionEvaluation $evaluation): bool {
		if ($this->isLeaf(node: $node) === true) {
			return $this->dialect->holds(node: $node, document: $evaluation->document);
		}

		if (array_key_exists(NamedConditionLibraryInterface::REF, $node) === true) {
			return $this->holdsReference(name: (string)$node[NamedConditionLibraryInterface::REF], evaluation: $evaluation);
		}

		if (array_key_exists(RelativeTimeCondition::KEY, $node) === true) {
			return $this->holdsRelativeTime(node: $node, evaluation: $evaluation);
		}

		// A node with no reference inside goes to the dialect whole: composition costs nothing
		// on the common case, and the two evaluators cannot disagree about ordinary nodes.
		if ($this->composesNothing(node: $node) === true) {
			return $this->dialect->holds(node: $node, document: $evaluation->document);
		}

		return $this->holdsBranch(node: $node, evaluation: $evaluation);
	}//end evaluate()

	/**
	 * Whether a node is not a non-empty array, so the dialect reads it whole.
	 *
	 * @param mixed $node The condition node.
	 *
	 * @return bool
	 */
	private function isLeaf(mixed $node): bool {
		return is_array($node) === false || $node === [];
	}//end isLeaf()

	/**
	 * Whether an array node has no reference and no relative time inside, so the dialect can take it whole.
	 *
	 * @param array<mixed> $node The condition node.
	 *
	 * @return bool
	 */
	private function composesNothing(array $node): bool {
		return $this->library->referencesIn(node: $node) === [] && self::containsRelativeTime(node: $node) === false;
	}//end composesNothing()

	/**
	 * Whether a `$age` node holds now (task 1.2b, design question 2).
	 *
	 * Evaluated here rather than in the dialect, so it works in administered
	 * validations and inside named conditions alike. Without the time
	 * evaluation it REFUSES: a dialect handed `$age` reads an unknown operator,
	 * and a false there fails open one negation later.
	 *
	 * @param array<string, mixed> $node       The `$age` node.
	 * @param ConditionEvaluation  $evaluation The document and the object's organisation.
	 *
	 * @return bool True when it holds.
	 *
	 * @throws ConditionRefusedException When it cannot be evaluated.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	private function holdsRelativeTime(array $node, ConditionEvaluation $evaluation): bool {
		if ($this->time === null) {
			throw new ConditionRefusedException(
				conditionName: RelativeTimeCondition::KEY,
				why: 'relative time is not available where this condition is evaluated'
			);
		}

		return $this->time->holds(node: $node, evaluation: $evaluation);
	}//end holdsRelativeTime()

	/**
	 * Whether a node holds a `$age` condition anywhere inside it.
	 *
	 * @param mixed $node The node.
	 *
	 * @return bool True when it does.
	 */
	private static function containsRelativeTime(mixed $node): bool {
		if (is_array($node) === false) {
			return false;
		}

		foreach ($node as $key => $value) {
			if ((string)$key === RelativeTimeCondition::KEY || self::containsRelativeTime(node: $value) === true) {
				return true;
			}
		}

		return false;
	}//end containsRelativeTime()

	/**
	 * Resolve one reference and evaluate what it names, one level deeper.
	 *
	 * @param string              $name       The referenced condition.
	 * @param ConditionEvaluation $evaluation The document, library and depth.
	 *
	 * @return bool True when it holds.
	 *
	 * @throws ConditionRefusedException When it cannot be resolved.
	 */
	private function holdsReference(string $name, ConditionEvaluation $evaluation): bool {
		$why = $this->whyUnresolvable(name: $name, evaluation: $evaluation);
		if ($why !== null) {
			throw new ConditionRefusedException(conditionName: $name, why: $why);
		}

		return $this->evaluate(node: $evaluation->library[$name]['expression'], evaluation: $evaluation->deeper());
	}//end holdsReference()

	/**
	 * Why a reference cannot be resolved, or null when it can.
	 *
	 * @param string              $name       The referenced condition.
	 * @param ConditionEvaluation $evaluation The document, library and depth.
	 *
	 * @return string|null The reason.
	 */
	private function whyUnresolvable(string $name, ConditionEvaluation $evaluation): ?string {
		if ($evaluation->depth >= NamedConditionLibraryInterface::MAX_DEPTH) {
			return sprintf('composition is deeper than the administered depth of %d', NamedConditionLibraryInterface::MAX_DEPTH);
		}

		if (array_key_exists($name, $evaluation->library) === false) {
			return 'it is not declared in this schema\'s condition library';
		}

		return $this->whyNoExpression(declaration: $evaluation->library[$name]);
	}//end whyUnresolvable()

	/**
	 * Why a declared condition has nothing to evaluate, or null when it has.
	 *
	 * @param mixed $declaration The condition as the library declares it.
	 *
	 * @return string|null The reason.
	 */
	private function whyNoExpression(mixed $declaration): ?string {
		if (is_array($declaration) === true && array_key_exists('expression', $declaration) === true) {
			return null;
		}

		return 'it is declared with no expression behind it';
	}//end whyNoExpression()

	/**
	 * Evaluate a branch node whose children may hold references.
	 *
	 * Only `and`, `or` and `not` are composed here. Every other node holding a
	 * reference is a shape this evaluator does not understand, and the honest
	 * answer to that is a refusal rather than a guess: a silently mis-evaluated
	 * `if` is a rule that fires on the wrong half of its own branch.
	 *
	 * @param array<string, mixed> $node       The node.
	 * @param ConditionEvaluation  $evaluation The document, library and depth.
	 *
	 * @return bool True when it holds.
	 *
	 * @throws ConditionRefusedException When the shape is one this cannot compose.
	 */
	private function holdsBranch(array $node, ConditionEvaluation $evaluation): bool {
		$op = (string)array_key_first($node);
		if ($op === 'not' || $op === '!') {
			return $this->holdsNegation(value: $node[$op], evaluation: $evaluation);
		}

		if ($this->isJunction(node: $node) === true) {
			return $this->holdsJunction(node: $node, evaluation: $evaluation);
		}

		throw $this->refusalForBranch(node: $node, op: $op);
	}//end holdsBranch()

	/**
	 * The refusal for a node holding a reference inside an operator this cannot compose.
	 *
	 * @param array<string, mixed> $node The node.
	 * @param string               $op   The operator the reference sits inside.
	 *
	 * @return ConditionRefusedException The refusal, naming the conditions it found.
	 */
	private function refusalForBranch(array $node, string $op): ConditionRefusedException {
		$names = $this->library->referencesIn(node: $node);
		$what  = 'a named condition';
		if ($names === []) {
			$names = [RelativeTimeCondition::KEY];
			$what  = 'a relative-time condition';
		}

		return new ConditionRefusedException(
			conditionName: implode(', ', $names),
			why: sprintf('%s sits inside "%s", which this evaluator cannot compose', $what, $op)
		);
	}//end refusalForBranch()

	/**
	 * Whether a `not` branch holds.
	 *
	 * `{"not": {...}}` and `{"not": [{...}]}` both appear in the corpus, so a
	 * single-element list is read as the node it wraps.
	 *
	 * @param mixed               $value      What the branch carries.
	 * @param ConditionEvaluation $evaluation The document, library and depth.
	 *
	 * @return bool True when the negation holds.
	 *
	 * @throws ConditionRefusedException When the child shape is one this cannot compose.
	 */
	private function holdsNegation(mixed $value, ConditionEvaluation $evaluation): bool {
		$child = $value;
		if (is_array($value) === true && array_is_list($value) === true) {
			$child = ($value[0] ?? null);
		}

		return ($this->evaluate(node: $child, evaluation: $evaluation) === false);
	}//end holdsNegation()

	/**
	 * Whether a node is an `and` or `or` branch carrying an array.
	 *
	 * @param array<string, mixed> $node The node.
	 *
	 * @return bool True for a junction this evaluator composes.
	 */
	private function isJunction(array $node): bool {
		$op = (string)array_key_first($node);
		return in_array($op, ['and', 'or'], true) === true && is_array($node[$op]) === true;
	}//end isJunction()

	/**
	 * Whether an `and` or `or` branch holds.
	 *
	 * Short-circuits exactly as it did: `and` stops on the first child that
	 * does not hold, `or` on the first that does, and an empty list is true for
	 * `and` and false for `or`. A map rather than a list is one child.
	 *
	 * @param array<string, mixed> $node       The junction node.
	 * @param ConditionEvaluation  $evaluation The document, library and depth.
	 *
	 * @return bool True when the junction holds.
	 *
	 * @throws ConditionRefusedException When a child shape is one this cannot compose.
	 */
	private function holdsJunction(array $node, ConditionEvaluation $evaluation): bool {
		$op       = (string)array_key_first($node);
		$children = $node[$op];
		if (array_is_list($children) === false) {
			$children = [$children];
		}

		// `and` stops on a child that does not hold, `or` on one that does.
		$stopOn = ($op === 'or');
		foreach ($children as $child) {
			if ($this->evaluate(node: $child, evaluation: $evaluation) === $stopOn) {
				return $stopOn;
			}
		}

		return ($stopOn === false);
	}//end holdsJunction()
}//end class
