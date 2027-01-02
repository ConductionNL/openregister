<?php

/**
 * OpenRegister TwigVariableScan
 *
 * The variables a computed property's Twig expression reads, found without parsing it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Handler
 * @package  OCA\OpenRegister\Service\Object\SaveObject
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/computed-fields/spec.md#requirement-static-identifier-extraction-from-twig-expression-source
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object\SaveObject;

use OCA\OpenRegister\Support\NameList;

/**
 * Pulls the top-level identifiers out of the `{{ ... }}` and `{% ... %}` blocks of a Twig
 * expression, leaving out Twig's reserved words and cross-object `_ref` lookups. The
 * computed-field dependency graph is built from them.
 *
 * @spec openspec/specs/computed-fields/spec.md#requirement-static-identifier-extraction-from-twig-expression-source
 */
final class TwigVariableScan {
	/**
	 * Twig keywords and built-in helpers that are not dependencies of a computed expression.
	 *
	 * The names are in twig-reserved-words.json, beside this class, read through NameList.
	 */
	private const TWIG_RESERVED_WORDS_FILE = __DIR__ . '/twig-reserved-words.json';

	/**
	 * Extract candidate variable names from a Twig expression.
	 *
	 * The scan doesn't lean on a real Twig AST walker (which would
	 * require parsing every expression with a sandbox-bound environment
	 * just for static analysis). Instead it pulls identifiers out of
	 * `{{ ... }}` and `{% ... %}` blocks via a regex that catches the
	 * top-level word in dotted/array references — `foo`, `foo.bar`,
	 * `foo[0]`, `_ref.bar.x`. References under the `_ref.` prefix are
	 * cross-object lookups, not in-schema references, so they're
	 * stripped before the result is returned.
	 *
	 * @param string $expression The Twig expression source.
	 *
	 * @return array<int, string> Distinct top-level identifiers.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-static-identifier-extraction-from-twig-expression-source
	 */
	public function variables(string $expression): array {
		$body = $this->twigCodeBodies(expression: $expression);
		if ($body === '') {
			return [];
		}

		$identifiers = $this->twigIdentifiers(body: $body);

		// Strip cross-object reference prefix (`_ref.foo`) — those are
		// foreign-object lookups and not in-schema dependencies.
		unset($identifiers['_ref']);

		return array_keys($identifiers);
	}//end variables()

	/**
	 * The identifiers in Twig code that are not reserved words.
	 *
	 * Identifiers MUST start with a letter or underscore.
	 *
	 * @param string $body The Twig code.
	 *
	 * @return array<string, true> The identifiers, as keys, in first-seen order.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-static-identifier-extraction-from-twig-expression-source
	 */
	private function twigIdentifiers(string $body): array {
		$identifiers = [];
		if (preg_match_all('/(?<![\\w.])([A-Za-z_][A-Za-z0-9_]*)/', $body, $matches) > 0) {
			foreach ($matches[1] as $name) {
				if (in_array($name, NameList::read(file: self::TWIG_RESERVED_WORDS_FILE), true) === false) {
					$identifiers[$name] = true;
				}
			}
		}

		return $identifiers;
	}//end twigIdentifiers()

	/**
	 * The bodies of every `{{ ... }}` block, then every `{% ... %}` block,
	 * joined by spaces, so plain text in the template is not scanned as code.
	 *
	 * @param string $expression The Twig expression
	 *
	 * @return string The joined block bodies, or '' without any
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-static-identifier-extraction-from-twig-expression-source
	 */
	private function twigCodeBodies(string $expression): string {
		$found = preg_match_all('/\{\{(.+?)\}\}|\{%(.+?)%\}/s', $expression, $blocks);
		if ($found === false || $found === 0) {
			return '';
		}

		$notEmpty = static fn (string $body): bool => $body !== '';

		return implode(' ', array_merge(array_filter($blocks[1], $notEmpty), array_filter($blocks[2], $notEmpty)));
	}//end twigCodeBodies()
}//end class
