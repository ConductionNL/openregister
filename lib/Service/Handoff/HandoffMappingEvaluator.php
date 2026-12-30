<?php

/**
 * OpenRegister Handoff Mapping Evaluator
 *
 * Evaluates a validated `x-openregister-handoff` mapping against a source
 * object's data, producing the kind-contract field values for a handoff
 * (ADR-051). Exactly five expression kinds exist in v1:
 *
 * - `from`        — copy the named source property (optional `default`).
 * - `const`       — a literal value.
 * - `template`    — `{{prop}}` interpolation over the source data using the
 *                   existing OR convention (HTML-escaped, unknown → '').
 * - `semanticRef` — carry the ADR-048 semantic reference (the UUID string)
 *                   from the named source property; NEVER dereferences or
 *                   copies the referenced object's data.
 * - `provenance`  — the engine-filled source pointer
 *                   `{app, register, schema, uuid}`.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Handoff
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Handoff;

/**
 * Evaluate handoff mapping expressions to contract-field values.
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 *   (Requirement: HandoffService executes conversions on top of SemanticTypeResolver)
 */
class HandoffMappingEvaluator {
	/**
	 * Evaluate a full mapping.
	 *
	 * @param array<string, mixed> $mapping The declared mapping (contract field → expression;
	 *                                      each expression is validated as an array at runtime).
	 * @param HandoffMappingSource $source  The source object's data and its provenance pointer.
	 *
	 * @return array<string, mixed> Contract field → evaluated value (fields evaluating to null are omitted).
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 *   (Scenario: Semantic references are carried, not copied)
	 */
	public function evaluate(array $mapping, HandoffMappingSource $source): array {
		$result = [];
		foreach ($mapping as $field => $expression) {
			if (is_array($expression) === false) {
				continue;
			}

			$value = $this->evaluateExpression(expression: $expression, source: $source);
			if ($value !== null) {
				$result[(string)$field] = $value;
			}
		}

		return $result;
	}//end evaluate()

	/**
	 * Evaluate one mapping expression.
	 *
	 * @param array<string, mixed> $expression The expression (exactly one of the five kinds).
	 * @param HandoffMappingSource $source     The source object's data and its provenance pointer.
	 *
	 * @return mixed The evaluated value, or null when the expression yields nothing
	 *               (e.g. `from` on an absent property without a `default`).
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 *   (Requirement: `x-openregister-handoff` declarative dialect)
	 */
	private function evaluateExpression(array $expression, HandoffMappingSource $source): mixed {
		if (array_key_exists('const', $expression) === true) {
			return $expression['const'];
		}

		if (array_key_exists('provenance', $expression) === true) {
			return $source->provenance;
		}

		if (array_key_exists('template', $expression) === true) {
			return $this->interpolate(
				template: (string)$expression['template'],
				data: $source->data
			);
		}

		return $this->evaluateReference(expression: $expression, data: $source->data);
	}//end evaluateExpression()

	/**
	 * Evaluate an expression that reads a source property: a carried semantic reference or a plain `from`.
	 *
	 * @param array<string, mixed> $expression The expression.
	 * @param array<string, mixed> $data       The source object's data.
	 *
	 * @return mixed The value, or null when the expression reads nothing.
	 */
	private function evaluateReference(array $expression, array $data): mixed {
		if (array_key_exists('semanticRef', $expression) === true) {
			return $this->carryReference(
				property: (string)$expression['semanticRef'],
				sourceData: $data
			);
		}

		if (array_key_exists('from', $expression) === true) {
			return $this->fromValue(expression: $expression, data: $data);
		}

		return null;
	}//end evaluateReference()

	/**
	 * The value a `from` expression reads, or its default when the source has none.
	 *
	 * @param array<string, mixed> $expression The expression, with its `from` key.
	 * @param array<string, mixed> $data       The source object's data.
	 *
	 * @return mixed The value.
	 */
	private function fromValue(array $expression, array $data): mixed {
		$value = ($data[(string)$expression['from']] ?? null);
		if ($value === null && array_key_exists('default', $expression) === true) {
			return $expression['default'];
		}

		return $value;
	}//end fromValue()

	/**
	 * Carry an ADR-048 semantic reference across as a reference.
	 *
	 * The source property holds either a UUID string or a reference envelope
	 * whose identifying UUID we extract — the referenced object's DATA is
	 * never read, dereferenced, or copied (contract scenario "Semantic
	 * references are carried, not copied").
	 *
	 * @param string $property The source property holding the reference.
	 * @param array<string, mixed> $sourceData The source object's data.
	 *
	 * @return string|null The reference UUID/identifier, or null when absent.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 *   (Scenario: Semantic references are carried, not copied)
	 */
	private function carryReference(string $property, array $sourceData): string|null {
		$value = ($sourceData[$property] ?? null);
		if (is_string($value) === true && $value !== '') {
			return $value;
		}

		if (is_array($value) === true) {
			return self::embeddedIdOf(value: $value);
		}

		return null;
	}//end carryReference()

	/**
	 * The first non-empty `uuid`, `id` or `@id` of an embedded object.
	 *
	 * @param array $value The embedded object.
	 *
	 * @return string|null The identifier, or null when it has none.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 */
	private static function embeddedIdOf(array $value): string|null {
		foreach (['uuid', 'id', '@id'] as $key) {
			$candidate = ($value[$key] ?? null);
			if (is_string($candidate) === true && $candidate !== '') {
				return $candidate;
			}
		}

		return null;
	}//end embeddedIdOf()

	/**
	 * `{{prop}}` interpolation over the source data, HTML-escaped, unknown or
	 * non-scalar properties rendering as '' — the existing OR convention
	 * ({@see \OCA\OpenRegister\Notifications\Service\Notification\AnnotationNotificationDispatcher}).
	 *
	 * @param string $template The template string.
	 * @param array<string, mixed> $data The source object's data.
	 *
	 * @return string The interpolated string.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 *   (Requirement: `x-openregister-handoff` declarative dialect)
	 */
	private function interpolate(string $template, array $data): string {
		$result = preg_replace_callback(
			'/\{\{\s*([a-zA-Z0-9_.-]+)\s*\}\}/',
			function (array $matches) use ($data): string {
				$key = $matches[1];
				if (array_key_exists($key, $data) === false || is_scalar($data[$key]) === false) {
					return '';
				}

				return htmlspecialchars((string)$data[$key], ENT_QUOTES, 'UTF-8');
			},
			$template
		);

		return ($result ?? $template);
	}//end interpolate()
}//end class
