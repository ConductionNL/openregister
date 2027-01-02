<?php

/**
 * OpenRegister ClosedConstraint
 *
 * Component sh:closed with sh:ignoredProperties.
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

use EasyRdf\Resource;

/**
 * Component sh:closed: a value node has no property other than the predicate
 * paths of the shape's property shapes and sh:ignoredProperties. Each other
 * triple is one result whose value is the object and whose path is the
 * predicate. ShapeCompiler lists the allowed predicate paths under ALLOWED.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-3.4
 */
final class ClosedConstraint implements ConstraintComponent {

	/**
	 * The parameter key under which ShapeCompiler lists the property shapes' predicate paths.
	 */
	public const ALLOWED = 'urn:openregister:shacl:closedProperties';

	/**
	 * The SHACL namespace.
	 */
	private const SH = 'http://www.w3.org/ns/shacl#';

	/**
	 * The component IRI.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.4
	 */
	#[\Override]
	public function iri(): string {
		return self::SH.'ClosedConstraintComponent';
	}//end iri()

	/**
	 * The flag, then the ignored properties.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.4
	 */
	#[\Override]
	public function parameters(): array {
		return [self::SH.'closed', self::SH.'ignoredProperties'];
	}//end parameters()

	/**
	 * One pathed value per triple of a value node whose predicate is not allowed.
	 *
	 * @param ConstraintInput $input The data graph, focus node, value nodes and parameter values.
	 *
	 * @return list<PathedValue>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.4
	 */
	#[\Override]
	public function validate(ConstraintInput $input): array {
		if (($input->parameters()[self::SH.'closed'][0]['value'] ?? '') !== 'true') {
			return [];
		}

		$results = [];
		foreach ($input->values() as $value) {
			if ($value instanceof Resource) {
				$results = array_merge($results, $this->disallowed(input: $input, node: $value));
			}
		}

		return $results;
	}//end validate()

	/**
	 * One pathed value per triple of the node whose predicate is not allowed.
	 *
	 * @param ConstraintInput $input The data graph and the parameter values.
	 * @param Resource        $node  The value node.
	 *
	 * @return list<PathedValue>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.4
	 */
	private function disallowed(ConstraintInput $input, Resource $node): array {
		$results = [];
		foreach (array_diff($input->data->propertyUris($node->getUri()), $this->allowed(parameters: $input->parameters())) as $predicate) {
			foreach ($input->data->all($node->getUri(), '<'.$predicate.'>') as $object) {
				$results[] = new PathedValue(path: ['predicate' => $predicate], value: $object);
			}
		}

		return $results;
	}//end disallowed()

	/**
	 * The predicates a closed shape allows: the ignored properties and its property shapes' predicate paths.
	 *
	 * @param array<string, list<array<string, string>>> $parameters The parameter values per parameter IRI.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.4
	 */
	private function allowed(array $parameters): array {
		return array_map(
			static fn (array $term): string => (string)$term['value'],
			array_merge(($parameters[self::SH.'ignoredProperties'] ?? []), ($parameters[self::ALLOWED] ?? []))
		);
	}//end allowed()
}//end class
