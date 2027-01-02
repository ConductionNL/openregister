<?php

/**
 * ShapeNode, ShapeProperty and ShapePropertyScope: the small parts the shape graph builder writes with.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Shacl;

use EasyRdf\Graph;
use OCA\OpenRegister\Service\Shacl\PropertyShapeInput;
use OCA\OpenRegister\Service\Shacl\PropertyShapeTerms;
use OCA\OpenRegister\Service\Shacl\ShapeNode;
use OCA\OpenRegister\Service\Shacl\ShapeProperty;
use OCA\OpenRegister\Service\Shacl\ShapePropertyScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ShapeNode::class)]
#[CoversClass(ShapeProperty::class)]
#[CoversClass(ShapePropertyScope::class)]
#[UsesClass(PropertyShapeInput::class)]
final class ShapeNodeTest extends TestCase {
	private const SH = PropertyShapeTerms::SH;

	private const RDF = 'http://www.w3.org/1999/02/22-rdf-syntax-ns#';

	private static function node(): ShapeNode {
		return new ShapeNode(resource: (new Graph(uri: 'https://example.test/shape'))->resource(uri: 'https://example.test/shape#Shape'));
	}//end node()

	public function testTextIsWrittenOnlyWhenThereIsText(): void {
		$node = self::node();
		$node->text(property: self::SH.'name', text: '  ');
		$node->text(property: self::SH.'name', text: null);
		$node->text(property: self::SH.'description', text: 'Een persoon');

		self::assertNull($node->resource->getLiteral(property: '<'.self::SH.'name>'));
		self::assertSame('Een persoon', $node->resource->getLiteral(property: '<'.self::SH.'description>')->getValue());
	}//end testTextIsWrittenOnlyWhenThereIsText()

	public function testIriValuedPredicatesGetAResourceListsAnRdfListAndTheRestALiteral(): void {
		$node = self::node();
		$node->values(
			constraints: [
				self::SH.'datatype' => ['http://www.w3.org/2001/XMLSchema#string'],
				self::SH.'maxCount' => [1],
				self::SH.'in'       => [['a', 'b']],
			]
		);

		self::assertSame('http://www.w3.org/2001/XMLSchema#string', $node->resource->getResource(property: '<'.self::SH.'datatype>')->getUri());
		self::assertSame(1, $node->resource->getLiteral(property: '<'.self::SH.'maxCount>')->getValue());
		$list = $node->resource->getResource(property: '<'.self::SH.'in>');
		self::assertSame('a', $list->getLiteral(property: '<'.self::RDF.'first>')->getValue());
		$rest = $list->getResource(property: '<'.self::RDF.'rest>');
		self::assertSame('b', $rest->getLiteral(property: '<'.self::RDF.'first>')->getValue());
		self::assertSame(self::RDF.'nil', $rest->getResource(property: '<'.self::RDF.'rest>')->getUri());
	}//end testIriValuedPredicatesGetAResourceListsAnRdfListAndTheRestALiteral()

	public function testAnIriListAndAChildAreLinkedFromTheNode(): void {
		$node = self::node();
		$node->iriList(property: self::SH.'ignoredProperties', items: [self::RDF.'type']);
		$child = $node->child(property: self::SH.'node', type: self::SH.'NodeShape');

		$list = $node->resource->getResource(property: '<'.self::SH.'ignoredProperties>');
		self::assertSame(self::RDF.'type', $list->getResource(property: '<'.self::RDF.'first>')->getUri());
		self::assertSame($child->resource, $node->resource->getResource(property: '<'.self::SH.'node>'));
		self::assertTrue($child->resource->isA(type: self::SH.'NodeShape'));
	}//end testAnIriListAndAChildAreLinkedFromTheNode()

	public function testTheScopeFiltersDefinitionsNestsAndBuildsTheInput(): void {
		$scope = new ShapePropertyScope(
			required: ['name'],
			context: ['name' => 'https://schema.org/name'],
			relationClasses: ['address' => 'https://data.example/def/Adres'],
			properties: ['name' => ['type' => 'string'], 'broken' => 'not a map', 'address' => ['type' => 'string']]
		);

		self::assertSame(['name', 'address'], array_keys($scope->definitions()));
		$input = $scope->input(name: 'name', property: ['type' => 'string']);
		self::assertTrue($input->required);
		self::assertSame('https://data.example/def/Adres', $scope->input(name: 'address', property: [])->relationClass);

		$nested = $scope->nested(property: ['required' => 'street', 'properties' => ['street' => ['type' => 'string']]]);
		self::assertSame([], $nested->required);
		self::assertSame($scope->context, $nested->context);
		self::assertSame([], $nested->relationClasses);
		self::assertSame(['street'], array_keys($nested->definitions()));
	}//end testTheScopeFiltersDefinitionsNestsAndBuildsTheInput()

	public function testAShapePropertyKnowsWhetherItIsANestedObject(): void {
		$scope  = new ShapePropertyScope(required: ['home'], context: []);
		$nested = new ShapeProperty(name: 'home', path: 'https://x/home', property: ['type' => 'object', 'properties' => []], scope: $scope);
		$plain  = new ShapeProperty(name: 'age', path: 'https://x/age', property: ['type' => 'object'], scope: $scope);

		self::assertTrue($nested->isNestedObject());
		self::assertFalse($plain->isNestedObject());
		self::assertTrue($nested->input()->required);
		self::assertFalse($plain->input()->required);
	}//end testAShapePropertyKnowsWhetherItIsANestedObject()
}//end class
