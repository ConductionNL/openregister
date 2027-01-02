<?php

/**
 * OpenRegister ShapeNode
 *
 * One node of a generated shape graph, with the writes the generator makes on it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Shacl
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Shacl;
namespace OCA\OpenRegister\Service\Shacl;

use EasyRdf\Resource;

/**
 * Wraps an EasyRdf resource of a shape graph: text literals, constraint values
 * and RDF lists, written the way the SHACL shape generator writes them.
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
 */
final class ShapeNode {

	/**
	 * The RDF namespace.
	 *
	 * @var string
	 */
	private const RDF = 'http://www.w3.org/1999/02/22-rdf-syntax-ns#';

	/**
	 * The predicates whose values are IRIs rather than literals.
	 *
	 * @var array<int, string>
	 */
	private const IRI_VALUED = [PropertyShapeTerms::SH.'datatype', PropertyShapeTerms::SH.'nodeKind', PropertyShapeTerms::SH.'class'];

	/**
	 * Constructor.
	 *
	 * @param Resource $resource The wrapped resource.
	 */
	public function __construct(
		public readonly Resource $resource,
	) {
	}//end __construct()

	/**
	 * A new blank node in the same graph, linked from this node.
	 *
	 * @param string      $property The linking predicate IRI.
	 * @param string|null $type     The new node's type IRI, if any.
	 *
	 * @return ShapeNode The new node.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
	 */
	public function child(string $property, ?string $type=null): ShapeNode {
		$child = $this->resource->getGraph()->newBNode(types: ($type ?? []));
		$this->resource->addResource(property: $property, resource2: $child);

		return new ShapeNode(resource: $child);
	}//end child()

	/**
	 * A text literal, when there is text.
	 *
	 * @param string $property The predicate IRI.
	 * @param mixed  $text     The text.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
	 */
	public function text(string $property, mixed $text): void {
		if (is_string($text) === true && trim($text) !== '') {
			$this->resource->addLiteral(property: $property, values: $text);
		}
	}//end text()

	/**
	 * Every value of every constraint.
	 *
	 * @param array<string, list<mixed>> $constraints The values by full predicate IRI.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
	 */
	public function values(array $constraints): void {
		foreach ($constraints as $predicate => $values) {
			foreach ($values as $value) {
				$this->value(predicate: (string) $predicate, value: $value);
			}
		}
	}//end values()

	/**
	 * One constraint value: an IRI for node kinds, datatypes and classes, a list for `sh:in`, else a literal.
	 *
	 * @param string $predicate The full predicate IRI.
	 * @param mixed  $value     The value.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
	 */
	public function value(string $predicate, mixed $value): void {
		if (is_array($value) === true) {
			$this->resource->addResource(property: $predicate, resource2: $this->literalList(items: $value));
			return;
		}

		if (in_array($predicate, self::IRI_VALUED, true) === true) {
			$this->resource->addResource(property: $predicate, resource2: (string) $value);
			return;
		}

		$this->resource->addLiteral(property: $predicate, values: $value);
	}//end value()

	/**
	 * An RDF list of IRIs, linked from this node.
	 *
	 * @param string            $property The linking predicate IRI.
	 * @param array<int, mixed> $items    The IRIs.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
	 */
	public function iriList(string $property, array $items): void {
		$head = self::RDF.'nil';
		foreach (array_reverse(array_values($items)) as $item) {
			$cell = $this->resource->getGraph()->newBNode();
			$cell->addResource(property: self::RDF.'first', resource2: (string) $item);
			$cell->addResource(property: self::RDF.'rest', resource2: $head);
			$head = $cell;
		}

		$this->resource->addResource(property: $property, resource2: $head);
	}//end iriList()

	/**
	 * An RDF list of literals.
	 *
	 * @param array<int, mixed> $items The literals.
	 *
	 * @return Resource|string The list's head, `rdf:nil` when empty.
	 */
	private function literalList(array $items): Resource|string {
		$head = self::RDF.'nil';
		foreach (array_reverse(array_values($items)) as $item) {
			$cell = $this->resource->getGraph()->newBNode();
			$cell->addLiteral(property: self::RDF.'first', values: $item);
			$cell->addResource(property: self::RDF.'rest', resource2: $head);
			$head = $cell;
		}

		return $head;
	}//end literalList()
}//end class
