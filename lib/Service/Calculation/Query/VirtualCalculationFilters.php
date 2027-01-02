<?php

/**
 * OpenRegister VirtualCalculationFilters
 *
 * Filters and sorts a list request puts on calculations whose value is not stored.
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

use DateTimeImmutable;
use OCA\OpenRegister\Kernel\Contracts\Core\UntranslatableCalculationException;

/**
 * The filters and sorts of one list request on a schema's virtual
 * calculations: properties whose `calculation` says `materialise: false`,
 * so no column holds their value. A filter value of true or false filters a
 * boolean calculation; a whole number, or a map of `eq`, `gt`, `gte`,
 * `lt`, `lte` to whole numbers, filters a date difference. `now` is
 * bound once, when the request builds this object.
 *
 * @spec openspec/specs/computed-fields/spec.md#requirement-read-time-evaluation
 */
class VirtualCalculationFilters
{
	private const VALUE_OPERATORS = ['eq' => '=', 'gt' => '>', 'gte' => '>=', 'lt' => '<', 'lte' => '<='];

	private const BOOLEANS = ['true' => true, 'false' => false];

	/**
	 * @param array<string, mixed> $properties The schema's properties.
	 * @param DateTimeImmutable    $now        The request's current time.
	 */
	public function __construct(private readonly array $properties, private readonly DateTimeImmutable $now)
	{
	}//end __construct()

	/**
	 * The condition a filter on a property puts on the query, or null when the property is not a virtual calculation.
	 *
	 * @param string $name  The filtered property.
	 * @param mixed  $value The filter value from the request.
	 *
	 * @return TemporalPredicate|null
	 *
	 * @throws UntranslatableCalculationException When the calculation or the value has no query form.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-read-time-evaluation
	 */
	public function predicate(string $name, mixed $value): ?TemporalPredicate
	{
		$expression = $this->expressionOf(name: $name);
		if ($expression === null) {
			return null;
		}

		$translation = (new TemporalQueryTranslator())->forCalculation(name: $name, now: $this->now);
		$wanted      = $this->booleanOf(value: $value);
		if ($wanted !== null) {
			return $translation->filter(expression: $expression, wanted: $wanted);
		}

		return $this->numeric(translation: $translation, request: ['expression' => $expression, 'value' => $value]);
	}//end predicate()

	/**
	 * Every numeric comparison of a filter value, applied to a date difference.
	 *
	 * @param CalculationTranslation               $translation The calculation's translation.
	 * @param array{expression: mixed, value: mixed} $request     The expression and the filter value.
	 *
	 * @return TemporalPredicate
	 *
	 * @throws UntranslatableCalculationException When the value or the expression has no query form.
	 */
	private function numeric(CalculationTranslation $translation, array $request): TemporalPredicate
	{
		$predicates = array_map(
			fn (ValueComparison $comparison): TemporalPredicate => $translation->filterValue(expression: $request['expression'], comparison: $comparison),
			$this->comparisonsOf(name: $translation->name, value: $request['value'])
		);

		return new TemporalPredicate(kind: 'all', parts: ['children' => $predicates]);
	}//end numeric()

	/**
	 * The sort on a property, or null when the property is not a virtual calculation.
	 *
	 * @param string $name      The sorted property.
	 * @param string $direction asc or desc.
	 *
	 * @return TemporalOrder|null
	 *
	 * @throws UntranslatableCalculationException When the calculation has no query form.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-read-time-evaluation
	 */
	public function order(string $name, string $direction): ?TemporalOrder
	{
		$expression = $this->expressionOf(name: $name);
		if ($expression === null) {
			return null;
		}

		return (new TemporalQueryTranslator())->forCalculation(name: $name, now: $this->now)
			->order(expression: $expression, direction: $direction);
	}//end order()

	/**
	 * The expression of a calculation that is not materialised, or null.
	 *
	 * @param string $name The property.
	 *
	 * @return mixed
	 */
	private function expressionOf(string $name): mixed
	{
		$calculation = $this->properties[$name]['calculation'] ?? null;
		if (is_array($calculation) === false || ($calculation['materialise'] ?? true) !== false) {
			return null;
		}

		return $calculation['expression'] ?? null;
	}//end expressionOf()

	/**
	 * True or false as a filter value, or null for anything else.
	 *
	 * @param mixed $value The filter value.
	 *
	 * @return bool|null
	 */
	private function booleanOf(mixed $value): ?bool
	{
		if (is_bool($value) === true) {
			return $value;
		}

		if (is_string($value) === false) {
			return null;
		}

		return self::BOOLEANS[strtolower($value)] ?? null;
	}//end booleanOf()

	/**
	 * The numeric comparisons a filter value asks for.
	 *
	 * @param string $name  The filtered property, for the refusal.
	 * @param mixed  $value A whole number, or a map of operator to whole number.
	 *
	 * @return list<ValueComparison>
	 *
	 * @throws UntranslatableCalculationException When the value is neither.
	 */
	private function comparisonsOf(string $name, mixed $value): array
	{
		if (is_array($value) === false || $value === []) {
			$value = ['eq' => $value];
		}

		$comparisons = [];
		foreach ($value as $operator => $number) {
			$comparisons[] = $this->comparison(name: $name, entry: [$operator, $number]);
		}

		return $comparisons;
	}//end comparisonsOf()

	/**
	 * One operator and number of a filter value.
	 *
	 * @param string           $name  The filtered property, for the refusal.
	 * @param array{mixed, mixed} $entry The operator and the number.
	 *
	 * @return ValueComparison
	 *
	 * @throws UntranslatableCalculationException When the operator or the number is not one.
	 */
	private function comparison(string $name, array $entry): ValueComparison
	{
		[$operator, $number] = $entry;
		if (isset(self::VALUE_OPERATORS[$operator]) === false || filter_var($number, FILTER_VALIDATE_INT) === false) {
			throw new UntranslatableCalculationException(
				calculation: $name,
				reason: 'the filter value must be true, false, a whole number or a map of eq, gt, gte, lt, lte to whole numbers.'
			);
		}

		return new ValueComparison(operator: self::VALUE_OPERATORS[$operator], value: (int) $number);
	}//end comparison()
}//end class
