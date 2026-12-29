<?php

/**
 * OpenRegister ValueRangeConstraint
 *
 * Component sh:minExclusive, sh:minInclusive, sh:maxExclusive and sh:maxInclusive.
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
use InvalidArgumentException;

/**
 * The four value range components; one instance per component.
 *
 * A value node compares with the bound when both are numbers (any XSD
 * numeric type), or both have the same date, time or string datatype, which
 * compare by their lexical forms. A value that cannot be compared with the
 * bound is a result, as the recommendation asks.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.4
 */
final class ValueRangeConstraint implements ConstraintComponent {

	/**
	 * Each component with the comparison outcomes (-1, 0, 1 of value against bound) that pass.
	 */
	private const PASSING = [
		'minExclusive' => [1],
		'minInclusive' => [0, 1],
		'maxExclusive' => [-1],
		'maxInclusive' => [-1, 0],
	];

	/**
	 * Constructor.
	 *
	 * @param string       $parameter One of minExclusive, minInclusive, maxExclusive, maxInclusive.
	 * @param LiteralOrder $order     How a value node compares with the bound.
	 *
	 * @throws InvalidArgumentException For any other name.
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.4
	 */
	public function __construct(
		private readonly string $parameter,
		private readonly LiteralOrder $order=new LiteralOrder(),
	) {
		if (isset(self::PASSING[$parameter]) === false) {
			throw new InvalidArgumentException(message: 'Unknown value range parameter "'.$parameter.'".');
		}
	}//end __construct()

	/**
	 * {@inheritDoc}
	 *
	 * @return string
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.4
	 */
	#[\Override]
	public function iri(): string {
		return 'http://www.w3.org/ns/shacl#'.ucfirst($this->parameter).'ConstraintComponent';
	}//end iri()

	/**
	 * {@inheritDoc}
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.4
	 */
	#[\Override]
	public function parameters(): array {
		return ['http://www.w3.org/ns/shacl#'.$this->parameter];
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
	 */
	#[\Override]
	public function validate(Graph $data, Resource|Literal $focus, array $values, array $parameters): array {
		$bound   = ($parameters[$this->parameters()[0]][0] ?? []);
		$passing = self::PASSING[$this->parameter];

		return array_values(
			array_filter(
				$values,
				fn (Resource|Literal $value): bool => in_array($this->order->compare(value: $value, bound: $bound), $passing, true) === false
			)
		);
	}//end validate()

}//end class
