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
	 * @param ConstraintInput                                  $input      The data graph, the focus node and its value nodes.
	 * @param array<string, array<int, array<string, string>>> $parameters The parameter values.
	 *
	 * @return array<int, Resource|Literal|null>
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	#[\Override]
	public function validate(ConstraintInput $input, array $parameters): array {
		$results = [];
		foreach ($parameters[$this->parameters()[0]] ?? [] as $class) {
			$accepted = $this->withSubclasses(data: $input->data(), class: (string)$class['value']);
			foreach ($input->values() as $value) {
				if (array_intersect_key($this->typesOf(data: $input->data(), node: $value), $accepted) === []) {
					$results[] = $value;
				}
			}
		}

		return $results;
	}//end validate()

	/**
	 * The classes a node is declared an instance of, as a set of IRIs; a literal has none.
	 *
	 * @param Graph            $data The data graph.
	 * @param Resource|Literal $node The node.
	 *
	 * @return array<string, true>
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	private function typesOf(Graph $data, Resource|Literal $node): array {
		if ($node instanceof Literal) {
			return [];
		}

		$types = [];
		foreach ($data->all($node->getUri(), '<'.self::RDF_TYPE.'>') as $type) {
			if ($type instanceof Resource) {
				$types[$type->getUri()] = true;
			}
		}

		return $types;
	}//end typesOf()

	/**
	 * A class and every class below it through rdfs:subClassOf in the data graph, as a set of IRIs.
	 *
	 * @param Graph  $data  The data graph.
	 * @param string $class The class IRI.
	 *
	 * @return array<string, true>
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	private function withSubclasses(Graph $data, string $class): array {
		$found    = [$class => true];
		$frontier = [$class];
		while ($frontier !== []) {
			$frontier = array_values(array_diff($this->childrenOf(data: $data, parents: $frontier), array_keys($found)));
			foreach ($frontier as $child) {
				$found[$child] = true;
			}
		}

		return $found;
	}//end withSubclasses()

	/**
	 * The direct subclasses of the given classes, as IRIs without repeats.
	 *
	 * @param Graph              $data    The data graph.
	 * @param array<int, string> $parents The class IRIs.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	private function childrenOf(Graph $data, array $parents): array {
		$children = [];
		foreach ($parents as $parent) {
			foreach ($data->all($parent, '^<'.self::SUBCLASS_OF.'>') as $child) {
				if ($child instanceof Resource) {
					$children[] = $child->getUri();
				}
			}
		}

		return array_values(array_unique($children));
	}//end childrenOf()
}//end class
