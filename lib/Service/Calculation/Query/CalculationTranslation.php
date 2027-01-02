<?php

/**
 * OpenRegister CalculationTranslation
 *
 * Rewrites one temporal calculation's filter or sort as a condition on stored dates.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Calculation\Query
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Calculation\Query;

use OCA\OpenRegister\Kernel\Contracts\Core\UntranslatableCalculationException;

/**
 * The translation of filters and sorts for one calculation; see
 * TemporalQueryTranslator for the supported shapes.
 *
 * @spec openspec/specs/computed-fields/spec.md#requirement-read-time-evaluation
 */
class CalculationTranslation
{
	private const COMPARISONS = ['lt' => '<', 'lte' => '<=', 'gt' => '>', 'gte' => '>='];

	private const FLIPPED = ['<' => '>', '<=' => '>=', '>' => '<', '>=' => '<=', '=' => '='];

	/**
	 * How many operands each boolean operator takes; -1 is one or more.
	 */
	private const ARITY = ['and' => -1, 'not' => 1, 'eq' => 2, 'lt' => 2, 'lte' => 2, 'gt' => 2, 'gte' => 2];

	/**
	 * Moves whole-unit differences onto ranges of the stored date.
	 *
	 * @var DifferenceBounds
	 */
	private readonly DifferenceBounds $bounds;

	/**
	 * @param string           $name     The calculation's property name.
	 * @param TemporalOperands $operands The operand reader, with the request's now.
	 */
	public function __construct(public readonly string $name, private readonly TemporalOperands $operands)
	{
		$this->bounds = new DifferenceBounds();
	}//end __construct()

	/**
	 * A boolean calculation filtered on true or false.
	 *
	 * @param mixed $expression The calculation's expression.
	 * @param bool  $wanted     The value the client asked for.
	 *
	 * @return TemporalPredicate
	 *
	 * @throws UntranslatableCalculationException When the expression has no query form.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-read-time-evaluation
	 */
	public function filter(mixed $expression, bool $wanted): TemporalPredicate
	{
		$predicate = $this->condition(node: $expression);
		if ($wanted === true) {
			return $predicate;
		}

		return new TemporalPredicate(kind: 'not', parts: ['children' => [$predicate]]);
	}//end filter()

	/**
	 * A date-difference calculation compared with a number the client gave.
	 *
	 * @param mixed           $expression The calculation's expression.
	 * @param ValueComparison $comparison The operator and the number.
	 *
	 * @return TemporalPredicate
	 *
	 * @throws UntranslatableCalculationException When the expression has no query form.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-read-time-evaluation
	 */
	public function filterValue(mixed $expression, ValueComparison $comparison): TemporalPredicate
	{
		return $this->bounds->condition(difference: $this->requireDifference(node: $expression), comparison: $comparison);
	}//end filterValue()

	/**
	 * A sort on a date property or a date difference.
	 *
	 * @param mixed  $expression The calculation's expression.
	 * @param string $direction  asc or desc, any case.
	 *
	 * @return TemporalOrder
	 *
	 * @throws UntranslatableCalculationException When the expression has no query form.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-read-time-evaluation
	 */
	public function order(mixed $expression, string $direction): TemporalOrder
	{
		$descending = strtoupper($direction) === 'DESC';
		$columns    = $this->operands->columns(node: $expression);
		if ($columns === null) {
			$difference = $this->requireDifference(node: $expression);
			$columns    = $difference->properties;
			$descending = $descending !== $difference->columnIsFrom;
		}

		return new TemporalOrder(properties: $columns, direction: match ($descending) {
			true => 'DESC',
			false => 'ASC',
		});
	}//end order()

	/**
	 * Translate one boolean node.
	 *
	 * @param mixed $node The node.
	 *
	 * @return TemporalPredicate
	 *
	 * @throws UntranslatableCalculationException When the node has no query form.
	 */
	private function condition(mixed $node): TemporalPredicate
	{
		$operator = $this->operands->operatorOf(node: $node);
		$args     = $this->operands->listOf(args: $node[$operator] ?? null);
		$this->requireArity(operator: $operator, args: $args);

		return match ($operator) {
			'and' => new TemporalPredicate(
				kind: 'all',
				parts: ['children' => array_map(fn (mixed $child): TemporalPredicate => $this->condition(node: $child), $args)]
			),
			'not' => new TemporalPredicate(kind: 'not', parts: ['children' => [$this->condition(node: $args[0])]]),
			'eq' => $this->equality(args: $args),
			default => $this->comparison(operator: self::COMPARISONS[$operator], args: $args),
		};
	}//end condition()

	/**
	 * Refuse an operator the query cannot express, or one with the wrong number of operands.
	 *
	 * @param string      $operator The operator.
	 * @param list<mixed> $args     Its operands.
	 *
	 * @return void
	 *
	 * @throws UntranslatableCalculationException When it cannot be expressed.
	 */
	private function requireArity(string $operator, array $args): void
	{
		$valid = match (self::ARITY[$operator] ?? null) {
			null => false,
			-1 => $args !== [],
			default => count($args) === self::ARITY[$operator],
		};
		if ($valid === false) {
			throw new UntranslatableCalculationException(calculation: $this->name, reason: sprintf('"%s" has no query form.', $operator));
		}
	}//end requireArity()

	/**
	 * A comparison of two operands, either way round.
	 *
	 * @param string      $operator One of <, <=, >, >=.
	 * @param list<mixed> $args     The two operands.
	 *
	 * @return TemporalPredicate
	 *
	 * @throws UntranslatableCalculationException When the comparison has no query form.
	 */
	private function comparison(string $operator, array $args): TemporalPredicate
	{
		$predicate = $this->oriented(operator: $operator, pair: $args)
			?? $this->oriented(operator: self::FLIPPED[$operator], pair: array_reverse($args));
		if ($predicate === null) {
			throw new UntranslatableCalculationException(
				calculation: $this->name,
				reason: 'a comparison must set one stored date against now, a date or a number.'
			);
		}

		return $predicate;
	}//end comparison()

	/**
	 * A comparison whose first operand reads stored data, or null when it does not.
	 *
	 * @param string      $operator One of =, <, <=, >, >=.
	 * @param list<mixed> $pair     The stored side, then the fixed side.
	 *
	 * @return TemporalPredicate|null
	 */
	private function oriented(string $operator, array $pair): ?TemporalPredicate
	{
		return $this->differenceComparison(operator: $operator, pair: $pair)
			?? $this->dateComparison(operator: $operator, pair: $pair);
	}//end oriented()

	/**
	 * A date difference compared with an integer, or null.
	 *
	 * @param string      $operator One of =, <, <=, >, >=.
	 * @param list<mixed> $pair     The difference, then the integer.
	 *
	 * @return TemporalPredicate|null
	 */
	private function differenceComparison(string $operator, array $pair): ?TemporalPredicate
	{
		$difference = $this->operands->difference(node: $pair[0]);
		if ($difference === null || is_int($pair[1]) === false) {
			return null;
		}

		return $this->bounds->condition(difference: $difference, comparison: new ValueComparison(operator: $operator, value: $pair[1]));
	}//end differenceComparison()

	/**
	 * A stored date compared with a fixed moment, or null.
	 *
	 * @param string      $operator One of <, <=, >, >= (= has no date form).
	 * @param list<mixed> $pair     The stored date, then the moment.
	 *
	 * @return TemporalPredicate|null
	 */
	private function dateComparison(string $operator, array $pair): ?TemporalPredicate
	{
		$columns = $this->operands->columns(node: $pair[0]);
		$moment  = $this->operands->moment(node: $pair[1]);
		if ($columns === null || $moment === null || $operator === '=') {
			return null;
		}

		return new TemporalPredicate(kind: 'compare', parts: ['properties' => $columns, 'operator' => $operator, 'value' => $moment]);
	}//end dateComparison()

	/**
	 * An equality: a difference with a number, or a plain property with a literal.
	 *
	 * @param list<mixed> $args The two operands.
	 *
	 * @return TemporalPredicate
	 *
	 * @throws UntranslatableCalculationException When the equality has no query form.
	 */
	private function equality(array $args): TemporalPredicate
	{
		foreach ([$args, array_reverse($args)] as $pair) {
			$predicate = $this->oriented(operator: '=', pair: $pair) ?? $this->literalEquality(pair: $pair);
			if ($predicate !== null) {
				return $predicate;
			}
		}

		throw new UntranslatableCalculationException(calculation: $this->name, reason: 'eq must set a stored property against a literal.');
	}//end equality()

	/**
	 * A plain property equal to a scalar literal, or null.
	 *
	 * @param list<mixed> $pair The property, then the literal.
	 *
	 * @return TemporalPredicate|null
	 */
	private function literalEquality(array $pair): ?TemporalPredicate
	{
		$columns = $this->operands->columns(node: $pair[0]);
		if ($columns === null || count($columns) !== 1 || is_scalar($pair[1]) === false) {
			return null;
		}

		return new TemporalPredicate(kind: 'equals', parts: ['properties' => $columns, 'value' => $pair[1]]);
	}//end literalEquality()

	/**
	 * The difference a node computes, or a refusal naming the calculation.
	 *
	 * @param mixed $node The node.
	 *
	 * @return DateDifference
	 *
	 * @throws UntranslatableCalculationException When the node is no translatable difference.
	 */
	private function requireDifference(mixed $node): DateDifference
	{
		$difference = $this->operands->difference(node: $node);
		if ($difference === null) {
			throw new UntranslatableCalculationException(
				calculation: $this->name,
				reason: 'only dateDiff in weeks or shorter units, or diffDays, between a fixed moment and a stored date can be used.'
			);
		}

		return $difference;
	}//end requireDifference()
}//end class
