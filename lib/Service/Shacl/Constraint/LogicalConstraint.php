<?php

/**
 * OpenRegister LogicalConstraint
 *
 * Component sh:not, sh:and, sh:or and sh:xone.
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
use InvalidArgumentException;

/**
 * The four logical components; one instance per component.
 *
 * The sh:not component reports a value node that conforms to the shape; sh:and
 * one that fails any member; sh:or one that conforms to none; sh:xone one that
 * conforms to other than exactly one member. Nesting is capped by
 * ShapeEvaluator (REQ-SHV-015).
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-3.2
 */
final class LogicalConstraint implements ShapeBasedComponent {

	/**
	 * Constructor.
	 *
	 * @param string $parameter One of not, and, or, xone.
	 *
	 * @throws InvalidArgumentException When the parameter is not a logical component.
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.2
	 */
	public function __construct(
		private readonly string $parameter,
	) {
		if (in_array($parameter, ['not', 'and', 'or', 'xone'], true) === false) {
			throw new InvalidArgumentException(message: 'Unknown logical parameter "'.$parameter.'".');
		}
	}//end __construct()

	/**
	 * The component IRI.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.2
	 */
	#[\Override]
	public function iri(): string {
		return 'http://www.w3.org/ns/shacl#'.ucfirst($this->parameter).'ConstraintComponent';
	}//end iri()

	/**
	 * The parameter: a shape, or a list of shapes.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.2
	 */
	#[\Override]
	public function parameters(): array {
		return ['http://www.w3.org/ns/shacl#'.$this->parameter];
	}//end parameters()

	/**
	 * The parameter's values are shapes.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.2
	 */
	#[\Override]
	public function shapeParameters(): array {
		return $this->parameters();
	}//end shapeParameters()

	/**
	 * The value nodes whose conformance to the member shapes breaks the component.
	 *
	 * @param ConstraintInput $input The data graph, focus node, value nodes and parameter values.
	 *
	 * @return list<Resource|Literal>
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The interface fixes the signature.
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.2
	 */
	#[\Override]
	public function validate(ConstraintInput $input): array {
		$members = ($input->parameters()[$this->parameters()[0]] ?? []);

		return array_values(
			array_filter(
				$input->values(),
				fn (Resource|Literal $value): bool => $this->breaks(
					conforming: count(array_filter($members, static fn (array $member): bool => $input->shapes()->conforms(shape: $member, node: $value))),
					members: count($members)
				)
			)
		);
	}//end validate()

	/**
	 * Whether a value node conforming to that many of the members breaks the component.
	 *
	 * @param int $conforming How many members the value node conforms to.
	 * @param int $members    How many members there are.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.2
	 */
	private function breaks(int $conforming, int $members): bool {
		return match ($this->parameter) {
			'not'   => $conforming > 0,
			'and'   => $conforming < $members,
			'or'    => $conforming === 0,
			default => $conforming !== 1,
		};
	}//end breaks()
}//end class
