<?php

/**
 * Refuses template expressions that OpenRegister's placeholder renderer cannot evaluate.
 *
 * OpenRegister's own nodes resolve their configured values with
 * {@see FlowValueTemplate} (and the object-write node's own template), which
 * substitute `{{ dotted.path }}` and nothing else. A Twig expression such as
 * `{{ a ? 'x' : 'y' }}` or `{{ name|upper }}` is not an error to them: it stays
 * in the value as literal text, or resolves to nothing, and the run goes on
 * with it. Found on the Jira dry run (22 Dec 2026), where a ternary reached
 * the written objects unrendered. Refusing it when the flow is saved turns a
 * silent wrong write into a clear message naming the node and the key.
 *
 * Scoped to `openregister.*` nodes on purpose: another app's node may render
 * its config with an engine that does evaluate expressions. The code node is
 * left out, because its config is code, not a template.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use InvalidArgumentException;

/**
 * Refuses expression syntax inside `{{ }}` in OpenRegister node configs.
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
final class FlowTemplateExpressionCheck {

	/**
	 * A `{{ ... }}` placeholder, its body captured.
	 *
	 * @var string
	 */
	private const PLACEHOLDER = '/\{\{(.*?)\}\}/s';

	/**
	 * What marks a placeholder body as an expression rather than a path:
	 * a ternary or filter, a call, a comparison, Twig's concatenation.
	 *
	 * @var string
	 */
	private const EXPRESSION = '/[?|()~]|==|!=|<=|>=/';

	/**
	 * A Twig block or comment tag, which nothing in the engine renders.
	 *
	 * @var string
	 */
	private const BLOCK = '/\{%.*?%\}|\{#.*?#\}/s';

	/**
	 * Node types whose config is not a template.
	 *
	 * @var array<int, string>
	 */
	private const EXEMPT = ['openregister.code'];

	/**
	 * Refuse the first expression found in an OpenRegister node's config.
	 *
	 * @param array<int|string, mixed> $nodes The flow's nodes.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a config value holds an expression.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function check(array $nodes): void {
		foreach ($nodes as $node) {
			if (is_array($node) === false || $this->applies(node: $node) === false) {
				continue;
			}

			$found = $this->firstExpression(value: ($node['config'] ?? []), path: '');
			if ($found === null) {
				continue;
			}

			self::refuse(node: $node, found: $found);
		}
	}//end check()

	/**
	 * Refuse a node whose config writes an expression where only a path substitutes.
	 *
	 * @param array                                    $node  The node.
	 * @param array{path: string, expression: string} $found Where the expression sits, and the expression.
	 *
	 * @return never
	 *
	 * @throws InvalidArgumentException Always.
	 */
	private static function refuse(array $node, array $found): never {
		throw new InvalidArgumentException(
			sprintf(
				'Node "%s" (%s), config "%s": "%s" is an expression, and flow templates only substitute {{ dotted.path }}. '
				. 'Compute the value in an earlier step (for example openregister.set-fields) and refer to its path.',
				(string)($node['id'] ?? ''),
				(string)$node['type'],
				$found['path'],
				$found['expression']
			)
		);
	}//end refuse()

	/**
	 * Whether the node is one of OpenRegister's own template-rendering nodes.
	 *
	 * @param array<string, mixed> $node The stored node.
	 *
	 * @return boolean Whether its config is checked.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	private function applies(array $node): bool {
		$type = (string)($node['type'] ?? '');

		return str_starts_with($type, 'openregister.') === true && in_array($type, self::EXEMPT, true) === false;

	}//end applies()

	/**
	 * The first expression in a config value, with its key path, or null.
	 *
	 * @param mixed  $value The value.
	 * @param string $path  Its key path so far.
	 *
	 * @return array{path: string, expression: string}|null The finding.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	private function firstExpression(mixed $value, string $path): ?array {
		if (is_array($value) === true) {
			return $this->firstInArray(values: $value, path: $path);
		}

		if (is_string($value) === false) {
			return null;
		}

		$expression = $this->expressionIn(text: $value);
		if ($expression === null) {
			return null;
		}

		return ['path' => $path, 'expression' => $expression];

	}//end firstExpression()

	/**
	 * The first expression among an array's values, depth first.
	 *
	 * @param array<array-key, mixed> $values The array.
	 * @param string                  $path   The dotted path of the array in the configuration.
	 *
	 * @return array{path: string, expression: string}|null Where it is and what it says, or null.
	 */
	private function firstInArray(array $values, string $path): ?array {
		foreach ($values as $key => $child) {
			$found = $this->firstExpression(value: $child, path: ltrim($path.'.'.(string)$key, '.'));
			if ($found !== null) {
				return $found;
			}
		}

		return null;
	}//end firstInArray()

	/**
	 * The first block tag or expression placeholder in a string, or null.
	 *
	 * @param string $text The string.
	 *
	 * @return string|null The offending fragment.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	private function expressionIn(string $text): ?string {
		if (preg_match(self::BLOCK, $text, $block) === 1) {
			return $block[0];
		}

		if (preg_match_all(self::PLACEHOLDER, $text, $matches) === 0) {
			return null;
		}

		return self::firstExpressionPlaceholder(matches: $matches);

	}//end expressionIn()

	/**
	 * The first placeholder whose body is an expression rather than a plain path.
	 *
	 * @param array<int, array<int, string>> $matches The placeholders and their bodies, as preg_match_all() gives them.
	 *
	 * @return string|null The placeholder, or null when every one is a plain path.
	 */
	private static function firstExpressionPlaceholder(array $matches): ?string {
		foreach ($matches[1] as $index => $body) {
			if (preg_match(self::EXPRESSION, (string)$body) === 1) {
				return $matches[0][$index];
			}
		}

		return null;
	}//end firstExpressionPlaceholder()
}//end class
