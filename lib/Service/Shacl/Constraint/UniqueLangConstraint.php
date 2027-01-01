<?php

/**
 * OpenRegister UniqueLangConstraint
 *
 * Component sh:uniqueLang: no language tag twice among the value nodes.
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

/**
 * `sh:uniqueLang true`: one result, without a value, for each language tag
 * that two or more literal value nodes share (compared case-insensitively).
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.4
 */
final class UniqueLangConstraint implements ConstraintComponent {

	/**
	 * {@inheritDoc}
	 *
	 * @return string
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	#[\Override]
	public function iri(): string {
		return 'http://www.w3.org/ns/shacl#UniqueLangConstraintComponent';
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
		return ['http://www.w3.org/ns/shacl#uniqueLang'];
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
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	#[\Override]
	public function validate(Graph $data, Resource|Literal $focus, array $values, array $parameters): array {
		if (strtolower((string)($parameters[$this->parameters()[0]][0]['value'] ?? '')) !== 'true') {
			return [];
		}

		$seen = [];
		foreach ($values as $value) {
			if ($value instanceof Literal && (string)$value->getLang() !== '') {
				$tag        = strtolower((string)$value->getLang());
				$seen[$tag] = (($seen[$tag] ?? 0) + 1);
			}
		}

		return array_fill(0, count(array_filter($seen, static fn (int $count): bool => $count > 1)), null);
	}//end validate()
}//end class
