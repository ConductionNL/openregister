<?php

/**
 * Unit tests for TripleApplier.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Sparql\Update
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sparql\Update;

use OCA\OpenRegister\Db\MagicMapper\PredicateMap;
use OCA\OpenRegister\Service\Sparql\IriResolver;
use OCA\OpenRegister\Service\Sparql\ObjectRef;
use OCA\OpenRegister\Service\Sparql\PropertyShape;
use OCA\OpenRegister\Service\Sparql\SchemaRef;
use OCA\OpenRegister\Service\Sparql\Update\NodeShape;
use OCA\OpenRegister\Service\Sparql\Update\NodeVisit;
use OCA\OpenRegister\Service\Sparql\Update\ObjectPatch;
use OCA\OpenRegister\Service\Sparql\Update\TermConverter;
use OCA\OpenRegister\Service\Sparql\Update\Traversal;
use OCA\OpenRegister\Service\Sparql\Update\TripleApplier;
use OCA\OpenRegister\Service\Sparql\Update\UpdateRefusal;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;

/**
 * One node's triples become operations of its object's patch.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
 */
final class TripleApplierTest extends TestCase {

	private const EX = 'https://ex.example/def#';

	private const SUBJECT = ['type' => 'iri', 'value' => 'https://or.example/apps/openregister/api/objects/bag/pand/1'];

	/**
	 * The applier, with a resolver that knows no skolem IRIs.
	 *
	 * @return TripleApplier
	 */
	private function applier(): TripleApplier {
		$iris = new IriResolver(urlGenerator: $this->createMock(type: IURLGenerator::class));
		return new TripleApplier(iris: $iris, terms: new TermConverter(iris: $iris));
	}//end applier()

	/**
	 * A node with a scalar, a list, a metadata property and a nested node.
	 *
	 * @return NodeShape
	 */
	private static function node(): NodeShape {
		$adres = new NodeShape(
			predicates: [self::EX . 'straat' => 'straat'],
			properties: ['straat' => new PropertyShape(definition: ['type' => 'string'])]
		);

		return new NodeShape(
			predicates: [
				self::EX . 'bouwjaar' => 'bouwjaar',
				self::EX . 'tags' => 'tags',
				self::EX . 'adres' => 'adres',
				self::EX . 'created' => '_created',
			],
			properties: [
				'bouwjaar' => new PropertyShape(definition: ['type' => 'integer']),
				'tags' => new PropertyShape(definition: ['type' => 'array', 'items' => ['type' => 'string']]),
				'adres' => new PropertyShape(definition: ['type' => 'object']),
				'_created' => new PropertyShape(definition: ['type' => 'string']),
			],
			nested: ['adres' => $adres]
		);
	}//end node()

	/**
	 * A triple from the subject with an IRI predicate.
	 *
	 * @param string              $predicate The predicate's local name.
	 * @param array<string,mixed> $object    The object term.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private static function triple(string $predicate, array $object): array {
		return [self::SUBJECT, ['type' => 'iri', 'value' => self::EX . $predicate], $object];
	}//end triple()

	/**
	 * Apply triples to a fresh patch and return its operations.
	 *
	 * @param bool                                               $insert   Insert or delete.
	 * @param list<array<int,array<string,mixed>>>               $triples  The triples.
	 * @param array<string,list<array<int,array<string,mixed>>>> $subjects Every subject's triples.
	 *
	 * @return list<array{op: string, path: string, value: mixed}>
	 */
	private function operations(bool $insert, array $triples, array $subjects=[]): array {
		$patch = new ObjectPatch(target: new ObjectRef(table: new SchemaRef(register: 'bag', schema: 'pand'), uuid: '1'), create: false);
		$this->applier()->apply(walk: new Traversal(insert: $insert, subjects: $subjects), visit: new NodeVisit(patch: $patch, node: self::node(), pointer: '', triples: $triples));
		return $patch->operations();
	}//end operations()

	/**
	 * An insert sets a scalar and appends to a list; the type triple is skipped.
	 *
	 * @return void
	 */
	public function testInsertSetsScalarsAndAppendsToLists(): void {
		$operations = $this->operations(
			insert: true,
			triples: [
				[self::SUBJECT, ['type' => 'iri', 'value' => PredicateMap::RDF_TYPE], ['type' => 'iri', 'value' => self::EX . 'Pand']],
				self::triple(predicate: 'bouwjaar', object: ['type' => 'literal', 'value' => '1950']),
				self::triple(predicate: 'tags', object: ['type' => 'literal', 'value' => 'monument']),
			]
		);

		$this->assertSame(
			expected: [
				['op' => 'set', 'path' => '/bouwjaar', 'value' => 1950],
				['op' => 'append', 'path' => '/tags', 'value' => 'monument'],
			],
			actual: $operations
		);
	}//end testInsertSetsScalarsAndAppendsToLists()

	/**
	 * A delete unsets a matching scalar and pulls a list element.
	 *
	 * @return void
	 */
	public function testDeleteUnsetsScalarsAndPullsFromLists(): void {
		$operations = $this->operations(
			insert: false,
			triples: [
				self::triple(predicate: 'bouwjaar', object: ['type' => 'literal', 'value' => '1950']),
				self::triple(predicate: 'tags', object: ['type' => 'literal', 'value' => 'monument']),
			]
		);

		$this->assertSame(
			expected: [
				['op' => 'unset', 'path' => '/bouwjaar', 'value' => 1950],
				['op' => 'pull', 'path' => '/tags', 'value' => 'monument'],
			],
			actual: $operations
		);
	}//end testDeleteUnsetsScalarsAndPullsFromLists()

	/**
	 * A blank node under a nested-object property is followed into the nested node.
	 *
	 * @return void
	 */
	public function testBlankNodeIsFollowedIntoTheNestedNode(): void {
		$blank    = ['type' => 'bnode', 'value' => 'a'];
		$subjects = ['bnode a' => [[$blank, ['type' => 'iri', 'value' => self::EX . 'straat'], ['type' => 'literal', 'value' => 'Kerkstraat']]]];

		$operations = $this->operations(insert: true, triples: [self::triple(predicate: 'adres', object: $blank)], subjects: $subjects);

		$this->assertSame(expected: [['op' => 'set', 'path' => '/adres/straat', 'value' => 'Kerkstraat']], actual: $operations);
	}//end testBlankNodeIsFollowedIntoTheNestedNode()

	/**
	 * A blank node under a list of nested nodes is built whole, then appended, or pulled on delete.
	 *
	 * @return void
	 */
	public function testBlankNodeUnderAListIsAppendedOrPulledWhole(): void {
		$node = new NodeShape(
			predicates: [self::EX . 'adressen' => 'adressen'],
			properties: ['adressen' => new PropertyShape(definition: ['type' => 'array', 'items' => ['type' => 'object']])],
			nested: ['adressen' => self::node()->nested['adres']]
		);
		$blank    = ['type' => 'bnode', 'value' => 'a'];
		$subjects = ['bnode a' => [[$blank, ['type' => 'iri', 'value' => self::EX . 'straat'], ['type' => 'literal', 'value' => 'Kerkstraat']]]];
		foreach ([true => 'append', false => 'pull'] as $insert => $op) {
			$patch = new ObjectPatch(target: new ObjectRef(table: new SchemaRef(register: 'bag', schema: 'pand'), uuid: '1'), create: false);
			$this->applier()->apply(
				walk: new Traversal(insert: (bool) $insert, subjects: $subjects),
				visit: new NodeVisit(patch: $patch, node: $node, pointer: '', triples: [self::triple(predicate: 'adressen', object: $blank)])
			);
			$this->assertSame(expected: [['op' => $op, 'path' => '/adressen', 'value' => ['straat' => 'Kerkstraat']]], actual: $patch->operations());
		}
	}//end testBlankNodeUnderAListIsAppendedOrPulledWhole()

	/**
	 * A blank node that is reached twice on one path is refused, so a cycle cannot loop.
	 *
	 * @return void
	 */
	public function testBlankNodeCycleIsRefused(): void {
		$self = new NodeShape(predicates: [self::EX . 'adres' => 'adres'], properties: ['adres' => new PropertyShape(definition: ['type' => 'object'])]);
		$self = new NodeShape(predicates: $self->predicates, properties: $self->properties, nested: ['adres' => $self]);
		$blank    = ['type' => 'bnode', 'value' => 'a'];
		$subjects = ['bnode a' => [[$blank, ['type' => 'iri', 'value' => self::EX . 'adres'], $blank]]];
		$patch    = new ObjectPatch(target: new ObjectRef(table: new SchemaRef(register: 'bag', schema: 'pand'), uuid: '1'), create: false);

		$this->expectException(exception: UpdateRefusal::class);
		$this->expectExceptionMessage(message: 'datatype_mismatch');
		$this->applier()->apply(
			walk: new Traversal(insert: true, subjects: $subjects),
			visit: new NodeVisit(patch: $patch, node: $self, pointer: '', triples: [self::triple(predicate: 'adres', object: $blank)])
		);
	}//end testBlankNodeCycleIsRefused()

	/**
	 * A metadata predicate and an unmapped predicate are refused, naming the subject.
	 *
	 * @return void
	 */
	public function testMetadataAndUnknownPredicatesAreRefused(): void {
		foreach (['created' => 'metadata_readonly', 'colour' => 'unknown_predicate'] as $predicate => $code) {
			try {
				$this->operations(insert: true, triples: [self::triple(predicate: $predicate, object: ['type' => 'literal', 'value' => 'x'])]);
				$this->fail(message: 'expected ' . $code);
			} catch (UpdateRefusal $refusal) {
				$this->assertSame(expected: $code, actual: $refusal->refusal);
				$this->assertSame(expected: self::SUBJECT['value'], actual: $refusal->iri);
			}
		}
	}//end testMetadataAndUnknownPredicatesAreRefused()

	/**
	 * A nested-object property whose value is a literal is a datatype mismatch.
	 *
	 * @return void
	 */
	public function testLiteralUnderANestedPropertyIsRefused(): void {
		$this->expectException(exception: UpdateRefusal::class);
		$this->expectExceptionMessage(message: 'datatype_mismatch');

		$this->operations(insert: true, triples: [self::triple(predicate: 'adres', object: ['type' => 'literal', 'value' => 'Kerkstraat'])]);
	}//end testLiteralUnderANestedPropertyIsRefused()
}//end class
