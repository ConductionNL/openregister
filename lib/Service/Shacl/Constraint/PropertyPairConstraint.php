<?php

/**
 * OpenRegister PropertyPairConstraint
 *
 * Component sh:equals, sh:disjoint, sh:lessThan and sh:lessThanOrEquals.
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
 * The four property pair components; one instance per component.
 *
 * Each compares the value nodes with the values of another property at the
 * focus node. sh:equals reports every value present on one side only,
 * sh:disjoint every value present on both. sh:lessThan and
 * sh:lessThanOrEquals report a value node once for every value of the other
 * property it is not below (or not at most); a pair that does not compare,
 * such as a date and a number, is a result too, as the recommendation asks.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-3.1
 */
final class PropertyPairConstraint implements ConstraintComponent {

	/**
	 * Each order component with the comparison outcomes (-1, 0, 1 of value against other) that pass.
	 */
	private const PASSING = [
		'lessThan'         => [-1],
		'lessThanOrEquals' => [-1, 0],
	];

	/**
	 * Constructor.
	 *
	 * @param string       $parameter One of equals, disjoint, lessThan, lessThanOrEquals.
	 * @param LiteralOrder $order     How two literals compare.
	 * @param SameTerm     $same      RDF term equality.
	 *
	 * @throws InvalidArgumentException When the parameter is not a property pair component.
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.1
	 */
	public function __construct(
		private readonly string $parameter,
		private readonly LiteralOrder $order=new LiteralOrder(),
		private readonly SameTerm $same=new SameTerm(),
	) {
		if (in_array($parameter, ['equals', 'disjoint', 'lessThan', 'lessThanOrEquals'], true) === false) {
			throw new InvalidArgumentException(message: 'Unknown property pair parameter "'.$parameter.'".');
		}
	}//end __construct()

	/**
	 * The component IRI.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.1
	 */
	#[\Override]
	public function iri(): string {
		return 'http://www.w3.org/ns/shacl#'.ucfirst($this->parameter).'ConstraintComponent';
	}//end iri()

	/**
	 * The parameter: the other property.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.1
	 */
	#[\Override]
	public function parameters(): array {
		return ['http://www.w3.org/ns/shacl#'.$this->parameter];
	}//end parameters()

	/**
	 * Values that break the pair, one per result.
	 *
	 * @param ConstraintInput $input The data graph, focus node, value nodes and parameter values.
	 *
	 * @return list<Resource|Literal>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.1
	 */
	#[\Override]
	public function validate(ConstraintInput $input): array {
		$values = $input->values();
		$other  = $this->otherValues(input: $input);

		return match ($this->parameter) {
			'equals'   => array_merge($this->missingFrom(nodes: $values, others: $other), $this->missingFrom(nodes: $other, others: $values)),
			'disjoint' => array_values(array_filter($values, fn (Resource|Literal $value): bool => $this->contains(nodes: $other, node: $value))),
			default    => $this->outOfOrder(values: $values, others: $other),
		};
	}//end validate()

	/**
	 * The values of the other property at the focus node; none at a literal focus.
	 *
	 * @param ConstraintInput $input The data graph, the focus node and the parameter naming the other property.
	 *
	 * @return list<Resource|Literal>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.1
	 */
	private function otherValues(ConstraintInput $input): array {
		$focus    = $input->focus();
		$property = ($input->parameters()[$this->parameters()[0]][0] ?? []);
		if ($focus instanceof Literal || ($property['type'] ?? '') !== 'uri') {
			return [];
		}

		return array_values($input->data->all($focus->getUri(), '<'.$property['value'].'>'));
	}//end otherValues()

	/**
	 * The nodes that are not among the others.
	 *
	 * @param list<Resource|Literal> $nodes  The nodes to check.
	 * @param list<Resource|Literal> $others The nodes to look in.
	 *
	 * @return list<Resource|Literal>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.1
	 */
	private function missingFrom(array $nodes, array $others): array {
		return array_values(array_filter($nodes, fn (Resource|Literal $node): bool => $this->contains(nodes: $others, node: $node) === false));
	}//end missingFrom()

	/**
	 * Whether the node is among the nodes, as the same RDF term.
	 *
	 * @param list<Resource|Literal> $nodes The nodes to look in.
	 * @param Resource|Literal       $node  The node to find.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.1
	 */
	private function contains(array $nodes, Resource|Literal $node): bool {
		return $this->same->among(node: $node, terms: array_map(static fn (Resource|Literal $candidate): array => $candidate->toRdfPhp(), $nodes));
	}//end contains()

	/**
	 * One value node per pair in which it is not below (or not at most) the other value.
	 *
	 * @param list<Resource|Literal> $values The value nodes.
	 * @param list<Resource|Literal> $others The values of the other property.
	 *
	 * @return list<Resource|Literal>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.1
	 */
	private function outOfOrder(array $values, array $others): array {
		$passing = self::PASSING[$this->parameter];
		$results = [];
		foreach ($values as $value) {
			foreach ($others as $other) {
				if (in_array($this->outcome(value: $value, other: $other), $passing, true) === false) {
					$results[] = $value;
				}
			}
		}

		return $results;
	}//end outOfOrder()

	/**
	 * How a value node compares with one value of the other property; null when they do not compare.
	 *
	 * @param Resource|Literal $value The value node.
	 * @param Resource|Literal $other The other property's value.
	 *
	 * @return int|null
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.1
	 */
	private function outcome(Resource|Literal $value, Resource|Literal $other): ?int {
		if ($other instanceof Resource) {
			return null;
		}

		return $this->order->compare(value: $value, bound: $other->toRdfPhp());
	}//end outcome()
}//end class
