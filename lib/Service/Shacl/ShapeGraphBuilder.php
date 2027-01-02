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
	 * @param ShapeSubject $subject The schema, its context, its class IRI, the shape URL and the relation classes.
	 *
	 * @return Graph The graph with one node shape, `{shapeUrl}#Shape`.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RdfNamespace holds EasyRdf's prefixes; setting one is idempotent.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
	 */
	public function build(ShapeSubject $subject): Graph {
		RdfNamespace::set(prefix: 'sh', long: PropertyShapeTerms::SH);
		RdfNamespace::set(prefix: 'or', long: self::OR);
		$graph = new Graph(uri: $subject->shapeUrl);
		$shape = new ShapeNode(resource: $graph->resource(uri: $subject->shapeUrl.'#Shape', types: PropertyShapeTerms::SH.'NodeShape'));
		$shape->resource->addResource(property: PropertyShapeTerms::SH.'targetClass', resource2: $subject->classIri);
		$shape->text(property: self::RDFS.'label', text: $subject->schema->getTitle());
		$shape->text(property: self::RDFS.'comment', text: $subject->schema->getDescription());
		self::closed(schema: $subject->schema, shape: $shape);
		$this->addPropertyShapes(shape: $shape, scope: $subject->scope());

		return $graph;
	}//end build()

	/**
	 * One `sh:property` on the shape per property whose name has a term in the context.
	 *
	 * @param ShapeNode          $shape The node shape.
	 * @param ShapePropertyScope $scope The properties, the required names, the context and the relation classes.
	 *
	 * @return array<int, string> The names left out because the context has no term for them.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ContextTermIri is a stateless reader of a context.
	 */
	private function addPropertyShapes(ShapeNode $shape, ShapePropertyScope $scope): array {
		$leftOut = [];
		foreach ($scope->definitions() as $name => $property) {
			$path = ContextTermIri::of(name: $name, context: $scope->context);
			if ($path === null) {
				$leftOut[] = (string) $name;
				continue;
			}

			$this->propertyShape(
				node: $shape->child(property: PropertyShapeTerms::SH.'property'),
				property: new ShapeProperty(name: (string) $name, path: $path, property: $property, scope: $scope)
			);
		}

		return $leftOut;
	}//end addPropertyShapes()

	/**
	 * A nested object's own node shape, as `sh:node` of its property shape.
	 *
	 * Its properties take their paths from the same context; one without a term there
	 * is listed under `or:notExpressed` on the property shape rather than guessed.
	 *
	 * @param ShapeNode     $node     The property shape.
	 * @param ShapeProperty $property The nested object property.
	 *
	 * @return void
	 */
	private function nested(ShapeNode $node, ShapeProperty $property): void {
		$nested  = $node->child(property: PropertyShapeTerms::SH.'node', type: PropertyShapeTerms::SH.'NodeShape');
		$leftOut = $this->addPropertyShapes(shape: $nested, scope: $property->scope->nested(property: $property->property));
		foreach ($leftOut as $name) {
			$node->resource->addLiteral(property: self::OR.'notExpressed', values: 'nested property '.$name.' (no term in the context)');
		}
	}//end nested()

	/**
	 * Fill one property shape.
	 *
	 * @param ShapeNode     $node     The property shape's node.
	 * @param ShapeProperty $property The property, its path and its level.
	 *
	 * @return void
	 */
	private function propertyShape(ShapeNode $node, ShapeProperty $property): void {
		$node->resource->addResource(property: PropertyShapeTerms::SH.'path', resource2: $property->path);
		$node->text(property: PropertyShapeTerms::SH.'name', text: ($property->property['title'] ?? null));
		$node->text(property: PropertyShapeTerms::SH.'description', text: ($property->property['description'] ?? null));

		$terms = $this->terms->of(input: $property->input());
		$node->values(constraints: $terms['constraints']);

		self::messages(node: $node, declared: ($property->property['x-error-messages'] ?? null));
		if ($property->isNestedObject() === true && isset($terms['constraints'][PropertyShapeTerms::SH.'nodeKind']) === false) {
			$this->nested(node: $node, property: $property);
		}

		foreach ($terms['notExpressed'] as $reason) {
			$node->resource->addLiteral(property: self::OR.'notExpressed', values: $reason);
		}
	}//end propertyShape()

	/**
	 * The property's declared validation messages (`x-error-messages`) as `sh:message`, one per language.
	 *
	 * A message is a string, written without a language, or a map from a BCP 47 tag to a string.
	 *
	 * @param ShapeNode $node     The property shape.
	 * @param mixed     $declared The `x-error-messages` map, keyword to message.
	 *
	 * @return void
	 */
	private static function messages(ShapeNode $node, mixed $declared): void {
		if (is_array($declared) === false) {
			return;
		}

		foreach ($declared as $message) {
			self::message(node: $node, message: $message);
		}
	}//end messages()

	/**
	 * One declared message: a plain string, or one `sh:message` per language of a map.
	 *
	 * @param ShapeNode $node    The property shape.
	 * @param mixed     $message The message.
	 *
	 * @return void
	 */
	private static function message(ShapeNode $node, mixed $message): void {
		if (is_string($message) === true && $message !== '') {
			$node->resource->addLiteral(property: PropertyShapeTerms::SH.'message', values: $message);
			return;
		}

		if (is_array($message) === true) {
			self::languageMessages(node: $node, message: $message);
		}
	}//end message()

	/**
	 * One `sh:message` per language of a message map.
	 *
	 * @param ShapeNode           $node    The property shape.
	 * @param array<mixed, mixed> $message The BCP 47 tag to text map.
	 *
	 * @return void
	 */
	private static function languageMessages(ShapeNode $node, array $message): void {
		foreach ($message as $language => $text) {
			if (is_string($language) === true && is_string($text) === true && $text !== '') {
				$node->resource->addLiteral(property: PropertyShapeTerms::SH.'message', values: $text, lang: $language);
			}
		}
	}//end languageMessages()

	/**
	 * `sh:closed true` and its ignored properties, only when the schema opts in.
	 *
	 * @param Schema    $schema The schema.
	 * @param ShapeNode $shape  The node shape.
	 *
	 * @return void
	 */
	private static function closed(Schema $schema, ShapeNode $shape): void {
		$shacl = (($schema->getConfiguration() ?? [])['shacl'] ?? []);
		if (is_array($shacl) === false || ($shacl['closedShape'] ?? false) !== true) {
			return;
		}

		$shape->resource->addLiteral(property: PropertyShapeTerms::SH.'closed', values: true);
		$shape->iriList(property: PropertyShapeTerms::SH.'ignoredProperties', items: self::IGNORED);
	}//end closed()
}//end class
