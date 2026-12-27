<?php

/**
 * ReportObjectExpression — an arithmetic expression over one object's fields.
 *
 * Grammar (case-insensitive function names, nothing else is evaluated):
 *
 *   expr   := term (("+" | "-") term)*
 *   term   := factor (("*" | "/") factor)*
 *   factor := number | "(" expr ")" | "-" factor
 *           | MONTHS_IN_PERIOD "(" field "," field ")" | field
 *
 * `distanceKmOneWay * daysPerWeek * MONTHS_IN_PERIOD(startDate, endDate) * 214 / 60`
 * is one employee's yearly commuting kilometres. `SUMEXPR(...)` in a calculated
 * metric sums it over a section's objects. A field that is empty or not a number,
 * and a division by zero, make the object's value null: it adds nothing.
 *
 * The arithmetic is the calculated metric's own: each field is rewritten as a
 * call the metric grammar knows (`SUM(field)`, and MONTHS_IN_PERIOD as a
 * two-field SUMPRODUCT), parsed by ReportMetricExpression and evaluated by
 * ReportMetricTree, with each call answered from the one object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use Closure;
use InvalidArgumentException;

/**
 * Parses a per-object expression once and evaluates it for each object.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */
final class ReportObjectExpression {
	/**
	 * The function that counts the months of the period a date range covers.
	 *
	 * @var string
	 */
	public const MONTHS_IN_PERIOD = 'MONTHS_IN_PERIOD';

	/**
	 * The tokens of a MONTHS_IN_PERIOD call after its name, with `name` for a field.
	 *
	 * @var array<int, string>
	 */
	private const MONTHS_SHAPE = ['(', 'name', ',', 'name', ')'];

	/**
	 * The expression in the metric grammar.
	 *
	 * @var ReportMetricExpression
	 */
	private ReportMetricExpression $metric;

	/**
	 * The fields the expression reads, as keys.
	 *
	 * @var array<string, true>
	 */
	private array $fields = [];

	/**
	 * Parse an expression from its tokens, as ReportMetricTokens gives them.
	 *
	 * @param array<int, array{0: string, 1: string}> $tokens The tokens.
	 *
	 * @throws InvalidArgumentException When they do not form an expression.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function __construct(array $tokens) {
		if ($tokens === []) {
			throw new InvalidArgumentException('SUMEXPR needs an expression');
		}

		$this->metric = new ReportMetricExpression(expression: implode(' ', $this->rewritten(tokens: $tokens)));
	}//end __construct()

	/**
	 * Parse an expression from its text.
	 *
	 * @param string $expression The expression.
	 *
	 * @return self
	 *
	 * @throws InvalidArgumentException When it does not parse.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportMetricTokens is a stateless tokenizer over its argument.
	 */
	public static function of(string $expression): self {
		return new self(tokens: ReportMetricTokens::of(expression: $expression));
	}//end of()

	/**
	 * The fields the expression reads, for the row reader and its read guard.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function fields(): array {
		return array_keys($this->fields);
	}//end fields()

	/**
	 * The value for one object, or null when a field is missing or it divides by zero.
	 *
	 * @param array<string, mixed> $row    The object, as the row reader gives it.
	 * @param ReportPeriod|null    $period The report period; without it MONTHS_IN_PERIOD has no value.
	 *
	 * @return float|null
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function valueFor(array $row, ?ReportPeriod $period): ?float {
		return $this->metric->evaluate(aggregate: self::reader(subject: ['row' => $row, 'period' => $period]));
	}//end valueFor()

	/**
	 * The aggregate callback of the metric tree, answering each call from one object.
	 *
	 * @param array{row: array<string, mixed>, period: ReportPeriod|null} $subject The object and the period.
	 *
	 * @return Closure
	 */
	private static function reader(array $subject): Closure {
		// The tree calls back with (metric, field, filter, arguments); only the first, second and last matter here.
		return static fn (): ?float => self::leaf(call: func_get_args(), subject: $subject);
	}//end reader()

	/**
	 * One field's number, or the months of a MONTHS_IN_PERIOD call; null when it has none.
	 *
	 * @param array<int, mixed>                                            $call    `[metric, field, filter, arguments]`.
	 * @param array{row: array<string, mixed>, period: ReportPeriod|null} $subject The object and the period.
	 *
	 * @return float|null
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportRowFields is a stateless reader.
	 */
	private static function leaf(array $call, array $subject): ?float {
		if ($call[0] === ReportMetricExpression::SUMPRODUCT) {
			return self::months(fields: $call[3]['factors'], subject: $subject);
		}

		$value = ReportRowFields::valueOf(row: $subject['row'], field: (string) $call[1]);
		if (is_numeric($value) === false) {
			return null;
		}

		return (float) $value;
	}//end leaf()

	/**
	 * The months of the period an object's date range covers.
	 *
	 * @param array{0: string, 1: string}                                  $fields  The start and end date fields.
	 * @param array{row: array<string, mixed>, period: ReportPeriod|null} $subject The object and the period.
	 *
	 * @return float|null
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportRowFields and ReportPeriodMonths are stateless readers.
	 */
	private static function months(array $fields, array $subject): ?float {
		if ($subject['period'] === null) {
			return null;
		}

		$range  = [ReportRowFields::valueOf(row: $subject['row'], field: $fields[0]), ReportRowFields::valueOf(row: $subject['row'], field: $fields[1])];
		$months = ReportPeriodMonths::count(range: $range, period: $subject['period']);
		if ($months === null) {
			return null;
		}

		return (float) $months;
	}//end months()

	/**
	 * The expression's tokens as text in the metric grammar.
	 *
	 * @param array<int, array{0: string, 1: string}> $tokens The tokens.
	 *
	 * @return array<int, string>
	 *
	 * @throws InvalidArgumentException For a quoted value, an unknown function or a malformed MONTHS_IN_PERIOD.
	 */
	private function rewritten(array $tokens): array {
		$text  = [];
		$at    = 0;
		$count = count($tokens);
		while ($at < $count) {
			[$part, $at] = $this->step(tokens: $tokens, at: $at);
			array_push($text, ...$part);
		}

		return $text;
	}//end rewritten()

	/**
	 * The text for the token at $at, and where the next one starts.
	 *
	 * @param array<int, array{0: string, 1: string}> $tokens The tokens.
	 * @param integer                                  $at     The token's position.
	 *
	 * @return array{0: array<int, string>, 1: int}
	 *
	 * @throws InvalidArgumentException For a quoted value or an unknown function.
	 */
	private function step(array $tokens, int $at): array {
		[$kind, $text] = $tokens[$at];
		if ($kind === 'string') {
			throw new InvalidArgumentException('The per-object expression takes numbers and fields, not a quoted value');
		}

		if ($kind !== 'name') {
			return [[$text], ($at + 1)];
		}

		if (($tokens[($at + 1)] ?? null) !== ['op', '(']) {
			$this->fields[$text] = true;
			return [['SUM', '(', $text, ')'], ($at + 1)];
		}

		return $this->monthsCall(tokens: $tokens, at: $at);
	}//end step()

	/**
	 * The text of a MONTHS_IN_PERIOD call starting at $at, as a two-field SUMPRODUCT.
	 *
	 * @param array<int, array{0: string, 1: string}> $tokens The tokens.
	 * @param integer                                  $at     The position of its name.
	 *
	 * @return array{0: array<int, string>, 1: int}
	 *
	 * @throws InvalidArgumentException For another function, or arguments other than two fields.
	 */
	private function monthsCall(array $tokens, int $at): array {
		if (strtoupper($tokens[$at][1]) !== self::MONTHS_IN_PERIOD) {
			throw new InvalidArgumentException(sprintf('Unknown function "%s" in the per-object expression; use MONTHS_IN_PERIOD', $tokens[$at][1]));
		}

		$call  = array_slice($tokens, ($at + 1), 5);
		if (self::shapeOf(tokens: $call) !== self::MONTHS_SHAPE) {
			throw new InvalidArgumentException('MONTHS_IN_PERIOD needs a start and an end date field');
		}

		$this->fields[$call[1][1]] = true;
		$this->fields[$call[3][1]] = true;
		return [['SUMPRODUCT', '(', $call[1][1], ',', $call[3][1], ')'], ($at + 6)];
	}//end monthsCall()

	/**
	 * The tokens as their operators, with `name` for every field.
	 *
	 * @param array<int, array{0: string, 1: string}> $tokens The tokens.
	 *
	 * @return array<int, string>
	 */
	private static function shapeOf(array $tokens): array {
		$shape = [];
		foreach ($tokens as [$kind, $text]) {
			$shape[] = match ($kind) {
				'name' => 'name',
				default => $text,
			};
		}

		return $shape;
	}//end shapeOf()
}//end class
