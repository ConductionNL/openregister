<?php

/**
 * OpenRegister ClassConstraint
 *
 * Component sh:class: each value node is an instance of the class.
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
 * `sh:class`: a value node that is not a SHACL instance of the class is a
 * result. A SHACL instance has an `rdf:type` that is the class or a subclass
 * of it through `rdfs:subClassOf` in the data graph; a literal never is one.
 * With `neighbourDepth` 0 the data graph carries the types of related
 * objects, so a relation to an object of another schema fails here with the
 * related object's IRI as the value.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.4
 */
final class ClassConstraint implements ConstraintComponent {

	private const RDF_TYPE = 'http://www.w3.org/1999/02/22-rdf-syntax-ns#type';

	private const SUBCLASS_OF = 'http://www.w3.org/2000/01/rdf-schema#subClassOf';

	/**
	 * {@inheritDoc}
	 *
	 * @return string
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	#[\Override]
	public function iri(): string {
		return 'http://www.w3.org/ns/shacl#ClassConstraintComponent';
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
		return ['http://www.w3.org/ns/shacl#class'];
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
		$results = [];
		foreach ($parameters[$this->parameters()[0]] ?? [] as $class) {
			$accepted = $this->withSubclasses(data: $data, class: (string)$class['value']);
			foreach ($values as $value) {
				if ($this->isInstance(data: $data, node: $value, classes: $accepted) === false) {
					$results[] = $value;
				}
			}
		}

		return $results;
	}//end validate()

	/**
	 * Whether a node has a type among the accepted classes.
	 *
	 * @param Graph                $data    The data graph.
	 * @param Resource|Literal     $node    The value node.
	 * @param array<string, true>  $classes The accepted class IRIs.
	 *
	 * @return bool
	 */
	private function isInstance(Graph $data, Resource|Literal $node, array $classes): bool {
		if ($node instanceof Literal) {
			return false;
		}

		foreach ($data->all($node->getUri(), '<'.self::RDF_TYPE.'>') as $type) {
			if ($type instanceof Resource && isset($classes[$type->getUri()]) === true) {
				return true;
			}
		}

		return false;
	}//end isInstance()

	/**
	 * The class and every class the data graph declares a subclass of it.
	 *
	 * @param Graph  $data  The data graph.
	 * @param string $class The class IRI.
	 *
	 * @return array<string, true>
	 */
	private function withSubclasses(Graph $data, string $class): array {
		$found    = [$class => true];
		$frontier = [$class];
		while ($frontier !== []) {
			$frontier = $this->unseenChildren(data: $data, frontier: $frontier, found: $found);
		}

		return $found;
	}//end withSubclasses()

	/**
	 * The direct subclasses of the frontier not found yet, marked found.
	 *
	 * @param Graph              $data     The data graph.
	 * @param array<int, string> $frontier The classes reached in the last step.
	 * @param array<string, true> $found   The classes found so far (by reference).
	 *
	 * @return array<int, string> The next frontier.
	 */
	private function unseenChildren(Graph $data, array $frontier, array &$found): array {
		$next = [];
		foreach ($frontier as $parent) {
			foreach ($this->directSubclasses(data: $data, parent: $parent) as $child) {
				if (isset($found[$child]) === false) {
					$found[$child] = true;
					$next[] = $child;
				}
			}
		}

		return $next;
	}//end unseenChildren()

	/**
	 * The IRIs the data graph declares a direct subclass of a class.
	 *
	 * @param Graph  $data   The data graph.
	 * @param string $parent The class IRI.
	 *
	 * @return list<string>
	 */
	private function directSubclasses(Graph $data, string $parent): array {
		$children = [];
		foreach ($data->all($parent, '^<'.self::SUBCLASS_OF.'>') as $child) {
			if ($child instanceof Resource) {
				$children[] = $child->getUri();
			}
		}

		return $children;
	}//end directSubclasses()
}//end class
