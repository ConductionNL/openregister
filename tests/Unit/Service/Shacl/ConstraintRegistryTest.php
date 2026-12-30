<?php

/**
 * ConstraintRegistry tests: the table lists each component with its
 * parameters, an unknown component is refused, and a shape uses a component
 * when it declares the component's first parameter.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Shacl
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Shacl;

use EasyRdf\Graph;
use InvalidArgumentException;
use OCA\OpenRegister\Service\Shacl\Constraint\ConstraintComponent;
use OCA\OpenRegister\Service\Shacl\Constraint\ShippedConstraints;
use OCA\OpenRegister\Service\Shacl\ConstraintRegistry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests ConstraintRegistry.
 */
#[CoversClass(ConstraintRegistry::class)]
#[UsesClass(ShippedConstraints::class)]
class ConstraintRegistryTest extends TestCase
{
	private const SH = 'http://www.w3.org/ns/shacl#';

	/**
	 * A component with the given IRI and parameter IRIs.
	 *
	 * @param string             $iri        The component IRI.
	 * @param array<int, string> $parameters The parameter IRIs.
	 *
	 * @return ConstraintComponent
	 */
	private function component(string $iri, array $parameters): ConstraintComponent
	{
		$component = $this->createMock(originalClassName: ConstraintComponent::class);
		$component->method('iri')->willReturn($iri);
		$component->method('parameters')->willReturn($parameters);

		return $component;

	}//end component()

	/**
	 * A registry over a min-count and a pattern component.
	 *
	 * @return ConstraintRegistry
	 */
	private function registry(): ConstraintRegistry
	{
		return new ConstraintRegistry(
			components: [
				$this->component(iri: self::SH.'MinCountConstraintComponent', parameters: [self::SH.'minCount']),
				$this->component(iri: self::SH.'PatternConstraintComponent', parameters: [self::SH.'pattern', self::SH.'flags']),
			]
		);

	}//end registry()

	/**
	 * The table maps each component IRI to its parameter IRIs.
	 *
	 * @return void
	 */
	public function testTableMapsEachComponentToItsParameters(): void
	{
		$this->assertSame(
			expected: [
				self::SH.'MinCountConstraintComponent' => [self::SH.'minCount'],
				self::SH.'PatternConstraintComponent'  => [self::SH.'pattern', self::SH.'flags'],
			],
			actual: $this->registry()->table()
		);

	}//end testTableMapsEachComponentToItsParameters()

	/**
	 * Without components the registry holds the shipped set.
	 *
	 * @return void
	 */
	public function testTheShippedSetIsTheDefault(): void
	{
		$table = (new ConstraintRegistry())->table();

		$this->assertNotSame(expected: [], actual: $table);
		$this->assertSame(expected: array_keys($table), actual: array_map(static fn (ConstraintComponent $component): string => $component->iri(), (new ShippedConstraints())->all()));

	}//end testTheShippedSetIsTheDefault()

	/**
	 * A known component is returned by its IRI.
	 *
	 * @return void
	 */
	public function testComponentReturnsTheComponentOfAnIri(): void
	{
		$min      = $this->component(iri: self::SH.'MinCountConstraintComponent', parameters: [self::SH.'minCount']);
		$registry = new ConstraintRegistry(components: [$min]);

		$this->assertSame(expected: $min, actual: $registry->component(iri: self::SH.'MinCountConstraintComponent'));

	}//end testComponentReturnsTheComponentOfAnIri()

	/**
	 * An IRI the engine does not know is refused, naming the IRI.
	 *
	 * @return void
	 */
	public function testAnUnknownComponentIsRefused(): void
	{
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'Unknown SHACL constraint component "urn:other".');

		$this->registry()->component(iri: 'urn:other');

	}//end testAnUnknownComponentIsRefused()

	/**
	 * A shape uses the components whose first parameter it declares, each with every parameter's values.
	 *
	 * @return void
	 */
	public function testDeclaredByReturnsTheComponentsAShapeUses(): void
	{
		$shapes = new Graph();
		$shape  = $shapes->resource('urn:shape:person');
		$shapes->addLiteral('urn:shape:person', self::SH.'minCount', 1);

		$uses = $this->registry()->declaredBy(shapes: $shapes, shape: $shape);

		$this->assertCount(expectedCount: 1, haystack: $uses);
		$this->assertSame(expected: self::SH.'MinCountConstraintComponent', actual: $uses[0][0]);
		$this->assertCount(expectedCount: 1, haystack: $uses[0][1][self::SH.'minCount']);
		$this->assertSame(expected: '1', actual: $uses[0][1][self::SH.'minCount'][0]['value']);

	}//end testDeclaredByReturnsTheComponentsAShapeUses()

	/**
	 * A shape that declares only a later parameter does not use the component.
	 *
	 * @return void
	 */
	public function testDeclaredByNeedsTheFirstParameter(): void
	{
		$shapes = new Graph();
		$shape  = $shapes->resource('urn:shape:person');
		$shapes->addLiteral('urn:shape:person', self::SH.'flags', 'i');

		$this->assertSame(expected: [], actual: $this->registry()->declaredBy(shapes: $shapes, shape: $shape));

	}//end testDeclaredByNeedsTheFirstParameter()

	/**
	 * A parameter that holds an RDF list gives the members of the list.
	 *
	 * @return void
	 */
	public function testDeclaredByFlattensAnRdfListIntoItsMembers(): void
	{
		$shapes = new Graph();
		$shape  = $shapes->resource('urn:shape:person');
		$rdf    = 'http://www.w3.org/1999/02/22-rdf-syntax-ns#';
		$shapes->addResource('urn:shape:person', self::SH.'in', '_:l1');
		$shapes->addLiteral('_:l1', $rdf.'first', 'a');
		$shapes->addResource('_:l1', $rdf.'rest', '_:l2');
		$shapes->addLiteral('_:l2', $rdf.'first', 'b');
		$shapes->addResource('_:l2', $rdf.'rest', $rdf.'nil');
		$registry = new ConstraintRegistry(components: [$this->component(iri: self::SH.'InConstraintComponent', parameters: [self::SH.'in'])]);

		$uses = $registry->declaredBy(shapes: $shapes, shape: $shape);

		$this->assertCount(expectedCount: 1, haystack: $uses);
		$this->assertSame(expected: ['a', 'b'], actual: array_map(static fn (array $term): string => $term['value'], $uses[0][1][self::SH.'in']));

	}//end testDeclaredByFlattensAnRdfListIntoItsMembers()
}//end class
