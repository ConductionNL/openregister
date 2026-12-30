<?php

/**
 * OpenRegister MinLengthConstraint
 *
 * Component sh:minLength: the length of each value node.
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
 * `sh:minLength`: a value node shorter than the bound, or a blank node, is a result.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.4
 */
final class MinLengthConstraint implements ConstraintComponent {

	/**
	 * {@inheritDoc}
	 *
	 * @return string
	 */
	#[\Override]
	public function iri(): string {
		return 'http://www.w3.org/ns/shacl#MinLengthConstraintComponent';
	}//end iri()

	/**
	 * {@inheritDoc}
	 *
	 * @return array<int, string>
	 */
	#[\Override]
	public function parameters(): array {
		return ['http://www.w3.org/ns/shacl#minLength'];
	}//end parameters()

	/**
	 * {@inheritDoc}
	 *
	 * @param ConstraintInput $input The data graph, focus node, value nodes and parameter values.
	 *
	 * @return array<int, Resource|Literal|null>
	 */
	#[\Override]
	public function validate(ConstraintInput $input): array {
		$bound = (int)($input->parameters()[$this->parameters()[0]][0]['value'] ?? 0);

		return array_values(
			array_filter(
				$input->values(),
				static function (Resource|Literal $value) use ($bound): bool {
					$text = (new TermText())->of(node: $value);
					return $text === null || mb_strlen($text) < $bound;
				}
			)
		);
	}//end validate()
}//end class
