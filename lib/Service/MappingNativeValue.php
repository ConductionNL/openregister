<?php

/**
 * OpenRegister Mapping Native Value
 *
 * Evaluates a mapping rule whose whole value is one Twig expression to the
 * expression's own value instead of its rendered text.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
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

namespace OCA\OpenRegister\Service;

use JsonSerializable;
use stdClass;
use Twig\Environment;
use Twig\TemplateWrapper;
use Twig\TwigFunction;
use UnexpectedValueException;

/**
 * Keeps the native type of a mapping rule that is a single variable or function call.
 *
 * A rule such as `{{ textChunks(body, 9) }}` or `{{ item.tags }}` is one
 * expression with nothing around it, so its value lands in the output as it
 * is: a list, an object, an int, a bool or null. Any other template (text
 * around the expression, a filter, an operator) renders to a string as before.
 * `structured(<any expression>)` is a single function call, so wrapping an
 * expression in it asks for its native value explicitly.
 *
 * The value is read by rendering the expression as the argument of a capture
 * function, so it is compiled from the same source and checked by the same
 * sandbox policy as the rule itself.
 *
 * @spec openspec/changes/mapping-structured-results/specs/flow-mapping/spec.md#requirement-a-single-expression-rule-keeps-its-native-type
 */
final class MappingNativeValue {

	/**
	 * The capture function the rule's expression is passed to.
	 *
	 * @var string
	 */
	public const CAPTURE_FUNCTION = '__mapping_value';

	/**
	 * The values captured by the renders in progress; the last one is the innermost.
	 *
	 * @var array<int, mixed>
	 */
	private array $captured = [];

	/**
	 * Reads which rules are a single expression.
	 *
	 * @var MappingRuleShape
	 */
	private readonly MappingRuleShape $shapes;

	/**
	 * Set up with an empty rule-shape cache.
	 */
	public function __construct() {
		$this->shapes = new MappingRuleShape();
	}//end __construct()

	/**
	 * The capture function to install on the mapping environment.
	 *
	 * @return TwigFunction The function.
	 *
	 * @spec openspec/changes/mapping-structured-results/specs/flow-mapping/spec.md#requirement-a-single-expression-rule-keeps-its-native-type
	 */
	public function captureFunction(): TwigFunction {
		return new TwigFunction(name: self::CAPTURE_FUNCTION, callable: [$this, 'capture']);
	}//end captureFunction()

	/**
	 * Store the value of the expression being evaluated.
	 *
	 * @param mixed $value The expression's value.
	 *
	 * @return string Nothing is printed.
	 *
	 * @spec openspec/changes/mapping-structured-results/specs/flow-mapping/spec.md#requirement-a-single-expression-rule-keeps-its-native-type
	 */
	public function capture(mixed $value): string {
		if ($this->captured !== []) {
			$this->captured[array_key_last($this->captured)] = $value;
		}

		return '';
	}//end capture()

	/**
	 * The expression of a rule that is one variable or one function call, or null.
	 *
	 * @param Environment $twig     The mapping environment, whose lexer reads the template.
	 * @param string      $template The rule's template.
	 *
	 * @return string|null The expression source, or null when the rule renders as text.
	 *
	 * @spec openspec/changes/mapping-structured-results/specs/flow-mapping/spec.md#requirement-a-single-expression-rule-keeps-its-native-type
	 */
	public function expressionOf(Environment $twig, string $template): ?string {
		return $this->shapes->expressionOf(twig: $twig, template: $template);
	}//end expressionOf()

	/**
	 * The template that passes an expression to the capture function.
	 *
	 * @param string $expression The expression source.
	 *
	 * @return string The capturing template.
	 *
	 * @spec openspec/changes/mapping-structured-results/specs/flow-mapping/spec.md#requirement-a-single-expression-rule-keeps-its-native-type
	 */
	public function capturingTemplate(string $expression): string {
		return '{{ '.self::CAPTURE_FUNCTION.'('.$expression.') }}';
	}//end capturingTemplate()

	/**
	 * Render a capturing template and return the value it captured.
	 *
	 * A string is HTML-entity decoded exactly as a rendered rule is, and a
	 * JSON-shaped object becomes an array. The sandbox has already refused an
	 * object that converts to a string and turned an iterator into an array, so
	 * any other object has no form and fails.
	 *
	 * @param TemplateWrapper      $template The capturing template.
	 * @param array<string, mixed> $context  The input it renders against.
	 *
	 * @return mixed The expression's value.
	 *
	 * @throws UnexpectedValueException When the value is an object with no text or structured form.
	 *
	 * @spec openspec/changes/mapping-structured-results/specs/flow-mapping/spec.md#requirement-a-single-expression-rule-keeps-its-native-type
	 */
	public function evaluate(TemplateWrapper $template, array $context): mixed {
		$this->captured[] = null;
		try {
			$template->render($context);
		} finally {
			$value = array_pop($this->captured);
		}

		return $this->normalise(value: $value);
	}//end evaluate()

	/**
	 * A captured value as it lands in the mapped output.
	 *
	 * @param mixed $value The captured value.
	 *
	 * @return mixed The value; a JSON-shaped object becomes an array.
	 *
	 * @throws UnexpectedValueException When the value is an object with no text or structured form.
	 */
	private function normalise(mixed $value): mixed {
		if (is_string($value) === true) {
			return html_entity_decode($value);
		}

		if ($value instanceof JsonSerializable || $value instanceof stdClass) {
			return json_decode((string)json_encode($value), true);
		}

		if (is_object($value) === true) {
			throw new UnexpectedValueException(
				'The expression returned a '.$value::class.' object, which has no text or structured form.'
			);
		}

		return $value;
	}//end normalise()
}//end class
