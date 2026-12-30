<?php

/**
 * OpenRegister ShapeGraphBuilder
 *
 * Writes the generated SHACL node shape of one schema into an RDF graph.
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
 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Shacl;

use EasyRdf\Graph;
use EasyRdf\RdfNamespace;
use EasyRdf\Resource;
use OCA\OpenRegister\Db\Schema;

/**
 * One `sh:NodeShape` per schema: its target class, label and comment, the
 * opt-in `sh:closed`, and one `sh:property` per schema property whose path is
 * the property's term in the schema's derived JSON-LD context.
 *
 * The property's constraints come from {@see PropertyShapeTerms}; what it
 * cannot express is written as `or:notExpressed` on the property shape.
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
 */
final class ShapeGraphBuilder {
	/**
	 * The OpenRegister metadata namespace.
	 *
	 * @var string
	 */
	public const OR = 'https://openregister.app/ns#';

	/**
	 * The RDF namespace.
	 *
	 * @var string
	 */
	private const RDF = 'http://www.w3.org/1999/02/22-rdf-syntax-ns#';

	/**
	 * The RDF Schema namespace.
	 *
	 * @var string
	 */
	private const RDFS = 'http://www.w3.org/2000/01/rdf-schema#';

	/**
	 * The terms a closed shape ignores: the type and OpenRegister's own metadata.
	 *
	 * @var array<int, string>
	 */
	private const IGNORED = [self::RDF.'type', self::OR.'register', self::OR.'schema', self::OR.'sameAs'];

	/**
	 * Wire the property mapping.
	 *
	 * @param PropertyShapeTerms $terms The JSON Schema to SHACL mapping of one property.
	 */
	public function __construct(
		private readonly PropertyShapeTerms $terms=new PropertyShapeTerms(),
	) {
	}//end __construct()

	/**
	 * The schema's generated shape.
	 *
	 * @param Schema               $schema   The schema.
	 * @param array<string, mixed> $context  The schema's derived JSON-LD context.
	 * @param string               $classIri The class IRI its objects carry.
	 * @param string               $shapeUrl The shape document's URL, `/api/shapes/{register}/{schema}`.
	 * @param array<string, string> $relationClasses The target schema's class IRI per relation property, where known.
	 *
	 * @return Graph The graph with one node shape, `{shapeUrl}#Shape`.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RdfNamespace holds EasyRdf's prefixes; setting one is idempotent.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
	 */
	public function build(Schema $schema, array $context, string $classIri, string $shapeUrl, array $relationClasses=[]): Graph {
		RdfNamespace::set(prefix: 'sh', long: PropertyShapeTerms::SH);
		RdfNamespace::set(prefix: 'or', long: self::OR);
		$graph = new Graph(uri: $shapeUrl);
		$shape = $graph->resource(uri: $shapeUrl.'#Shape', types: PropertyShapeTerms::SH.'NodeShape');
		$shape->addResource(property: PropertyShapeTerms::SH.'targetClass', resource2: $classIri);
		self::addText(node: $shape, property: self::RDFS.'label', text: $schema->getTitle());
		self::addText(node: $shape, property: self::RDFS.'comment', text: $schema->getDescription());
		self::closed(schema: $schema, graph: $graph, shape: $shape);

		$this->addPropertyShapes(
			shape: $shape,
			properties: ($schema->getProperties() ?? []),
			scope: new ShapePropertyScope(required: $schema->getRequired(), context: $context, relationClasses: $relationClasses)
		);

		return $graph;
	}//end build()

	/**
	 * One `sh:property` on the shape per property whose name has a term in the context.
	 *
	 * @param Resource           $shape      The node shape.
	 * @param array<mixed>       $properties The JSON Schema properties.
	 * @param ShapePropertyScope $scope      The required names, the context and the relation classes.
	 *
	 * @return array<int, string> The names left out because the context has no term for them.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ContextTermIri is a stateless reader of a context.
	 */
	private function addPropertyShapes(Resource $shape, array $properties, ShapePropertyScope $scope): array {
		$leftOut = [];
		foreach ($properties as $name => $property) {
			$path = ContextTermIri::of(name: $name, context: $scope->context);
			if (is_array($property) === false) {
				continue;
			}

			if ($path === null) {
				$leftOut[] = (string) $name;
				continue;
			}

			$node = $shape->getGraph()->newBNode();
			$shape->addResource(property: PropertyShapeTerms::SH.'property', resource2: $node);
			$this->propertyShape(node: $node, path: $path, property: $property, name: (string) $name, scope: $scope);
		}

		return $leftOut;
	}//end addPropertyShapes()

	/**
	 * A nested object's own node shape, as `sh:node` of its property shape.
	 *
	 * Its properties take their paths from the same context; one without a term there
	 * is listed under `or:notExpressed` on the property shape rather than guessed.
	 *
	 * @param Resource             $node     The property shape.
	 * @param array<string, mixed> $property The nested object property.
	 * @param ShapePropertyScope   $scope    The parent's context.
	 *
	 * @return void
	 */
	private function nested(Resource $node, array $property, ShapePropertyScope $scope): void {
		$nested = $node->getGraph()->newBNode(types: PropertyShapeTerms::SH.'NodeShape');
		$node->addResource(property: PropertyShapeTerms::SH.'node', resource2: $nested);
		$required = ($property['required'] ?? []);
		if (is_array($required) === false) {
			$required = [];
		}

		$leftOut = $this->addPropertyShapes(
			shape: $nested,
			properties: $property['properties'],
			scope: new ShapePropertyScope(required: $required, context: $scope->context)
		);
		foreach ($leftOut as $name) {
			$node->addLiteral(property: self::OR.'notExpressed', values: 'nested property '.$name.' (no term in the context)');
		}
	}//end nested()

	/**
	 * Fill one property shape.
	 *
	 * @param Resource             $node     The property shape's node.
	 * @param string               $path     The property's term IRI.
	 * @param array<string, mixed> $property The JSON Schema property.
	 * @param string               $name     The property name.
	 * @param ShapePropertyScope   $scope    The required names, the context and the relation classes.
	 *
	 * @return void
	 */
	private function propertyShape(Resource $node, string $path, array $property, string $name, ShapePropertyScope $scope): void {
		$node->addResource(property: PropertyShapeTerms::SH.'path', resource2: $path);
		self::addText(node: $node, property: PropertyShapeTerms::SH.'name', text: ($property['title'] ?? null));
		self::addText(node: $node, property: PropertyShapeTerms::SH.'description', text: ($property['description'] ?? null));

		$terms = $this->terms->of(
			property: $property,
			required: in_array($name, $scope->required, true),
			relationClass: ($scope->relationClasses[$name] ?? null)
		);
		foreach ($terms['constraints'] as $predicate => $values) {
			foreach ($values as $value) {
				self::addValue(node: $node, predicate: $predicate, value: $value);
			}
		}

		self::messages(node: $node, declared: ($property['x-error-messages'] ?? null));
		$isRelation = isset($terms['constraints'][PropertyShapeTerms::SH.'nodeKind']);
		if (($property['type'] ?? null) === 'object' && is_array($property['properties'] ?? null) === true && $isRelation === false) {
			$this->nested(node: $node, property: $property, scope: $scope);
		}

		foreach ($terms['notExpressed'] as $reason) {
			$node->addLiteral(property: self::OR.'notExpressed', values: $reason);
		}
	}//end propertyShape()

	/**
	 * The property's declared validation messages (`x-error-messages`) as `sh:message`, one per language.
	 *
	 * A message is a string, written without a language, or a map from a BCP 47 tag to a string.
	 *
	 * @param Resource $node     The property shape.
	 * @param mixed    $declared The `x-error-messages` map, keyword to message.
	 *
	 * @return void
	 */
	private static function messages(Resource $node, mixed $declared): void {
		if (is_array($declared) === false) {
			return;
		}

		foreach ($declared as $message) {
			if (is_string($message) === true && $message !== '') {
				$node->addLiteral(property: PropertyShapeTerms::SH.'message', values: $message);
			}

			if (is_array($message) === true) {
				self::languageMessages(node: $node, message: $message);
			}
		}
	}//end messages()

	/**
	 * One `sh:message` per language of a message map.
	 *
	 * @param Resource             $node    The property shape.
	 * @param array<mixed, mixed>  $message The BCP 47 tag to text map.
	 *
	 * @return void
	 */
	private static function languageMessages(Resource $node, array $message): void {
		foreach ($message as $language => $text) {
			if (is_string($language) === true && is_string($text) === true && $text !== '') {
				$node->addLiteral(property: PropertyShapeTerms::SH.'message', values: $text, lang: $language);
			}
		}
	}//end languageMessages()

	/**
	 * `sh:closed true` and its ignored properties, only when the schema opts in.
	 *
	 * @param Schema   $schema The schema.
	 * @param Graph    $graph  The graph.
	 * @param Resource $shape  The node shape.
	 *
	 * @return void
	 */
	private static function closed(Schema $schema, Graph $graph, Resource $shape): void {
		$shacl = (($schema->getConfiguration() ?? [])['shacl'] ?? []);
		if (is_array($shacl) === false || ($shacl['closedShape'] ?? false) !== true) {
			return;
		}

		$shape->addLiteral(property: PropertyShapeTerms::SH.'closed', values: true);
		$ignored = self::rdfList(graph: $graph, items: self::IGNORED, iris: true);
		$shape->addResource(property: PropertyShapeTerms::SH.'ignoredProperties', resource2: $ignored);
	}//end closed()

	/**
	 * One constraint value: an IRI for node kinds and datatypes, a list for `sh:in`, else a literal.
	 *
	 * @param Resource $node      The property shape.
	 * @param string   $predicate The full predicate IRI.
	 * @param mixed    $value     The value.
	 *
	 * @return void
	 */
	private static function addValue(Resource $node, string $predicate, mixed $value): void {
		if (is_array($value) === true) {
			$node->addResource(property: $predicate, resource2: self::rdfList(graph: $node->getGraph(), items: $value, iris: false));
			return;
		}

		$iriValued = [PropertyShapeTerms::SH.'datatype', PropertyShapeTerms::SH.'nodeKind', PropertyShapeTerms::SH.'class'];
		if (in_array($predicate, $iriValued, true) === true) {
			$node->addResource(property: $predicate, resource2: (string) $value);
			return;
		}

		$node->addLiteral(property: $predicate, values: $value);
	}//end addValue()

	/**
	 * An RDF list of the items.
	 *
	 * @param Graph             $graph The graph.
	 * @param array<int, mixed> $items The items.
	 * @param bool              $iris  Whether the items are IRIs rather than literals.
	 *
	 * @return Resource|string The list's head, `rdf:nil` when empty.
	 */
	private static function rdfList(Graph $graph, array $items, bool $iris): Resource|string {
		$head = self::RDF.'nil';
		foreach (array_reverse(array_values($items)) as $item) {
			$cell = $graph->newBNode();
			if ($iris === true) {
				$cell->addResource(property: self::RDF.'first', resource2: (string) $item);
			}

			if ($iris === false) {
				$cell->addLiteral(property: self::RDF.'first', values: $item);
			}

			$cell->addResource(property: self::RDF.'rest', resource2: $head);
			$head = $cell;
		}

		return $head;
	}//end rdfList()

	/**
	 * A text literal, when there is text.
	 *
	 * @param Resource $node     The node.
	 * @param string   $property The predicate IRI.
	 * @param mixed    $text     The text.
	 *
	 * @return void
	 */
	private static function addText(Resource $node, string $property, mixed $text): void {
		if (is_string($text) === true && trim($text) !== '') {
			$node->addLiteral(property: $property, values: $text);
		}
	}//end addText()
}//end class
