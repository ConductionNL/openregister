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
 * Keeps the structured value of a mapping rule that is a single variable or function call.
 *
 * A rule such as `{{ textChunks(body, 9) }}` or `{{ item.tags }}` is one
 * expression with nothing around it, so a list or object it gives lands in the
 * output as it is. A scalar stays the text it renders to, because shipped
 * mappings feed `{{ id }}` into string-typed properties. `structured(<any
 * expression>)` asks for the native value of anything, an int, a bool or null
 * included. Any other template (text around the expression, a filter, an
 * operator) renders to a string as before.
 *
 * The value is read by rendering the expression as the argument of a capture
 * function, so it is compiled from the same source and checked by the same
 * sandbox policy as the rule itself.
 *
 * @spec openspec/changes/archive/2026-12-24-mapping-structured-results/specs/flow-mapping/spec.md#requirement-a-single-expression-rule-keeps-its-native-type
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
	 * @spec openspec/changes/archive/2026-12-24-mapping-structured-results/specs/flow-mapping/spec.md#requirement-a-single-expression-rule-keeps-its-native-type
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
	 * @spec openspec/changes/archive/2026-12-24-mapping-structured-results/specs/flow-mapping/spec.md#requirement-a-single-expression-rule-keeps-its-native-type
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
	 * @spec openspec/changes/archive/2026-12-24-mapping-structured-results/specs/flow-mapping/spec.md#requirement-a-single-expression-rule-keeps-its-native-type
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
	 * @spec openspec/changes/archive/2026-12-24-mapping-structured-results/specs/flow-mapping/spec.md#requirement-a-single-expression-rule-keeps-its-native-type
	 */
	public function capturingTemplate(string $expression): string {
		return '{{ '.self::CAPTURE_FUNCTION.'('.$expression.') }}';
	}//end capturingTemplate()

	/**
	 * Render a capturing template and return the value it captured.
	 *
	 * A list or object always keeps its form. A scalar or null keeps its type
	 * only when the rule asked for it with `structured()`; otherwise it becomes
	 * the text the rule renders today (`3` as `"3"`, true as `"1"`, null as
	 * `""`), so a string-typed target property keeps receiving a string.
	 * The sandbox has already refused an object that converts to a string and
	 * turned an iterator into an array; any other object has no form and fails.
	 *
	 * A scalar keeps its type here; {@see scalarsAsText()} gives it its text
	 * form when the rule did not ask for `structured()`.
	 *
	 * @param TemplateWrapper      $template The capturing template.
	 * @param array<string, mixed> $context  The input it renders against.
	 *
	 * @return mixed The expression's value.
	 *
	 * @throws UnexpectedValueException When the value is an object with no text or structured form.
	 *
	 * @spec openspec/changes/archive/2026-12-24-mapping-structured-results/specs/flow-mapping/spec.md#requirement-a-single-expression-rule-keeps-its-native-type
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
	 * An evaluated value as an implicit rule gives it: an array stays, a scalar becomes its text.
	 *
	 * @param mixed $value The value {@see evaluate()} returned.
	 *
	 * @return mixed The array, or the scalar's text.
	 *
	 * @throws UnexpectedValueException When the value is an object with no text form.
	 *
	 * @spec openspec/changes/archive/2026-12-24-mapping-structured-results/specs/flow-mapping/spec.md#requirement-a-single-expression-rule-keeps-its-native-type
	 */
	public function scalarsAsText(mixed $value): mixed {
		if (is_array($value) === true) {
			return $value;
		}

		return $this->asText(value: $value);
	}//end scalarsAsText()

	/**
	 * Whether a rule's expression asks for its native value with `structured()`.
	 *
	 * @param string $expression The expression source.
	 *
	 * @return bool True for a `structured(...)` call.
	 *
	 * @spec openspec/changes/archive/2026-12-24-mapping-structured-results/specs/flow-mapping/spec.md#requirement-a-single-expression-rule-keeps-its-native-type
	 */
	public function isExplicit(string $expression): bool {
		return preg_match('/^structured\s*\(/', $expression) === 1;
	}//end isExplicit()

	/**
	 * A scalar or null as Twig prints it.
	 *
	 * @param mixed $value The scalar.
	 *
	 * @return string The printed text.
	 */
	private function asText(mixed $value): string {
		if ($value === true) {
			return '1';
		}

		if ($value === null || $value === false) {
			return '';
		}

		return (string)$value;
	}//end asText()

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
