<?php

/**
 * OpenRegister LanguageInConstraint
 *
 * Component sh:languageIn: each value node has one of the listed languages.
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

/**
 * `sh:languageIn`: a value node that is not a literal whose language tag
 * matches one of the listed ranges is a result. Matching is basic language
 * filtering (RFC 4647): the tag equals the range or starts with the range and
 * a hyphen, ignoring case; `*` matches any tag.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.4
 */
final class LanguageInConstraint implements ConstraintComponent {

	/**
	 * {@inheritDoc}
	 *
	 * @return string
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	#[\Override]
	public function iri(): string {
		return 'http://www.w3.org/ns/shacl#LanguageInConstraintComponent';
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
		return ['http://www.w3.org/ns/shacl#languageIn'];
	}//end parameters()

	/**
	 * {@inheritDoc}
	 *
	 * @param ConstraintInput                                  $input      The data graph, the focus node and its value nodes.
	 * @param array<string, array<int, array<string, string>>> $parameters The parameter values, the list's members.
	 *
	 * @return array<int, Resource|Literal|null>
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	#[\Override]
	public function validate(ConstraintInput $input, array $parameters): array {
		$ranges = array_map(static fn (array $term): string => strtolower((string)$term['value']), ($parameters[$this->parameters()[0]] ?? []));

		return array_values(array_filter($input->values(), fn (Resource|Literal $value): bool => $this->matches(value: $value, ranges: $ranges) === false));
	}//end validate()

	/**
	 * Whether a value node's language tag matches one of the ranges.
	 *
	 * @param Resource|Literal   $value  The value node.
	 * @param array<int, string> $ranges The ranges, lower case.
	 *
	 * @return bool
	 */
	private function matches(Resource|Literal $value, array $ranges): bool {
		$tag = '';
		if ($value instanceof Literal) {
			$tag = strtolower((string)$value->getLang());
		}

		if ($tag === '') {
			return false;
		}

		foreach ($ranges as $range) {
			if (self::inRange(tag: $tag, range: $range) === true) {
				return true;
			}
		}

		return false;
	}//end matches()

	/**
	 * Whether a language tag falls in one basic language range: the wildcard, the tag itself, or a prefix of it.
	 *
	 * @param string $tag   The lower-cased language tag.
	 * @param string $range The lower-cased language range.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	private static function inRange(string $tag, string $range): bool {
		return $range === '*' || $range === $tag || str_starts_with($tag, $range.'-') === true;
	}//end inRange()
}//end class
