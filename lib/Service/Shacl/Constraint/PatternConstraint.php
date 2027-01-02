<?php

/**
 * OpenRegister PatternConstraint
 *
 * Component sh:pattern with sh:flags: each value node matches.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Shacl\Constraint
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Shacl\Constraint;

use EasyRdf\Literal;
use EasyRdf\Resource;
use OCA\OpenRegister\Service\Shacl\PatternTranslator;
use OCA\OpenRegister\Service\Shacl\UnsupportedPatternException;

/**
 * `sh:pattern`: a value node whose text the pattern does not match, or a
 * blank node, is a result. ShapeCompiler translates the pattern once with
 * PatternTranslator and keeps the PCRE under COMPILED, so it is not translated
 * again for every focus node; a pattern that cannot be translated is refused
 * there. Parameters without COMPILED are translated here, and one that cannot
 * be translated makes every value node a result, so the check fails closed.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.4
 */
final class PatternConstraint implements ConstraintComponent {

	/**
	 * The parameter under which ShapeCompiler keeps the translated PCRE.
	 */
	public const COMPILED = 'urn:openregister:shacl#compiledPattern';

	/**
	 * {@inheritDoc}
	 *
	 * @return string
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	#[\Override]
	public function iri(): string {
		return 'http://www.w3.org/ns/shacl#PatternConstraintComponent';
	}//end iri()

	/**
	 * {@inheritDoc}
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	#[\Override]
	public function parameters(): array {
		return ['http://www.w3.org/ns/shacl#pattern', 'http://www.w3.org/ns/shacl#flags'];
	}//end parameters()

	/**
	 * {@inheritDoc}
	 *
	 * @param ConstraintInput                                  $input      The data graph, the focus node and its value nodes.
	 * @param array<string, array<int, array<string, string>>> $parameters The parameter values.
	 *
	 * @return array<int, Resource|Literal|null>
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	#[\Override]
	public function validate(ConstraintInput $input, array $parameters): array {
		$pcre = ($parameters[self::COMPILED][0]['value'] ?? null);
		if (is_string($pcre) === false) {
			$pattern = (string)($parameters[$this->parameters()[0]][0]['value'] ?? '');
			$flags   = (string)($parameters[$this->parameters()[1]][0]['value'] ?? '');
			try {
				$pcre = (new PatternTranslator())->translate(pattern: $pattern, flags: $flags);
			} catch (UnsupportedPatternException) {
				return $input->values();
			}
		}

		return array_values(array_filter($input->values(), static fn (Resource|Literal $value): bool => self::misses(value: $value, pcre: $pcre)));
	}//end validate()

	/**
	 * Whether a value node fails the pattern: it has no text, or its text does not match.
	 *
	 * @param Resource|Literal $value The value node.
	 * @param string           $pcre  The pattern as a PCRE expression.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	private static function misses(Resource|Literal $value, string $pcre): bool {
		$text = (new TermText())->of(node: $value);

		return $text === null || preg_match($pcre, $text) !== 1;
	}//end misses()
}//end class
