<?php

/**
 * ReportExpressionParameters
 *
 * Writes a template's bound number parameters into its metric expressions:
 * `$param.<name>` in an expression string becomes the parameter's value as a
 * plain decimal literal, so `SUM(points) * $param.pointValue` is computed by
 * the engine (report-template parameters).
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;

/**
 * Replaces `$param.<name>` in every `expression` string of a template part.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class ReportExpressionParameters {

	/**
	 * A parameter reference inside an expression string.
	 */
	public const PATTERN = '/\$param\.([A-Za-z_][A-Za-z0-9_]*)/';

	/**
	 * The parameter types an expression may name.
	 */
	private const NUMBER_TYPES = ['number', 'integer'];

	/**
	 * Constructor.
	 *
	 * @param array<string, array<string, mixed>> $declared The template's declarations by name.
	 * @param array<string, mixed>                $bound    The typed values by name.
	 */
	public function __construct(
		private readonly array $declared,
		private readonly array $bound,
	) {
	}//end __construct()

	/**
	 * A template part with every expression string's parameters replaced.
	 *
	 * @param mixed $node A section, a metric list or any part below it.
	 *
	 * @return mixed The part, unchanged when it names no parameter.
	 *
	 * @throws InvalidArgumentException When an expression names an unknown, non-number or unbound parameter.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function apply(mixed $node): mixed {
		if (is_array($node) === false) {
			return $node;
		}

		foreach ($node as $key => $value) {
			if ($key === 'expression' && is_string($value) === true) {
				$node[$key] = $this->expression(expression: $value);
				continue;
			}

			$node[$key] = $this->apply(node: $value);
		}

		return $node;
	}//end apply()

	/**
	 * One expression string with its parameters written as numbers.
	 *
	 * @param string $expression The expression.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When it names an unknown, non-number or unbound parameter.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function expression(string $expression): string {
		return (string) preg_replace_callback(
			self::PATTERN,
			fn (array $match): string => $this->literal(name: $match[1]),
			$expression
		);
	}//end expression()

	/**
	 * A parameter's bound value as a decimal literal the expression grammar reads.
	 *
	 * @param string $name The parameter name.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When the parameter is unknown, not a number or has no value.
	 */
	private function literal(string $name): string {
		$this->assertUsable(name: $name);

		return self::decimal(value: (float) $this->bound[$name]);
	}//end literal()

	/**
	 * Refuse a parameter that is undeclared, not a number or without a value.
	 *
	 * @param string $name The parameter name.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the parameter cannot be written into an expression.
	 */
	private function assertUsable(string $name): void {
		if (isset($this->declared[$name]) === false) {
			throw new InvalidArgumentException(sprintf('Parameter `%s` is used in an expression but not declared.', $name));
		}

		if (in_array($this->declared[$name]['type'] ?? null, self::NUMBER_TYPES, true) === false) {
			throw new InvalidArgumentException(sprintf('Parameter `%s` is used in an expression but is not a number.', $name));
		}

		if (array_key_exists($name, $this->bound) === false) {
			throw new InvalidArgumentException(sprintf('Parameter `%s` is used in an expression but has no value or default.', $name));
		}
	}//end assertUsable()

	/**
	 * A number as a plain decimal literal, never with an exponent.
	 *
	 * @param float $value The number.
	 *
	 * @return string
	 */
	private static function decimal(float $value): string {
		if ($value === floor($value) && abs($value) < 1e15) {
			return sprintf('%d', (int) $value);
		}

		return rtrim(rtrim(sprintf('%.12F', $value), '0'), '.');
	}//end decimal()
}//end class
