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

use EasyRdf\Graph;
use EasyRdf\Literal;
use EasyRdf\Resource;
use OCA\OpenRegister\Service\Shacl\PatternTranslator;
use OCA\OpenRegister\Service\Shacl\UnsupportedPatternException;

/**
 * `sh:pattern`: a value node whose text the pattern does not match, or a
 * blank node, is a result. The pattern is translated by PatternTranslator;
 * one that cannot be translated was refused at attach time, and should it
 * reach here every value node is a result, so the check fails closed.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.4
 */
final class PatternConstraint implements ConstraintComponent {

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
	 * @param Graph                                            $data       The data graph.
	 * @param Resource|Literal                                 $focus      The focus node.
	 * @param array<int, Resource|Literal>                     $values     The value nodes.
	 * @param array<string, array<int, array<string, string>>> $parameters The parameter values.
	 *
	 * @return array<int, Resource|Literal|null>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.4
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	#[\Override]
	public function validate(Graph $data, Resource|Literal $focus, array $values, array $parameters): array {
		$pattern = (string)($parameters[$this->parameters()[0]][0]['value'] ?? '');
		$flags   = (string)($parameters[$this->parameters()[1]][0]['value'] ?? '');
		try {
			$pcre = (new PatternTranslator())->translate(pattern: $pattern, flags: $flags);
		} catch (UnsupportedPatternException) {
			return $values;
		}

		return self::notMatching(values: $values, pcre: $pcre);
	}//end validate()

	/**
	 * The value nodes whose text does not match the pattern, or that have no text.
	 *
	 * @param array<int, Resource|Literal> $values The value nodes.
	 * @param string                       $pcre   The translated PCRE pattern.
	 *
	 * @return array<int, Resource|Literal> The failing value nodes, in order.
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.4
	 */
	private static function notMatching(array $values, string $pcre): array {
		return array_values(
			array_filter(
				$values,
				static function (Resource|Literal $value) use ($pcre): bool {
					$text = (new TermText())->of(node: $value);
					return $text === null || preg_match($pcre, $text) !== 1;
				}
			)
		);
	}//end notMatching()
}//end class
